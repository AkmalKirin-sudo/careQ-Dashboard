<?php

namespace App\Http\Controllers\Api;

use App\Events\PatientGeofenceChecked;
use App\Http\Controllers\Controller;
use App\Models\QueueTicket;
use App\Services\GeofenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PatientLocationController extends Controller
{
    /**
     * Receive a patient's GPS coordinates for a ticket, verify them
     * against the clinic geofence, and persist only the privacy-
     * preserving booleans. The raw coordinates are never stored.
     *
     * Intended for the Phase 2 patient PWA; the ticket UUID acts as
     * the patient's access credential.
     */
    public function __invoke(Request $request, string $uuid, GeofenceService $geofence): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $ticket = QueueTicket::query()
            ->where('uuid', $uuid)
            ->firstOrFail();

        $result = $geofence->markVerified(
            $ticket,
            (float) $validated['latitude'],
            (float) $validated['longitude'],
        );

        PatientGeofenceChecked::dispatch($ticket->ticket_number, $ticket->clinic_id, $result);

        return response()->json([
            'ticket_number' => $ticket->ticket_number,
            'state' => $ticket->state->value,
            'distance_m' => $result['distance_m'],
            'outer_geofence_verified' => $result['outer_geofence_verified'],
            'inner_geofence_verified' => $result['inner_geofence_verified'],
            'check_in_allowed' => $result['inner_geofence_verified'],
        ]);
    }
}
