<?php

namespace App\Services;

use App\Enums\TicketEvent;
use App\Enums\TicketState;
use App\Events\QueueStateUpdated;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Clinic;
use App\Models\ConsultationRoom;
use App\Models\Patient;
use App\Models\QueueTicket;
use App\Models\TicketStateLog;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Deterministic Moore-type queue state machine.
 *
 * Allowed transitions:
 *   null       -> scheduled  (e1 draw_ticket)
 *   scheduled  -> waiting    (e2 check_in, requires verified inner geofence)
 *   scheduled  -> missed     (e5 check_in_timeout)
 *   waiting    -> engaged    (e3 call_to_room, requires consultation_room)
 *   waiting    -> missed     (e5 no_show)
 *   engaged    -> completed  (e4 finish_session)
 *
 * `completed` and `missed` are terminal (immutable).
 */
class QueueStateMachineService
{
    /** @var array<string, array<string|null, TicketState>> */
    private const TRANSITIONS = [
        'draw_ticket' => [null => TicketState::Scheduled],
        'check_in' => ['scheduled' => TicketState::Waiting],
        'check_in_timeout' => ['scheduled' => TicketState::Missed],
        'call_to_room' => ['waiting' => TicketState::Engaged],
        'no_show' => ['waiting' => TicketState::Missed],
        'finish_session' => ['engaged' => TicketState::Completed],
    ];

    /** @var array<string, string> */
    private const STATE_TIMESTAMP_COLUMNS = [
        'scheduled' => 'scheduled_at',
        'waiting' => 'checked_in_at',
        'engaged' => 'engaged_at',
        'completed' => 'completed_at',
        'missed' => 'missed_at',
    ];

    /**
     * @param  array{outer_geofence_verified?: bool, inner_geofence_verified?: bool}  $geofence
     */
    public function issueTicket(
        Clinic $clinic,
        Patient $patient,
        array $geofence = [],
        ?User $actor = null,
        string $actorType = 'patient',
        ?CarbonInterface $at = null,
        string $source = 'online',
    ): QueueTicket {
        $ticket = DB::transaction(function () use ($clinic, $patient, $geofence, $actor, $actorType, $at, $source): QueueTicket {
            // Stamp the queue with the clinic's local calendar date
            // (Malaysian clinic time). The server runs UTC, so a ticket
            // drawn at 8 AM MYT (midnight UTC) would otherwise land on
            // the previous UTC date and vanish from today's queue.
            // copy() is essential: timezone() mutates the Carbon in
            // place, which would silently shift the caller's $at
            // timestamp by +8h before any later transition uses it.
            $queueDate = ($at ?? now())->copy()->timezone('Asia/Kuala_Lumpur')->toDateString();

            // Include soft-deleted (voided) tickets so their sequence
            // numbers are never reused — reusing one would collide with
            // the unique (clinic, date, sequence) index.
            $latest = QueueTicket::query()
                ->withTrashed()
                ->where('clinic_id', $clinic->id)
                ->whereDate('queue_date', $queueDate)
                ->orderByDesc('sequence_number')
                ->lockForUpdate()
                ->first();

            $sequenceNumber = ($latest?->sequence_number ?? 0) + 1;

            $ticket = QueueTicket::query()->create([
                'uuid' => Str::uuid()->toString(),
                'clinic_id' => $clinic->id,
                'patient_id' => $patient->id,
                'queue_date' => $queueDate,
                'sequence_number' => $sequenceNumber,
                'ticket_number' => sprintf('A-%03d', $sequenceNumber),
                'source' => $source,
                'state' => TicketState::Scheduled,
                'outer_geofence_verified' => $geofence['outer_geofence_verified'] ?? false,
                'inner_geofence_verified' => $geofence['inner_geofence_verified'] ?? false,
                'scheduled_at' => $at ?? now(),
            ]);

            $this->writeLog($ticket, null, TicketState::Scheduled, TicketEvent::DrawTicket, $actorType, $actor?->id, null, $at);

            return $ticket;
        });

        QueueStateUpdated::dispatch($ticket);

        return $ticket;
    }

