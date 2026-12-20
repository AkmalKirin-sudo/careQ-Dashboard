<x-app-layout>
    <x-slot name="header">
        @php($klNow = now()->timezone('Asia/Kuala_Lumpur'))
        <div class="w-full flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-4 min-w-0">
            <div class="min-w-0">
                <h1 class="text-xl sm:text-2xl font-bold leading-tight tracking-[-0.01em] text-[var(--ink-900)] truncate">
                    {{ __('Good') }} {{ $klNow->hour < 12 ? 'Morning' : ($klNow->hour < 18 ? 'Afternoon' : 'Evening') }}, {{ $clinic->name }}
                </h1>
                <p class="mt-0.5 text-sm text-[var(--ink-500)] flex items-center gap-2 flex-wrap">
                    <span>{{ $klNow->translatedFormat('l, d F Y') }} · {{ $clinic->rooms()->count() }} {{ __('rooms open') }}</span>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-[var(--teal-50)] px-2.5 py-0.5 text-xs font-semibold text-[var(--teal-700)]">
                        <span id="ws-status" class="inline-flex h-2 w-2 rounded-full bg-red-500"></span>
                        <span id="ws-status-text">Connecting…</span>
                    </span>
                </p>
            </div>

            <span class="flex-1"></span>

            <div class="shrink-0 flex items-center gap-2">
                <button type="button"
                        data-action="walk-in"
                        class="inline-flex items-center justify-center gap-2 rounded-full bg-[var(--ink-900)] hover:bg-[var(--ink-800)] px-5 py-2.5 text-sm font-semibold text-white transition">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2m9-13a4 4 0 11-8 0 4 4 0 018 0zm6 4v6m3-3h-6"/>
                    </svg>
                    <span class="hidden sm:inline">{{ __('Register Walk-in Patient (Counter)') }}</span><span class="sm:hidden">{{ __('Walk-In') }}</span>
                </button>
                @if (config('app.demo_mode'))
                    <button type="button"
                            data-action="simulate"
                            title="{{ __('Simulate Incoming Patient (5 km Verified)') }}"
                            class="inline-flex items-center justify-center gap-2 rounded-full bg-[var(--surface-subtle)] hover:bg-[#E6F1EE] px-4 py-2.5 text-sm font-medium text-[var(--ink-900)] transition">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                        </svg>
                        <span class="hidden xl:inline">{{ __('Simulate Incoming Patient (5 km Verified)') }}</span>
                    </button>
                @endif
                <p class="hidden xl:block text-xs text-[var(--ink-500)] whitespace-nowrap">
                    {{ __('Updated') }} <span id="last-updated" class="font-medium tabular-nums">—</span>
                </p>
            </div>
        </div>
    </x-slot>

    <div id="queue-root"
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
             'state' => $t->state?->value,
             'source' => $t->source,
             'room_id' => $t->room_id,
             'room_number' => $t->room_number,
             'scheduled_at' => $t->scheduled_at?->toIso8601String(),
             'checked_in_at' => $t->checked_in_at?->toIso8601String(),
             'engaged_at' => $t->engaged_at?->toIso8601String(),
             'departure_alert_sent_at' => $t->departure_alert_sent_at?->toIso8601String(),
             'outer_geofence_verified' => $t->outer_geofence_verified,
             'inner_geofence_verified' => $t->inner_geofence_verified,
         ])) }}'>

        {{-- Bento grid: 12 columns, 20px gap (DESIGN.md §6.2) --}}
        <div class="grid grid-cols-1 xl:grid-cols-12 gap-5">

            {{-- Row 1 — Hero gradient card (8 cols, DESIGN.md §7.4) --}}
            <section aria-label="{{ __('Live queue throughput') }}"
                     class="xl:col-span-8 rounded-[22px] p-6 text-white flex flex-col justify-between min-h-[220px]"
                     style="background: var(--gradient-hero); box-shadow: var(--shadow-hero);">
                <div class="flex items-start justify-between gap-6">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-widest text-white/80">{{ __('Now serving') }}</p>
                        <p id="hero-ticket" class="mt-1 text-5xl font-extrabold tabular-nums leading-none">—</p>
                        <p id="hero-sub" class="mt-2 text-sm text-white/85">{{ __('No patient currently in consultation') }}</p>
                    </div>
                    <div class="flex gap-6 text-right">
                        <div>
                            <div id="hero-waiting" class="text-2xl font-bold tabular-nums leading-none">{{ $summary['waiting'] ?? 0 }}</div>
                            <div class="mt-1 text-[11px] font-semibold text-white/80">{{ __('Waiting') }}</div>
                        </div>
                        <div class="border-l border-white/25"></div>
                        <div>
                            <div id="hero-avg" class="text-2xl font-bold tabular-nums leading-none">—</div>
                            <div class="mt-1 text-[11px] font-semibold text-white/80">{{ __('Avg wait') }}</div>
                        </div>
                        <div class="border-l border-white/25"></div>
                        <div>
                            <div id="hero-served" class="text-2xl font-bold tabular-nums leading-none">{{ ($summary['completed'] ?? 0) + ($summary['engaged'] ?? 0) }}</div>
                            <div class="mt-1 text-[11px] font-semibold text-white/80">{{ __('Served today') }}</div>
                        </div>
                    </div>
                </div>
                <div class="relative h-20 mt-4">
                    <canvas id="hero-sparkline" aria-hidden="true"></canvas>
                </div>
            </section>

            {{-- Row 1 — MOH compliance ring card (4 cols, DESIGN.md §7.5) --}}
            <section aria-label="{{ __('MOH wait-time compliance') }}"
                     class="xl:col-span-4 bg-white rounded-[20px] border border-[var(--border-hairline)] p-5 flex flex-col min-h-[220px]">
                <h3 class="text-base font-semibold text-[var(--ink-900)]">{{ __('Mean Wait vs 60-min MOH Target') }}</h3>
                <div class="flex-1 flex items-center gap-5 mt-2">
                    <div class="relative h-[150px] w-[150px] shrink-0">
                        <canvas id="moh-ring"></canvas>
                        <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
                            <span id="moh-center" class="text-[28px] font-extrabold tabular-nums leading-none">—</span>
                            <span class="mt-1 text-[11px] font-semibold text-[var(--ink-500)]">{{ __('minutes') }}</span>
                        </div>
                    </div>
                    <div class="min-w-0">
                        <p id="moh-state" class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-semibold bg-[var(--teal-50)] text-[var(--teal-700)]">
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            {{ __('Good') }}
                        </p>
                        <p class="mt-3 text-sm text-[var(--ink-500)]">
                            {{ __('Mean wait') }} <span data-counter="mean_wait" class="font-bold tabular-nums text-[var(--ink-900)]">—</span>
                        </p>
                        <p class="mt-1 text-sm text-[var(--ink-500)]">{{ __('Target') }} ≤ {{ $mohTarget }} {{ __('min') }}</p>
                    </div>
                </div>
            </section>

            {{-- Row 2 — 5-state queue control panel (8 cols, DESIGN.md §7.6–7.7) --}}
            <section aria-label="{{ __('Queue control') }}" class="xl:col-span-8 bg-white rounded-[20px] border border-[var(--border-hairline)] overflow-hidden xl:min-h-[480px] flex flex-col">
                <div class="border-b border-[var(--border-hairline)] bg-[var(--surface-subtle)] px-4 pt-3 pb-3">
                    <div class="flex flex-wrap gap-2" role="tablist" aria-label="{{ __('Queue state filters') }}">
                        @foreach ([
                            'scheduled' => ['Off-Site', 'map-pin'],
                            'waiting' => ['On-Site Ready', 'clock'],
                            'engaged' => ['In Consultation', 'stethoscope'],
                            'completed' => ['Completed', 'circle-check'],
                            'missed' => ['Missed', 'user-x'],
                        ] as $state => [$label, $icon])
                            <button type="button" role="tab" :aria-selected="tab === '{{ $state }}'"
                                    @click="tab = '{{ $state }}'"
                                    :class="tab === '{{ $state }}'
                                        ? 'bg-[var(--ink-900)] text-white shadow-xs'
                                        : 'bg-[var(--surface-subtle)] text-[var(--slate-600)] hover:bg-[#E6F1EE]'"
                                    class="flex items-center gap-2 rounded-full px-4 h-10 text-sm font-semibold transition">
                                <span class="h-2 w-2 rounded-full" style="background: {{ ['waiting' => '#2AB3A6', 'engaged' => '#34D399', 'scheduled' => '#4A9EE5', 'completed' => '#94A3B8', 'missed' => '#F87171'][$state] }};"></span>
                                {{ __($label) }}
                                <span data-tab-count="{{ $state }}"
                                      :class="tab === '{{ $state }}' ? 'bg-white/25 text-white' : 'bg-white text-[var(--ink-900)]'"
                                      class="inline-flex items-center rounded-full h-5 min-w-5 px-1.5 text-[11px] font-bold tabular-nums">
                                    0
                                </span>
                            </button>
                        @endforeach
                    </div>
                </div>

                @foreach (['scheduled', 'waiting', 'engaged', 'completed', 'missed'] as $state)
                    <div x-show="tab === '{{ $state }}'" class="p-4 sm:p-5 flex-1">
                        <div class="relative mb-4 max-w-xs">
                            <svg class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 h-4 w-4 text-[var(--slate-400)]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z"/>
                            </svg>
                            <input data-ticket-search="{{ $state }}" type="search"
                                   placeholder="{{ __('Search ticket or patient…') }}"
                                   aria-label="{{ __('Search') }} {{ $state }} {{ __('tickets') }}"
                                   class="w-full rounded-full border border-transparent bg-[var(--surface-subtle)] pl-10 pr-4 h-10 text-sm text-[var(--ink-900)] placeholder-[var(--slate-500)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition">
                        </div>
                        <div class="overflow-x-auto">
                            <table class="min-w-full text-sm border-separate border-spacing-y-1.5">
                                <thead>
                                    <tr class="text-left text-[11px] font-semibold text-[var(--slate-500)]">
                                        <th class="py-2 pr-4 pl-1 font-semibold">{{ __('Ticket') }}</th>
                                        <th class="py-2 pr-4 font-semibold">{{ __('Patient') }}</th>
                                        <th class="py-2 pr-4 font-semibold">{{ __('Time') }}</th>
                                        <th class="py-2 pr-4 font-semibold">{{ __('Geofence') }}</th>
                                        <th class="py-2 pr-4 font-semibold">{{ __('Room') }}</th>
                                        <th class="py-2 pr-1 text-right font-semibold">{{ __('Actions') }}</th>
                                    </tr>
                                </thead>
                                <tbody data-ticket-table="{{ $state }}" class="space-y-2"></tbody>
                            </table>
                            <p data-empty-note="{{ $state }}" class="hidden py-12 text-center text-sm text-[var(--slate-500)]">
                                {{ __('No') }} {{ $state }} {{ __('patients right now.') }}
                            </p>
                        </div>
                    </div>
                @endforeach
            </section>

            {{-- Row 2 — Right context panel (4 cols, DESIGN.md §6.2) --}}
            <div class="xl:col-span-4 flex flex-col gap-5">
                {{-- Live 5-state composition doughnut --}}
                <section aria-label="{{ __('Live queue composition') }}"
                         class="bg-white rounded-[20px] border border-[var(--border-hairline)] p-5">
                    <h3 class="text-base font-semibold text-[var(--ink-900)]">{{ __('Live Queue Composition') }}</h3>
                    <div class="relative h-44 mt-2">
                        <canvas id="composition-chart"></canvas>
                        <div class="absolute inset-0 flex items-center justify-center pointer-events-none">
                            <div class="text-center">
                                <div id="composition-total" class="text-3xl font-extrabold tabular-nums leading-none">—</div>
                                <div class="text-[11px] font-semibold text-[var(--ink-500)]">{{ __('tickets') }}</div>
                            </div>
                        </div>
                    </div>
                    <div id="composition-legend" class="mt-3 flex flex-wrap gap-1.5 justify-center"></div>
                </section>

                {{-- Consultation room status pills (DESIGN.md §7.12) --}}
                <section aria-label="{{ __('Consultation rooms') }}"
                         class="bg-white rounded-[20px] border border-[var(--border-hairline)] p-5">
                    <h3 class="text-base font-semibold text-[var(--ink-900)]">{{ __('Consultation Rooms') }}</h3>
                    <div id="room-status" class="mt-3 flex flex-col gap-2"></div>
                </section>

                {{-- Audit log link card (DESIGN.md §7.13 footer) --}}
                <a href="{{ route('queue.logs') }}"
                   class="group bg-white rounded-[20px] border border-[var(--border-hairline)] p-5 flex items-center justify-between gap-3 hover:border-[var(--border-strong)] transition">
                    <div class="flex items-center gap-3 min-w-0">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[var(--surface-subtle)]">
                            <svg class="h-5 w-5" fill="none" stroke="var(--slate-600)" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14 3v5h5M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8l-5-5z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 13h6M9 17h4"/>
                            </svg>
                        </span>
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-[var(--ink-900)]">{{ __('Audit Logs') }}</p>
                            <p class="text-xs text-[var(--ink-500)] truncate">{{ __('Full FSM transition history') }}</p>
                        </div>
                    </div>
                    <svg class="h-5 w-5 shrink-0 text-[var(--slate-400)] group-hover:text-[var(--ink-900)] transition" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 17L17 7M8 7h9v9"/>
                    </svg>
                </a>
            </div>

            {{-- Row 3 — Analytics (DESIGN.md §8) --}}
            <section aria-label="{{ __('Operational analytics') }}" class="xl:col-span-8 grid grid-cols-1 lg:grid-cols-2 gap-5">
                <div class="bg-white rounded-[20px] border border-[var(--border-hairline)] p-5">
                    <h3 class="text-base font-semibold text-[var(--ink-900)]">{{ __('Hourly Patient Arrivals') }}</h3>
                    <div class="relative h-56 mt-2">
                        <canvas id="arrivals-chart"></canvas>
                    </div>
                </div>
                <div class="bg-white rounded-[20px] border border-[var(--border-hairline)] p-5">
                    <h3 class="text-base font-semibold text-[var(--ink-900)]">
                        {{ __('Mean Waiting Time vs') }} {{ $mohTarget }}-{{ __('min MOH Target') }}
                    </h3>
                    <div class="relative h-56 mt-2">
                        <canvas id="wait-time-chart"></canvas>
                    </div>
                </div>
            </section>

            {{-- Row 3 right — insight tiles (DESIGN.md §7.11) --}}
            <div class="xl:col-span-4 bg-white rounded-[20px] border border-[var(--border-hairline)] p-5">
                <h3 class="text-base font-semibold text-[var(--ink-900)]">{{ __('Today at a Glance') }}</h3>
                <div class="grid grid-cols-3 gap-3 mt-3">
                    <div class="rounded-[16px] p-4" style="background:#DDF5EE;">
                        <div class="text-[11px] font-semibold text-[var(--ink-900)]">{{ __('In room now') }}</div>
                        <div id="tile-engaged" class="mt-1 text-2xl font-bold tabular-nums text-[var(--ink-900)]">—</div>
                    </div>
                    <div class="rounded-[16px] p-4" style="background:#E9EEF1;">
                        <div class="text-[11px] font-semibold text-[var(--ink-900)]">{{ __('On-site') }}</div>
                        <div id="tile-waiting" class="mt-1 text-2xl font-bold tabular-nums text-[var(--ink-900)]">—</div>
                    </div>
                    <div class="rounded-[16px] p-4" style="background:#FBE3EE;">
                        <div class="text-[11px] font-semibold text-[var(--ink-900)]">{{ __('Missed') }}</div>
                        <div id="tile-missed" class="mt-1 text-2xl font-bold tabular-nums text-[var(--ink-900)]">—</div>
                    </div>
                </div>
                <p class="mt-4 text-xs text-[var(--ink-500)] leading-relaxed">
                    {{ __('Tickets are date-scoped: every morning the queue starts fresh, while full history stays in the audit log.') }}
                </p>
            </div>
        </div>

        <div id="careq-toast" class="fixed bottom-6 right-6 z-[70] space-y-2"></div>

        {{-- Accessible walk-in registration dialog (replaces window.prompt —
             review finding #3): proper dialog semantics, labelled fields,
             inline validation, focus management, Escape to close. --}}
        <div id="walkin-modal" class="hidden fixed inset-0 z-[60]" role="dialog" aria-modal="true" aria-labelledby="walkin-title">
            <div id="walkin-backdrop" class="absolute inset-0" style="background: rgba(24, 33, 45, 0.4);"></div>
            <div class="relative min-h-full flex items-center justify-center p-4">
                <div class="w-full max-w-md rounded-[24px] bg-white shadow-float p-6" style="box-shadow: var(--shadow-float);">
                    <h2 id="walkin-title" class="text-lg font-bold text-[var(--ink-900)]">{{ __('Register Walk-in Patient') }}</h2>
                    <p class="mt-1 text-sm text-[var(--ink-500)]">{{ __('The patient is at the counter — physical presence is attested by you (no GPS verification).') }}</p>

                    <form id="walkin-form" class="mt-5 space-y-4" novalidate>
                        <div>
                            <label for="walkin-name" class="block text-xs font-semibold text-[var(--ink-900)]">{{ __('Full Name') }} <span class="text-[#B91C1C]">*</span></label>
                            <input id="walkin-name" type="text" maxlength="100" autocomplete="off" required
                                   class="mt-1.5 block w-full h-12 rounded-full border border-transparent bg-[var(--surface-subtle)] px-4 text-base text-[var(--ink-900)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition"
                                   placeholder="{{ __('Patient name as per IC') }}">
                        </div>
                        <div>
                            <label for="walkin-phone" class="block text-xs font-semibold text-[var(--ink-900)]">{{ __('Phone Number') }} <span class="font-normal text-[var(--slate-400)]">({{ __('optional') }})</span></label>
                            <input id="walkin-phone" type="tel" maxlength="20" autocomplete="off"
                                   class="mt-1.5 block w-full h-12 rounded-full border border-transparent bg-[var(--surface-subtle)] px-4 text-base text-[var(--ink-900)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition"
                                   placeholder="012-345 6789">
                        </div>
                        <p id="walkin-error" class="hidden rounded-[16px] bg-[#FDECEB] border border-[#F87171]/40 px-4 py-2.5 text-sm text-[#B91C1C]" role="alert"></p>
                        <div class="flex items-center justify-end gap-2 pt-1">
                            <button type="button" id="walkin-cancel"
                                    class="rounded-full bg-[var(--surface-subtle)] hover:bg-[#E6F1EE] px-5 py-2.5 text-sm font-medium text-[var(--ink-900)] transition">{{ __('Cancel') }}</button>
                            <button type="submit" id="walkin-submit"
                                    class="rounded-full bg-[var(--ink-900)] hover:bg-[var(--ink-800)] px-6 py-2.5 text-sm font-semibold text-white transition disabled:opacity-50 disabled:cursor-not-allowed">
                                {{ __('Register Walk-in') }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        function careqTabs() {
            return { tab: 'scheduled' };
        }
    </script>

    @vite(['resources/js/dashboard.js'])
</x-app-layout>
