<?php

use App\Http\Controllers\AdminSettingsController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\FeedbackAnalyticsController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StaffDashboardController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

require __DIR__.'/patient.php';

// Domain-aware entry. The patient PWA runs on the app instance closest
// to the database (careq-dashboard.wasmer.app — OVH/Roubaix). The
// careq-ticket.* host is a lightweight redirector: its instance may be
// provisioned far from the database (Wasmer Hobby plan offers no
// region control), so it must never touch the DB on the redirect path.
// The fast instance's root redirects to /queue (the canonical PWA URL)
// — a bare 302 keeps the deployment health check light and reliable.
Route::get('/', function (Request $request) {
    if (str_contains($request->host(), 'ticket')) {
        return redirect()->away('https://careq-dashboard.wasmer.app/queue');
    }

    return redirect()->route('patient.queue');
})->name('entry');

// Redirector catch-all for the careq-ticket host: every unmatched path
// (old QR links, shared ticket URLs) is forwarded to the fast instance
// with its path preserved.
Route::fallback(function (Request $request) {
    if ($request->isMethod('GET') && str_contains($request->host(), 'ticket')) {
        return redirect()->away('https://careq-dashboard.wasmer.app'.$request->getPathInfo());
    }

    if ($request->isMethod('GET')) {
        return redirect()->route('patient.queue');
    }

    abort(404);
})->name('fallback');

// Marketing/about page for the staff-side story.
Route::get('/about', function () {
    return view('welcome');
})->name('about');

Route::get('/dashboard', [StaffDashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

// One-time deployment migration endpoint has been REMOVED after use
// (security). For future migrations: run `php artisan migrate --force`
// locally with the remote DB env vars, or re-add a guarded endpoint.

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard/data', [StaffDashboardController::class, 'data'])
        ->name('dashboard.data');

    Route::post('/queue/simulate', [StaffDashboardController::class, 'simulate'])
        ->name('queue.simulate');

    Route::post('/queue/tickets/{ticket}/check-in', [StaffDashboardController::class, 'checkIn'])
        ->name('queue.tickets.check-in');

    Route::middleware(['verified', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
        Route::get('/settings', [AdminSettingsController::class, 'index'])
            ->name('settings');
        Route::put('/settings/clinic', [AdminSettingsController::class, 'updateClinic'])
            ->name('settings.clinic.update');
        Route::post('/settings/rooms', [AdminSettingsController::class, 'storeRoom'])
            ->name('rooms.store');
        Route::put('/settings/rooms/{room}', [AdminSettingsController::class, 'updateRoom'])
            ->name('rooms.update');
        Route::delete('/settings/rooms/{room}', [AdminSettingsController::class, 'destroyRoom'])
            ->name('rooms.destroy');
    });

    Route::post('/queue/walk-in', [StaffDashboardController::class, 'walkIn'])
        ->name('queue.walk-in');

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

    Route::middleware(['role:admin,staff'])->group(function () {
        Route::get('/announcements', [AnnouncementController::class, 'index'])
            ->name('announcements.index');
        Route::get('/announcements/create', [AnnouncementController::class, 'create'])
            ->name('announcements.create');
        Route::post('/announcements', [AnnouncementController::class, 'store'])
            ->name('announcements.store');
        Route::get('/announcements/{announcement}/edit', [AnnouncementController::class, 'edit'])
            ->name('announcements.edit');
        Route::put('/announcements/{announcement}', [AnnouncementController::class, 'update'])
            ->name('announcements.update');
        Route::patch('/announcements/{announcement}', [AnnouncementController::class, 'update']);
        Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])
            ->name('announcements.destroy');
        Route::patch('/announcements/{announcement}/toggle', [AnnouncementController::class, 'toggle'])
            ->name('announcements.toggle');

        Route::get('/feedback', [FeedbackAnalyticsController::class, 'index'])
            ->name('feedback.index');
        Route::get('/feedback/export', [FeedbackAnalyticsController::class, 'export'])
            ->name('feedback.export');
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
