<?php

use App\Http\Controllers\Api\PatientLocationController;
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
