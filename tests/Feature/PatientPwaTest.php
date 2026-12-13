<?php

namespace Tests\Feature;

use App\Models\Clinic;
use App\Models\Patient;
use App\Models\QueueTicket;
use App\Services\GeofenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use Tests\TestCase;

class PatientPwaTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    private GeofenceService $geofence;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set(['broadcasting.default' => 'log']);

        $this->clinic = Clinic::factory()->create();
        $this->geofence = new GeofenceService;
    }

    private function draw(?string $sessionToken = null, float $offsetMeters = 2800, string $name = 'Aisyah binti Hamid')
    {
        $coordinates = GeofenceService::coordinatesOffsetFrom($this->clinic, $offsetMeters);

        return $this->postJson('/api/pwa/tickets/draw', array_filter([
            'clinic_id' => $this->clinic->id,
            'full_name' => $name,
            'phone_number' => '012-345 6789',
            'latitude' => $coordinates['latitude'],
            'longitude' => $coordinates['longitude'],
            'session_token' => $sessionToken,
        ], fn ($value) => $value !== null));
    }

    public function test_patient_within_outer_perimeter_draws_a_scheduled_ticket(): void
    {
        $response = $this->draw();

        $response->assertCreated();
        $response->assertJsonPath('existing', false);
        $response->assertJsonPath('ticket.state', 'scheduled');

        $this->assertNotNull($response->json('session_token'));
        $this->assertDatabaseHas('patients', [
            'full_name' => 'Aisyah binti Hamid',
            'phone_number' => '012-345 6789',
        ]);

        $this->assertDatabaseHas('queue_tickets', [
            'state' => 'scheduled',
            'outer_geofence_verified' => true,
            'inner_geofence_verified' => false,
        ]);
    }

    public function test_patient_outside_outer_perimeter_is_rejected_with_distance(): void
    {
        $response = $this->draw(offsetMeters: 6500, name: 'Too Far Away');

        $response->assertStatus(422);
        $response->assertJsonPath('message', fn (string $message) => str_contains($message, 'outer perimeter'));

        $this->assertDatabaseCount('queue_tickets', 0);
    }

    public function test_redrawing_with_the_same_session_token_restores_the_active_ticket(): void
    {
        $first = $this->draw(name: 'Aisyah binti Hamid');
        $sessionToken = $first->json('session_token');

        $second = $this->draw(sessionToken: $sessionToken, name: 'Aisyah binti Hamid');

        $second->assertOk();
        $second->assertJsonPath('existing', true);
        $second->assertJsonPath('ticket.uuid', $first->json('ticket.uuid'));

        $this->assertSame(1, Patient::query()->where('full_name', 'Aisyah binti Hamid')->count());
    }

    public function test_patient_checks_in_when_within_the_inner_perimeter(): void
    {
        $drawResponse = $this->draw(name: 'Kavitha a/p Selvam');
        $sessionToken = $drawResponse->json('session_token');
        $uuid = $drawResponse->json('ticket.uuid');

        $coordinates = GeofenceService::coordinatesOffsetFrom($this->clinic, 45);

        $response = $this->postJson("/api/pwa/tickets/{$uuid}/check-in", [
            'session_token' => $sessionToken,
            'latitude' => $coordinates['latitude'],
            'longitude' => $coordinates['longitude'],
        ]);

        $response->assertOk();
        $response->assertJsonPath('state', 'waiting');

        $ticket = $response->json();
        $this->assertDatabaseHas('queue_tickets', [
            'uuid' => $uuid,
            'state' => 'waiting',
            'inner_geofence_verified' => true,
        ]);
    }

    public function test_check_in_is_rejected_outside_the_inner_perimeter(): void
    {
        $drawResponse = $this->draw(name: 'Far Away Patient');
        $sessionToken = $drawResponse->json('session_token');
        $uuid = $drawResponse->json('ticket.uuid');

        $coordinates = GeofenceService::coordinatesOffsetFrom($this->clinic, 300);

        $response = $this->postJson("/api/pwa/tickets/{$uuid}/check-in", [
            'session_token' => $sessionToken,
            'latitude' => $coordinates['latitude'],
            'longitude' => $coordinates['longitude'],
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('message', fn (string $message) => str_contains($message, 'within 100 m of the clinic'));

        $this->assertDatabaseHas('queue_tickets', [
            'uuid' => $uuid,
            'state' => 'scheduled',
        ]);
    }

    public function test_check_in_rejects_a_foreign_session_token(): void
    {
        $drawResponse = $this->draw(name: 'Legit Patient');
        $uuid = $drawResponse->json('ticket.uuid');

        $coordinates = GeofenceService::coordinatesOffsetFrom($this->clinic, 45);

        $response = $this->postJson("/api/pwa/tickets/{$uuid}/check-in", [
            'session_token' => (string) Str::uuid(),
            'latitude' => $coordinates['latitude'],
            'longitude' => $coordinates['longitude'],
        ]);

        $response->assertForbidden();
    }

    public function test_anonymous_check_in_from_qr_shared_ticket_is_allowed_and_adopts_the_session(): void
    {
        // A family member scans the QR code and checks in on a device
        // with no session_token — allowed (the 100 m geofence is the
        // real gate), and the device adopts the patient's session.
        $drawResponse = $this->draw(name: 'Grandma Patient');
        $uuid = $drawResponse->json('ticket.uuid');

        $coordinates = GeofenceService::coordinatesOffsetFrom($this->clinic, 45);

        $response = $this->postJson("/api/pwa/tickets/{$uuid}/check-in", [
            'session_token' => '',
            'latitude' => $coordinates['latitude'],
            'longitude' => $coordinates['longitude'],
        ]);

        $response->assertOk();
        $response->assertJsonPath('state', 'waiting');

        $this->assertDatabaseHas('queue_tickets', [
            'uuid' => $uuid,
            'state' => 'waiting',
        ]);
    }

    public function test_demo_check_in_skips_gps_and_transitions_to_waiting(): void
    {
        $drawResponse = $this->draw(name: 'Demo Patient');
        $sessionToken = $drawResponse->json('session_token');
        $uuid = $drawResponse->json('ticket.uuid');

        $response = $this->postJson("/api/pwa/tickets/{$uuid}/demo-check-in", [
            'session_token' => $sessionToken,
        ]);

        $response->assertOk();
        $response->assertJsonPath('state', 'waiting');

        $this->assertDatabaseHas('queue_tickets', [
            'uuid' => $uuid,
            'state' => 'waiting',
            'inner_geofence_verified' => true,
            'outer_geofence_verified' => true,
        ]);
    }

    public function test_demo_check_in_rejects_a_foreign_session_token(): void
    {
        $drawResponse = $this->draw(name: 'Legit Demo Patient');
        $uuid = $drawResponse->json('ticket.uuid');

        $response = $this->postJson("/api/pwa/tickets/{$uuid}/demo-check-in", [
            'session_token' => (string) Str::uuid(),
        ]);

        $response->assertForbidden();

        $this->assertDatabaseHas('queue_tickets', [
            'uuid' => $uuid,
            'state' => 'scheduled',
        ]);
    }

    public function test_demo_check_in_is_rejected_when_already_checked_in(): void
    {
        $drawResponse = $this->draw(name: 'Double Demo Patient');
        $uuid = $drawResponse->json('ticket.uuid');

        $this->postJson("/api/pwa/tickets/{$uuid}/demo-check-in", [
            'session_token' => $drawResponse->json('session_token'),
        ])->assertOk();

        $response = $this->postJson("/api/pwa/tickets/{$uuid}/demo-check-in", [
            'session_token' => $drawResponse->json('session_token'),
        ]);

        $response->assertStatus(409);
    }

    public function test_status_endpoint_returns_ticket_and_metrics(): void
    {
        $drawResponse = $this->draw(name: 'Status Patient');
        $uuid = $drawResponse->json('ticket.uuid');

        $response = $this->getJson("/api/pwa/tickets/{$uuid}");

        $response->assertOk();
        $response->assertJsonPath('ticket_number', fn (string $ticketNumber) => str_starts_with($ticketNumber, 'A-'));
        $response->assertJsonPath('state', 'scheduled');
        $response->assertJsonPath('voided', false);
        $response->assertJsonStructure([
            'metrics' => ['waiting_ahead', 'waiting_total', 'engaged'],
            'outer_geofence_verified',
            'inner_geofence_verified',
        ]);
    }

    public function test_ticket_page_renders_the_digital_card(): void
    {
        $ticket = QueueTicket::factory()->for($this->clinic)->create();

        $response = $this->get("/queue/ticket/{$ticket->uuid}");

        $response->assertOk();
        $response->assertSee($ticket->ticket_number);
        $response->assertSee($this->clinic->name);
        $response->assertSee('Back to queue');
        $response->assertSee('animate-pulse');
    }

    public function test_manifest_references_png_icons_for_ios_and_launcher_support(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.json')), true);

        $pngIcons = collect($manifest['icons'])->filter(
            fn (array $icon) => str_contains((string) $icon['src'], '.png'),
        );

        $this->assertTrue($pngIcons->contains(
            fn (array $icon) => str_contains((string) $icon['src'], 'maskable'),
        ));
        $this->assertFileExists(public_path('icons/apple-touch-icon.png'));
        $this->assertFileExists(public_path('icons/careq-icon-512.png'));
        $this->assertFileExists(public_path('icons/careq-icon-maskable-512.png'));
    }

    public function test_ticket_page_returns_404_for_unknown_uuid(): void
    {
        $this->get('/queue/ticket/unknown-uuid')->assertNotFound();
    }

    public function test_draw_page_lists_clinics_and_shows_the_demo_toggle(): void
    {
        $response = $this->get('/queue');

        $response->assertOk();
        $response->assertSee($this->clinic->name);
        $response->assertSee('Viva Demo GPS Toggle');
        $response->assertSee('Simulated 2.8 km');
        $response->assertSee('Simulated 45 m');
    }

    public function test_demo_mode_is_no_longer_required_for_the_gps_toggle(): void
    {
        // Kept as a regression guard for the ?demo=1 deep link.
        $response = $this->get('/queue?demo=1');

        $response->assertOk();
        $response->assertSee('Viva Demo GPS Toggle');
    }
}
