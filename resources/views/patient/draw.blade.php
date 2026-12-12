@extends('layouts.pwa')

@section('title', 'CareQ — Draw Your Virtual Ticket')

@section('content')
    <div x-data="patientDraw({{ $demo ? 'true' : 'false' }})" class="space-y-6">

        <section class="text-center">
            <p class="text-xs font-semibold uppercase tracking-widest text-careq-500">{{ __('Welcome to') }}</p>
            <h1 class="mt-1 text-2xl font-extrabold text-careq-900">{{ __('CareQ Virtual Queue') }}</h1>
            <p class="mt-2 text-sm text-gray-500 leading-relaxed">
                {{ __('Draw a virtual ticket from within the clinic\'s outer perimeter, then check in when you arrive.') }}
            </p>
        </section>

        {{-- Restored session --}}
        <section id="resume-card" class="hidden rounded-2xl bg-careq-100 ring-1 ring-careq-200 p-4">
            <p class="text-sm font-semibold text-careq-900">{{ __('You have an active ticket') }}</p>
            <p class="mt-1 text-xs text-gray-600">{{ __('Tap below to continue tracking it.') }}</p>
            <a id="resume-link" href="#"
               class="mt-3 inline-flex items-center justify-center w-full rounded-full bg-careq-900 px-5 py-3 text-sm font-semibold text-white">
                {{ __('Open My Ticket') }}
            </a>
        </section>

        {{-- Live queue board for the selected clinic --}}
        <section id="live-queue-card" class="rounded-2xl bg-careq-900 text-white shadow-lg shadow-careq-900/30 p-6">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-bold uppercase tracking-widest text-careq-200">{{ __('Live Queue') }}</h2>
                <span id="lq-dot" class="h-2.5 w-2.5 rounded-full bg-amber-400"></span>
            </div>
            <p id="lq-clinic" class="mt-1 text-sm text-careq-100/80">—</p>

            <div class="mt-4 grid grid-cols-3 gap-3 text-center">
                <div class="rounded-xl bg-white/10 px-2 py-3">
                    <div id="lq-count-waiting" class="text-2xl font-extrabold text-careq-200 tabular-nums">—</div>
                    <div class="text-[10px] uppercase tracking-wide text-careq-100/70">{{ __('Waiting') }}</div>
                </div>
                <div class="rounded-xl bg-white/10 px-2 py-3">
                    <div id="lq-count-engaged" class="text-2xl font-extrabold text-careq-200 tabular-nums">—</div>
                    <div class="text-[10px] uppercase tracking-wide text-careq-100/70">{{ __('In room') }}</div>
                </div>
                <div class="rounded-xl bg-white/10 px-2 py-3">
                    <div id="lq-count-scheduled" class="text-2xl font-extrabold text-careq-200 tabular-nums">—</div>
                    <div class="text-[10px] uppercase tracking-wide text-careq-100/70">{{ __('Off-site') }}</div>
                </div>
            </div>

            <div class="mt-4">
                <p class="text-[10px] font-semibold uppercase tracking-widest text-careq-200">{{ __('Now serving') }}</p>
                <div id="lq-serving" class="mt-2 space-y-1.5 text-sm"></div>
            </div>

            <div class="mt-4">
                <p class="text-[10px] font-semibold uppercase tracking-widest text-careq-200">{{ __('Next up') }}</p>
                <div id="lq-next-up" class="mt-2 text-sm text-careq-100/90"></div>
            </div>
        </section>

        {{-- Draw form --}}
        <form id="draw-form" x-show="!ticketDrawn" @submit.prevent="submitDraw" data-clinics='{{ json_encode($clinics->map(fn ($c) => ['id' => $c->id, 'lat' => (float) $c->latitude, 'lon' => (float) $c->longitude])) }}'
              class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-100 p-6 space-y-5">

            <div>
                <label for="clinic_id" class="block text-sm font-semibold text-gray-700">{{ __('Clinic') }}</label>
                <select id="clinic_id" x-model="form.clinic_id"
                        class="mt-1.5 block w-full rounded-xl border-gray-200 bg-white px-4 py-2.5 text-sm text-gray-900 focus:border-careq-500 focus:ring-careq-500/25 focus:outline-none shadow-sm">
                    @foreach ($clinics as $clinic)
                        <option value="{{ $clinic->id }}">{{ $clinic->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="full_name" class="block text-sm font-semibold text-gray-700">{{ __('Full Name') }}</label>
                <input id="full_name" x-model="form.full_name" type="text" required maxlength="100"
                       class="mt-1.5 block w-full rounded-xl border-gray-200 bg-white px-4 py-2.5 text-sm text-gray-900 placeholder-gray-400 shadow-sm focus:border-careq-500 focus:ring-careq-500/25 focus:outline-none"
                       placeholder="{{ __('Your name as per IC') }}">
            </div>

            <div>
                <label for="phone_number" class="block text-sm font-semibold text-gray-700">{{ __('Phone Number') }}
                    <span class="font-normal text-gray-400">({{ __('optional') }})</span></label>
                <input id="phone_number" x-model="form.phone_number" type="tel" maxlength="20"
                       class="mt-1.5 block w-full rounded-xl border-gray-200 bg-white px-4 py-2.5 text-sm text-gray-900 placeholder-gray-400 shadow-sm focus:border-careq-500 focus:ring-careq-500/25 focus:outline-none"
                       placeholder="012-345 6789">
            </div>

            {{-- GPS status --}}
            <div id="gps-status" class="hidden rounded-xl bg-careq-100 px-4 py-3 text-sm font-medium text-careq-900">
                {{ __('Acquiring GPS signal…') }}
            </div>

            {{-- Error box --}}
            <div id="error-box" class="hidden rounded-xl bg-rose-50 ring-1 ring-rose-200 px-4 py-3 text-sm text-rose-700"></div>

            {{-- Viva demo GPS source --}}
            @if ($demo)
                <div class="rounded-xl border border-dashed border-careq-300 bg-careq-50/60 px-4 py-3">
                    <p class="text-[11px] font-semibold uppercase tracking-widest text-careq-500">{{ __('Viva Demo GPS Toggle') }}</p>
                    <div class="mt-2 grid grid-cols-2 gap-2">
                        <button type="button" @click="gpsSource = 'real'"
                                :class="gpsSource === 'real' ? 'bg-careq-900 text-white' : 'bg-white text-gray-600 ring-1 ring-gray-200'"
                                class="rounded-full px-3 py-2 text-xs font-semibold transition">{{ __('Real Device GPS') }}</button>
                        <button type="button" @click="gpsSource = 'hospital'"
                                :class="gpsSource === 'hospital' ? 'bg-careq-900 text-white' : 'bg-careq-100 text-careq-900 ring-1 ring-careq-200'"
                                class="rounded-full px-3 py-2 text-xs font-semibold transition">{{ __('Jasin Hospital') }}</button>
                        <button type="button" @click="gpsSource = '2800'"
                                :class="gpsSource === '2800' ? 'bg-careq-900 text-white' : 'bg-careq-100 text-careq-900 ring-1 ring-careq-200'"
                                class="rounded-full px-3 py-2 text-xs font-semibold transition">{{ __('Simulated 2.8 km') }}</button>
                        <button type="button" @click="gpsSource = '45'"
                                :class="gpsSource === '45' ? 'bg-careq-900 text-white' : 'bg-careq-100 text-careq-900 ring-1 ring-careq-200'"
                                class="rounded-full px-3 py-2 text-xs font-semibold transition">{{ __('Simulated 45 m') }}</button>
                        <button type="button" @click="gpsSource = '6500'"
                                :class="gpsSource === '6500' ? 'bg-rose-600 text-white' : 'bg-rose-50 text-rose-600 ring-1 ring-rose-200'"
                                class="rounded-full px-3 py-2 text-xs font-semibold transition">{{ __('Simulated 6.5 km') }}</button>
                    </div>
                </div>
            @endif

            <button type="submit" id="draw-button"
                    class="w-full inline-flex items-center justify-center gap-2 rounded-full bg-careq-900 px-6 py-4 text-sm font-bold text-white shadow-sm shadow-careq-900/30 hover:bg-careq-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-careq-500 focus-visible:ring-offset-2 transition disabled:opacity-50 disabled:cursor-not-allowed">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a2 2 0 01-2.828 0l-4.243-4.243a8 8 0 1111.314 0z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
                {{ __('Verify Location & Draw Virtual Ticket') }}
            </button>

            <p class="text-center text-[11px] text-gray-400 leading-relaxed">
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
