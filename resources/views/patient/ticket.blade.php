@extends('layouts.pwa')

@section('title', $ticket->ticket_number.' — CareQ')

@section('content')
    <div data-ticket-page
         data-uuid="{{ $ticket->uuid }}"
         data-clinic-lat="{{ $clinic->latitude }}"
         data-clinic-lon="{{ $clinic->longitude }}"
         data-demo="{{ request()->boolean('demo') ? '1' : '0' }}" class="space-y-5">

        {{-- In-app back navigation (native-app feel, not browser back) --}}
        <a href="{{ route('patient.queue') }}"
           class="inline-flex items-center gap-1.5 -mt-1 text-sm font-semibold text-careq-900 hover:text-careq-700 transition">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
            </svg>
            {{ __('Back to queue') }}
        </a>

        {{-- Voided / cancelled by clinic --}}
        @if ($voided)
            <section class="rounded-2xl bg-rose-50 ring-1 ring-rose-200 p-6 text-center">
                <h1 class="text-lg font-extrabold text-rose-700">{{ __('Ticket Cancelled') }}</h1>
                <p class="mt-2 text-sm text-rose-600">{{ __('This ticket was cancelled by the clinic. Please draw a new one.') }}</p>
                <a href="{{ route('patient.queue') }}"
                   class="mt-4 inline-flex items-center justify-center rounded-full bg-careq-900 px-6 py-3 text-sm font-bold text-white">
                    {{ __('Draw New Ticket') }}
                </a>
            </section>
        @else
            {{-- Digital ticket card --}}
            <section class="rounded-2xl bg-careq-900 text-white p-6 text-center shadow-lg shadow-careq-900/30">
                <p class="text-[11px] font-semibold uppercase tracking-widest text-careq-200">{{ __('Your Virtual Ticket') }}</p>
                <p id="ticket-number" class="mt-2 text-5xl font-extrabold tracking-wide tabular-nums">{{ $ticket->ticket_number }}</p>
                <p class="mt-2 text-sm text-careq-100/90">{{ $clinic->name }}</p>
                <div class="mt-4 flex items-center justify-center gap-3">
                    <div class="inline-flex items-center gap-2 rounded-full bg-white/10 px-4 py-1.5">
                        <span id="ws-status" class="h-2.5 w-2.5 rounded-full bg-amber-500"></span>
                        <span id="ws-status-text" class="text-xs font-semibold">Auto-refresh (5 s)</span>
                    </div>
                </div>
                <div class="mt-4 inline-flex items-center gap-2 rounded-full bg-white/10 px-4 py-1.5">
                    <span id="state-dot" class="h-2.5 w-2.5 rounded-full bg-careq-200"></span>
                    <span id="state-badge" class="text-sm font-bold">{{ $ticket->state?->value ?? '—' }}</span>
                </div>
            </section>

            {{-- Last updated + demo GPS toggle --}}
            <p class="text-center text-[11px] text-gray-400 mb-5">
                {{ __('Last updated') }} <span id="last-updated" class="font-medium tabular-nums text-gray-500">—</span>
            </p>

            {{-- Viva demo GPS source (always available) --}}
            <div class="rounded-xl border border-dashed border-careq-300 bg-careq-50/60 px-4 py-3 mb-5">
                <p class="text-[11px] font-semibold uppercase tracking-widest text-careq-500">{{ __('Viva Demo GPS Toggle') }}</p>
                <div class="mt-2 grid grid-cols-2 gap-2" id="demo-gps-toggle">
                    <button type="button" data-gps="real"
                            class="rounded-full px-3 py-2 text-xs font-semibold">{{ __('Real Device GPS') }}</button>
                    <button type="button" data-gps="hospital"
                            class="rounded-full px-3 py-2 text-xs font-semibold">{{ __('Jasin Hospital') }}</button>
                    <button type="button" data-gps="2800"
                            class="rounded-full px-3 py-2 text-xs font-semibold">{{ __('Simulated 2.8 km') }}</button>
                    <button type="button" data-gps="45"
                            class="rounded-full px-3 py-2 text-xs font-semibold">{{ __('Simulated 45 m') }}</button>
                    <button type="button" data-gps="6500"
                            class="rounded-full px-3 py-2 text-xs font-semibold col-span-2">{{ __('Simulated 6.5 km') }}</button>
                </div>
            </div>

            {{-- Queue progress metrics (skeletons until live data arrives) --}}
            <section id="metrics" class="grid grid-cols-3 gap-3">
                <div class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-100 p-4 text-center">
                    <div id="waiting-ahead" class="text-2xl font-extrabold text-careq-900 tabular-nums">
                        <span class="inline-block h-8 w-12 rounded-md bg-gray-200 animate-pulse" aria-hidden="true"></span>
                    </div>
                    <div class="mt-1 text-[10px] font-semibold uppercase tracking-wide text-gray-400">{{ __('Ahead of you') }}</div>
                </div>
                <div class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-100 p-4 text-center">
                    <div id="engaged-count" class="text-2xl font-extrabold text-careq-900 tabular-nums">
                        <span class="inline-block h-8 w-12 rounded-md bg-gray-200 animate-pulse" aria-hidden="true"></span>
                    </div>
                    <div class="mt-1 text-[10px] font-semibold uppercase tracking-wide text-gray-400">{{ __('In room now') }}</div>
                </div>
                <div class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-100 p-4 text-center">
                    <div id="waiting-total" class="text-2xl font-extrabold text-careq-900 tabular-nums">
                        <span class="inline-block h-8 w-12 rounded-md bg-gray-200 animate-pulse" aria-hidden="true"></span>
                    </div>
                    <div class="mt-1 text-[10px] font-semibold uppercase tracking-wide text-gray-400">{{ __('Total waiting') }}</div>
                </div>
            </section>

            {{-- Geofence status --}}
            <section class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-100 p-5">
                <h2 class="text-sm font-bold text-careq-900 mb-3">{{ __('Geofence Status') }}</h2>
                <div class="grid grid-cols-2 gap-3">
                    <div id="chip-outer" class="rounded-xl px-3 py-3 text-center text-xs font-semibold bg-gray-50 text-gray-400">
                        5 km Remote Zone
                    </div>
                    <div id="chip-inner" class="rounded-xl px-3 py-3 text-center text-xs font-semibold bg-gray-50 text-gray-400">
                        100 m Check-In
                    </div>
                </div>
            </section>

            {{-- Step 3: physical check-in (scheduled only) --}}
            <section id="checkin-section" class="hidden space-y-3">
                <div id="distance-status" class="rounded-xl bg-careq-50 px-4 py-3 text-center text-sm font-medium text-careq-900">
                    {{ __('Get within 100 m of the clinic, then tap check in.') }}
                </div>
                <button type="button" id="checkin-button"
                        class="w-full inline-flex items-center justify-center gap-2 rounded-full bg-careq-900 px-6 py-4 text-sm font-bold text-white shadow-sm shadow-careq-900/30 hover:bg-careq-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-careq-500 focus-visible:ring-offset-2 transition disabled:opacity-50 disabled:cursor-not-allowed">
                    {{ __("I Have Arrived — Check In (Within 100m)") }}
                </button>
                <p id="checkin-status" class="hidden rounded-xl px-4 py-3 text-sm"></p>
                <button type="button" id="demo-checkin-button"
                        class="w-full inline-flex items-center justify-center gap-2 rounded-full bg-careq-100 px-6 py-3 text-sm font-bold text-careq-900 ring-1 ring-careq-200 hover:bg-careq-200 transition">
                    {{ __('Demo Check-In (Skip GPS)') }}
                </button>
            </section>

            {{-- Terminal: completed --}}
            <section id="completed-card" class="hidden rounded-2xl bg-emerald-50 ring-1 ring-emerald-200 p-6 text-center">
                <svg class="mx-auto h-12 w-12 text-emerald-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <h2 class="mt-3 text-lg font-extrabold text-emerald-700">{{ __('Consultation Completed') }}</h2>
                <p class="mt-2 text-sm text-emerald-600">{{ __('Thank you for using CareQ. Get well soon!') }}</p>
                <a href="{{ route('patient.queue') }}"
                   class="mt-4 inline-flex items-center justify-center rounded-full bg-careq-900 px-6 py-3 text-sm font-bold text-white">
                    {{ __('Draw New Ticket') }}
                </a>
            </section>

            {{-- Terminal: missed --}}
            <section id="missed-card" class="hidden rounded-2xl bg-rose-50 ring-1 ring-rose-200 p-6 text-center">
                <h2 class="text-lg font-extrabold text-rose-700">{{ __('Ticket Missed') }}</h2>
                <p class="mt-2 text-sm text-rose-600">{{ __('You were not reachable when called. Please draw a new ticket to rejoin the queue.') }}</p>
                <a href="{{ route('patient.queue') }}"
                   class="mt-4 inline-flex items-center justify-center rounded-full bg-careq-900 px-6 py-3 text-sm font-bold text-white">
                    {{ __('Draw New Ticket') }}
                </a>
            </section>

            {{-- QR: reopen on another device --}}
            <section id="qr-section" class="hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-100 p-5 text-center">
                <h2 class="text-sm font-bold text-careq-900">{{ __('Reopen on another device') }}</h2>
                <p class="mt-1 text-xs text-gray-500">{{ __('Scan this code with another phone or tablet to track this ticket there.') }}</p>
                <img id="qr-image" alt="{{ __('Ticket QR code') }}" class="mx-auto mt-3 rounded-xl ring-1 ring-gray-100">
            </section>

            {{-- Notification permission --}}
            <section class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-100 p-5 flex items-center justify-between gap-3">
                <p class="text-xs text-gray-500">{{ __('Get an instant alert when it is your turn.') }}</p>
                <button type="button" id="notify-button"
                        class="shrink-0 rounded-full bg-careq-100 px-4 py-2 text-xs font-bold text-careq-900 hover:bg-careq-200 transition">
                    {{ __('Enable Alerts') }}
                </button>
            </section>
        @endif
    </div>
@endsection
