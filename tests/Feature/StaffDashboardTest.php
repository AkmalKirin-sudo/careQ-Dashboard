<?php

namespace Tests\Feature;

use App\Enums\TicketState;
use App\Models\QueueTicket;
use App\Models\User;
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
                '*' => ['id', 'ticket_number', 'patient_name', 'state', 'room_number', 'checked_in_at'],
            ],
        ]);
    }

    public function test_simulating_an_incoming_patient_draws_a_new_ticket(): void
    {
        $this->seed(ClinicDemoSeeder::class);

        $user = User::query()->where('email', 'staff@careq.test')->firstOrFail();

        $response = $this->actingAs($user)->postJson('/queue/simulate', ['patient_name' => 'Simulated Patient']);

        $response->assertCreated();
        $response->assertJsonPath('ticket.ticket_number', 'A-016');
        $response->assertJsonPath('ticket.state', TicketState::Scheduled->value);

        $this->assertDatabaseHas('queue_tickets', [
            'patient_name' => 'Simulated Patient',
            'outer_geofence_verified' => true,
        ]);

        $this->assertSame(
            1,
            QueueTicket::query()->where('patient_name', 'Simulated Patient')->count(),
        );
    }
}
