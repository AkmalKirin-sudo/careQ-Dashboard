<?php

namespace Tests\Feature;

use App\Enums\TicketState;
use App\Models\Clinic;
use App\Models\QueueTicket;
use App\Models\User;
use App\Services\GeofenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class GeofenceTest extends TestCase
{
    use RefreshDatabase;

    private Clinic $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set(['broadcasting.default' => 'log']);

        $this->clinic = Clinic::factory()->create();
    }

    public function test_distance_calculation_is_accurate(): void
    {
        $geofence = new GeofenceService;

        $coordinates = GeofenceService::coordinatesOffsetFrom($this->clinic, 100);
        $distance = $geofence->distanceToClinic(
            $this->clinic,
            $coordinates['latitude'],
            $coordinates['longitude'],
        );

        // 100 m due north should measure ≈ 100 m (± 1 m tolerance).
        $this->assertEqualsWithDelta(100, $distance, 1);
    }

    public function test_verification_flags_both_perimeters(): void
    {
        $geofence = new GeofenceService;

        $inside50 = GeofenceService::coordinatesOffsetFrom($this->clinic, 50);
        $near300 = GeofenceService::coordinatesOffsetFrom($this->clinic, 300);
        $far6000 = GeofenceService::coordinatesOffsetFrom($this->clinic, 6000);

        $inner = $geofence->verify($this->clinic, $inside50['latitude'], $inside50['longitude']);
        $this->assertTrue($inner['outer_geofence_verified']);
        $this->assertTrue($inner['inner_geofence_verified']);
        $this->assertEqualsWithDelta(50, $inner['distance_m'], 1);

        $outer = $geofence->verify($this->clinic, $near300['latitude'], $near300['longitude']);
        $this->assertTrue($outer['outer_geofence_verified']);
        $this->assertFalse($outer['inner_geofence_verified']);

        $outside = $geofence->verify($this->clinic, $far6000['latitude'], $far6000['longitude']);
        $this->assertFalse($outside['outer_geofence_verified']);
        $this->assertFalse($outside['inner_geofence_verified']);
    }

    /**
     * Privacy rule: raw GPS coordinates must never be stored.
     */
    public function test_raw_coordinates_are_never_stored(): void
    {
        $this->assertFalse(Schema::hasColumn('queue_tickets', 'latitude'));
        $this->assertFalse(Schema::hasColumn('queue_tickets', 'longitude'));
    }

    public function test_location_endpoint_verifies_and_persists_booleans(): void
    {
        $ticket = QueueTicket::factory()->for($this->clinic)->create();
        $coordinates = GeofenceService::coordinatesOffsetFrom($this->clinic, 50);

        $response = $this->postJson("/api/tickets/{$ticket->uuid}/location", $coordinates);

        $response->assertOk();
        $response->assertJsonPath('ticket_number', $ticket->ticket_number);
        $response->assertJsonPath('outer_geofence_verified', true);
        $response->assertJsonPath('inner_geofence_verified', true);
        $response->assertJsonPath('check_in_allowed', true);

        $this->assertTrue($ticket->refresh()->inner_geofence_verified);
    }

    public function test_location_endpoint_rejects_far_coordinates(): void
    {
        $ticket = QueueTicket::factory()->for($this->clinic)->create();
        $coordinates = GeofenceService::coordinatesOffsetFrom($this->clinic, 6000);

        $response = $this->postJson("/api/tickets/{$ticket->uuid}/location", $coordinates);

        $response->assertOk();
        $response->assertJsonPath('outer_geofence_verified', false);
        $response->assertJsonPath('inner_geofence_verified', false);
        $response->assertJsonPath('check_in_allowed', false);
    }

    public function test_location_endpoint_validates_coordinates(): void
    {
        $ticket = QueueTicket::factory()->for($this->clinic)->create();

        $this->postJson("/api/tickets/{$ticket->uuid}/location", ['latitude' => 200, 'longitude' => 500])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['latitude', 'longitude']);
    }

    public function test_location_endpoint_returns_404_for_unknown_uuid(): void
    {
        $coordinates = GeofenceService::coordinatesOffsetFrom($this->clinic, 50);

        $this->postJson('/api/tickets/unknown-uuid/location', $coordinates)
            ->assertNotFound();
    }

    public function test_staff_check_in_is_physical_attestation_and_is_allowed_without_gps_flags(): void
    {
        // Staff actorType = physical presence attested at the counter
        // (walk-in registration). The FSM permits the check-in while the
        // GPS flags stay honestly false; patient check-ins remain gated
        // by the inner geofence (see PatientPwaTest).
        $user = User::factory()->create(['clinic_id' => $this->clinic->id]);

        $ticket = QueueTicket::factory()->for($this->clinic)->create();

        $response = $this->actingAs($user)
            ->postJson("/queue/tickets/{$ticket->id}/check-in", []);

        $response->assertOk();
        $this->assertSame(TicketState::Waiting, $ticket->refresh()->state);
        $this->assertFalse($ticket->outer_geofence_verified);
        $this->assertFalse($ticket->inner_geofence_verified);
    }
}
