<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAnnouncementRequest;
use App\Http\Requests\UpdateAnnouncementRequest;
use App\Models\Announcement;
use App\Models\Clinic;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AnnouncementController extends Controller
{
    private const CLINIC_TIMEZONE = 'Asia/Kuala_Lumpur';

    public function index(Request $request): View
    {
        $clinic = $this->currentClinic($request);
        $search = trim((string) $request->query('q', ''));
        $severity = (string) $request->query('severity', 'all');
        $status = (string) $request->query('status', 'all');
        $now = now();

        $announcements = Announcement::query()
            ->where('clinic_id', $clinic->id)
            ->with('creator:id,name,role')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $subQuery) use ($search): void {
                    $subQuery->where('title', 'like', "%{$search}%")
                        ->orWhere('body', 'like', "%{$search}%");
                });
            })
            ->when(in_array($severity, Announcement::SEVERITIES, true), function (Builder $query) use ($severity): void {
                $query->where('severity', $severity);
            })
            ->when($status !== 'all', function (Builder $query) use ($status, $now): void {
                match ($status) {
                    'active' => $query->currentlyActive(),
                    'inactive' => $query->where('is_active', false),
                    'scheduled' => $query
                        ->where('is_active', true)
                        ->whereNotNull('starts_at')
                        ->where('starts_at', '>', $now),
                    'expired' => $query
                        ->where('is_active', true)
                        ->where(function (Builder $subQuery) use ($now): void {
                            $subQuery->whereNull('starts_at')
                                ->orWhere('starts_at', '<=', $now);
                        })
                        ->whereNotNull('ends_at')
                        ->where('ends_at', '<', $now),
                    default => null,
                };
            })
            ->orderByRaw("CASE severity WHEN 'urgent' THEN 1 WHEN 'warning' THEN 2 WHEN 'info' THEN 3 ELSE 4 END")
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $baseClinicQuery = Announcement::query()->where('clinic_id', $clinic->id);

        $statusCounts = [
            'all' => (clone $baseClinicQuery)->count(),
            'active' => (clone $baseClinicQuery)->currentlyActive()->count(),
            'scheduled' => (clone $baseClinicQuery)
                ->where('is_active', true)
                ->whereNotNull('starts_at')
                ->where('starts_at', '>', $now)
                ->count(),
            'expired' => (clone $baseClinicQuery)
                ->where('is_active', true)
                ->where(function (Builder $subQuery) use ($now): void {
                    $subQuery->whereNull('starts_at')
                        ->orWhere('starts_at', '<=', $now);
                })
                ->whereNotNull('ends_at')
                ->where('ends_at', '<', $now)
                ->count(),
            'inactive' => (clone $baseClinicQuery)->where('is_active', false)->count(),
        ];

        return view('staff.announcements.index', [
            'clinic' => $clinic,
            'announcements' => $announcements,
            'search' => $search,
            'severity' => $severity,
            'status' => $status,
            'statusCounts' => $statusCounts,
            'timezone' => self::CLINIC_TIMEZONE,
        ]);
    }

    public function create(Request $request): View
    {
        return view('staff.announcements.create', [
            'clinic' => $this->currentClinic($request),
            'timezone' => self::CLINIC_TIMEZONE,
        ]);
    }

    public function store(StoreAnnouncementRequest $request): RedirectResponse
    {
        $clinic = $this->currentClinic($request);
        $validated = $request->validated();

        Announcement::query()->create([
            'clinic_id' => $clinic->id,
            'created_by_user_id' => $request->user()->id,
            'title' => $validated['title'],
            'body' => $validated['body'],
            'severity' => $validated['severity'],
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            'starts_at' => $this->parseToUtc($validated['starts_at'] ?? null),
            'ends_at' => $this->parseToUtc($validated['ends_at'] ?? null),
        ]);

        return redirect()
            ->route('announcements.index')
            ->with('status', 'Announcement created successfully.');
    }

    public function edit(Request $request, Announcement $announcement): View
    {
        $clinic = $this->currentClinic($request);
        $this->ensureBelongsToClinic($announcement, $clinic);

        return view('staff.announcements.edit', [
            'clinic' => $clinic,
            'announcement' => $announcement,
            'timezone' => self::CLINIC_TIMEZONE,
        ]);
    }

    public function update(UpdateAnnouncementRequest $request, Announcement $announcement): RedirectResponse
    {
        $clinic = $this->currentClinic($request);
        $this->ensureBelongsToClinic($announcement, $clinic);

        $validated = $request->validated();

        $announcement->update([
            'title' => $validated['title'],
            'body' => $validated['body'],
            'severity' => $validated['severity'],
            'is_active' => $request->has('is_active')
                ? $request->boolean('is_active')
                : $announcement->is_active,
            'starts_at' => $this->parseToUtc($validated['starts_at'] ?? null),
            'ends_at' => $this->parseToUtc($validated['ends_at'] ?? null),
        ]);

        return redirect()
            ->route('announcements.index')
            ->with('status', 'Announcement updated successfully.');
    }

    public function destroy(Request $request, Announcement $announcement): RedirectResponse
    {
        $clinic = $this->currentClinic($request);
        $this->ensureBelongsToClinic($announcement, $clinic);

        $announcement->delete();

        return redirect()
            ->route('announcements.index')
            ->with('status', 'Announcement deleted.');
    }

    public function toggle(Request $request, Announcement $announcement): RedirectResponse
    {
        $clinic = $this->currentClinic($request);
        $this->ensureBelongsToClinic($announcement, $clinic);

        $announcement->is_active = ! $announcement->is_active;
        $announcement->save();

        return redirect()
            ->route('announcements.index')
            ->with('status', $announcement->is_active ? 'Announcement activated.' : 'Announcement deactivated.');
    }

    private function currentClinic(Request $request): Clinic
    {
        $clinic = $request->user()?->clinic;

        if ($clinic === null) {
            abort(403, 'Your account is not assigned to a clinic.');
        }

        return $clinic;
    }

    private function ensureBelongsToClinic(Announcement $announcement, Clinic $clinic): void
    {
        if ($announcement->clinic_id !== $clinic->id) {
            abort(403, 'You cannot manage announcements for another clinic.');
        }
    }

    private function parseToUtc(?string $value): ?Carbon
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return Carbon::parse($value, self::CLINIC_TIMEZONE)->utc();
    }
}
