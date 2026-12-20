@extends('layouts.pwa')

@section('title', 'CareQ — Draw Your Virtual Ticket')

@section('content')
    <div x-data="patientDraw({{ $demo ? 'true' : 'false' }})" class="space-y-5">

        {{-- Live Clinic Status (glassmorphic, DESIGN.md §6.4/§9.1) --}}
        <section id="busyness-card" class="rounded-[24px] p-4" style="background: var(--surface-frosted-solid); border: 1px solid var(--border-hairline);">
            <div class="flex items-center justify-between gap-3">
                <p class="text-[11px] font-semibold uppercase tracking-widest text-[var(--ink-500)]">{{ __('Live Clinic Status') }}</p>
                <span id="bs-updated" class="text-[11px] text-[var(--ink-500)]">—</span>
            </div>

            <p class="mt-2.5">
                <span id="bs-level" class="inline-flex h-7 items-center gap-1.5 rounded-full px-3 text-xs font-bold bg-[var(--surface-subtle)] text-[var(--slate-600)]">
                    <span id="bs-dot" class="h-2 w-2 rounded-full bg-[var(--slate-400)]"></span>
                    <span id="bs-label">{{ __('Loading…') }}</span>
                </span>
            </p>

            <div class="mt-3 grid grid-cols-3 gap-2 text-center">
                <div class="rounded-[16px] bg-[var(--surface-subtle)] p-2.5">
                    <div id="bs-waiting" class="text-lg font-bold tabular-nums leading-none text-[var(--ink-900)]">—</div>
                    <div class="mt-1 text-[10px] font-semibold uppercase tracking-wide text-[var(--ink-500)]">{{ __('On-site') }}</div>
                </div>
                <div class="rounded-[16px] bg-[var(--surface-subtle)] p-2.5">
                    <div id="bs-scheduled" class="text-lg font-bold tabular-nums leading-none text-[var(--ink-900)]">—</div>
                    <div class="mt-1 text-[10px] font-semibold uppercase tracking-wide text-[var(--ink-500)]">{{ __('Off-Site') }}</div>
                </div>
                <div class="rounded-[16px] bg-[var(--surface-subtle)] p-2.5">
                    <div id="bs-wait" class="text-lg font-bold tabular-nums leading-none text-[var(--ink-900)]">—</div>
                    <div class="mt-1 text-[10px] font-semibold uppercase tracking-wide text-[var(--ink-500)]">{{ __('Est. wait') }}</div>
                </div>
            </div>

            <div class="mt-3">
                <p class="text-[10px] font-semibold uppercase tracking-widest text-[var(--ink-500)]">{{ __("Today's Crowd") }}</p>
                <div id="bs-chart" class="mt-1.5 flex items-end gap-[3px] h-12" aria-hidden="true"></div>
            </div>
        </section>

        <section class="text-center pt-1 pb-2">
            <h1 class="text-2xl font-bold tracking-[-0.01em] text-[var(--ink-900)]">{{ __('CareQ Virtual Queue') }}</h1>
            <p class="mt-2 text-sm text-[var(--ink-500)] leading-relaxed">
                {{ __('Draw a virtual ticket from within the clinic\'s outer perimeter, then check in when you arrive.') }}
            </p>
        </section>

        {{-- Restored session --}}
        <section id="resume-card" class="hidden rounded-[20px] p-4 bg-[var(--teal-50)] border border-[#C9EDE4]">
            <p class="text-sm font-semibold text-[var(--teal-700)]">{{ __('You have an active ticket') }}</p>
            <p class="mt-1 text-xs text-[var(--slate-600)]">{{ __('Tap below to continue tracking it.') }}</p>
            <a id="resume-link" href="#"
               class="mt-3 inline-flex items-center justify-center w-full h-12 rounded-full bg-[var(--ink-900)] px-5 text-sm font-semibold text-white hover:bg-[var(--ink-800)] transition">
                {{ __('Open My Ticket') }}
            </a>
        </section>

        {{-- Live queue board for the selected clinic --}}
        <section id="live-queue-card" class="rounded-[20px] bg-white border border-[var(--border-hairline)] shadow-card p-5">
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-semibold uppercase tracking-widest text-[var(--ink-500)]">{{ __('Live Queue') }}</h2>
                <span id="lq-dot" class="h-2.5 w-2.5 rounded-full bg-[var(--amber-400)]" title="{{ __('Live connection status') }}" aria-label="{{ __('Live connection status') }}"></span>
            </div>
            <p id="lq-clinic" class="mt-1 text-sm font-semibold text-[var(--ink-900)]">—</p>

            <div class="mt-4 grid grid-cols-3 gap-3 text-center" aria-live="polite">
                <div class="rounded-[16px] p-3" style="background:#E3F8F2;">
                    <div id="lq-count-waiting" class="text-2xl font-extrabold tabular-nums leading-none text-[var(--teal-700)]">—</div>
                    <div class="mt-1.5 text-[10px] font-semibold uppercase tracking-wide text-[var(--teal-700)]/80">{{ __('Waiting') }}</div>
                </div>
                <div class="rounded-[16px] p-3" style="background:#F1F5F9;">
                    <div id="lq-count-engaged" class="text-2xl font-extrabold tabular-nums leading-none text-[var(--slate-600)]">—</div>
                    <div class="mt-1.5 text-[10px] font-semibold uppercase tracking-wide text-[var(--slate-600)]/80">{{ __('In room') }}</div>
                </div>
                <div class="rounded-[16px] p-3" style="background:#E8F4FD;">
                    <div id="lq-count-scheduled" class="text-2xl font-extrabold tabular-nums leading-none text-[var(--sky-700)]">—</div>
                    <div class="mt-1.5 text-[10px] font-semibold uppercase tracking-wide text-[var(--sky-700)]/80">{{ __('Off-site') }}</div>
                </div>
            </div>

            <div class="mt-4">
                <p class="text-[10px] font-semibold uppercase tracking-widest text-[var(--ink-500)]">{{ __('Now serving') }}</p>
                <div id="lq-serving" class="mt-2 space-y-1.5 text-sm"></div>
            </div>

            <div class="mt-4">
                <p class="text-[10px] font-semibold uppercase tracking-widest text-[var(--ink-500)]">{{ __('Next up') }}</p>
                <div id="lq-next-up" class="mt-2 text-sm text-[var(--ink-500)]"></div>
            </div>
        </section>

        {{-- Draw form (inputs ≥ 16px — DESIGN.md §4.2) --}}
        <form id="draw-form" x-show="!ticketDrawn" @submit.prevent="submitDraw" data-clinics='{{ json_encode($clinics->map(fn ($c) => ['id' => $c->id, 'lat' => (float) $c->latitude, 'lon' => (float) $c->longitude])) }}'
              class="rounded-[20px] bg-white border border-[var(--border-hairline)] shadow-card p-5 space-y-5">

            <div>
                <label for="clinic_id" class="block text-xs font-semibold text-[var(--ink-900)]">{{ __('Clinic') }}</label>
                <select id="clinic_id" x-model="form.clinic_id"
                        class="mt-1 block w-full h-12 rounded-full border border-transparent bg-[var(--surface-subtle)] px-4 text-base text-[var(--ink-900)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition">
                    @foreach ($clinics as $clinic)
                        <option value="{{ $clinic->id }}">{{ $clinic->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="full_name" class="block text-xs font-semibold text-[var(--ink-900)]">{{ __('Full Name') }}</label>
                <input id="full_name" x-model="form.full_name" type="text" required maxlength="100"
                       class="mt-1 block w-full h-12 rounded-full border border-transparent bg-[var(--surface-subtle)] px-4 text-base text-[var(--ink-900)] placeholder-[var(--slate-400)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition"
                       placeholder="{{ __('Your name as per IC') }}">
            </div>

            <div>
                <label for="phone_number" class="block text-xs font-semibold text-[var(--ink-900)]">{{ __('Phone Number') }}
                    <span class="font-normal text-[var(--slate-400)]">({{ __('optional') }})</span></label>
                <input id="phone_number" x-model="form.phone_number" type="tel" maxlength="20"
                       class="mt-1 block w-full h-12 rounded-full border border-transparent bg-[var(--surface-subtle)] px-4 text-base text-[var(--ink-900)] placeholder-[var(--slate-400)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition"
                       placeholder="012-345 6789">
            </div>

            {{-- GPS status --}}
            <div id="gps-status" class="hidden rounded-[16px] bg-[var(--teal-50)] px-4 py-3 text-sm font-medium text-[var(--teal-700)]">
                {{ __('Acquiring GPS signal…') }}
            </div>

            {{-- Error box (what happened → what it means → what to do) --}}
            <div id="error-box" class="hidden rounded-[16px] bg-[#FDECEB] border border-[#F87171]/40 px-4 py-3 text-sm text-[#B91C1C]" role="alert"></div>

            {{-- Viva demo GPS source (visible only in demo mode) --}}
            @if (config('app.demo_mode'))
                <div class="rounded-[16px] border border-dashed border-[var(--border-strong)] bg-[var(--surface-subtle)]/60 px-4 py-3">
                    <p class="text-[11px] font-semibold uppercase tracking-widest text-[var(--ink-500)]">{{ __('Viva Demo GPS Toggle') }}</p>
                <div class="mt-2 grid grid-cols-2 gap-2">
                    <button type="button" @click="setGpsSource('real')" :aria-pressed="gpsSource === 'real'"
                            :class="gpsSource === 'real' ? 'bg-[var(--ink-900)] text-white' : 'bg-white text-[var(--slate-600)] border border-[var(--border-hairline)]'"
                            class="rounded-full px-3 py-2.5 text-xs font-semibold transition">{{ __('Real Device GPS') }}</button>
                    <button type="button" @click="setGpsSource('hospital')" :aria-pressed="gpsSource === 'hospital'"
                            :class="gpsSource === 'hospital' ? 'bg-[var(--ink-900)] text-white' : 'bg-[var(--teal-50)] text-[var(--teal-700)]'"
                            class="rounded-full px-3 py-2.5 text-xs font-semibold transition">{{ __('Jasin Hospital') }}</button>
                    <button type="button" @click="setGpsSource('2800')" :aria-pressed="gpsSource === '2800'"
                            :class="gpsSource === '2800' ? 'bg-[var(--ink-900)] text-white' : 'bg-[var(--teal-50)] text-[var(--teal-700)]'"
                            class="rounded-full px-3 py-2.5 text-xs font-semibold transition">{{ __('Simulated 2.8 km') }}</button>
                    <button type="button" @click="setGpsSource('45')" :aria-pressed="gpsSource === '45'"
                            :class="gpsSource === '45' ? 'bg-[var(--ink-900)] text-white' : 'bg-[var(--teal-50)] text-[var(--teal-700)]'"
                            class="rounded-full px-3 py-2.5 text-xs font-semibold transition">{{ __('Simulated 45 m') }}</button>
                    <button type="button" @click="setGpsSource('6500')" :aria-pressed="gpsSource === '6500'"
                            :class="gpsSource === '6500' ? 'bg-[#B91C1C] text-white' : 'bg-[#FDECEB] text-[#B91C1C]'"
                            class="rounded-full px-3 py-2.5 text-xs font-semibold transition col-span-2">{{ __('Simulated 6.5 km') }}</button>
                </div>
            </div>
            @endif

            <button type="submit" id="draw-button"
                    class="w-full inline-flex items-center justify-center gap-2 h-14 rounded-full bg-[var(--ink-900)] px-6 text-base font-semibold text-white hover:bg-[var(--ink-800)] focus:outline-none focus-visible:shadow-[var(--ring-focus)] transition disabled:opacity-50 disabled:cursor-not-allowed">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a2 2 0 01-2.828 0l-4.243-4.243a8 8 0 1111.314 0z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
                {{ __('Verify Location & Draw Virtual Ticket') }}
            </button>

            <p class="text-center text-[13px] text-[var(--ink-500)] leading-relaxed">
                {{ __('Your GPS coordinates are verified against the clinic perimeter and immediately discarded — only your queue status is stored.') }}
            </p>
        </form>

        <script>
            function patientDraw(isDemo) {
                return {
                    gpsSource: 'real',
                    ticketDrawn: false,
                    form: {
                        clinic_id: document.getElementById('clinic_id')?.value ?? '',
                        full_name: localStorage.getItem('careq_patient_name') ?? '',
                        phone_number: localStorage.getItem('careq_patient_phone') ?? '',
                    },
                };
            }
        </script>
    </div>
@endsection
