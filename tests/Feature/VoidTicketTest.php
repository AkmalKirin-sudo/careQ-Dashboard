<?php

namespace Tests\Feature;

use App\Enums\TicketEvent;
use App\Enums\TicketState;
use App\Enums\UserRole;
use App\Models\Clinic;
use App\Models\QueueTicket;
use App\Models\TicketStateLog;
use App\Models\User;
use App\Services\QueueStateMachineService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class VoidTicketTest extends TestCase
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

    public function test_staff_cannot_void_tickets(): void
    {
        $staff = User::factory()->create(['clinic_id' => $this->clinic->id, 'role' => UserRole::Staff]);
        $ticket = $this->stateMachine->issueTicket($this->clinic, 'Patient', geofence: ['outer_geofence_verified' => true, 'inner_geofence_verified' => true]);

        $response = $this->actingAs($staff)
            ->deleteJson("/queue/tickets/{$ticket->id}", ['reason' => 'Duplicate ticket']);

        $response->assertForbidden();
        $this->assertNull($ticket->refresh()->deleted_at);
    }

    public function test_admin_can_void_a_ticket_with_reason(): void
    {
        $admin = User::factory()->create(['clinic_id' => $this->clinic->id, 'role' => UserRole::Admin]);
        $ticket = $this->stateMachine->issueTicket($this->clinic, 'Patient', geofence: ['outer_geofence_verified' => true, 'inner_geofence_verified' => true]);
        $ticket = $this->stateMachine->transition($ticket, TicketEvent::CheckIn, 'patient');

        $response = $this->actingAs($admin)
            ->deleteJson("/queue/tickets/{$ticket->id}", ['reason' => 'Registered twice by mistake']);

        $response->assertOk();
        $response->assertJsonPath('message', "Ticket {$ticket->ticket_number} voided.");

        $this->assertNotNull($ticket->refresh()->deleted_at);

        $this->assertDatabaseHas('ticket_state_logs', [
            'ticket_id' => $ticket->id,
            'event_name' => 'ticket_voided',
            'notes' => 'Registered twice by mistake',
            'triggered_by_user_id' => $admin->id,
        ]);

        $this->assertSame(
            0,
            QueueTicket::query()->where('id', $ticket->id)->count(),
        );
    }

    public function test_void_reason_is_required(): void
    {
        $admin = User::factory()->create(['clinic_id' => $this->clinic->id, 'role' => UserRole::Admin]);
        $ticket = $this->stateMachine->issueTicket($this->clinic, 'Patient', geofence: ['outer_geofence_verified' => true, 'inner_geofence_verified' => true]);

        $response = $this->actingAs($admin)
            ->deleteJson("/queue/tickets/{$ticket->id}", ['reason' => '']);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('reason');
        $this->assertNull($ticket->refresh()->deleted_at);
    }

    public function test_voided_ticket_is_excluded_from_dashboard_data(): void
    {
        $admin = User::factory()->create(['clinic_id' => $this->clinic->id, 'role' => UserRole::Admin]);
        $ticket = $this->stateMachine->issueTicket($this->clinic, 'Patient', geofence: ['outer_geofence_verified' => true, 'inner_geofence_verified' => true]);

        $this->actingAs($admin)->deleteJson("/queue/tickets/{$ticket->id}", ['reason' => 'Test void']);

        $response = $this->actingAs($admin)->getJson('/dashboard/data');

        $response->assertOk();
        $response->assertJsonMissing(['id' => $ticket->id]);
        $this->assertSame(0, $response->json('summary.scheduled'));
    }

    public function test_voided_ticket_sequence_number_is_not_reused(): void
    {
        $admin = User::factory()->create(['clinic_id' => $this->clinic->id, 'role' => UserRole::Admin]);

        $first = $this->stateMachine->issueTicket($this->clinic, 'Patient One');
        $this->stateMachine->issueTicket($this->clinic, 'Patient Two');

        $this->actingAs($admin)->deleteJson("/queue/tickets/{$first->id}", ['reason' => 'Duplicate']);

        $third = $this->stateMachine->issueTicket($this->clinic, 'Patient Three');

        $this->assertSame(3, $third->sequence_number);
        $this->assertSame('A-003', $third->ticket_number);
    }

    public function test_voided_ticket_retains_its_full_audit_trail(): void
    {
        $admin = User::factory()->create(['clinic_id' => $this->clinic->id, 'role' => UserRole::Admin]);

        $ticket = $this->stateMachine->issueTicket($this->clinic, 'Patient', geofence: ['outer_geofence_verified' => true, 'inner_geofence_verified' => true]);
        $ticket = $this->stateMachine->transition($ticket, TicketEvent::CheckIn, 'patient');
        $ticket = $this->stateMachine->transition($ticket, TicketEvent::NoShow, 'staff');

        $logsBefore = TicketStateLog::query()->where('ticket_id', $ticket->id)->count();

        $this->actingAs($admin)->deleteJson("/queue/tickets/{$ticket->id}", ['reason' => 'Cleanup']);

        $this->assertSame($logsBefore + 1, TicketStateLog::query()->where('ticket_id', $ticket->id)->count());
        $this->assertSame(TicketState::Missed, $ticket->refresh()->state);
    }

    public function test_audit_log_page_shows_void_entries_for_soft_deleted_tickets(): void
    {
        $admin = User::factory()->create(['clinic_id' => $this->clinic->id, 'role' => UserRole::Admin]);

        $ticket = $this->stateMachine->issueTicket($this->clinic, 'Patient', geofence: ['outer_geofence_verified' => true, 'inner_geofence_verified' => true]);
        $ticket = $this->stateMachine->transition($ticket, TicketEvent::CheckIn, 'patient');
        $this->actingAs($admin)->deleteJson("/queue/tickets/{$ticket->id}", ['reason' => 'Audit check entry']);

        $response = $this->actingAs($admin)->get('/queue/logs');

        $response->assertOk();
        $response->assertViewIs('staff.logs');
        $response->assertSee($ticket->ticket_number);
        $response->assertSee('ticket voided');
        $response->assertSee('Audit check entry');
    }

    public function test_audit_log_void_filter_returns_only_voided_entries(): void
    {
        $admin = User::factory()->create(['clinic_id' => $this->clinic->id, 'role' => UserRole::Admin]);

        $voided = $this->stateMachine->issueTicket($this->clinic, 'Voided Patient');
        $this->actingAs($admin)->deleteJson("/queue/tickets/{$voided->id}", ['reason' => 'Filtered']);

        $response = $this->actingAs($admin)->get('/queue/logs?event=void');

        $response->assertOk();
        $response->assertSee('ticket voided');
        $response->assertDontSee('check in');
    }

    public function test_audit_log_can_be_searched_by_patient_name(): void
    {
        $admin = User::factory()->create(['clinic_id' => $this->clinic->id, 'role' => UserRole::Admin]);

        $target = $this->stateMachine->issueTicket($this->clinic, 'Zainab binti Ali', geofence: ['outer_geofence_verified' => true, 'inner_geofence_verified' => true]);
        $target = $this->stateMachine->transition($target, TicketEvent::CheckIn, 'patient');
        $other = $this->stateMachine->issueTicket($this->clinic, 'Ahmad Faizal');

        $response = $this->actingAs($admin)->get('/queue/logs?q=zainab');

        $response->assertOk();
        $response->assertSee('Zainab binti Ali');
        $response->assertSee($target->ticket_number);
        $response->assertDontSee('Ahmad Faizal');
        $response->assertDontSee($other->ticket_number);

        $noMatch = $this->actingAs($admin)->get('/queue/logs?q=doesnotexist');
        $noMatch->assertOk();
        $noMatch->assertSee('No log entries match');
    }

    public function test_audit_log_search_combines_with_void_filter(): void
    {
        $admin = User::factory()->create(['clinic_id' => $this->clinic->id, 'role' => UserRole::Admin]);

        $voided = $this->stateMachine->issueTicket($this->clinic, 'Zainab binti Ali', geofence: ['outer_geofence_verified' => true, 'inner_geofence_verified' => true]);
        $this->actingAs($admin)->deleteJson("/queue/tickets/{$voided->id}", ['reason' => 'Duplicate']);
        $live = $this->stateMachine->issueTicket($this->clinic, 'Zainab binti Omar');

        $response = $this->actingAs($admin)->get('/queue/logs?event=void&q=zainab+binti+ali');

        $response->assertOk();
        $response->assertSee('ticket voided');
        $response->assertSee($voided->ticket_number);
        $response->assertDontSee($live->ticket_number);
    }

    public function test_guests_cannot_view_the_audit_log(): void
    {
        $this->get('/queue/logs')->assertRedirect('/login');
    }
}
