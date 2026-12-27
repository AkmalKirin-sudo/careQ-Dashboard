<?php

namespace Tests\Feature;

use App\Enums\TicketEvent;
use App\Events\DepartureAlertTriggered;
use App\Models\Clinic;
use App\Models\ConsultationRoom;
use App\Models\Patient;
use App\Models\QueueTicket;
use App\Models\User;
use App\Services\DepartureAlertService;
use App\Services\QueueEstimatorService;
use App\Services\QueueStateMachineService;
use Database\Seeders\ClinicDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DepartureAlertAndBusynessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Remote draw coordinates ~2.8 km north of the clinic — matches the
     * ?demo=1 "Simulated 2.8 km" preset so the viva demo flows identically.
     *
     * @return array{latitude: float, longitude: float}
     */
    private function remoteCoordinates(): array
    {
        return ['latitude' => 2.335156, 'longitude' => 102.4300];
    }

    /**
     * @return array{latitude: float, longitude: float}
     */
    private function atClinicCoordinates(): array
    {
        return ['latitude' => 2.3100004, 'longitude' => 102.4300];
    }

    /**
     * Draws a remote ticket through the real PWA API (geofence path)
     * and returns the fresh ticket model.
     */
    private function drawRemoteTicket(Clinic $clinic, string $name = 'Remote Patient'): QueueTicket
    {
        $response = $this->postJson('/api/pwa/tickets/draw', [
            'clinic_id' => $clinic->id,
            'full_name' => $name,
            ...$this->remoteCoordinates(),
        ]);

        $response->assertCreated();

        return QueueTicket::query()->where('uuid', $response->json('ticket.uuid'))->firstOrFail();
    }

    public function test_estimator_uses_cold_start_fallback_below_minimum_samples(): void
    {
        $clinic = Clinic::factory()->create();

        $estimator = app(QueueEstimatorService::class);

        // Two completed tickets is below the default 3-sample minimum.
        $this->createCompletedTicket($clinic, 10);
        $this->createCompletedTicket($clinic, 20);

        $this->assertSame(10.0, $estimator->getAverageServiceMinutes($clinic->id));
    }

    public function test_estimator_uses_rolling_average_once_enough_samples_exist(): void
    {
        $clinic = Clinic::factory()->create();

        $this->createCompletedTicket($clinic, 10);
        $this->createCompletedTicket($clinic, 20);
        $this->createCompletedTicket($clinic, 30);

        $estimator = app(QueueEstimatorService::class);

        $this->assertSame(20.0, $estimator->getAverageServiceMinutes($clinic->id));
    }

    public function test_travel_estimate_and_no_raw_gps_persisted_after_draw(): void
    {
        $clinic = Clinic::factory()->create();

        $ticket = $this->drawRemoteTicket($clinic);

        // Scalar distance recorded at draw (~2.8 km), derived estimate stored.
        $this->assertNotNull($ticket->initial_distance_m);
        $this->assertGreaterThan(2500, $ticket->initial_distance_m);
        $this->assertLessThan(3000, $ticket->initial_distance_m);

        $estimator = app(QueueEstimatorService::class);

        // 2.8 km @ 25 km/h => ceil(6.72) = 7 minutes.
        $this->assertSame(7, $estimator->estimateTravelMinutes(2800, $clinic->inner_radius_m));
        $this->assertSame(7, $ticket->estimated_travel_mins);

        // Clamped minimum of 2 minutes for short hops, 0 inside the perimeter.
        $this->assertSame(2, $estimator->estimateTravelMinutes(300, 100));
        $this->assertSame(0, $estimator->estimateTravelMinutes(80, 100));

        // Privacy claim: no raw GPS columns exist on the table at all.
        $columns = Schema::getColumnListing('queue_tickets');

        $this->assertNotContains('latitude', $columns);
        $this->assertNotContains('longitude', $columns);
        $this->assertNotContains('last_latitude', $columns);
    }

    public function test_departure_alert_fires_exactly_once_for_remote_ticket(): void
    {
        Event::fake([DepartureAlertTriggered::class]);

        $clinic = Clinic::factory()->create();

        // Empty queue: the wait estimate (0) is far below travel (7) +
        // buffer (5), so the alert fires immediately at draw.
        $ticket = $this->drawRemoteTicket($clinic);

        $this->assertNotNull($ticket->refresh()->departure_alert_sent_at);

        Event::assertDispatchedTimes(DepartureAlertTriggered::class, 1);
        Event::assertDispatched(DepartureAlertTriggered::class, function (DepartureAlertTriggered $event) use ($ticket) {
            return $event->ticket->is($ticket)
                && $event->estimatedTravelMins === 7
                && $event->broadcastWith()['ticket_number'] === $ticket->ticket_number;
        });

        // Idempotent: concurrent re-evaluation cannot double-fire
        // (conditional update on the latch column).
        app(DepartureAlertService::class)->evaluateForClinic($clinic->id);
        app(DepartureAlertService::class)->evaluateForClinic($clinic->id);

        Event::assertDispatchedTimes(DepartureAlertTriggered::class, 1);
    }

    public function test_departure_alert_does_not_fire_when_queue_ahead_is_long(): void
    {
        Event::fake([DepartureAlertTriggered::class]);

        $clinic = Clinic::factory()->create();
        ConsultationRoom::factory()->for($clinic)->create(['room_number' => 'Room 1']);

        // Three already-checked-in patients ahead: 1 room × 10 min
        // default service => ~30 min estimated wait > 7 travel + 5 buffer.
        for ($i = 1; $i <= 3; $i++) {
            $response = $this->postJson('/api/pwa/tickets/draw', [
                'clinic_id' => $clinic->id,
                'full_name' => "Ahead Patient {$i}",
                ...$this->atClinicCoordinates(),
            ]);

            $response->assertCreated();

            $ahead = QueueTicket::query()->where('uuid', $response->json('ticket.uuid'))->firstOrFail();
            $ahead->forceFill([
                'inner_geofence_verified' => true,
                'outer_geofence_verified' => true,
            ])->save();

            app(QueueStateMachineService::class)
                ->transition($ahead, TicketEvent::CheckIn, 'patient');
        }

        $ticket = $this->drawRemoteTicket($clinic, 'Remote Behind Patient');

        $this->assertNull($ticket->refresh()->departure_alert_sent_at);
        Event::assertNotDispatched(DepartureAlertTriggered::class);

        // Sanity: the alert flips on as soon as the queue drains.
        foreach (QueueTicket::query()->where('clinic_id', $clinic->id)->where('state', 'waiting')->get() as $ahead) {
            app(QueueStateMachineService::class)
                ->transition($ahead, TicketEvent::NoShow, 'staff');
        }

        app(DepartureAlertService::class)->evaluateForClinic($clinic->id);

        $this->assertNotNull($ticket->refresh()->departure_alert_sent_at);
        Event::assertDispatchedTimes(DepartureAlertTriggered::class, 1);
    }

    public function test_walk_in_and_waiting_tickets_never_receive_departure_alerts(): void
    {
        Event::fake([DepartureAlertTriggered::class]);

        $this->seed(ClinicDemoSeeder::class);

        $user = User::query()->where('email', 'staff@careq.test')->firstOrFail();

        // Walk-in: staff-attested at the counter — no distance fields at all.
        $walkIn = $this->actingAs($user)->postJson('/queue/walk-in', [
            'patient_name' => 'Walk In No Alert',
        ]);

        $walkIn->assertCreated();

        $ticket = QueueTicket::query()->where('uuid', $walkIn->json('ticket.uuid'))->firstOrFail();

        $this->assertNull($ticket->initial_distance_m);
        $this->assertNull($ticket->estimated_travel_mins);

        // A remote ticket already checked in (waiting) is also excluded.
        $clinic = $ticket->clinic;
        $remote = $this->drawRemoteTicket($clinic, 'Remote Already Checked In');

        $remote->forceFill(['inner_geofence_verified' => true])->save();
        app(QueueStateMachineService::class)->transition($remote, TicketEvent::CheckIn, 'patient');

        $this->assertSame('waiting', $remote->refresh()->state->value);

        // Walk-in + waiting tickets are structurally excluded from
        // departure alerts. The remote ticket's alert fired at draw
        // time (empty queue edge case) which is expected behavior.
        $dispatched = app(DepartureAlertService::class)->evaluateForClinic($clinic->id);

        $this->assertSame(0, $dispatched);
        $this->assertNull($ticket->refresh()->departure_alert_sent_at);
    }

    public function test_busyness_endpoint_returns_aggregates_without_pii(): void
    {
        $this->seed(ClinicDemoSeeder::class);

        $clinic = Clinic::query()->firstOrFail();

        $response = $this->getJson("/api/pwa/clinics/{$clinic->id}/busyness");

        $response->assertOk();

        $payload = $response->json();

        // Aggregate shape only.
        $this->assertSame($clinic->id, $payload['clinic_id']);
        $this->assertSame($clinic->name, $payload['clinic_name']);
        $this->assertIsInt($payload['waiting_count']);
        $this->assertIsInt($payload['scheduled_count']);
        $this->assertIsInt($payload['engaged_count']);
        $this->assertGreaterThanOrEqual(1, $payload['active_rooms_count']);
        $this->assertSame(60, $payload['moh_wait_target_mins']);
        $this->assertContains($payload['level'], ['quiet', 'moderate', 'busy']);

        // Counts must match the day-scoped queue exactly (clinic-local
        // Malaysian date, same scoping the endpoint uses).
        $clinicDate = now()->timezone('Asia/Kuala_Lumpur')->toDateString();

        $this->assertSame(
            QueueTicket::query()->where('clinic_id', $clinic->id)->whereDate('queue_date', $clinicDate)->where('state', 'waiting')->count(),
            $payload['waiting_count'],
        );
        $this->assertSame(
            QueueTicket::query()->where('clinic_id', $clinic->id)->whereDate('queue_date', $clinicDate)->where('state', 'scheduled')->count(),
            $payload['scheduled_count'],
        );

        // Hourly crowd chart shape.
        $this->assertCount(10, $payload['hourly_arrivals']);
        $this->assertSame('08:00', $payload['hourly_arrivals'][0]['hour']);
        $this->assertSame('17:00', $payload['hourly_arrivals'][9]['hour']);

        // A bar is flagged "current" only while the clinic is open
        // (08:00–17:00 Malaysia time) — the assertion follows the clock.
        $currentLocalHour = now()->timezone('Asia/Kuala_Lumpur')->hour;

        if ($currentLocalHour >= 8 && $currentLocalHour <= 17) {
            $this->assertContains(true, array_column($payload['hourly_arrivals'], 'is_current'));
        } else {
            $this->assertNotContains(true, array_column($payload['hourly_arrivals'], 'is_current'));
        }

        // Zero PII: no patient identifiers anywhere in the response.
        $raw = $response->getContent();

        foreach (['full_name', 'phone_number', 'session_token', 'patient_name'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $raw);
        }

        $patients = Patient::query()->pluck('full_name')->filter()->all();

        foreach ($patients as $name) {
            $this->assertStringNotContainsString($name, $raw);
        }
    }

    public function test_busyness_tier_thresholds(): void
    {
        $clinic = Clinic::factory()->create();
        ConsultationRoom::factory()->for($clinic)->create(['room_number' => 'Room 1']);

        // Empty clinic → quiet.
        $payload = $this->getJson("/api/pwa/clinics/{$clinic->id}/busyness")->json();
        $this->assertSame('quiet', $payload['level']);

        // Long queue (6 waiting, 1 room, 10-min default service => 60 min
        // estimated new wait) → busy.
        for ($i = 1; $i <= 6; $i++) {
            app(QueueStateMachineService::class)->issueTicket(
                clinic: $clinic,
                patient: Patient::factory()->create(),
                geofence: ['outer_geofence_verified' => true, 'inner_geofence_verified' => true],
                actorType: 'patient',
            );
        }

        $payload = $this->getJson("/api/pwa/clinics/{$clinic->id}/busyness")->json();

        $this->assertSame('busy', $payload['level']);
        $this->assertSame(6, $payload['scheduled_count']);
    }

    /**
     * Creates a completed ticket with the given consultation length in
     * minutes, exercising the real FSM with explicit timestamps.
     */
    private function createCompletedTicket(Clinic $clinic, int $serviceMinutes): QueueTicket
    {
        $room = ConsultationRoom::query()
            ->where('clinic_id', $clinic->id)
            ->first()
            ?? ConsultationRoom::factory()->for($clinic)->create(['room_number' => 'Room 1']);

        $stateMachine = app(QueueStateMachineService::class);

        // Anchor to a Malaysian clinic morning so the completed ticket
        // always lands on the clinic's LOCAL "today" — the estimator
        // samples completed sessions from today's queue only.
        $base = now()->timezone('Asia/Kuala_Lumpur')->startOfDay()->setTime(9, 0)->timezone('UTC');

        $ticket = $stateMachine->issueTicket(
            clinic: $clinic,
            patient: Patient::factory()->create(),
            geofence: ['outer_geofence_verified' => true, 'inner_geofence_verified' => true],
            actorType: 'patient',
            at: $base,
        );

        $ticket = $stateMachine->transition($ticket, TicketEvent::CheckIn, 'patient', at: $base->copy()->addMinutes(5));
        $ticket = $stateMachine->transition($ticket, TicketEvent::CallToRoom, 'staff', room: $room, at: $base->copy()->addMinutes(10));
        $stateMachine->transition($ticket, TicketEvent::FinishSession, 'staff', at: $base->copy()->addMinutes(10 + $serviceMinutes));

        return $ticket;
    }
}
