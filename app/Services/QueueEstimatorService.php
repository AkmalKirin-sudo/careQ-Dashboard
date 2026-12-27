<?php

namespace App\Services;

use App\Enums\TicketState;
use App\Models\Clinic;
use App\Models\ConsultationRoom;
use App\Models\QueueTicket;

/**
 * Deterministic queue estimator (M/M/c-inspired) shared by the
 * "Leave Now" departure alert and the public busyness snapshot so both
 * features always show consistent numbers.
 *
 * No external routing or AI services — every number derives from local
 * MySQL queue data plus the tuning parameters in config/careq.php.
 */
class QueueEstimatorService
{
    /**
     * Mean consultation length today (engaged_at → completed_at) with
     * outlier filtering, falling back to the configured default when
     * today's sample is too small to be meaningful. Durations are
     * computed in PHP (portable across MySQL and SQLite).
     */
    public function getAverageServiceMinutes(int $clinicId): float
    {
        $maxServiceMins = (int) config('careq.max_service_mins', 180);

        $durations = QueueTicket::query()
            ->where('clinic_id', $clinicId)
            ->whereDate('queue_date', now()->timezone('Asia/Kuala_Lumpur')->toDateString())
            ->where('state', TicketState::Completed->value)
            ->whereNotNull('engaged_at')
            ->whereNotNull('completed_at')
            ->get(['engaged_at', 'completed_at'])
            ->map(fn (QueueTicket $ticket) => $ticket->engaged_at->diffInSeconds($ticket->completed_at) / 60)
            ->filter(fn (float $minutes) => $minutes > 0 && $minutes <= $maxServiceMins)
            ->values();

        if ($durations->count() < (int) config('careq.min_service_samples', 3)) {
            return (float) config('careq.default_service_mins', 10);
        }

        return (float) $durations->avg();
    }

    /**
     * Number of rooms actively seeing patients (capacity c in M/M/c).
     * The consultation_rooms table carries an explicit status column,
     * so 'available' + 'occupied' rooms both count as capacity.
     */
    public function getActiveRoomCount(int $clinicId): int
    {
        $rooms = ConsultationRoom::query()
            ->where('clinic_id', $clinicId)
            ->whereIn('status', ['available', 'occupied'])
            ->count();

        if ($rooms >= 1) {
            return $rooms;
        }

        // Fallback: rooms currently holding a consultation.
        return max(
            1,
            QueueTicket::query()
                ->where('clinic_id', $clinicId)
                ->whereDate('queue_date', now()->timezone('Asia/Kuala_Lumpur')->toDateString())
                ->where('state', TicketState::Engaged)
                ->whereNotNull('room_id')
                ->distinct('room_id')
                ->count(),
        );
    }

    /**
     * Deterministic travel estimate from a straight-line distance,
     * assuming urban Malaysian driving speed. Returns 0 when the
     * patient is already inside the check-in perimeter.
     */
    public function estimateTravelMinutes(int $distanceMeters, ?int $innerRadiusM = null): int
    {
        if ($innerRadiusM !== null && $distanceMeters <= $innerRadiusM) {
            return 0;
        }

        $speedKmh = (float) config('careq.avg_travel_speed_kmh', 25);

        return (int) max(2, ceil(($distanceMeters / 1000) / $speedKmh * 60));
    }

    /**
     * Estimated remaining wait for a ticket: FIFO patients ahead
     * spread across the active rooms at the average service length.
     */
    public function estimateWaitMinutesForTicket(QueueTicket $ticket): int
    {
        $patientsAhead = QueueTicket::query()
            ->where('clinic_id', $ticket->clinic_id)
            ->whereDate('queue_date', $ticket->queue_date->toDateString())
            ->whereIn('state', [TicketState::Waiting->value, TicketState::Scheduled->value])
            ->where('sequence_number', '<', $ticket->sequence_number)
            ->count();

        $activeRooms = $this->getActiveRoomCount($ticket->clinic_id);
        $avgServiceMins = $this->getAverageServiceMinutes($ticket->clinic_id);

        return (int) ceil(($patientsAhead / max(1, $activeRooms)) * $avgServiceMins);
    }

