<?php

namespace App\Http\Controllers;

use App\Models\Clinic;
use App\Models\QueueTicket;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Patient PWA pages (Phase 2): zero-install mobile experience.
 *
 * The JSON endpoints backing these pages live in
 * App\Http\Controllers\Api\PatientPwaController.
 */
class PatientPwaController extends Controller
{
    /**
     * Step 1: clinic entry + ticket draw screen.
     */
    public function drawForm(Request $request): View
    {
        return view('patient.draw', [
            'clinics' => Clinic::query()->orderBy('name')->get(['id', 'name', 'code', 'latitude', 'longitude']),
            'demo' => $request->boolean('demo'),
        ]);
    }

    /**
     * Step 2: the digital queue card (live tracker).
     */
    public function ticketPage(string $uuid): View
    {
        $ticket = QueueTicket::query()
            ->withTrashed()
            ->with(['patient', 'room', 'clinic'])
            ->withExists('feedback')
            ->where('uuid', $uuid)
            ->firstOrFail();

        return view('patient.ticket', [
            'ticket' => $ticket,
            'clinic' => $ticket->clinic,
            'voided' => $ticket->trashed(),
            'hasFeedback' => $ticket->trashed() ? false : (bool) $ticket->feedback_exists,
        ]);
    }

    /**
     * Offline fallback page (precached by the service worker).
     */
    public function offline(): View
    {
        return view('patient.offline');
    }
}
