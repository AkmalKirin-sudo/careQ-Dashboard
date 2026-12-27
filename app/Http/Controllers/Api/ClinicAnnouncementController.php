<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Clinic;
use Illuminate\Http\JsonResponse;

class ClinicAnnouncementController extends Controller
{
    /**
     * Public, strictly sanitized active announcements for a clinic's
     * Patient PWA banner. Ordered urgent → warning → info, then newest.
     */
    public function index(Clinic $clinic): JsonResponse
    {
        $announcements = Announcement::query()
            ->where('clinic_id', $clinic->id)
            ->currentlyActive()
            ->orderByRaw("CASE severity WHEN 'urgent' THEN 1 WHEN 'warning' THEN 2 WHEN 'info' THEN 3 ELSE 4 END")
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['id', 'title', 'body', 'severity', 'updated_at']);

        return response()->json([
            'data' => $announcements->map(fn (Announcement $announcement): array => [
                'id' => $announcement->id,
                'title' => $announcement->title,
                'body' => $announcement->body,
                'severity' => $announcement->severity,
                'updated_at' => $announcement->updated_at?->toIso8601String(),
            ])->values(),
        ]);
    }
}