    /**
     * Apply a guarded state transition to a ticket.
     */
    public function transition(
        QueueTicket $ticket,
        TicketEvent $event,
        string $actorType = 'staff',
        ?User $actor = null,
        ?ConsultationRoom $room = null,
        ?string $notes = null,
        ?CarbonInterface $at = null,
    ): QueueTicket {
        $ticket = DB::transaction(function () use ($ticket, $event, $actorType, $actor, $room, $notes, $at): QueueTicket {
            $ticket = QueueTicket::query()
                ->whereKey($ticket->id)
                ->lockForUpdate()
                ->firstOrFail();

            $fromState = $ticket->state;
            $toState = $this->resolveTargetState($ticket, $event);

            if ($event === TicketEvent::CallToRoom) {
                if ($room === null) {
                    throw new InvalidStateTransitionException(
                        "Event [{$event->value}] requires a consultation room."
                    );
                }

                if ($room->clinic_id !== $ticket->clinic_id) {
                    throw new InvalidStateTransitionException(
                        "Room [{$room->room_number}] does not belong to the ticket's clinic."
                    );
                }

                // Room occupancy guard: ONE consultation per room at a
                // time. The room row is locked so concurrent CallToRoom
                // transitions for the same room serialise — the second
                // caller re-reads occupancy after the first commits.
                $room = ConsultationRoom::query()
                    ->whereKey($room->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $occupant = QueueTicket::query()
                    ->where('clinic_id', $ticket->clinic_id)
                    ->where('room_id', $room->id)
                    ->whereDate('queue_date', $ticket->queue_date->toDateString())
                    ->where('state', TicketState::Engaged)
                    ->whereKeyNot($ticket->id)
                    ->first();

                if ($occupant) {
                    throw new InvalidStateTransitionException(
                        "Room [{$room->room_number}] is occupied by {$occupant->ticket_number} ({$occupant->patient?->full_name}) — finish that session before calling the next patient."
                    );
                }
            }

            $ticket->state = $toState;

            if ($event === TicketEvent::CheckIn && $actorType !== 'staff') {
                if (! $ticket->inner_geofence_verified) {
                    throw new InvalidStateTransitionException(
                        "Ticket [{$ticket->ticket_number}] cannot check in: patient has not been verified inside the {$ticket->clinic->inner_radius_m} m inner geofence."
                    );
                }
            }

            // actorType 'staff' may pass the CheckIn guard WITHOUT geofence
            // verification: it represents a WALK-IN patient whose physical
            // presence is attested by the staff member at the counter. The
            // GPS flags are deliberately left untouched (false) — the audit
            // trail records the staff attestation instead of fabricating
            // satellite-verification claims.

            if ($room !== null) {
                $ticket->room_id = $room->id;
            }

            $ticket->{self::STATE_TIMESTAMP_COLUMNS[$toState->value]} = $at ?? now();
            $ticket->save();

            $this->writeLog($ticket, $fromState, $toState, $event, $actorType, $actor?->id, $notes, $at);

            return $ticket->refresh();
        });

        QueueStateUpdated::dispatch($ticket);

        // "Leave Now" re-evaluation after queue-advancing transitions:
        // each served/missed/finished patient shortens the estimated
        // wait for the remaining remote patients. Runs OUTSIDE the
        // DB transaction, guarded so an alerting failure can never
        // fail or roll back an FSM transition.
        if (in_array($event, [TicketEvent::CallToRoom, TicketEvent::FinishSession, TicketEvent::NoShow, TicketEvent::CheckInTimeout], true)) {
            try {
                app(DepartureAlertService::class)->evaluateForClinic($ticket->clinic_id);
            } catch (\Throwable $error) {
                report($error);
            }
        }

        return $ticket;
    }

    /**
     * Live 5-state summary counts for a clinic on a queue date.
     *
     * @return array<string, int>
     */
    public function stateCounts(int $clinicId, ?string $queueDate = null): array
    {
        $localDate = $queueDate ?? now()->timezone('Asia/Kuala_Lumpur')->toDateString();

        $counts = QueueTicket::query()
            ->where('clinic_id', $clinicId)
            ->whereDate('queue_date', $localDate)
            ->selectRaw('state, COUNT(*) as total')
            ->groupBy('state')
            ->pluck('total', 'state');

        return collect(TicketState::cases())
            ->mapWithKeys(fn (TicketState $state) => [
                $state->value => (int) ($counts[$state->value] ?? 0),
            ])
            ->all();
    }

    /**
     * @return Collection<int, QueueTicket>
     */
    public function ticketsForDashboard(int $clinicId, ?string $queueDate = null): Collection
    {
        return QueueTicket::query()
            ->forClinicOnDate($clinicId, $queueDate)
            ->with(['patient', 'room'])
            ->orderByDesc('sequence_number')
            ->get();
    }

    private function resolveTargetState(QueueTicket $ticket, TicketEvent $event): TicketState
    {
        if ($ticket->state !== null && $ticket->state->isTerminal()) {
            throw new InvalidStateTransitionException(
                "Ticket [{$ticket->ticket_number}] is in terminal state [{$ticket->state->value}] and is immutable."
            );
        }

        $fromKey = $ticket->state?->value;

        foreach (self::TRANSITIONS[$event->value] as $allowedFrom => $toState) {
            if ($allowedFrom === $fromKey) {
                return $toState;
            }
        }

        $permitted = implode(', ', array_map(
            fn (?string $from) => $from ?? 'null',
            array_keys(self::TRANSITIONS[$event->value])
        ));

        $fromLabel = $fromKey ?? 'null';

        throw new InvalidStateTransitionException(
            "Invalid transition: event [{$event->value}] cannot be applied from state [{$fromLabel}]. Permitted source states: [{$permitted}]."
        );
    }

    private function writeLog(
        QueueTicket $ticket,
        ?TicketState $fromState,
        TicketState $toState,
        TicketEvent $event,
        string $actorType,
        ?int $userId,
        ?string $notes,
        ?CarbonInterface $at,
    ): void {
        TicketStateLog::query()->create([
            'ticket_id' => $ticket->id,
            'from_state' => $fromState,
            'to_state' => $toState,
            'event_name' => $event->value,
            'actor_type' => $actorType,
            'triggered_by_user_id' => $userId,
            'notes' => $notes,
            'created_at' => $at ?? now(),
        ]);
    }
}
