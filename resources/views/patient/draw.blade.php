@extends('layouts.pwa')

@section('title', 'CareQ — Draw Your Virtual Ticket')

@section('content')
    <div x-data="patientDraw({{ $demo ? 'true' : 'false' }})" class="space-y-2">

        {{-- Dr. Bear greeting: the bubble doubles as the error/status
             channel, so problem states need no extra banner. --}}
        <section class="bear-row" aria-live="polite">
            <img src="/bear/bear-wave.svg" alt="" class="bear-img">
            <div class="bear-bubble">
                <h1 id="bubble-title">{{ __('CareQ Virtual Queue') }}</h1>
                <p id="bubble-text">{{ __('Draw a virtual ticket from within the clinic\'s outer perimeter, then check in when you arrive.') }}</p>
            </div>
        </section>

        {{-- Restored session --}}
        <section id="resume-card" class="hidden rounded-[20px] bg-[var(--teal-50)] border border-[#C9EDE4] p-4">
            <p class="text-sm font-semibold text-[var(--teal-700)]">{{ __('You have an active ticket') }}</p>
            <a id="resume-link" href="#"
               class="mt-2 inline-flex items-center justify-center w-full h-12 rounded-full bg-[var(--ink-900)] px-5 text-sm font-semibold text-white hover:bg-[var(--ink-800)] transition">
                {{ __('Open My Ticket') }}
            </a>
        </section>

        {{-- Clinic announcements banner (hidden automatically when 0 active notices) --}}
        <section id="clinic-announcements"
                 class="hidden space-y-2"
                 aria-label="{{ __('Clinic announcements') }}"
                 aria-live="polite"></section>

        {{-- Clinic + live status (compact row; details in the sheet) --}}
        <section class="rounded-[20px] bg-white border border-[var(--border-hairline)] shadow-card p-4">
            <label for="clinic_id" class="block text-[13px] font-semibold text-[var(--ink-900)]">{{ __('Clinic') }}</label>
            <select id="clinic_id" x-model="form.clinic_id"
                    class="mt-1 block w-full h-11 rounded-full border border-transparent bg-[var(--surface-subtle)] px-4 text-base text-[var(--ink-900)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition">
                @foreach ($clinics as $clinic)
                    <option value="{{ $clinic->id }}">{{ $clinic->name }}</option>
                @endforeach
            </select>

            <button type="button" data-sheet-open="queue"
                    class="mt-3 w-full flex items-center gap-2 rounded-[16px] bg-[var(--surface-subtle)] px-3 py-2.5 text-left transition hover:bg-[#E6F1EE]"
                    aria-haspopup="dialog">
                <span id="bs-level" class="inline-flex h-7 shrink-0 items-center gap-1.5 rounded-full px-3 text-xs font-bold bg-[var(--surface-subtle)] text-[#5F6E84]">
                    <span id="bs-dot" class="h-2 w-2 rounded-full bg-[var(--slate-400)]"></span>
                    <span id="bs-label">{{ __('Loading…') }}</span>
                </span>
                <span class="flex-1 flex items-center justify-end gap-3">
                    <span class="text-center">
                        <span id="bs-waiting" class="block text-[17px] font-bold tabular-nums leading-5 text-[var(--ink-900)]">—</span>
                        <span class="block text-[10px] font-semibold uppercase tracking-wide text-[#5F6E84]">{{ __('On-Site') }}</span>
                    </span>
                    <span class="text-center">
                        <span id="bs-scheduled" class="block text-[17px] font-bold tabular-nums leading-5 text-[var(--ink-900)]">—</span>
                        <span class="block text-[10px] font-semibold uppercase tracking-wide text-[#5F6E84]">{{ __('Off-Site') }}</span>
                    </span>
                    <span class="text-center">
                        <span id="bs-wait" class="block text-[17px] font-bold tabular-nums leading-5 text-[var(--ink-900)]">—</span>
                        <span class="block text-[10px] font-semibold uppercase tracking-wide text-[#5F6E84]">{{ __('Est. wait') }}</span>
                    </span>
                </span>
                <svg class="h-4 w-4 shrink-0 text-[#5F6E84]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                </svg>
            </button>

            {{-- Taller screens: the essentials stay on the first screen --}}
            <div class="hidden min-[780px]:block mt-3 space-y-1.5" aria-live="polite">
                <p class="text-[11px] font-semibold uppercase tracking-widest text-[#5F6E84]">{{ __('Now serving') }}</p>
                <div id="lq-serving" class="text-sm text-[var(--ink-900)]"></div>
                <p class="text-[11px] font-semibold uppercase tracking-widest text-[#5F6E84] pt-1">{{ __('Next up') }}</p>
                <div id="lq-next-up" class="text-sm text-[#5F6E84]"></div>
            </div>
        </section>

        {{-- Patient details --}}
        <form id="draw-form" x-show="!ticketDrawn" @submit.prevent="submitDraw" data-clinics='{{ json_encode($clinics->map(fn ($c) => ['id' => $c->id, 'lat' => (float) $c->latitude, 'lon' => (float) $c->longitude])) }}'
              class="rounded-[20px] bg-white border border-[var(--border-hairline)] shadow-card p-4 space-y-3">

            <div>
                <label for="full_name" class="block text-[13px] font-semibold text-[var(--ink-900)]">{{ __('Full Name') }}</label>
                <input id="full_name" x-model="form.full_name" type="text" required maxlength="100" name="full_name" autocomplete="name"
                       class="mt-1 block w-full h-11 rounded-full border border-transparent bg-[var(--surface-subtle)] px-4 text-base text-[var(--ink-900)] placeholder:text-[#5F6E84] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition"
                       placeholder="{{ __('Your name as per IC') }}">
            </div>

            <div>
                <label for="phone_number" class="block text-[13px] font-semibold text-[var(--ink-900)]">{{ __('Phone Number') }}
                    <span class="font-normal text-[#5F6E84]">({{ __('optional') }})</span></label>
                <input id="phone_number" x-model="form.phone_number" type="tel" maxlength="20" name="phone_number" autocomplete="tel"
                       class="mt-1 block w-full h-11 rounded-full border border-transparent bg-[var(--surface-subtle)] px-4 text-base text-[var(--ink-900)] placeholder:text-[#5F6E84] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition"
                       placeholder="012-345 6789">
            </div>

            {{-- Status channel for GPS acquisition / errors (also shown in the bubble) --}}
            <div id="gps-status" class="hidden rounded-[16px] bg-[var(--teal-50)] px-4 py-2.5 text-sm font-medium text-[var(--teal-700)]">
                {{ __('Acquiring GPS signal…') }}
            </div>
            <div id="error-box" class="hidden rounded-[16px] bg-[#FDECEB] border border-[#F87171]/40 px-4 py-2.5 text-sm text-[#B91C1C]" role="alert"></div>
        </form>

        {{-- Viva demo GPS: collapsed pill, details in the sheet (demo mode only) --}}
        @if (config('app.demo_mode'))
            <button type="button" class="demo-pill" data-sheet-open="gps" aria-haspopup="dialog">
                <span>{{ __('Viva Demo GPS Toggle') }}</span>
                <span class="demo-mode" x-text="gpsLabels[gpsSource] ?? 'Real Device GPS'">Real Device GPS</span>
            </button>
        @endif

        {{-- Sticky action bar: the draw CTA is always in view --}}
        <div class="sticky-bar" id="draw-sticky-bar">
            <button type="submit" form="draw-form" id="draw-button"
                    class="w-full inline-flex items-center justify-center gap-2 h-14 rounded-full bg-[var(--ink-900)] px-6 text-base font-semibold text-white hover:bg-[var(--ink-800)] focus:outline-none focus-visible:shadow-[var(--ring-focus)] transition disabled:opacity-50 disabled:cursor-not-allowed whitespace-nowrap">
                <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a2 2 0 01-2.828 0l-4.243-4.243a8 8 0 1111.314 0z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
                <span class="text-[15px]">{{ __('Verify Location & Draw Virtual Ticket') }}</span>
            </button>
            <p class="mt-1.5 text-center text-[12px] leading-[15px] text-[#5F6E84]">
                {{ __('Your GPS coordinates are verified against the clinic perimeter and immediately discarded — only your queue status is stored.') }}
            </p>
        </div>

    {{-- Live queue sheet: everything the compact row summarizes --}}
    <div id="sheet-queue" class="hidden">
        <div class="sheet-backdrop" data-sheet-close></div>
        <div class="sheet" role="dialog" aria-modal="true" aria-labelledby="sheet-queue-title">
            <div class="sheet-handle"></div>
            <button type="button" class="sheet-close" data-sheet-close aria-label="{{ __('Close') }}">✕</button>
            <h2 id="sheet-queue-title" class="text-[11px] font-semibold uppercase tracking-widest text-[#5F6E84]">{{ __('Live Queue') }}</h2>
            <p id="lq-clinic" class="mt-1 text-base font-bold text-[var(--ink-900)]">—</p>
            <div class="mt-2 flex items-center justify-between">
                <span class="inline-flex h-7 items-center gap-1.5 rounded-full bg-[var(--surface-subtle)] px-3 text-xs font-bold text-[#5F6E84]">
                    <span id="sheet-bs-dot" class="h-2 w-2 rounded-full bg-[var(--slate-400)]"></span>
                    <span id="sheet-bs-label">{{ __('Loading…') }}</span>
                </span>
                <span id="bs-updated" class="text-xs text-[#5F6E84]">—</span>
            </div>
            <div class="mt-3 grid grid-cols-2 gap-2 text-center" aria-live="polite">
                <div class="rounded-[16px] bg-[var(--surface-subtle)] p-2.5">
                    <span id="sheet-waiting" class="block text-[17px] font-bold tabular-nums leading-5 text-[var(--ink-900)]">—</span>
                    <span class="block text-[10px] font-semibold uppercase tracking-wide text-[#5F6E84]">{{ __('On-Site') }}</span>
                </div>
                <div class="rounded-[16px] bg-[var(--surface-subtle)] p-2.5">
                    <span id="lq-count-engaged" class="block text-[17px] font-bold tabular-nums leading-5 text-[var(--ink-900)]">—</span>
                    <span class="block text-[10px] font-semibold uppercase tracking-wide text-[#5F6E84]">{{ __('In room') }}</span>
                </div>
            </div>
            <p class="mt-4 text-[11px] font-semibold uppercase tracking-widest text-[#5F6E84]">{{ __('Now serving') }}</p>
            <div id="sheet-serving" class="mt-1.5 space-y-1.5 text-sm"></div>
            <p class="mt-4 text-[11px] font-semibold uppercase tracking-widest text-[#5F6E84]">{{ __('Next up') }}</p>
            <div id="sheet-next-up" class="mt-1.5 text-sm text-[#5F6E84]"></div>
            <p class="mt-4 text-[11px] font-semibold uppercase tracking-widest text-[#5F6E84]">{{ __('Today\'s Crowd') }}</p>
            <div class="mt-2 flex items-end gap-[3px] h-14" aria-hidden="true">
                <div id="bs-chart" class="contents"></div>
            </div>
            <div id="bs-chart-hours" class="flex justify-between mt-1 text-[9px] text-[#5F6E84] tabular-nums"></div>
        </div>
    </div>

    {{-- Viva demo GPS sheet (demo mode only) --}}
    @if (config('app.demo_mode'))
        <div id="sheet-gps" class="hidden">
            <div class="sheet-backdrop" data-sheet-close></div>
            <div class="sheet" role="dialog" aria-modal="true" aria-labelledby="sheet-gps-title">
                <div class="sheet-handle"></div>
                <button type="button" class="sheet-close" data-sheet-close aria-label="{{ __('Close') }}">✕</button>
                <h2 id="sheet-gps-title" class="text-[11px] font-semibold uppercase tracking-widest text-[#5F6E84]">{{ __('Viva Demo GPS Toggle') }}</h2>
                <p class="mt-1 text-sm text-[#5F6E84]">{{ __('Simulates the patient position for the live geofence check. The active mode is also shown on the pill.') }}</p>
                <div class="mt-3 grid grid-cols-2 gap-2">
                    <button type="button" @click="setGpsSource('real')"
                            :class="gpsSource === 'real' ? 'bg-[var(--ink-900)] text-white' : 'bg-white text-[#5F6E84] border border-[var(--border-hairline)]'"
                            class="rounded-full min-h-11 px-3 text-xs font-semibold transition" :aria-pressed="gpsSource === 'real'">{{ __('Real Device GPS') }}</button>
                    <button type="button" @click="setGpsSource('hospital')"
                            :class="gpsSource === 'hospital' ? 'bg-[var(--ink-900)] text-white' : 'bg-[var(--teal-50)] text-[var(--teal-700)]'"
                            class="rounded-full min-h-11 px-3 text-xs font-semibold transition" :aria-pressed="gpsSource === 'hospital'">{{ __('Jasin Hospital') }}</button>
                    <button type="button" @click="setGpsSource('2800')"
                            :class="gpsSource === '2800' ? 'bg-[var(--ink-900)] text-white' : 'bg-[var(--teal-50)] text-[var(--teal-700)]'"
                            class="rounded-full min-h-11 px-3 text-xs font-semibold transition" :aria-pressed="gpsSource === '2800'">{{ __('Simulated 2.8 km') }}</button>
                    <button type="button" @click="setGpsSource('45')"
                            :class="gpsSource === '45' ? 'bg-[var(--ink-900)] text-white' : 'bg-[var(--teal-50)] text-[var(--teal-700)]'"
                            class="rounded-full min-h-11 px-3 text-xs font-semibold transition" :aria-pressed="gpsSource === '45'">{{ __('Simulated 45 m') }}</button>
                    <button type="button" @click="setGpsSource('6500')"
                            :class="gpsSource === '6500' ? 'bg-[#B91C1C] text-white' : 'bg-[#FDECEB] text-[#B91C1C]'"
                            class="rounded-full min-h-11 px-3 text-xs font-semibold transition col-span-2" :aria-pressed="gpsSource === '6500'">{{ __('Simulated 6.5 km') }}</button>
                </div>
            </div>
        </div>
    @endif
    </div>

    <script>
        function patientDraw(isDemo) {
            return {
                gpsSource: 'real',
                ticketDrawn: false,
                gpsLabels: {
                    real: '{{ __('Real Device GPS') }}',
                    hospital: '{{ __('Jasin Hospital') }}',
                    '2800': '{{ __('Simulated 2.8 km') }}',
                    '45': '{{ __('Simulated 45 m') }}',
                    '6500': '{{ __('Simulated 6.5 km') }}',
                },
                form: {
                    clinic_id: document.getElementById('clinic_id')?.value ?? '',
                    full_name: localStorage.getItem('careq_patient_name') ?? '',
                    phone_number: localStorage.getItem('careq_patient_phone') ?? '',
                },
            };
        }
    </script>
@endsection
