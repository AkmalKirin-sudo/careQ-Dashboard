<?php

namespace App\Http\Controllers;

use App\Enums\TicketEvent;
use App\Enums\TicketState;
use App\Events\QueueTicketVoided;
use App\Models\Clinic;
use App\Models\QueueTicket;
use App\Models\TicketStateLog;
use App\Services\QueueStateMachineService;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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
                'patient_name' => $ticket->patient_name,
                'state' => $ticket->state?->value,
                'room_number' => $ticket->room_number,
                'checked_in_at' => $ticket->checked_in_at?->toIso8601String(),
            ]),
        ]);
    }

    /**
     * Phase 1 simulator: draw a new ticket as a patient who has been
     * verified inside the 5 km outer geofence. The geofence flags are
     * NOT set here — the dashboard follows up by POSTing simulated
     * coordinates to the /api/tickets/{uuid}/location endpoint, which
     * runs the real verification logic.
     */
    public function simulate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'patient_name' => ['nullable', 'string', 'max:100'],
            'patient_phone' => ['nullable', 'string', 'max:20'],
        ]);

        $ticket = $this->stateMachine->issueTicket(
            clinic: $this->currentClinic(),
            patientName: $validated['patient_name'] ?? fake()->name(),
            patientPhone: $validated['patient_phone'] ?? null,
            actor: Auth::user(),
            actorType: 'staff',
        );

        return response()->json([
            'ticket' => $ticket->only(['ticket_number', 'patient_name', 'state', 'uuid']),
        ], 201);
    }

    public function checkIn(Request $request, QueueTicket $ticket): JsonResponse
    {
        $this->apply($ticket, TicketEvent::CheckIn, 'staff', 'Simulated 100 m check-in (Phase 1 helper)');

        return response()->json(['message' => 'Patient checked in.']);
    }

    public function timeout(QueueTicket $ticket): JsonResponse
    {
        $this->apply($ticket, TicketEvent::CheckInTimeout, 'staff', 'Check-in window elapsed');

        return response()->json(['message' => 'Ticket marked as missed (timeout).']);
    }

    public function callToRoom(Request $request, QueueTicket $ticket): JsonResponse
    {
        $validated = $request->validate([
            'room_number' => ['required', 'string', 'max:20'],
        ]);

        $this->apply($ticket, TicketEvent::CallToRoom, 'staff', "Called to {$validated['room_number']}", $validated['room_number']);

        return response()->json(['message' => "Patient called to {$validated['room_number']}."]);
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
                        ->orWhere('patient_name', 'like', "%{$search}%");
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

    private function apply(QueueTicket $ticket, TicketEvent $event, string $actorType, string $notes, ?string $roomNumber = null): void
    {
        $this->stateMachine->transition(
            ticket: $ticket,
            event: $event,
            actorType: $actorType,
            actor: Auth::user(),
            roomNumber: $roomNumber,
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

        $hourly = collect(range(8, 17))->mapWithKeys(function (int $hour) use ($tickets) {
            $arrivals = $tickets->filter(fn (QueueTicket $ticket) => $ticket->checked_in_at?->hour === $hour
                || ($ticket->checked_in_at === null && $ticket->scheduled_at?->hour === $hour))->count();

            $hourlyWait = $tickets
                ->filter(fn (QueueTicket $ticket) => $ticket->engaged_at?->hour === $hour && $ticket->waitingTimeMinutes() !== null)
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
