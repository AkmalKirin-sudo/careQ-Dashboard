<?php

use App\Http\Controllers\Api\ClinicAnnouncementController;
use App\Http\Controllers\Api\PatientLocationController;
use App\Http\Controllers\Api\PatientPwaController as PatientPwaApiController;
use App\Http\Controllers\Api\TicketFeedbackController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Patient API (Phase 2 PWA)
|--------------------------------------------------------------------------
|
| UUID-scoped, unauthenticated endpoints used by the patient application.
| The patient holds their ticket UUID, which acts as the access credential.
| Raw GPS coordinates are verified and discarded — only the privacy-
| preserving geofence booleans are ever persisted.
|
*/

Route::post('/tickets/{uuid}/location', PatientLocationController::class)
    ->middleware('throttle:30,1')
    ->name('api.tickets.location');

/*
|--------------------------------------------------------------------------
| Patient PWA endpoints (Phase 2)
|--------------------------------------------------------------------------
|
| Authenticated by session_token (the patient's device credential),
| not by accounts. Raw GPS coordinates are verified and discarded.
|
*/

Route::post('/pwa/tickets/draw', [PatientPwaApiController::class, 'draw'])
    ->middleware('throttle:20,1')
    ->name('api.pwa.tickets.draw');

Route::get('/pwa/tickets/{uuid}', [PatientPwaApiController::class, 'status'])
    ->middleware('throttle:60,1')
    ->name('api.pwa.tickets.status');

Route::get('/pwa/queue/{clinic}', [PatientPwaApiController::class, 'queueSnapshot'])
    ->middleware('throttle:60,1')
    ->name('api.pwa.queue');

Route::get('/pwa/clinics/{clinic}/busyness', [PatientPwaApiController::class, 'busyness'])
    ->middleware('throttle:60,1')
    ->name('api.pwa.clinics.busyness');

Route::get('/pwa/clinics/{clinic}/announcements', [ClinicAnnouncementController::class, 'index'])
    ->middleware('throttle:60,1')
    ->name('api.pwa.clinics.announcements');

Route::post('/pwa/tickets/{uuid}/check-in', [PatientPwaApiController::class, 'checkIn'])
    ->middleware('throttle:30,1')
    ->name('api.pwa.tickets.check-in');

Route::post('/pwa/tickets/{uuid}/demo-check-in', [PatientPwaApiController::class, 'demoCheckIn'])
    ->middleware('throttle:30,1')
    ->name('api.pwa.tickets.demo-check-in');

Route::post('/pwa/tickets/{uuid}/feedback', [TicketFeedbackController::class, 'store'])
    ->middleware('throttle:20,1')
    ->name('api.pwa.tickets.feedback');
