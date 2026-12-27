<x-app-layout>
    <x-slot name="header">
        <div class="w-full flex items-center gap-4 min-w-0">
            <div class="min-w-0">
                <h1 class="truncate text-xl sm:text-2xl font-bold leading-tight tracking-[-0.01em] text-[var(--ink-900)]">
                    {{ __('Clinic Settings & Administration') }}
                </h1>
                <p class="mt-0.5 text-sm text-[var(--slate-500)]">{{ $clinic->name }} · {{ __('Clinic configuration & consultation rooms') }}</p>
            </div>
        </div>
    </x-slot>

    <div class="space-y-5"
         x-data="{
             editingRoomId: @js(old('_editing_room_id') ? (int) old('_editing_room_id') : null),
             deleteRoomUrl: null,
             deleteRoomName: ''
         }">

        {{-- Flash status / error banners --}}
        @if (session('status'))
            <div class="rounded-[16px] bg-[var(--teal-50)] border border-[#C9EDE4] px-4 py-3 text-sm font-semibold text-[var(--teal-700)] flex items-center gap-2" role="status">
                <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span>{{ session('status') }}</span>
            </div>
        @endif

        @if (session('error'))
            <div class="rounded-[16px] bg-[#FDECEB] border border-[#F87171]/40 px-4 py-3 text-sm font-semibold text-[#B91C1C] flex items-center gap-2" role="alert">
                <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                </svg>
                <span>{{ session('error') }}</span>
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">

            {{-- Clinic & geofence configuration (editable) --}}
            <section class="bg-white rounded-[20px] border border-[var(--border-hairline)] shadow-card p-5">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-semibold text-[var(--ink-900)]">{{ __('Clinic & Geofence') }}</h2>
                        <p class="mt-0.5 text-xs text-[var(--slate-500)]">{{ __('Updates apply immediately to geofence verification and queue estimates.') }}</p>
                    </div>
                </div>

                <form method="POST" action="{{ route('admin.settings.clinic.update') }}" class="mt-4 space-y-4">
                    @csrf
                    @method('PUT')

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="sm:col-span-2">
                            <label for="clinic-name" class="block text-[11px] font-semibold uppercase tracking-wider text-[var(--slate-500)]">
                                {{ __('Clinic name') }} <span class="text-[#B91C1C]">*</span>
                            </label>
                            <input id="clinic-name" name="name" type="text" maxlength="120" required
                                   value="{{ old('name', $clinic->name) }}"
                                   class="mt-1 block w-full h-11 rounded-full border border-transparent bg-[var(--surface-subtle)] px-4 text-sm text-[var(--ink-900)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition">
                            <x-input-error :messages="$errors->get('name')" class="mt-1" />
                        </div>

                        <div>
                            <label for="clinic-code" class="block text-[11px] font-semibold uppercase tracking-wider text-[var(--slate-500)]">
                                {{ __('Clinic code') }} <span class="text-[#B91C1C]">*</span>
                            </label>
                            <input id="clinic-code" name="code" type="text" maxlength="20" required
                                   value="{{ old('code', $clinic->code) }}"
                                   class="mt-1 block w-full h-11 rounded-full border border-transparent bg-[var(--surface-subtle)] px-4 text-sm font-semibold uppercase text-[var(--ink-900)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition">
                            <x-input-error :messages="$errors->get('code')" class="mt-1" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="clinic-latitude" class="block text-[11px] font-semibold uppercase tracking-wider text-[var(--slate-500)]">
                                {{ __('Latitude') }} <span class="text-[#B91C1C]">*</span>
                            </label>
                            <input id="clinic-latitude" name="latitude" type="number" step="0.0000001" min="-90" max="90" required
                                   value="{{ old('latitude', $clinic->latitude) }}"
                                   class="mt-1 block w-full h-11 rounded-full border border-transparent bg-[var(--surface-subtle)] px-4 text-sm tabular-nums text-[var(--ink-900)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition">
                            <x-input-error :messages="$errors->get('latitude')" class="mt-1" />
                        </div>

                        <div>
                            <label for="clinic-longitude" class="block text-[11px] font-semibold uppercase tracking-wider text-[var(--slate-500)]">
                                {{ __('Longitude') }} <span class="text-[#B91C1C]">*</span>
                            </label>
                            <input id="clinic-longitude" name="longitude" type="number" step="0.0000001" min="-180" max="180" required
                                   value="{{ old('longitude', $clinic->longitude) }}"
                                   class="mt-1 block w-full h-11 rounded-full border border-transparent bg-[var(--surface-subtle)] px-4 text-sm tabular-nums text-[var(--ink-900)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition">
                            <x-input-error :messages="$errors->get('longitude')" class="mt-1" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label for="outer-radius" class="block text-[11px] font-semibold uppercase tracking-wider text-[var(--slate-500)]">
                                {{ __('Outer radius (m)') }} <span class="text-[#B91C1C]">*</span>
                            </label>
                            <input id="outer-radius" name="outer_radius_m" type="number" min="200" max="50000" step="50" required
                                   value="{{ old('outer_radius_m', $clinic->outer_radius_m) }}"
                                   class="mt-1 block w-full h-11 rounded-full border border-transparent bg-[var(--surface-subtle)] px-4 text-sm tabular-nums text-[var(--ink-900)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition">
                            <p class="mt-1 text-[11px] text-[var(--slate-500)] tabular-nums">{{ __('Currently') }} {{ number_format($clinic->outer_radius_m / 1000, 1) }} km</p>
                            <x-input-error :messages="$errors->get('outer_radius_m')" class="mt-1" />
                        </div>

                        <div>
                            <label for="inner-radius" class="block text-[11px] font-semibold uppercase tracking-wider text-[var(--slate-500)]">
                                {{ __('Inner radius (m)') }} <span class="text-[#B91C1C]">*</span>
                            </label>
                            <input id="inner-radius" name="inner_radius_m" type="number" min="20" max="5000" step="10" required
                                   value="{{ old('inner_radius_m', $clinic->inner_radius_m) }}"
                                   class="mt-1 block w-full h-11 rounded-full border border-transparent bg-[var(--surface-subtle)] px-4 text-sm tabular-nums text-[var(--ink-900)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition">
                            <p class="mt-1 text-[11px] text-[var(--slate-500)] tabular-nums">{{ __('Check-in zone') }}</p>
                            <x-input-error :messages="$errors->get('inner_radius_m')" class="mt-1" />
                        </div>

                        <div>
                            <label for="moh-target" class="block text-[11px] font-semibold uppercase tracking-wider text-[var(--slate-500)]">
                                {{ __('MOH target (min)') }} <span class="text-[#B91C1C]">*</span>
                            </label>
                            <input id="moh-target" name="moh_wait_target_mins" type="number" min="5" max="240" required
                                   value="{{ old('moh_wait_target_mins', $clinic->moh_wait_target_mins) }}"
                                   class="mt-1 block w-full h-11 rounded-full border border-transparent bg-[var(--surface-subtle)] px-4 text-sm tabular-nums text-[var(--ink-900)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition">
                            <p class="mt-1 text-[11px] text-[var(--slate-500)]">{{ __('Wait KPI benchmark') }}</p>
                            <x-input-error :messages="$errors->get('moh_wait_target_mins')" class="mt-1" />
                        </div>
                    </div>

                    <div class="pt-2 flex items-center justify-end border-t border-[var(--border-hairline)]">
                        <button type="submit"
                                class="inline-flex items-center justify-center rounded-full bg-[var(--ink-900)] hover:bg-[var(--ink-800)] px-6 h-10 text-sm font-semibold text-white transition">
                            {{ __('Save Clinic Settings') }}
                        </button>
                    </div>
                </form>
            </section>

            {{-- Consultation rooms (add, edit, delete) --}}
            <section class="bg-white rounded-[20px] border border-[var(--border-hairline)] shadow-card p-5 flex flex-col">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-semibold text-[var(--ink-900)]">{{ __('Consultation Rooms') }}</h2>
                        <p class="mt-0.5 text-xs text-[var(--slate-500)]">{{ __('Add, rename, or remove available consultation rooms.') }}</p>
                    </div>
                    <span class="inline-flex items-center rounded-full bg-[var(--surface-subtle)] px-3 py-1 text-xs font-bold text-[var(--ink-900)] tabular-nums">
                        {{ $rooms->count() }} {{ $rooms->count() === 1 ? __('room') : __('rooms') }}
                    </span>
                </div>

                {{-- Add new room form --}}
                <form method="POST" action="{{ route('admin.rooms.store') }}" class="mt-4 flex items-start gap-2">
                    @csrf
                    <div class="flex-1 min-w-0">
                        <label for="new-room-number" class="sr-only">{{ __('New room name') }}</label>
                        <input id="new-room-number" name="room_number" type="text" maxlength="20" required
                               value="{{ old('_editing_room_id') ? '' : old('room_number') }}"
                               placeholder="{{ __('Add room (e.g. Room 5)') }}"
                               class="block w-full h-10 rounded-full border border-transparent bg-[var(--surface-subtle)] px-4 text-sm text-[var(--ink-900)] placeholder-[var(--slate-500)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition">
                        @if (! old('_editing_room_id'))
                            <x-input-error :messages="$errors->get('room_number')" class="mt-1" />
                        @endif
                    </div>
                    <button type="submit"
                            class="shrink-0 inline-flex items-center justify-center gap-1.5 rounded-full bg-[var(--teal-700)] hover:bg-[#0B5F58] px-4 h-10 text-sm font-semibold text-white transition">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                        </svg>
                        {{ __('Add Room') }}
                    </button>
                </form>

                {{-- Room rows --}}
                <div class="mt-4 flex flex-col gap-2 flex-1">
                    @forelse ($rooms as $room)
                        @php
                            $isOccupied = $room->status === 'occupied' || (bool) ($room->has_engaged_ticket ?? false);
                        @endphp
                        <div class="rounded-[14px] px-3.5 py-2.5 transition
                                    {{ $isOccupied ? 'bg-[var(--surface-obsidian)] text-white' : 'bg-[var(--teal-50)] text-[var(--teal-700)]' }}">
                            {{-- Display mode --}}
                            <div x-show="editingRoomId !== {{ $room->id }}" class="flex items-center justify-between gap-3">
                                <span class="flex items-center gap-2 text-sm font-semibold min-w-0">
                                    <span class="h-2 w-2 shrink-0 rounded-full {{ $isOccupied ? 'bg-[#34D399]' : 'bg-[var(--teal-500)]' }}"></span>
                                    <span class="truncate">{{ $room->room_number }}</span>
                                    <span class="text-[11px] font-medium {{ $isOccupied ? 'text-white/75' : 'text-[var(--teal-700)]/75' }}">
                                        · {{ $isOccupied ? __('Occupied') : __('Available') }}
                                    </span>
                                </span>

                                <div class="flex items-center gap-1.5 shrink-0">
                                    <button type="button"
                                            @click="editingRoomId = {{ $room->id }}"
                                            class="inline-flex items-center rounded-full px-3 h-7 text-xs font-semibold transition
                                                   {{ $isOccupied ? 'bg-white/15 text-white hover:bg-white/25' : 'bg-white/80 text-[var(--ink-900)] hover:bg-white' }}">
                                        {{ __('Edit') }}
                                    </button>
                                    @if ($isOccupied)
                                        <button type="button"
                                                disabled
                                                title="{{ __('Cannot delete a room while a consultation is in progress') }}"
                                                class="inline-flex items-center rounded-full px-3 h-7 text-xs font-semibold bg-white/10 text-white/40 cursor-not-allowed">
                                            {{ __('Delete') }}
                                        </button>
                                    @else
                                        <button type="button"
                                                @click="deleteRoomUrl = '{{ route('admin.rooms.destroy', $room) }}'; deleteRoomName = @js($room->room_number)"
                                                class="inline-flex items-center rounded-full px-3 h-7 text-xs font-semibold bg-[#FDECEB] text-[#B91C1C] hover:bg-[#FAC9C6] transition">
                                            {{ __('Delete') }}
                                        </button>
                                    @endif
                                </div>
                            </div>

                            {{-- Inline edit mode --}}
                            <form x-show="editingRoomId === {{ $room->id }}"
                                  x-cloak
                                  method="POST"
                                  action="{{ route('admin.rooms.update', $room) }}"
                                  class="flex flex-wrap items-center gap-2">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="_editing_room_id" value="{{ $room->id }}">
                                <label for="edit-room-{{ $room->id }}" class="sr-only">{{ __('Room name') }}</label>
                                <input id="edit-room-{{ $room->id }}"
                                       name="room_number"
                                       type="text"
                                       maxlength="20"
                                       required
                                       value="{{ (int) old('_editing_room_id') === $room->id ? old('room_number') : $room->room_number }}"
                                       class="flex-1 min-w-[140px] h-8 rounded-full border border-[var(--border-strong)] bg-white px-3 text-sm text-[var(--ink-900)] focus:outline-none">
                                <button type="submit"
                                        class="inline-flex items-center rounded-full bg-[var(--ink-900)] hover:bg-[var(--ink-800)] px-3.5 h-8 text-xs font-semibold text-white transition">
                                    {{ __('Save') }}
                                </button>
                                <button type="button"
                                        @click="editingRoomId = null"
                                        class="inline-flex items-center rounded-full px-3 h-8 text-xs font-semibold transition
                                               {{ $isOccupied ? 'bg-white/15 text-white hover:bg-white/25' : 'bg-white text-[var(--slate-600)] hover:bg-[var(--surface-subtle)]' }}">
                                    {{ __('Cancel') }}
                                </button>
                                @if ((int) old('_editing_room_id') === $room->id)
                                    <div class="w-full">
                                        <x-input-error :messages="$errors->get('room_number')" class="mt-1" />
                                    </div>
                                @endif
                            </form>
                        </div>
                    @empty
                        <p class="py-6 text-center text-sm text-[var(--slate-500)]">
                            {{ __('No consultation rooms configured yet. Add your first room above.') }}
                        </p>
                    @endforelse
                </div>

                <p class="mt-4 text-xs text-[var(--slate-500)] leading-relaxed">
                    {{ __('Room occupancy follows the FSM: a room is busy while a consultation is engaged and frees automatically when the session completes. Occupied rooms cannot be deleted.') }}
                </p>
            </section>

            {{-- Staff accounts --}}
            <section class="bg-white rounded-[20px] border border-[var(--border-hairline)] shadow-card p-5 lg:col-span-2">
                <h2 class="text-base font-semibold text-[var(--ink-900)]">{{ __('Staff & Doctor Accounts') }}</h2>
                <div class="mt-3 overflow-x-auto">
                    <table class="min-w-full text-sm border-separate border-spacing-y-1.5">
                        <thead>
                            <tr class="text-left text-[11px] font-semibold text-[var(--slate-500)]">
                                <th class="py-2 pr-4 font-semibold">{{ __('Name') }}</th>
                                <th class="py-2 pr-4 font-semibold">{{ __('Email') }}</th>
                                <th class="py-2 pr-4 font-semibold">{{ __('Role') }}</th>
                                <th class="py-2 pr-1 font-semibold">{{ __('Joined') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($staff as $member)
                                <tr>
                                    <td class="py-1.5 pr-4">
                                        <div class="flex items-center rounded-[16px] border border-[var(--border-hairline)] bg-white px-3.5 h-11 font-medium text-[var(--ink-900)]">{{ $member->name }}</div>
                                    </td>
                                    <td class="py-1.5 pr-4">
                                        <div class="flex items-center rounded-[16px] border border-[var(--border-hairline)] border-l-0 rounded-l-none bg-white px-3.5 h-11 text-[var(--slate-500)]">{{ $member->email }}</div>
                                    </td>
                                    <td class="py-1.5 pr-4">
                                        <div class="flex items-center rounded-[16px] border border-[var(--border-hairline)] border-l-0 rounded-l-none bg-white px-3.5 h-11">
                                            <span class="inline-flex h-6 items-center rounded-full px-2.5 text-[11px] font-semibold
                                                         {{ $member->role->value === 'admin' ? 'bg-[#E8F4FD] text-[#1D6FA5]' : 'bg-[#E3F8F2] text-[#0F766E]' }}">
                                                {{ ucfirst($member->role->value) }}
                                            </span>
                                        </div>
                                    </td>
                                    <td class="py-1.5 pr-1">
                                        <div class="flex items-center rounded-[16px] border border-[var(--border-hairline)] border-l-0 rounded-l-none bg-white px-3.5 h-11 tabular-nums text-sm text-[var(--slate-500)]">{{ $member->created_at?->format('d M Y') }}</div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        {{-- Accessible delete room confirmation modal --}}
        <div x-show="deleteRoomUrl !== null"
             x-cloak
             @keydown.escape.window="deleteRoomUrl = null"
             class="fixed inset-0 z-[60]"
             role="dialog"
             aria-modal="true"
             aria-labelledby="delete-room-title">
            <div class="absolute inset-0" style="background: rgba(24, 33, 45, 0.4);" @click="deleteRoomUrl = null"></div>
            <div class="relative min-h-full flex items-center justify-center p-4">
                <div class="w-full max-w-md rounded-[24px] bg-white p-6" style="box-shadow: var(--shadow-float);">
                    <h2 id="delete-room-title" class="text-lg font-bold text-[var(--ink-900)]">{{ __('Delete Consultation Room?') }}</h2>
                    <p class="mt-2 text-sm text-[var(--slate-500)]">
                        {{ __('Are you sure you want to remove') }}
                        <span class="font-semibold text-[var(--ink-900)]" x-text="deleteRoomName"></span>?
                        {{ __('Historical queue tickets remain preserved.') }}
                    </p>
                    <form method="POST" :action="deleteRoomUrl" class="mt-5 flex items-center justify-end gap-2">
                        @csrf
                        @method('DELETE')
                        <button type="button" @click="deleteRoomUrl = null"
                                class="rounded-full bg-[var(--surface-subtle)] hover:bg-[#E6F1EE] px-5 py-2.5 text-sm font-medium text-[var(--ink-900)] transition">
                            {{ __('Cancel') }}
                        </button>
                        <button type="submit"
                                class="rounded-full bg-[#B91C1C] hover:bg-[#991B1B] px-5 py-2.5 text-sm font-semibold text-white transition">
                            {{ __('Delete Room') }}
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
