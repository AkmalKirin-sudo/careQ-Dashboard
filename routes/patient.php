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
    // Alias of the root draw page (the root is the canonical URL).
    Route::get('/', [PatientPwaController::class, 'drawForm']);
    Route::get('/ticket/{uuid}', [PatientPwaController::class, 'ticketPage'])->name('patient.ticket');
});

// Offline fallback page — precached by the service worker (public/sw.js).
Route::get('/pwa-offline', [PatientPwaController::class, 'offline'])->name('patient.offline');
