<?php

namespace App\Http\Controllers;

use App\Enums\TicketState;
use App\Http\Requests\StoreConsultationRoomRequest;
use App\Http\Requests\UpdateClinicSettingsRequest;
use App\Http\Requests\UpdateConsultationRoomRequest;
use App\Models\Clinic;
use App\Models\ConsultationRoom;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminSettingsController extends Controller
{
    public function index(Request $request): View
    {
        $clinic = $this->currentClinic($request);

        return view('staff.settings', [
            'clinic' => $clinic,
            'rooms' => $clinic->rooms()
                ->withExists([
                    'tickets as has_engaged_ticket' => fn ($query) => $query->where('state', TicketState::Engaged->value),
                ])
                ->orderBy('room_number')
                ->get(),
            'staff' => User::query()
                ->where('clinic_id', $clinic->id)
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'role', 'created_at']),
        ]);
    }

    public function updateClinic(UpdateClinicSettingsRequest $request): RedirectResponse
    {
        $clinic = $this->currentClinic($request);

        $clinic->update($request->validated());

        return redirect()
            ->route('admin.settings')
            ->with('status', 'Clinic and geofence settings updated successfully.');
    }

    public function storeRoom(StoreConsultationRoomRequest $request): RedirectResponse
    {
        $clinic = $this->currentClinic($request);

        $room = ConsultationRoom::query()->create([
            'clinic_id' => $clinic->id,
            'room_number' => $request->validated('room_number'),
            'status' => 'available',
        ]);

        return redirect()
            ->route('admin.settings')
            ->with('status', "{$room->room_number} added successfully.");
    }

    public function updateRoom(UpdateConsultationRoomRequest $request, ConsultationRoom $room): RedirectResponse
    {
        $clinic = $this->currentClinic($request);
        $this->ensureRoomBelongsToClinic($room, $clinic);

        $room->update([
            'room_number' => $request->validated('room_number'),
        ]);

        return redirect()
            ->route('admin.settings')
            ->with('status', "Consultation room updated to {$room->room_number}.");
    }

    public function destroyRoom(Request $request, ConsultationRoom $room): RedirectResponse
    {
        $clinic = $this->currentClinic($request);
        $this->ensureRoomBelongsToClinic($room, $clinic);

        $hasEngagedTicket = $room->tickets()
            ->where('state', TicketState::Engaged->value)
            ->exists();

        if ($room->status === 'occupied' || $hasEngagedTicket) {
            return redirect()
                ->route('admin.settings')
                ->with('error', "Cannot delete {$room->room_number} while a consultation is in progress.");
        }

        $roomNumber = $room->room_number;
        $room->delete();

        return redirect()
            ->route('admin.settings')
            ->with('status', "{$roomNumber} deleted.");
    }

    private function currentClinic(Request $request): Clinic
    {
        $clinic = $request->user()?->clinic;

        if ($clinic === null) {
            abort(403, 'Your account is not assigned to a clinic.');
        }

        return $clinic;
    }

    private function ensureRoomBelongsToClinic(ConsultationRoom $room, Clinic $clinic): void
    {
        if ($room->clinic_id !== $clinic->id) {
            abort(403, 'You cannot manage consultation rooms for another clinic.');
        }
    }
}
