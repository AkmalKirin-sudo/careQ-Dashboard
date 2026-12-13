<x-app-layout>
    <x-slot name="header">
        <div class="w-full flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-widest text-careq-500">{{ now()->translatedFormat('l, d F Y') }}</p>
                <h2 class="mt-1 font-extrabold text-3xl text-careq-900 leading-tight">
                    {{ __('Live Clinic Queue') }}
                </h2>
                <p class="mt-1.5 text-sm text-gray-500 flex items-center gap-2">
                    {{ $clinic->name }}
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-careq-100 px-2.5 py-1">
                        <span id="ws-status" class="inline-flex h-2 w-2 rounded-full bg-red-500"></span>
                        <span id="ws-status-text" class="text-xs font-semibold text-careq-900">Connecting…</span>
                    </span>
                </p>
            </div>
            <div class="flex flex-col sm:items-end gap-1.5">
                <div class="flex flex-wrap items-center justify-end gap-2">
                    <button type="button"
                            data-action="walk-in"
                            class="inline-flex items-center justify-center gap-2 rounded-full bg-careq-100 px-5 py-3 text-sm font-bold text-careq-900 ring-1 ring-careq-200 hover:bg-careq-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-careq-900 focus-visible:ring-offset-2 transition">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2m9-13a4 4 0 11-8 0 4 4 0 018 0zm6 4v6m3-3h-6"/>
                        </svg>
                        Register Walk-in Patient (Counter)
                    </button>
                    <button type="button"
                            data-action="simulate"
                            class="inline-flex items-center justify-center gap-2 rounded-full bg-careq-900 px-6 py-3 text-sm font-semibold text-white shadow-sm shadow-careq-900/30 hover:bg-careq-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-careq-900 focus-visible:ring-offset-2 transition">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                        </svg>
                        Simulate Incoming Patient (5 km Verified)
                    </button>
                </div>
                <p class="text-xs text-gray-400">
                    Last updated <span id="last-updated" class="font-medium tabular-nums text-gray-500">—</span>
                </p>
            </div>
        </div>
    </x-slot>

    <div class="py-10 px-4 sm:px-6 lg:px-8"
         x-data="careqTabs()"
         data-endpoint="{{ route('dashboard.data') }}"
         data-clinic="{{ $clinic->id }}"
         data-clinic-lat="{{ $clinic->latitude }}"
         data-clinic-lon="{{ $clinic->longitude }}"
         data-role="{{ auth()->user()->role->value }}"
         data-moh-target="{{ $mohTarget }}"
         data-summary='{{ json_encode($summary) }}'
         data-analytics='{{ json_encode($analytics) }}'
         data-rooms='{{ json_encode($clinic->rooms()->orderBy('room_number')->get(['id', 'room_number'])) }}'
         data-tickets='{{ json_encode($tickets->map(fn ($t) => [
             'id' => $t->id,
             'uuid' => $t->uuid,
             'ticket_number' => $t->ticket_number,
             'patient_name' => $t->patient?->full_name,
             'patient_name' => $t->patient_name,
             'state' => $t->state?->value,
             'room_number' => $t->room_number,
             'scheduled_at' => $t->scheduled_at?->toIso8601String(),
             'checked_in_at' => $t->checked_in_at?->toIso8601String(),
             'engaged_at' => $t->engaged_at?->toIso8601String(),
             'outer_geofence_verified' => $t->outer_geofence_verified,
             'inner_geofence_verified' => $t->inner_geofence_verified,
         ])) }}'>

        {{-- KPI summary cards --}}
        <section aria-label="Queue summary" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-7 gap-4 mb-12">
            @foreach (['scheduled', 'waiting', 'engaged', 'completed', 'missed'] as $state)
                <div class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-100 p-5">
                    <div class="flex items-center gap-2">
                        <span class="h-2 w-2 rounded-full bg-{{ ['scheduled' => 'blue-500', 'waiting' => 'amber-500', 'engaged' => 'violet-500', 'completed' => 'emerald-500', 'missed' => 'rose-500'][$state] }}"></span>
                        <div class="text-xs font-semibold uppercase tracking-wider text-gray-500">{{ ucfirst($state) }}</div>
                    </div>
                    <div data-counter="{{ $state }}" class="mt-2 text-3xl font-extrabold tabular-nums text-careq-900">{{ $summary[$state] ?? 0 }}</div>
                </div>
            @endforeach
            <div class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-100 p-5">
                <div class="flex items-center gap-2">
                    <span class="h-2 w-2 rounded-full bg-gray-300"></span>
                    <div class="text-xs font-semibold uppercase tracking-wider text-gray-500">Mean Wait</div>
                </div>
                <div data-counter="mean_wait" class="mt-2 text-3xl font-extrabold tabular-nums text-careq-900">—</div>
                <div class="mt-1 text-[11px] text-gray-400">MOH target ≤ {{ $mohTarget }} min</div>
            </div>
            <div class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-100 p-5">
                <div class="flex items-center gap-2">
                    <span class="h-2 w-2 rounded-full bg-gray-300"></span>
                    <div class="text-xs font-semibold uppercase tracking-wider text-gray-500">No-Show</div>
                </div>
                <div data-counter="no_show_ratio" class="mt-2 text-3xl font-extrabold tabular-nums text-careq-900">—</div>
            </div>
        </section>

        {{-- 5-state queue control panel --}}
        <section aria-label="Queue control" class="mb-12">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-bold text-careq-900">Queue Control</h3>
            </div>
            <div class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-100 overflow-hidden">
                <div class="border-b border-gray-100 flex flex-wrap gap-2 px-4 pt-3" role="tablist">
                    @foreach ([
                        'scheduled' => ['Off-Site', 'blue-500'],
                        'waiting' => ['On-Site Ready', 'amber-500'],
                        'engaged' => ['In Consultation', 'violet-500'],
                        'completed' => ['Completed', 'emerald-500'],
                        'missed' => ['Missed', 'rose-500'],
                    ] as $state => [$label, $dot])
                        <button type="button" role="tab" :aria-selected="tab === '{{ $state }}'"
                                @click="tab = '{{ $state }}'"
                                :class="tab === '{{ $state }}'
                                    ? 'bg-careq-900 text-white shadow-sm'
                                    : 'bg-careq-100 text-careq-900 hover:bg-careq-200'"
                                class="flex items-center gap-2 rounded-full mb-2 px-4 py-2 text-sm font-medium transition">
                            <span class="h-2 w-2 rounded-full bg-{{ $dot }}"></span>
                            {{ $label }}
                            <span data-tab-count="{{ $state }}"
                                  :class="tab === '{{ $state }}' ? 'bg-white/25 text-white' : 'bg-white text-careq-900'"
                                  class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-bold tabular-nums">
                                0
                            </span>
                        </button>
                    @endforeach
                </div>

                @foreach (['scheduled', 'waiting', 'engaged', 'completed', 'missed'] as $state)
                    <div x-show="tab === '{{ $state }}'" class="p-4 sm:p-6">
                        <div class="relative mb-4 max-w-xs">
                            <svg class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 h-4 w-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z"/>
                            </svg>
                            <input data-ticket-search="{{ $state }}" type="search"
                                   placeholder="{{ __('Search ticket or patient…') }}"
                                   aria-label="{{ __('Search') }} {{ $state }} tickets"
                                   class="w-full rounded-full border-gray-200 bg-white pl-10 pr-4 py-2.5 text-sm text-gray-900 placeholder-gray-400 shadow-sm focus:border-careq-500 focus:ring-careq-500/25 focus:outline-none">
                        </div>
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-sm">
                                <thead>
                                    <tr class="text-left text-[11px] font-semibold uppercase tracking-wider text-gray-400">
                                        <th class="py-2 pr-4 pl-1">Ticket</th>
                                        <th class="py-2 pr-4">Patient</th>
                                        <th class="py-2 pr-4">Time</th>
                                        <th class="py-2 pr-4">Geofence</th>
                                        <th class="py-2 pr-4">Room</th>
                                        <th class="py-2 pr-1 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody data-ticket-table="{{ $state }}" class="divide-y divide-gray-50"></tbody>
                            </table>
                            <p data-empty-note="{{ $state }}" class="hidden py-12 text-center text-sm text-gray-400">
                                No {{ $state }} tickets right now.
                            </p>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Operational analytics --}}
        <section aria-label="Operational analytics">
            <h3 class="mb-4 text-lg font-bold text-careq-900">Operational Analytics</h3>
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <div class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-100 p-6">
                    <h4 class="text-sm font-semibold text-gray-700 mb-4">Hourly Patient Arrivals</h4>
                    <div class="relative h-60">
                        <canvas id="arrivals-chart"></canvas>
                    </div>
                </div>
                <div class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-100 p-6">
                    <h4 class="text-sm font-semibold text-gray-700 mb-4">Live Queue Composition</h4>
                    <div class="relative h-60">
                        <canvas id="composition-chart"></canvas>
                    </div>
                </div>
                <div class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-100 p-6">
                    <h4 class="text-sm font-semibold text-gray-700 mb-4">
                        Mean Waiting Time vs {{ $mohTarget }}-min MOH Target
                    </h4>
                    <div class="relative h-60">
                        <canvas id="wait-time-chart"></canvas>
                    </div>
                </div>
            </div>
        </section>

        <div id="careq-toast" class="fixed bottom-6 right-6 z-50 space-y-2"></div>
    </div>

    <script>
        function careqTabs() {
            return { tab: 'scheduled' };
        }
    </script>

    @vite(['resources/js/dashboard.js'])
</x-app-layout>
