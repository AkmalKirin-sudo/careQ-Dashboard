<?php

namespace App\Http\Controllers;

use App\Enums\TicketEvent;
use App\Enums\TicketState;
use App\Events\QueueTicketVoided;
use App\Models\Clinic;
use App\Models\ConsultationRoom;
use App\Models\Patient;
use App\Models\QueueTicket;
use App\Models\TicketStateLog;
use App\Models\User;
use App\Services\QueueStateMachineService;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

class StaffDashboardController extends Controller
{
    public function __construct(private QueueStateMachineService $stateMachine) {}

    public function index(): View
    {
        $clinic = $this->currentClinic();

        $tickets = $this->stateMachine->ticketsForDashboard($clinic->id);
        $summary = $this->stateMachine->stateCounts($clinic->id);
        $analytics = $this->analytics($tickets, $clinic->moh_wait_target_mins);

        return view('staff.dashboard', [
            'clinic' => $clinic,
            'tickets' => $tickets,
            'summary' => $summary,
            'analytics' => $analytics,
            'mohTarget' => $clinic->moh_wait_target_mins,
        ]);
    }

    /**
     * JSON snapshot used by the dashboard's Echo listeners to re-sync
     * charts and KPI cards after every WebSocket event.
     */
    public function data(): JsonResponse
    {
        $clinic = $this->currentClinic();

        $tickets = $this->stateMachine->ticketsForDashboard($clinic->id);
        $analytics = $this->analytics($tickets, $clinic->moh_wait_target_mins);

        return response()->json([
            'summary' => $this->stateMachine->stateCounts($clinic->id),
            'analytics' => $analytics,
            'tickets' => $tickets->map(fn (QueueTicket $ticket) => [
                'id' => $ticket->id,
                'uuid' => $ticket->uuid,
                'ticket_number' => $ticket->ticket_number,
                'patient_name' => $ticket->patient?->full_name,
                'state' => $ticket->state?->value,
                'source' => $ticket->source,
                'room_id' => $ticket->room_id,
                'room_number' => $ticket->room?->room_number,
                'scheduled_at' => $ticket->scheduled_at?->toIso8601String(),
                'checked_in_at' => $ticket->checked_in_at?->toIso8601String(),
                'engaged_at' => $ticket->engaged_at?->toIso8601String(),
                'completed_at' => $ticket->completed_at?->toIso8601String(),
                'missed_at' => $ticket->missed_at?->toIso8601String(),
                'departure_alert_sent_at' => $ticket->departure_alert_sent_at?->toIso8601String(),
                'outer_geofence_verified' => (bool) $ticket->outer_geofence_verified,
                'inner_geofence_verified' => (bool) $ticket->inner_geofence_verified,
            ]),
        ]);
    }

