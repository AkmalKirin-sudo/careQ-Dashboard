<?php

namespace Tests\Feature;

use App\Enums\TicketState;
use App\Models\Patient;
use App\Models\QueueTicket;
use App\Models\User;
use App\Services\GeofenceService;
use Database\Seeders\ClinicDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_staff_can_view_the_live_dashboard(): void
    {
        $this->seed(ClinicDemoSeeder::class);

        $user = User::query()->where('email', 'staff@careq.test')->firstOrFail();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertOk();
        $response->assertViewIs('staff.dashboard');
        $response->assertViewHas('clinic');
        $response->assertViewHas('summary', fn (array $summary) => array_sum($summary) === 15);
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

    public function test_dashboard_data_includes_geofence_flags_and_timestamps_after_finish(): void
    {
        $this->seed(ClinicDemoSeeder::class);

        $user = User::query()->where('email', 'staff@careq.test')->firstOrFail();

        $ticket = QueueTicket::query()
            ->where('state', TicketState::Engaged)
            ->firstOrFail();

        $this->actingAs($user)->postJson("/queue/tickets/{$ticket->id}/finish")->assertOk();

        $response = $this->actingAs($user)->getJson('/dashboard/data');

        $response->assertOk();

        $payload = $response->json('tickets');

        $finished = collect($payload)->firstWhere('id', $ticket->id);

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
        $response->assertJsonPath('ticket.ticket_number', 'A-016');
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
        $locationResponse->assertJsonPath('ticket_number', 'A-016');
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
