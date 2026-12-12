<?php

use App\Http\Controllers\PatientPwaController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Patient PWA (Phase 2)
|--------------------------------------------------------------------------
|
| Zero-install mobile experience for patients. No accounts or passwords:
| the patient's identity is their unguessable ticket UUID plus a
| session_token stored in the phone's localStorage (mapped to the
| patients table).
|
*/

Route::prefix('queue')->group(function () {
    // Canonical patient draw page (also served at the root of the
    // careq-ticket.* domain via the host-aware entry route).
    Route::get('/', [PatientPwaController::class, 'drawForm'])->name('patient.queue');
    Route::get('/ticket/{uuid}', [PatientPwaController::class, 'ticketPage'])->name('patient.ticket');
});

// Offline fallback page — precached by the service worker (public/sw.js).
Route::get('/pwa-offline', [PatientPwaController::class, 'offline'])->name('patient.offline');
