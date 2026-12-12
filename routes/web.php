<?php

use App\Http\Controllers\PatientPwaController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StaffDashboardController;
use Illuminate\Support\Facades\Route;

require __DIR__.'/patient.php';

// The patient PWA is the front door: patients simply open the domain.
Route::get('/', [PatientPwaController::class, 'drawForm'])->name('patient.queue');

// Marketing/about page for the staff-side story.
Route::get('/about', function () {
    return view('welcome');
})->name('about');

Route::get('/dashboard', [StaffDashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard/data', [StaffDashboardController::class, 'data'])
        ->name('dashboard.data');

    Route::post('/queue/simulate', [StaffDashboardController::class, 'simulate'])
        ->name('queue.simulate');

    Route::post('/queue/tickets/{ticket}/check-in', [StaffDashboardController::class, 'checkIn'])
        ->name('queue.tickets.check-in');

    Route::post('/queue/tickets/{ticket}/timeout', [StaffDashboardController::class, 'timeout'])
        ->name('queue.tickets.timeout');

    Route::post('/queue/tickets/{ticket}/call', [StaffDashboardController::class, 'callToRoom'])
        ->name('queue.tickets.call');

    Route::post('/queue/tickets/{ticket}/no-show', [StaffDashboardController::class, 'noShow'])
        ->name('queue.tickets.no-show');

    Route::post('/queue/tickets/{ticket}/finish', [StaffDashboardController::class, 'finish'])
        ->name('queue.tickets.finish');

    Route::delete('/queue/tickets/{ticket}', [StaffDashboardController::class, 'void'])
        ->name('queue.tickets.void');

    Route::get('/queue/logs', [StaffDashboardController::class, 'logs'])
        ->name('queue.logs');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
