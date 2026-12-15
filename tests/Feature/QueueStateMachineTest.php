<?php

namespace Tests\Feature;

use App\Enums\TicketEvent;
use App\Enums\TicketState;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Clinic;
use App\Models\ConsultationRoom;
use App\Models\Patient;
use App\Models\TicketStateLog;
use App\Models\User;
use App\Services\QueueStateMachineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class QueueStateMachineTest extends TestCase
{
    use RefreshDatabase;

    private QueueStateMachineService $stateMachine;

    private Clinic $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set(['broadcasting.default' => 'log']);

        $this->stateMachine = app(QueueStateMachineService::class);
        $this->clinic = Clinic::factory()->create();
    }

    private function makePatient(string $name): Patient
    {
        return Patient::factory()->create(['full_name' => $name]);
    }

    private function makeRoom(string $roomNumber = 'Room 1'): ConsultationRoom
    {
        return ConsultationRoom::factory()->for($this->clinic)->create(['room_number' => $roomNumber]);
    }

    public function test_drawing_a_ticket_creates_a_scheduled_ticket_with_audit_log(): void
    {
        $ticket = $this->stateMachine->issueTicket(
            $this->clinic,
            $this->makePatient('Aisyah binti Hamid'),
            geofence: ['outer_geofence_verified' => true],
        );

        $this->assertSame(TicketState::Scheduled, $ticket->state);
        $this->assertSame('A-001', $ticket->ticket_number);
        $this->assertTrue($ticket->outer_geofence_verified);
        $this->assertNotNull($ticket->scheduled_at);

        $this->assertDatabaseHas('ticket_state_logs', [
            'ticket_id' => $ticket->id,
            'from_state' => null,
            'to_state' => TicketState::Scheduled->value,
            'event_name' => TicketEvent::DrawTicket->value,
        ]);
    }

    public function test_sequence_numbers_increment_per_clinic_and_date(): void
    {
        $first = $this->stateMachine->issueTicket($this->clinic, $this->makePatient('Patient One'));
        $second = $this->stateMachine->issueTicket($this->clinic, $this->makePatient('Patient Two'));

        $this->assertSame(1, $first->sequence_number);
        $this->assertSame(2, $second->sequence_number);
        $this->assertSame('A-002', $second->ticket_number);
    }

    public function test_full_lifecycle_reaches_completed(): void
    {
        $ticket = $this->stateMachine->issueTicket(
            $this->clinic,
            $this->makePatient('Tan Wei Ling'),
            geofence: ['outer_geofence_verified' => true, 'inner_geofence_verified' => true],
        );

        $ticket = $this->stateMachine->transition($ticket, TicketEvent::CheckIn, 'patient');
        $this->assertSame(TicketState::Waiting, $ticket->state);

        $room = $this->makeRoom('Room 2');
        $ticket = $this->stateMachine->transition($ticket, TicketEvent::CallToRoom, 'staff', room: $room);
        $this->assertSame(TicketState::Engaged, $ticket->state);
        $this->assertSame($room->id, $ticket->room_id);

        $ticket = $this->stateMachine->transition($ticket, TicketEvent::FinishSession, 'staff');
        $this->assertSame(TicketState::Completed, $ticket->state);

        $this->assertSame(4, TicketStateLog::query()->where('ticket_id', $ticket->id)->count());
    }

    public function test_invalid_transition_from_scheduled_is_rejected(): void
    {
        $ticket = $this->stateMachine->issueTicket($this->clinic, $this->makePatient('Lim Chong Wei'));
        $room = $this->makeRoom();

        $this->expectException(InvalidStateTransitionException::class);
        $this->expectExceptionMessage('cannot be applied from state [scheduled]');

        $this->stateMachine->transition($ticket, TicketEvent::CallToRoom, 'staff', room: $room);
    }

    public function test_call_to_room_requires_a_room(): void
    {
        $ticket = $this->stateMachine->issueTicket(
            $this->clinic,
            $this->makePatient('Patient'),
            geofence: ['outer_geofence_verified' => true, 'inner_geofence_verified' => true],
        );
        $ticket = $this->stateMachine->transition($ticket, TicketEvent::CheckIn, 'patient');

        $this->expectException(InvalidStateTransitionException::class);
        $this->expectExceptionMessage('requires a consultation room');

        $this->stateMachine->transition($ticket, TicketEvent::CallToRoom, 'staff');
    }

    public function test_room_must_belong_to_the_tickets_clinic(): void
    {
        $ticket = $this->stateMachine->issueTicket(
            $this->clinic,
            $this->makePatient('Patient'),
            geofence: ['outer_geofence_verified' => true, 'inner_geofence_verified' => true],
        );
        $ticket = $this->stateMachine->transition($ticket, TicketEvent::CheckIn, 'patient');

        $foreignRoom = ConsultationRoom::factory()->create(['room_number' => 'Room 9']);

        $this->expectException(InvalidStateTransitionException::class);
        $this->expectExceptionMessage("does not belong to the ticket's clinic");

        $this->stateMachine->transition($ticket, TicketEvent::CallToRoom, 'staff', room: $foreignRoom);
    }

    public function test_call_to_room_is_rejected_when_room_is_occupied(): void
    {
        // One consultation per room at a time: the second patient cannot
        // be called into a room still holding the first.
        $room = ConsultationRoom::factory()->for($this->clinic)->create(['room_number' => 'Room 1']);

        $first = $this->stateMachine->issueTicket(
            $this->clinic,
            $this->makePatient('First Patient'),
            geofence: ['outer_geofence_verified' => true, 'inner_geofence_verified' => true],
        );
        $first = $this->stateMachine->transition($first, TicketEvent::CheckIn, 'patient');
        $first = $this->stateMachine->transition($first, TicketEvent::CallToRoom, 'staff', room: $room);

        $second = $this->stateMachine->issueTicket(
            $this->clinic,
            $this->makePatient('Second Patient'),
            geofence: ['outer_geofence_verified' => true, 'inner_geofence_verified' => true],
        );
        $second = $this->stateMachine->transition($second, TicketEvent::CheckIn, 'patient');

        $this->expectException(InvalidStateTransitionException::class);
        $this->expectExceptionMessage("Room [{$room->room_number}] is occupied by {$first->ticket_number}");

        $this->stateMachine->transition($second, TicketEvent::CallToRoom, 'staff', room: $room);
    }

    public function test_call_to_room_is_allowed_again_after_previous_patient_completes(): void
    {
        $room = ConsultationRoom::factory()->for($this->clinic)->create(['room_number' => 'Room 1']);

        $first = $this->stateMachine->issueTicket(
            $this->clinic,
            $this->makePatient('First Patient'),
            geofence: ['outer_geofence_verified' => true, 'inner_geofence_verified' => true],
        );
        $first = $this->stateMachine->transition($first, TicketEvent::CheckIn, 'patient');
        $first = $this->stateMachine->transition($first, TicketEvent::CallToRoom, 'staff', room: $room);
        $this->stateMachine->transition($first, TicketEvent::FinishSession, 'staff');

        $second = $this->stateMachine->issueTicket(
            $this->clinic,
            $this->makePatient('Second Patient'),
            geofence: ['outer_geofence_verified' => true, 'inner_geofence_verified' => true],
        );
        $second = $this->stateMachine->transition($second, TicketEvent::CheckIn, 'patient');
        $second = $this->stateMachine->transition($second, TicketEvent::CallToRoom, 'staff', room: $room);

        $this->assertSame(TicketState::Engaged, $second->refresh()->state);
        $this->assertSame($room->id, $second->room_id);
    }

    public function test_terminal_states_are_immutable(): void
    {
        $ticket = $this->stateMachine->issueTicket(
            $this->clinic,
            $this->makePatient('Patient'),
            geofence: ['outer_geofence_verified' => true, 'inner_geofence_verified' => true],
        );
        $ticket = $this->stateMachine->transition($ticket, TicketEvent::CheckIn, 'patient');
        $ticket = $this->stateMachine->transition($ticket, TicketEvent::NoShow, 'staff');

        $this->assertSame(TicketState::Missed, $ticket->state);

        $room = $this->makeRoom();

        $this->expectException(InvalidStateTransitionException::class);
        $this->expectExceptionMessage('immutable');

        $this->stateMachine->transition($ticket, TicketEvent::CallToRoom, 'staff', room: $room);
    }

    public function test_invalid_transition_returns_422_over_http(): void
    {
        $user = User::factory()->create(['clinic_id' => $this->clinic->id]);
        $room = $this->makeRoom();
        $ticket = $this->stateMachine->issueTicket($this->clinic, $this->makePatient('HTTP Patient'));

        $response = $this->actingAs($user)
            ->postJson("/queue/tickets/{$ticket->id}/call", ['room_id' => $room->id]);

        $response->assertStatus(422);
        $response->assertJsonPath('message', fn (string $message) => str_contains($message, 'Invalid transition'));
        $this->assertSame(TicketState::Scheduled, $ticket->refresh()->state);
    }

    public function test_state_counts_summarise_all_five_states(): void
    {
        $this->stateMachine->issueTicket($this->clinic, $this->makePatient('One'));
        $this->stateMachine->issueTicket($this->clinic, $this->makePatient('Two'));

        $second = $this->stateMachine->issueTicket(
            $this->clinic,
            $this->makePatient('Three'),
            geofence: ['outer_geofence_verified' => true, 'inner_geofence_verified' => true],
        );
        $this->stateMachine->transition($second, TicketEvent::CheckIn, 'patient');

        $counts = $this->stateMachine->stateCounts($this->clinic->id);

        $this->assertSame(['scheduled' => 2, 'waiting' => 1, 'engaged' => 0, 'completed' => 0, 'missed' => 0], $counts);
    }
}