    /**
     * Strictly anonymized live crowd snapshot for the public entry
     * screen — aggregate counts and estimates only, zero PII (no
     * names, phones, emails, or ticket numbers).
     *
     * @return array{
     *     clinic_id: int,
     *     clinic_name: string,
     *     updated_at: string,
     *     waiting_count: int,
     *     scheduled_count: int,
     *     engaged_count: int,
     *     active_rooms_count: int,
     *     avg_service_mins: float,
     *     estimated_new_wait_mins: int,
     *     mean_wait_mins_today: float|null,
     *     moh_wait_target_mins: int,
     *     level: string,
     *     level_label: string,
     *     hourly_arrivals: array<int, array{hour: string, count: int, is_current: bool}>,
     * }
     */
    public function getBusynessSnapshot(Clinic $clinic): array
    {
        $tickets = QueueTicket::query()
            ->where('clinic_id', $clinic->id)
            ->whereDate('queue_date', now()->timezone('Asia/Kuala_Lumpur')->toDateString())
            ->get();

        $waitingCount = $tickets->where('state', TicketState::Waiting)->count();
        $scheduledCount = $tickets->where('state', TicketState::Scheduled)->count();
        $engagedCount = $tickets->where('state', TicketState::Engaged)->count();

        $activeRooms = $this->getActiveRoomCount($clinic->id);
        $avgServiceMins = $this->getAverageServiceMinutes($clinic->id);

        // A brand-new patient would join behind everyone not yet served.
        $queuedCount = $waitingCount + $scheduledCount + $engagedCount;

        $estimatedNewWait = (int) ceil(($queuedCount / max(1, $activeRooms)) * $avgServiceMins);

        $meanWaitToday = $tickets
            ->filter(fn (QueueTicket $ticket) => $ticket->checked_in_at !== null && $ticket->engaged_at !== null)
            ->map(fn (QueueTicket $ticket) => $ticket->checked_in_at->diffInSeconds($ticket->engaged_at) / 60)
            ->avg();

        // Operating hours 08:00–17:00 (Malaysian clinic time — the
        // server itself runs UTC, so convert before bucketing).
        $currentLocalHour = now()->timezone('Asia/Kuala_Lumpur')->hour;

        $hourlyArrivals = collect(range(8, 17))->map(function (int $hour) use ($tickets, $currentLocalHour) {
            $count = $tickets
                ->filter(fn (QueueTicket $ticket) => $ticket->scheduled_at?->timezone('Asia/Kuala_Lumpur')->hour === $hour)
                ->count();

            return [
                'hour' => sprintf('%02d:00', $hour),
                'count' => $count,
                'is_current' => $hour === $currentLocalHour,
            ];
        })->values()->all();

        return [
            'clinic_id' => $clinic->id,
            'clinic_name' => $clinic->name,
            'updated_at' => now()->toIso8601String(),
            'waiting_count' => $waitingCount,
            'scheduled_count' => $scheduledCount,
            'engaged_count' => $engagedCount,
            'active_rooms_count' => $activeRooms,
            'avg_service_mins' => round($avgServiceMins, 1),
            'estimated_new_wait_mins' => $estimatedNewWait,
            'mean_wait_mins_today' => $meanWaitToday !== null ? round($meanWaitToday, 1) : null,
            'moh_wait_target_mins' => (int) $clinic->moh_wait_target_mins,
            'level' => $this->resolveLevel($estimatedNewWait, $waitingCount),
            'level_label' => ucfirst($this->resolveLevel($estimatedNewWait, $waitingCount)),
            'hourly_arrivals' => $hourlyArrivals,
        ];
    }

    /**
     * Configurable tier resolution: busy → moderate → quiet.
     */
    private function resolveLevel(int $estimatedWaitMins, int $waitingCount): string
    {
        $busyWait = (int) config('careq.busyness.busy_wait_mins', 50);
        $busyCount = (int) config('careq.busyness.busy_waiting_count', 15);
        $moderateWait = (int) config('careq.busyness.moderate_wait_mins', 25);
        $moderateCount = (int) config('careq.busyness.moderate_waiting_count', 5);

        if ($estimatedWaitMins >= $busyWait || $waitingCount > $busyCount) {
            return 'busy';
        }

        if ($estimatedWaitMins >= $moderateWait || $waitingCount > $moderateCount) {
            return 'moderate';
        }

        return 'quiet';
    }
}
