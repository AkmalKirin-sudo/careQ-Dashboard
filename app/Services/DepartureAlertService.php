<?php

namespace App\Services;

use App\Enums\TicketState;
use App\Events\DepartureAlertTriggered;
use App\Models\Clinic;
use App\Models\QueueTicket;

/**
 * Evaluates and fires the "Leave Now" departure alerts for a clinic's
 * remote scheduled patients.
 *
 * Design rules (FYP thesis alignment):
 * - Only remote PWA tickets: scheduled, outer-geofence verified, a
 *   recorded scalar distance beyond the inner perimeter. Walk-ins
 *   (staff-attested at the counter) never carry these fields, so they
 *   are structurally excluded.
 * - One alert per ticket, enforced atomically by a conditional UPDATE
 *   on the departure_alert_sent_at latch — concurrent evaluations
 *   cannot double-fire.
 * - The FSM and ticket_state_logs remain strictly for state
 *   transitions; this feature writes no state log rows.
 */
class DepartureAlertService
{
    public function __construct(private QueueEstimatorService $estimator) {}

    /**
     * Evaluate all eligible remote scheduled tickets for a clinic and
     * dispatch at most one departure alert each. Returns the number
     * of alerts dispatched.
     */
    public function evaluateForClinic(int $clinicId): int
    {
        $clinic = Clinic::query()->find($clinicId);

        if ($clinic === null) {
            return 0;
        }

        $tickets = QueueTicket::query()
            ->where('clinic_id', $clinicId)
            ->whereDate('queue_date', now()->timezone('Asia/Kuala_Lumpur')->toDateString())
            ->where('state', TicketState::Scheduled->value)
            ->where('outer_geofence_verified', true)
            ->whereNotNull('initial_distance_m')
            ->where('initial_distance_m', '>', $clinic->inner_radius_m)
            ->whereNull('departure_alert_sent_at')
            ->get();

        $dispatched = 0;
        $buffer = (int) config('careq.departure_buffer_mins', 5);

        foreach ($tickets as $ticket) {
            $estimatedWait = $this->estimator->estimateWaitMinutesForTicket($ticket);
            $travelMins = (int) ($ticket->estimated_travel_mins
                ?? $this->estimator->estimateTravelMinutes((int) $ticket->initial_distance_m, $clinic->inner_radius_m));

            if ($estimatedWait > $travelMins + $buffer) {
                continue;
            }

            // Atomic one-shot latch: only the caller that flips the
            // null column proceeds to broadcast.
            $claimed = QueueTicket::query()
                ->whereKey($ticket->id)
                ->whereNull('departure_alert_sent_at')
                ->update(['departure_alert_sent_at' => now()]);

            if ($claimed === 0) {
                continue;
            }

            $ticket->refresh();

            DepartureAlertTriggered::dispatch($ticket, $estimatedWait, $travelMins);

            $dispatched++;
        }

        return $dispatched;
    }
}
