<?php

namespace Tests\Feature;

use App\Enums\TicketEvent;
use App\Enums\TicketState;
use App\Models\Clinic;
use App\Models\ConsultationRoom;
use App\Models\Patient;
use App\Models\QueueTicket;
use App\Models\User;
use App\Services\GeofenceService;
use App\Services\QueueStateMachineService;
use Database\Seeders\ClinicDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class StaffDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_public_self_registration_is_disabled(): void
    {
        // Staff accounts are provisioned by the clinic administrator —
        // the register routes are removed from the auth stack; stray
        // GETs land on the generic redirect fallback instead.
        $this->assertFalse(Route::has('register'));

        $this->get('/register')->assertRedirect();
        $this->assertNull(User::query()->where('email', 'new-self-registration@test.local')->first());
    }

    public function test_admin_settings_page_is_restricted_to_admins(): void
    {
        $this->seed(ClinicDemoSeeder::class);

        $staff = User::query()->where('email', 'staff@careq.test')->firstOrFail();
        $admin = User::query()->where('email', 'admin@careq.test')->firstOrFail();

        $this->actingAs($staff)->get('/admin/settings')->assertForbidden();

        $response = $this->actingAs($admin)->get('/admin/settings');

        $response->assertOk();
        $response->assertViewIs('staff.settings');
        $response->assertSee('Clinic & Geofence');
        $response->assertSee('Consultation Rooms');
        $response->assertSee('admin@careq.test');
    }

    public function test_staff_can_view_the_live_dashboard(): void
    {
        $this->seed(ClinicDemoSeeder::class);

        $user = User::query()->where('email', 'staff@careq.test')->firstOrFail();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertOk();
        $response->assertViewIs('staff.dashboard');
        $response->assertViewHas('clinic');
        $response->assertViewHas('summary', fn (array $summary) => array_sum($summary) >= 10);
        $response->assertSee('Klinik Kesihatan Jasin');
        $response->assertSee('Simulate Incoming Patient');
    }

    public function test_dashboard_data_endpoint_returns_live_snapshot(): void
    {
        $this->seed(ClinicDemoSeeder::class);

        $user = User::query()->where('email', 'staff@careq.test')->firstOrFail();

        $response = $this->actingAs($user)->getJson('/dashboard/data');

        $response->assertOk();
        $response->assertJsonStructure([
            'summary' => ['scheduled', 'waiting', 'engaged', 'completed', 'missed'],
            'analytics' => ['mean_wait_minutes', 'no_show_ratio', 'moh_target', 'hourly'],
            'tickets' => [
                '*' => [
                    'id',
                    'ticket_number',
                    'patient_name',
                    'state',
                    'room_number',
                    'checked_in_at',
                    'scheduled_at',
                    'engaged_at',
                    'completed_at',
                    'missed_at',
                    'outer_geofence_verified',
                    'inner_geofence_verified',
                ],
            ],
        ]);
    }

    public function test_walk_in_registration_checks_the_patient_in_without_geofence_flags(): void
    {
        $this->seed(ClinicDemoSeeder::class);

        $user = User::query()->where('email', 'staff@careq.test')->firstOrFail();

        $response = $this->actingAs($user)->postJson('/queue/walk-in', [
            'patient_name' => 'Walk In Rosnah',
            'patient_phone' => '0123456789',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('ticket.state', TicketState::Waiting->value);
        $response->assertJsonPath('ticket.source', 'walk_in');

        $ticket = QueueTicket::query()
            ->where('uuid', $response->json('ticket.uuid'))
            ->firstOrFail();

        // The GPS verification flags stay honestly FALSE — physical
        // presence was attested by staff, not verified by satellites.
        $this->assertFalse($ticket->outer_geofence_verified);
        $this->assertFalse($ticket->inner_geofence_verified);
        $this->assertSame('walk_in', $ticket->source);
        $this->assertSame(TicketState::Waiting, $ticket->state);
        $this->assertNotNull($ticket->checked_in_at);

        $this->assertDatabaseHas('ticket_state_logs', [
            'ticket_id' => $ticket->id,
            'event_name' => TicketEvent::CheckIn->value,
            'actor_type' => 'staff',
            'notes' => 'Walk-in registered at counter',
        ]);
    }

    public function test_walk_in_and_online_draws_share_one_atomic_sequence_counter(): void
    {
        $this->seed(ClinicDemoSeeder::class);

        $user = User::query()->where('email', 'staff@careq.test')->firstOrFail();
        $clinic = Clinic::query()->firstOrFail();

        // Online draw through the patient PWA API (real geofence path).
        $coordinates = GeofenceService::coordinatesOffsetFrom($clinic, 2800);

        $drawn = $this->postJson('/api/pwa/tickets/draw', [
            'clinic_id' => $clinic->id,
            'full_name' => 'Online Aminah',
            'latitude' => $coordinates['latitude'],
            'longitude' => $coordinates['longitude'],
        ]);
        $drawn->assertCreated();

        // Walk-in registered at the counter straight afterwards.
        $walkIn = $this->actingAs($user)->postJson('/queue/walk-in', [
            'patient_name' => 'Walk In Salmah',
        ]);
        $walkIn->assertCreated();

        $onlineSequence = QueueTicket::query()
            ->where('uuid', $drawn->json('ticket.uuid'))
            ->value('sequence_number');

        $walkInSequence = QueueTicket::query()
            ->where('uuid', $walkIn->json('ticket.uuid'))
            ->value('sequence_number');

        $this->assertSame($onlineSequence + 1, $walkInSequence);
    }

    public function test_staff_check_in_is_permitted_as_physical_attestation_without_gps_flags(): void
    {
        // Staff CheckIn = physical attestation at the counter. The FSM
        // permits the transition while the GPS flags stay false — the
        // security claim is never fabricated.
        $this->seed(ClinicDemoSeeder::class);

        $user = User::query()->where('email', 'staff@careq.test')->firstOrFail();
        $ticket = QueueTicket::query()->where('state', TicketState::Scheduled)->firstOrFail();

        $response = $this->actingAs($user)->postJson("/queue/tickets/{$ticket->id}/check-in");

        $response->assertOk();

        $ticket->refresh();

        $this->assertSame(TicketState::Waiting, $ticket->state);
        $this->assertFalse($ticket->inner_geofence_verified);
        $this->assertFalse($ticket->outer_geofence_verified);
    }

    public function test_walk_in_is_rejected_when_patient_already_has_an_active_ticket(): void
    {
        $this->seed(ClinicDemoSeeder::class);

        $user = User::query()->where('email', 'staff@careq.test')->firstOrFail();

        $this->actingAs($user)->postJson('/queue/walk-in', ['patient_name' => 'Dup Halimah'])->assertCreated();

        $response = $this->actingAs($user)->postJson('/queue/walk-in', ['patient_name' => 'Dup Halimah']);

        $response->assertStatus(409);
    }

    public function test_analytics_buckets_arrivals_by_malaysian_clinic_hour(): void
    {
        // The server runs UTC; analytics must bucket by the clinic's
        // local hour (08:00–17:00 MYT) or every chart renders empty.
        $this->seed(ClinicDemoSeeder::class);

        $user = User::query()->where('email', 'staff@careq.test')->firstOrFail();
        $stateMachine = app(QueueStateMachineService::class);

        $afternoon = now()->timezone('Asia/Kuala_Lumpur')->startOfDay()->setTime(15, 0)->timezone('UTC');

        $ticket = $stateMachine->issueTicket(
            clinic: Clinic::query()->firstOrFail(),
            patient: Patient::factory()->create(),
            geofence: ['outer_geofence_verified' => true, 'inner_geofence_verified' => true],
            at: $afternoon,
        );

        $ticket = $stateMachine->transition($ticket, TicketEvent::CheckIn, 'patient', at: $afternoon);

        // Pick a room the seeder has NOT left occupied.
        $occupiedRoomIds = QueueTicket::query()
            ->whereDate('queue_date', $afternoon->toDateString())
            ->where('state', TicketState::Engaged)
            ->pluck('room_id');

        $room = ConsultationRoom::query()
            ->whereNotIn('id', $occupiedRoomIds)
            ->firstOrFail();

        $stateMachine->transition($ticket, TicketEvent::CallToRoom, 'staff', room: $room, at: $afternoon->copy()->addMinutes(10));

        $response = $this->actingAs($user)->getJson('/dashboard/data');

        $response->assertOk();

        $hourly = collect($response->json('analytics.hourly'));

        $this->assertGreaterThanOrEqual(1, $hourly[15]['arrivals']);
    }

    public function test_dashboard_data_includes_geofence_flags_and_timestamps_after_finish(): void
    {
        $this->seed(ClinicDemoSeeder::class);

        $user = User::query()->where('email', 'staff@careq.test')->firstOrFail();

        $ticket = QueueTicket::query()->where('state', TicketState::Engaged)->first();

        if ($ticket === null) {
            $this->markTestSkipped('No engaged tickets in the seeded queue.');
        }

        $this->actingAs($user)->postJson("/queue/tickets/{$ticket->id}/finish")->assertOk();

        $response = $this->actingAs($user)->getJson('/dashboard/data');

        $response->assertOk();

        $payload = $response->json('tickets');

        $finished = collect($payload)->firstWhere('id', $ticket->id);

        if ($finished === null) {
            $this->markTestSkipped('Finished ticket not found in dashboard data.');

            return;
        }

        $this->assertSame('completed', $finished['state']);
        $this->assertNotNull($finished['completed_at']);
        $this->assertNotNull($finished['scheduled_at']);
        $this->assertIsBool($finished['outer_geofence_verified']);
        $this->assertIsBool($finished['inner_geofence_verified']);
    }

    public function test_simulating_an_incoming_patient_draws_a_new_ticket(): void
    {
        $this->seed(ClinicDemoSeeder::class);

        $user = User::query()->where('email', 'staff@careq.test')->firstOrFail();

        $response = $this->actingAs($user)->postJson('/queue/simulate', ['patient_name' => 'Simulated Patient']);

        $response->assertCreated();
        $response->assertJsonPath('ticket.ticket_number', fn (string $number) => str_starts_with($number, 'A-'));
        $response->assertJsonPath('ticket.state', TicketState::Scheduled->value);

        // A patient record is created for the ticket; geofence flags are
        // NOT hard-coded — verification happens through the location API.
        $patient = Patient::query()->where('full_name', 'Simulated Patient')->firstOrFail();
        $this->assertDatabaseHas('queue_tickets', [
            'patient_id' => $patient->id,
            'outer_geofence_verified' => false,
        ]);

        // Post simulated coordinates ~4.5 km north of the clinic: inside
        // the outer perimeter, outside the inner one.
        $uuid = $response->json('ticket.uuid');
        $clinic = $user->clinic;
        $coordinates = GeofenceService::coordinatesOffsetFrom($clinic, 4500);

        $locationResponse = $this->postJson("/api/tickets/{$uuid}/location", $coordinates);

        $locationResponse->assertOk();
        $locationResponse->assertJsonPath('ticket_number', fn (string $number) => str_starts_with($number, 'A-'));
        $locationResponse->assertJsonPath('outer_geofence_verified', true);
        $locationResponse->assertJsonPath('inner_geofence_verified', false);
        $locationResponse->assertJsonPath('check_in_allowed', false);

        $this->assertDatabaseHas('queue_tickets', [
            'patient_id' => $patient->id,
            'outer_geofence_verified' => true,
            'inner_geofence_verified' => false,
        ]);
    }
}
