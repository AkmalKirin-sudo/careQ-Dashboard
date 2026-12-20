<x-app-layout>
    <x-slot name="header">
        <div class="w-full flex items-center gap-4 min-w-0">
            <div class="min-w-0">
                <h1 class="truncate text-xl sm:text-2xl font-bold leading-tight tracking-[-0.01em] text-[var(--ink-900)]">
                    {{ __('Clinic Settings & Administration') }}
                </h1>
                <p class="mt-0.5 text-sm text-[var(--ink-500)]">{{ $clinic->name }} · {{ __('read-only configuration surface') }}</p>
            </div>
        </div>
    </x-slot>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">

        {{-- Clinic & geofence configuration --}}
        <section class="bg-white rounded-[20px] border border-[var(--border-hairline)] shadow-card p-5">
            <h2 class="text-base font-semibold text-[var(--ink-900)]">{{ __('Clinic & Geofence') }}</h2>
            <dl class="mt-3 divide-y divide-[var(--border-hairline)]">
                @foreach ([
                    __('Clinic name') => $clinic->name,
                    __('Clinic code') => $clinic->code,
                    __('Latitude') => $clinic->latitude,
                    __('Longitude') => $clinic->longitude,
                    __('Outer geofence radius') => number_format($clinic->outer_radius_m / 1000, 1) . ' km',
                    __('Inner check-in radius') => $clinic->inner_radius_m . ' m',
                    __('MOH wait target') => $clinic->moh_wait_target_mins . ' min',
                ] as $label => $value)
                    <div class="flex items-center justify-between gap-4 py-2.5">
                        <dt class="text-sm text-[var(--ink-500)]">{{ $label }}</dt>
                        <dd class="text-sm font-semibold text-[var(--ink-900)] tabular-nums">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
            <p class="mt-4 text-xs text-[var(--ink-500)] leading-relaxed">
                {{ __('Configuration is intentionally read-only in this build: changes are applied via the database seeder so live queue data and the FSM audit trail are never mutated from the UI.') }}
            </p>
        </section>

        {{-- Consultation rooms --}}
        <section class="bg-white rounded-[20px] border border-[var(--border-hairline)] shadow-card p-5">
            <h2 class="text-base font-semibold text-[var(--ink-900)]">{{ __('Consultation Rooms') }}</h2>
            <div class="mt-3 flex flex-col gap-2">
                @foreach ($rooms as $room)
                    <div class="flex items-center justify-between rounded-[14px] px-3.5 py-2.5
                                 {{ $room->status === 'occupied' ? 'bg-[var(--surface-obsidian)]' : 'bg-[var(--teal-50)]' }}">
                        <span class="flex items-center gap-2 text-sm font-semibold {{ $room->status === 'occupied' ? 'text-white' : 'text-[var(--teal-700)]' }}">
                            <span class="h-2 w-2 rounded-full {{ $room->status === 'occupied' ? 'bg-[#34D399]' : 'bg-[var(--teal-500)]' }}"></span>
                            {{ $room->room_number }}
                        </span>
                        <span class="text-xs {{ $room->status === 'occupied' ? 'text-white/85' : 'text-[var(--teal-700)]' }}">{{ ucfirst($room->status) }}</span>
                    </div>
                @endforeach
            </div>
            <p class="mt-4 text-xs text-[var(--ink-500)] leading-relaxed">
                {{ __('Room occupancy follows the FSM: a room is busy while a consultation is engaged and frees automatically when the session completes.') }}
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
                                    <div class="flex items-center rounded-[16px] border border-[var(--border-hairline)] border-l-0 rounded-l-none bg-white px-3.5 h-11 text-[var(--ink-500)]">{{ $member->email }}</div>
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
                                    <div class="flex items-center rounded-[16px] border border-[var(--border-hairline)] border-l-0 rounded-l-none bg-white px-3.5 h-11 tabular-nums text-sm text-[var(--ink-500)]">{{ $member->created_at?->format('d M Y') }}</div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-app-layout>