    /**
     * Phase 1 simulator: draw a new ticket for a patient. A patient
     * record is created (or reused) for the entered name; the dashboard
     * then posts simulated coordinates to the geofence API for real
     * perimeter verification.
     */
    public function simulate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'patient_name' => ['nullable', 'string', 'max:100'],
            'patient_phone' => ['nullable', 'string', 'max:20'],
        ]);

        $patient = Patient::query()->firstOrCreate(
            [
                'full_name' => $validated['patient_name'] ?? fake()->name(),
                'phone_number' => $validated['patient_phone'] ?? null,
            ],
            ['session_token' => (string) Str::uuid()],
        );

        $ticket = $this->stateMachine->issueTicket(
            clinic: $this->currentClinic(),
            patient: $patient,
            actor: Auth::user(),
            actorType: 'staff',
        );

        return response()->json([
            'ticket' => [
                'ticket_number' => $ticket->ticket_number,
                'patient_name' => $patient->full_name,
                'state' => $ticket->state->value,
                'uuid' => $ticket->uuid,
            ],
        ], 201);
    }

    /**
     * Admin-only management surface: clinic configuration (geofence
     * radii, MOH target), consultation rooms, and staff accounts.
     * Read-only in this version — changes are made via the seeder /
     * CLI so the FSM and queue data are never mutated from the UI.
     */
    public function settings(): View
    {
        abort_unless(auth()->user()->role?->value === 'admin', 403);

        $clinic = $this->currentClinic();

        return view('staff.settings', [
            'clinic' => $clinic,
            'rooms' => $clinic->rooms()->orderBy('room_number')->get(),
            'staff' => User::query()->where('clinic_id', $clinic->id)->orderBy('name')->get(['id', 'name', 'email', 'role', 'created_at']),
        ]);
    }

    /**
     * Admin-only: update the clinic's identity and geofence configuration.
     * Changes take effect immediately for all new draws and check-ins.
     */
    public function updateClinic(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->role?->value === 'admin', 403);

        $clinic = $this->currentClinic($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:10'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'outer_radius_m' => ['required', 'integer', 'min:500', 'max:50000'],
            'inner_radius_m' => ['required', 'integer', 'min:10', 'max:5000', 'lte:outer_radius_m'],
            'moh_wait_target_mins' => ['required', 'integer', 'min:5', 'max:240'],
        ]);

        $clinic->update($validated);

        return redirect()->route('admin.settings')->with('status', 'Clinic configuration updated successfully.');
    }

    /**
     * Admin-only: create a new consultation room for the clinic.
     */
    public function storeRoom(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->role?->value === 'admin', 403);

        $clinic = $this->currentClinic($request);

        $validated = $request->validate([
            'room_number' => ['required', 'string', 'max:20', 'unique:consultation_rooms,room_number,NULL,id,clinic_id,'.$clinic->id],
        ]);

        ConsultationRoom::query()->create([
            'clinic_id' => $clinic->id,
            'room_number' => $validated['room_number'],
            'status' => 'available',
        ]);

        return redirect()->route('admin.settings')->with('status', "Room {$validated['room_number']} created.");
    }

    /**
     * Admin-only: rename a consultation room. The room's status is
     * managed by the FSM (occupied/available), never by the admin UI.
     */
    public function updateRoom(Request $request, ConsultationRoom $room): RedirectResponse
    {
        abort_unless($request->user()?->role?->value === 'admin', 403);
        abort_unless($room->clinic_id === $request->user()?->clinic_id, 403);

        $validated = $request->validate([
            'room_number' => ['required', 'string', 'max:20', 'unique:consultation_rooms,room_number,NULL,id,clinic_id,'.$room->clinic_id],
        ]);

        $room->update(['room_number' => $validated['room_number']]);

        return redirect()->route('admin.settings')->with('status', 'Room renamed to '.$validated['room_number'].'.');
    }

    /**
     * Admin-only: delete a consultation room. Existing tickets keep their
     * history (room_id is set to null by the FK's nullOnDelete rule).
     */
    public function destroyRoom(Request $request, ConsultationRoom $room): RedirectResponse
    {
        abort_unless($request->user()?->role?->value === 'admin', 403);
        abort_unless($room->clinic_id === $request->user()?->clinic_id, 403);

        $engagedCount = QueueTicket::query()
            ->where('room_id', $room->id)
            ->where('state', TicketState::Engaged->value)
            ->count();

        if ($engagedCount > 0) {
            return redirect()->route('admin.settings')
                ->with('error', "Cannot delete {$room->room_number} — a consultation is in progress. Finish the session first.");
        }

        $roomNumber = $room->room_number;
        $room->delete();

        return redirect()->route('admin.settings')->with('status', "Room {$roomNumber} deleted.");
    }

    public function checkIn(Request $request, QueueTicket $ticket): JsonResponse
    {
        $this->apply($ticket, TicketEvent::CheckIn, 'staff', 'Simulated 100 m check-in (Phase 1 helper)');

        return response()->json(['message' => 'Patient checked in.']);
    }

    /**
     * Register a WALK-IN patient (no app) at the counter. The ticket
     * enters the SAME atomic sequence as online draws, then checks in
     * immediately — physical presence is attested by the staff member,
     * so the GPS flags stay honestly false and the audit trail records
     * "Walk-in registered at counter" instead.
     */
    public function walkIn(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'patient_name' => ['required', 'string', 'max:100'],
            'patient_phone' => ['nullable', 'string', 'max:20'],
        ]);

        $patient = Patient::query()->firstOrCreate(
            [
                'full_name' => $validated['patient_name'],
                'phone_number' => $validated['patient_phone'] ?? null,
            ],
            ['session_token' => (string) Str::uuid()],
        );

        $active = $patient->tickets()
            ->whereDate('queue_date', now()->timezone('Asia/Kuala_Lumpur')->toDateString())
            ->whereIn('state', [TicketState::Scheduled->value, TicketState::Waiting->value, TicketState::Engaged->value])
            ->first();

        if ($active) {
            return response()->json([
                'message' => "{$patient->full_name} already has an active ticket ({$active->ticket_number}) today.",
            ], 409);
        }

        $ticket = $this->stateMachine->issueTicket(
            clinic: $this->currentClinic(),
            patient: $patient,
            actor: Auth::user(),
            actorType: 'staff',
            source: 'walk_in',
        );

        $ticket = $this->stateMachine->transition(
            $ticket,
            TicketEvent::CheckIn,
            'staff',
            Auth::user(),
            notes: 'Walk-in registered at counter',
        );

        return response()->json([
            'message' => "Walk-in registered — {$ticket->ticket_number} is now in the On-Site Ready queue.",
            'ticket' => [
                'ticket_number' => $ticket->ticket_number,
                'patient_name' => $patient->full_name,
                'state' => $ticket->state->value,
                'uuid' => $ticket->uuid,
                'source' => $ticket->source,
            ],
        ], 201);
    }

    public function timeout(QueueTicket $ticket): JsonResponse
    {
        $this->apply($ticket, TicketEvent::CheckInTimeout, 'staff', 'Check-in window elapsed');

        return response()->json(['message' => 'Ticket marked as missed (timeout).']);
    }

    public function callToRoom(Request $request, QueueTicket $ticket): JsonResponse
    {
        $validated = $request->validate([
            'room_id' => ['required', 'integer', 'exists:consultation_rooms,id'],
        ]);

        $room = ConsultationRoom::query()->findOrFail($validated['room_id']);

        $this->apply($ticket, TicketEvent::CallToRoom, 'staff', "Called to {$room->room_number}", $room);

        return response()->json(['message' => "Patient called to {$room->room_number}."]);
    }

    public function noShow(QueueTicket $ticket): JsonResponse
    {
        $this->apply($ticket, TicketEvent::NoShow, 'staff', 'Patient absent when called');

        return response()->json(['message' => 'Ticket marked as missed (no-show).']);
    }

    public function finish(QueueTicket $ticket): JsonResponse
    {
        $this->apply($ticket, TicketEvent::FinishSession, 'staff', 'Consultation completed');

        return response()->json(['message' => 'Session completed.']);
    }

    /**
     * Soft delete (void) a ticket. Admin-only, audit-logged, requires
     * a reason. The ticket disappears from the queue but is retained
     * for accountability.
     */
    public function void(Request $request, QueueTicket $ticket): JsonResponse
    {
        Gate::authorize('void', $ticket);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($ticket, $validated): void {
            TicketStateLog::query()->create([
                'ticket_id' => $ticket->id,
                'from_state' => $ticket->state,
                'to_state' => $ticket->state,
                'event_name' => 'ticket_voided',
                'actor_type' => 'staff',
                'triggered_by_user_id' => Auth::id(),
                'notes' => $validated['reason'],
            ]);

            $ticket->delete();
        });

        QueueTicketVoided::dispatch($ticket);

        return response()->json(['message' => "Ticket {$ticket->ticket_number} voided."]);
    }

    /**
     * Audit trail of every FSM transition and void action for the
     * staff's clinic, including entries for soft-deleted tickets.
     * Searchable by ticket number or patient name.
     */
    public function logs(Request $request): View
    {
        $clinic = $this->currentClinic();

        $search = trim((string) $request->query('q'));

        $logs = TicketStateLog::query()
            ->whereRelation('ticket', 'clinic_id', $clinic->id)
            ->with(['ticket', 'triggeredBy'])
            ->when($request->query('event') === 'void', fn (Builder $query) => $query->where('event_name', 'ticket_voided'))
            ->when($search !== '', function (Builder $query) use ($search) {
                $query->whereHas('ticket', function (Builder $ticketQuery) use ($search) {
                    $ticketQuery->where('ticket_number', 'like', "%{$search}%")
                        ->orWhereHas('patient', function (Builder $patientQuery) use ($search) {
                            $patientQuery->where('full_name', 'like', "%{$search}%");
                        });
                });
            })
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('staff.logs', [
            'clinic' => $clinic,
            'logs' => $logs,
            'filter' => $request->query('event'),
            'search' => $search,
        ]);
    }

    private function apply(QueueTicket $ticket, TicketEvent $event, string $actorType, string $notes, ?ConsultationRoom $room = null): void
    {
        $this->stateMachine->transition(
            ticket: $ticket,
            event: $event,
            actorType: $actorType,
            actor: Auth::user(),
            room: $room,
            notes: $notes,
        );
    }

    private function currentClinic(): Clinic
    {
        return Auth::user()?->clinic ?? Clinic::query()->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private const CLINIC_TIMEZONE = 'Asia/Kuala_Lumpur';

    /**
     * Operational analytics. Hourly buckets use the clinic's local
     * (Malaysian) hours 08:00–17:00 — the server itself runs on UTC, so
     * timestamps are converted before bucketing, otherwise a 15:00 MYT
     * check-in lands in the 07:00 UTC bucket and every chart renders
     * empty.
     *
     * @param  Collection<int, QueueTicket>  $tickets
     * @return array{mean_wait_minutes: float|null, no_show_ratio: float, moh_target: int, hourly: array<int, array{arrivals: int, mean_wait: float|null}>}
     */
    private function analytics($tickets, int $mohTarget): array
    {
        $meanWait = $tickets
            ->filter(fn (QueueTicket $ticket) => $ticket->checked_in_at !== null && $ticket->engaged_at !== null)
            ->map(fn (QueueTicket $ticket) => $ticket->waitingTimeMinutes())
            ->avg();

        $finished = $tickets->whereIn('state', [TicketState::Completed, TicketState::Missed]);
        $noShowRatio = $finished->count() > 0
            ? round($finished->where('state', TicketState::Missed)->count() / $finished->count(), 3)
            : 0.0;

        $localHour = fn (?CarbonInterface $timestamp): ?int => $timestamp?->timezone(self::CLINIC_TIMEZONE)->hour;

        $hourly = collect(range(8, 17))->mapWithKeys(function (int $hour) use ($tickets, $localHour) {
            $arrivals = $tickets->filter(fn (QueueTicket $ticket) => $localHour($ticket->checked_in_at) === $hour
                || ($ticket->checked_in_at === null && $localHour($ticket->scheduled_at) === $hour))->count();

            $hourlyWait = $tickets
                ->filter(fn (QueueTicket $ticket) => $localHour($ticket->engaged_at) === $hour && $ticket->waitingTimeMinutes() !== null)
                ->map(fn (QueueTicket $ticket) => $ticket->waitingTimeMinutes())
                ->avg();

            return [$hour => [
                'arrivals' => $arrivals,
                'mean_wait' => $hourlyWait !== null ? round($hourlyWait, 1) : null,
            ]];
        });

        return [
            'mean_wait_minutes' => $meanWait !== null ? round($meanWait, 1) : null,
            'no_show_ratio' => $noShowRatio,
            'moh_target' => $mohTarget,
            'hourly' => $hourly,
        ];
    }
}
