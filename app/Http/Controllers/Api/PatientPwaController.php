<?php

namespace App\Http\Controllers\Api;

use App\Enums\TicketEvent;
use App\Enums\TicketState;
use App\Events\PatientGeofenceChecked;
use App\Http\Controllers\Controller;
use App\Models\Clinic;
use App\Models\Patient;
use App\Models\QueueTicket;
use App\Services\DepartureAlertService;
use App\Services\GeofenceService;
use App\Services\QueueEstimatorService;
use App\Services\QueueStateMachineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Patient PWA API endpoints (Phase 2).
 *
 * Authenticated by session_token (the patient's device credential),
 * not by accounts. Raw GPS coordinates are verified and discarded.
 */
class PatientPwaController extends Controller
{
    public function __construct(
        private GeofenceService $geofence,
        private QueueStateMachineService $stateMachine,
        private QueueEstimatorService $estimator,
    ) {}

    /**
     * Step 1 API: verify the outer geofence, resolve the patient by
     * session_token (restoring their session), and draw the next
     * atomic ticket in the scheduled state.
     */
    public function draw(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'clinic_id' => ['required', 'integer', 'exists:clinics,id'],
            'full_name' => ['required', 'string', 'max:100'],
            'phone_number' => ['nullable', 'string', 'max:20'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'session_token' => ['nullable', 'string', 'exists:patients,session_token'],
        ]);

        $clinic = Clinic::query()->findOrFail($validated['clinic_id']);
        $result = $this->geofence->verify($clinic, (float) $validated['latitude'], (float) $validated['longitude']);

        if (! $result['outer_geofence_verified']) {
            return response()->json([
                'message' => 'You are '.round($result['distance_m'] / 1000, 1).' km from '.$clinic->name
                    .'. Please move within the '.($clinic->outer_radius_m / 1000).' km outer perimeter to draw a virtual ticket.',
                'distance_m' => $result['distance_m'],
            ], 422);
        }

        // Resolve the patient's session: restore by token, or register
        // a new patient and issue them a session_token.
        $patient = isset($validated['session_token'])
            ? Patient::query()->where('session_token', $validated['session_token'])->first()
            : null;

        if ($patient) {
            $patient->update([
                'full_name' => $validated['full_name'],
                'phone_number' => $validated['phone_number'] ?? $patient->phone_number,
            ]);
        } else {
            $patient = Patient::query()->create([
                'full_name' => $validated['full_name'],
                'phone_number' => $validated['phone_number'] ?? null,
                'session_token' => (string) Str::uuid(),
            ]);
        }

        // One active ticket per patient per day: restore instead of
        // drawing a duplicate (closing/refreshing the browser restores
        // the same ticket via session_token).
        $active = $patient->tickets()
            ->whereDate('queue_date', now()->timezone('Asia/Kuala_Lumpur')->toDateString())
            ->whereIn('state', [TicketState::Scheduled->value, TicketState::Waiting->value, TicketState::Engaged->value])
            ->latest()
            ->first();

        if ($active) {
            return response()->json([
                'session_token' => $patient->session_token,
                'existing' => true,
                'ticket' => ['uuid' => $active->uuid, 'ticket_number' => $active->ticket_number, 'state' => $active->state->value],
            ]);
        }

        $ticket = $this->stateMachine->issueTicket(
            clinic: $clinic,
            patient: $patient,
            geofence: ['outer_geofence_verified' => true],
            actorType: 'patient',
        );

        // Record the SCALAR distance + deterministic travel estimate
        // from the geofence check we just ran; the raw (lat, lon) are
        // already discarded (never persisted — FYP privacy claim).
        $initialDistanceM = (int) round($result['distance_m']);
        $ticket->forceFill([
            'initial_distance_m' => $initialDistanceM,
            'estimated_travel_mins' => $this->estimator->estimateTravelMinutes($initialDistanceM, $clinic->inner_radius_m),
        ])->save();

        // Edge case: a remote patient drawing into a nearly-empty
        // queue may need to leave immediately.
        try {
            app(DepartureAlertService::class)->evaluateForClinic($clinic->id);
        } catch (\Throwable $error) {
            // Alerting must never block a successful draw.
            report($error);
        }

        return response()->json([
            'session_token' => $patient->session_token,
            'existing' => false,
            'ticket' => ['uuid' => $ticket->uuid, 'ticket_number' => $ticket->ticket_number, 'state' => $ticket->state->value],
        ], 201);
    }

    /**
     * Live ticket status: state, geofence flags, and queue metrics for
     * the digital card (used for initial load and polling fallback).
     */
    public function status(string $uuid): JsonResponse
    {
        $ticket = QueueTicket::query()
            ->withTrashed()
            ->with(['patient', 'room', 'clinic'])
            ->withExists('feedback')
            ->where('uuid', $uuid)
            ->firstOrFail();

        return response()->json([
            'voided' => $ticket->trashed(),
            'ticket_number' => $ticket->ticket_number,
            'state' => $ticket->trashed() ? null : $ticket->state->value,
            'patient_name' => $ticket->patient?->full_name,
            'clinic_id' => $ticket->clinic_id,
            'clinic_name' => $ticket->clinic?->name,
            'room_number' => $ticket->room?->room_number,
            'outer_geofence_verified' => $ticket->outer_geofence_verified,
            'inner_geofence_verified' => $ticket->inner_geofence_verified,
            'initial_distance_m' => $ticket->initial_distance_m,
            'estimated_travel_mins' => $ticket->estimated_travel_mins,
            'departure_alert_sent_at' => $ticket->departure_alert_sent_at?->toIso8601String(),
            'has_feedback' => $ticket->trashed() ? false : (bool) $ticket->feedback_exists,
            'metrics' => $this->metrics($ticket),
        ]);
    }

    /**
     * Step 3: inner geofence physical check-in. Requires the patient's
     * session_token and fresh high-accuracy GPS coordinates.
     */
    public function checkIn(Request $request, string $uuid): JsonResponse
    {
        $validated = $request->validate([
            'session_token' => ['nullable', 'string'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $ticket = QueueTicket::query()
            ->where('uuid', $uuid)
            ->firstOrFail();

        $patient = null;

        // A provided token that is unknown or belongs to a DIFFERENT
        // patient is rejected (queue-jumping guard). No token at all is
        // allowed: e.g. a family member checking in via the QR-shared
        // ticket — the 100 m geofence is the real security gate.
        if (filled($validated['session_token'])) {
            $patient = Patient::query()
                ->where('session_token', $validated['session_token'])
                ->first();

            if (! $patient || $patient->id !== $ticket->patient_id) {
                return response()->json(['message' => 'This ticket does not belong to your session.'], 403);
            }
        }

        if ($ticket->state !== TicketState::Scheduled) {
            return response()->json([
                'message' => 'This ticket has already been checked in.',
                'state' => $ticket->state->value,
            ], 409);
        }

        // One-way hysteresis: verify against the inner perimeter; once
        // the FSM transitions to waiting there is no transition back.
        $result = $this->geofence->markVerified($ticket, (float) $validated['latitude'], (float) $validated['longitude']);

        if (! $result['inner_geofence_verified']) {
            return response()->json([
                'message' => 'You are '.$result['distance_m'].' m away. Please check in once you are within '
                    .$ticket->clinic->inner_radius_m.' m of the clinic.',
                'distance_m' => $result['distance_m'],
            ], 422);
        }

        PatientGeofenceChecked::dispatch($ticket->ticket_number, $ticket->clinic_id, $result);

        $ticket = $this->stateMachine->transition($ticket, TicketEvent::CheckIn, 'patient');

        // Let anonymous (QR-shared) devices adopt the patient's session
        // so they can continue tracking and manage the ticket later.
        return response()->json([
            'message' => 'Checked in — you are now in the On-Site Ready queue.',
            'state' => $ticket->state->value,
            'session_token' => $ticket->patient->session_token,
        ]);
    }

    /**
     * Public live-queue snapshot for a clinic's display board — shown
     * on the PWA draw page BEFORE a patient joins. Only ticket numbers
     * are exposed publicly (never patient names or contact details).
     */
    public function queueSnapshot(Clinic $clinic): JsonResponse
    {
        $tickets = QueueTicket::query()
            ->where('clinic_id', $clinic->id)
            ->whereDate('queue_date', now()->timezone('Asia/Kuala_Lumpur')->toDateString())
            ->with('room')
            ->get();

        $serving = $tickets
            ->where('state', TicketState::Engaged)
            ->sortByDesc('engaged_at')
            ->map(fn (QueueTicket $ticket) => [
                'ticket_number' => $ticket->ticket_number,
                'room_number' => $ticket->room?->room_number,
            ])
            ->values();

        $nextUp = $tickets
            ->where('state', TicketState::Waiting)
            ->sortBy('sequence_number')
            ->take(5)
            ->map(fn (QueueTicket $ticket) => ['ticket_number' => $ticket->ticket_number])
            ->values();

        $counts = collect(TicketState::cases())
            ->mapWithKeys(fn (TicketState $state) => [
                $state->value => $tickets->where('state', $state)->count(),
            ]);

        return response()->json([
            'clinic_name' => $clinic->name,
            'counts' => $counts,
            'serving' => $serving,
            'next_up' => $nextUp,
            'server_timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * Viva demo check-in: transitions scheduled -> waiting WITHOUT
     * requesting GPS. The server simulates the patient standing 40 m
     * inside the inner perimeter, so the real GeofenceService and FSM
     * guards still execute — useful for indoor demos.
     */
    public function demoCheckIn(Request $request, string $uuid): JsonResponse
    {
        $validated = $request->validate([
            'session_token' => ['nullable', 'string'],
        ]);

        $ticket = QueueTicket::query()
            ->where('uuid', $uuid)
            ->firstOrFail();

        $patient = filled($validated['session_token'])
            ? Patient::query()->where('session_token', $validated['session_token'])->first()
            : null;

        // A provided token that is unknown or belongs to a DIFFERENT
        // patient is rejected (queue-jumping guard).
        if (filled($validated['session_token']) && (! $patient || $patient->id !== $ticket->patient_id)) {
            return response()->json(['message' => 'This ticket does not belong to your session.'], 403);
        }

        if ($ticket->state !== TicketState::Scheduled) {
            return response()->json([
                'message' => 'This ticket has already been checked in.',
                'state' => $ticket->state->value,
            ], 409);
        }

        // The server simulates the patient 40 m north of the clinic —
        // inside the 100 m inner perimeter. Real GeofenceService math,
        // no client GPS needed.
        $coordinates = GeofenceService::coordinatesOffsetFrom($ticket->clinic, 40);
        $result = $this->geofence->markVerified($ticket, $coordinates['latitude'], $coordinates['longitude']);

        PatientGeofenceChecked::dispatch($ticket->ticket_number, $ticket->clinic_id, $result);

        $ticket = $this->stateMachine->transition($ticket, TicketEvent::CheckIn, 'patient');

        // Let anonymous (QR-shared) devices adopt the patient's session
        // so they can continue tracking and manage the ticket later.
        return response()->json([
            'message' => 'Checked in (demo mode — GPS skipped). You are now in the On-Site Ready queue.',
            'state' => $ticket->state->value,
            'session_token' => $ticket->patient->session_token,
        ]);
    }

    /**
     * Public, strictly anonymized live crowd snapshot for the PWA
     * entry screen. Aggregate counts and estimates only — zero PII
     * (no names, phones, emails, or ticket numbers are ever exposed).
     */
    public function busyness(Clinic $clinic): JsonResponse
    {
        return response()->json(
            $this->estimator->getBusynessSnapshot($clinic),
        );
    }

    /**
     * Queue progress metrics for the patient's digital card.
     *
     * @return array{waiting_ahead: int, waiting_total: int, engaged: int}
     */
    private function metrics(QueueTicket $ticket): array
    {
        $base = QueueTicket::query()
            ->where('clinic_id', $ticket->clinic_id)
            ->whereDate('queue_date', $ticket->queue_date);

        $waitingAhead = (clone $base)
            ->where('state', TicketState::Waiting->value)
            ->where('sequence_number', '<', $ticket->sequence_number)
            ->count();

        $engaged = (clone $base)
            ->where('state', TicketState::Engaged->value)
            ->count();

        $waitingTotal = (clone $base)
            ->where('state', TicketState::Waiting->value)
            ->count();

        return [
            'waiting_ahead' => $waitingAhead,
            'waiting_total' => $waitingTotal,
            'engaged' => $engaged,
        ];
    }
}
