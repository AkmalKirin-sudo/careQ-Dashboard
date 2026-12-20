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
           class="inline-flex items-center gap-1.5 -mt-1 text-sm font-semibold text-[var(--ink-900)] hover:text-[var(--teal-700)] transition">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
            </svg>
            {{ __('Back to queue') }}
        </a>

        {{-- Voided / cancelled by clinic --}}
        @if ($voided)
            <section class="rounded-[20px] bg-[#FDECEB] border border-[#F87171]/40 p-6 text-center">
                <h1 class="text-lg font-bold text-[#B91C1C]">{{ __('Ticket Cancelled') }}</h1>
                <p class="mt-2 text-sm text-[#B91C1C]/85">{{ __('This ticket was cancelled by the clinic. Please draw a new one.') }}</p>
                <a href="{{ route('patient.queue') }}"
                   class="mt-4 inline-flex items-center justify-center h-12 rounded-full bg-[var(--ink-900)] px-6 text-sm font-semibold text-white hover:bg-[var(--ink-800)] transition">
                    {{ __('Draw New Ticket') }}
                </a>
            </section>
        @else
            {{-- Digital ticket card: deep hero gradient header (DESIGN.md §9.2) --}}
            <section class="rounded-[24px] shadow-hero overflow-hidden">
                <div class="p-6 text-center text-white" style="background: var(--gradient-hero);">
                    <div class="flex items-center justify-between">
                        <span id="state-badge" class="text-sm font-bold rounded-full px-3 py-1 bg-white/15 text-white">{{ $ticket->state?->value ?? '—' }}</span>
                        <span class="text-xs font-semibold text-white/80">{{ $clinic->name }}</span>
                    </div>
                    <p class="mt-3 text-[11px] font-semibold uppercase tracking-widest text-white/75">{{ __('Your Virtual Ticket') }}</p>
                    <p id="ticket-number" class="mt-1 text-[56px] font-extrabold tabular-nums leading-none tracking-[-0.01em]">{{ $ticket->ticket_number }}</p>
                    <div class="mt-4 inline-flex items-center gap-2 rounded-full bg-white/12 px-4 py-1.5">
                        <span id="ws-status" class="h-2.5 w-2.5 rounded-full bg-[var(--amber-400)]"></span>
                        <span id="ws-status-text" class="text-xs font-semibold">Auto-refresh (5 s)</span>
                    </div>
                </div>

                {{-- Geofence stepper: 5 km → 100 m (DESIGN.md §9.2 #4) --}}
                <div class="bg-white px-5 py-4 border-b border-[var(--border-hairline)]">
                    <div class="grid grid-cols-2 gap-3">
                        <div id="chip-outer" class="rounded-[16px] px-3 py-3 text-center text-xs font-semibold bg-[var(--surface-subtle)] text-[var(--slate-500)]">
                            5 km Remote Zone
                        </div>
                        <div id="chip-inner" class="rounded-[16px] px-3 py-3 text-center text-xs font-semibold bg-[var(--surface-subtle)] text-[var(--slate-500)]">
                            100 m Check-In
                        </div>
                    </div>
                </div>
            </section>

            {{-- Last updated + travel info (scheduled only) --}}
            <p class="text-center text-[13px] text-[var(--ink-500)]">
                {{ __('Last updated') }} <span id="last-updated" class="font-medium tabular-nums text-[var(--ink-900)]">—</span>
            </p>

            {{-- Travel info pill for remote scheduled patients (distance +
                 travel estimate recorded at draw — scalar only, never GPS) --}}
            <p id="travel-pill" class="hidden text-center">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-[var(--surface-subtle)] px-3.5 py-1.5 text-xs font-semibold text-[var(--slate-600)]">
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 11l9-8 9 8M5 9v11h14V9"/>
                    </svg>
                    <span id="travel-pill-text">—</span>
                </span>
            </p>

            {{-- "Time to Leave Now" departure alert (amber, DESIGN.md §3.5) --}}
            <section id="departure-banner" class="hidden rounded-[20px] p-5 border" role="alert"
                     style="background: linear-gradient(135deg, #FEF3C7 0%, #FFFFFF 70%); border-color: #F7C948;">
                <div class="flex items-start gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[#F7C948] text-[var(--ink-900)]">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                        </svg>
                    </span>
                    <div class="min-w-0">
                        <h2 class="text-base font-bold text-[var(--ink-900)]">{{ __('Time to Leave Now') }}</h2>
                        <p id="departure-banner-text" class="mt-1 text-sm text-[var(--slate-600)] leading-relaxed">—</p>
                    </div>
                </div>
            </section>

            {{-- Viva demo GPS source (visible only in demo mode) --}}
            @if (config('app.demo_mode'))
                <div class="rounded-[16px] border border-dashed border-[var(--border-strong)] bg-[var(--surface-subtle)]/60 px-4 py-3">
                    <p class="text-[11px] font-semibold uppercase tracking-widest text-[var(--ink-500)]">{{ __('Viva Demo GPS Toggle') }}</p>
                <div class="mt-2 grid grid-cols-2 gap-2" id="demo-gps-toggle">
                    <button type="button" data-gps="real"
                            class="rounded-full px-3 py-2.5 text-xs font-semibold">{{ __('Real Device GPS') }}</button>
                    <button type="button" data-gps="hospital"
                            class="rounded-full px-3 py-2.5 text-xs font-semibold">{{ __('Jasin Hospital') }}</button>
                    <button type="button" data-gps="2800"
                            class="rounded-full px-3 py-2.5 text-xs font-semibold">{{ __('Simulated 2.8 km') }}</button>
                    <button type="button" data-gps="45"
                            class="rounded-full px-3 py-2.5 text-xs font-semibold">{{ __('Simulated 45 m') }}</button>
                    <button type="button" data-gps="6500"
                            class="rounded-full px-3 py-2.5 text-xs font-semibold col-span-2">{{ __('Simulated 6.5 km') }}</button>
                </div>
            </div>
            @endif

            {{-- Queue progress metrics (skeletons until live data arrives) --}}
            <section id="metrics" class="grid grid-cols-3 gap-3">
                <div class="rounded-[20px] bg-white border border-[var(--border-hairline)] shadow-card p-4 text-center">
                    <div id="waiting-ahead" class="text-2xl font-extrabold text-[var(--ink-900)] tabular-nums">
                        <span class="inline-block h-8 w-12 rounded-[10px] skeleton" aria-hidden="true"></span>
                    </div>
                    <div class="mt-1 text-[10px] font-semibold uppercase tracking-wide text-[var(--ink-500)]">{{ __('Ahead of you') }}</div>
                </div>
                <div class="rounded-[20px] bg-white border border-[var(--border-hairline)] shadow-card p-4 text-center">
                    <div id="engaged-count" class="text-2xl font-extrabold text-[var(--ink-900)] tabular-nums">
                        <span class="inline-block h-8 w-12 rounded-[10px] skeleton" aria-hidden="true"></span>
                    </div>
                    <div class="mt-1 text-[10px] font-semibold uppercase tracking-wide text-[var(--ink-500)]">{{ __('In room now') }}</div>
                </div>
                <div class="rounded-[20px] bg-white border border-[var(--border-hairline)] shadow-card p-4 text-center">
                    <div id="waiting-total" class="text-2xl font-extrabold text-[var(--ink-900)] tabular-nums">
                        <span class="inline-block h-8 w-12 rounded-[10px] skeleton" aria-hidden="true"></span>
                    </div>
                    <div class="mt-1 text-[10px] font-semibold uppercase tracking-wide text-[var(--ink-500)]">{{ __('Total waiting') }}</div>
                </div>
            </section>

            {{-- Step 3: physical check-in (scheduled only) --}}
            <section id="checkin-section" class="hidden space-y-3">
                <div id="distance-status" class="rounded-[16px] bg-[var(--teal-50)] px-4 py-3 text-center text-sm font-medium text-[var(--teal-700)]">
                    {{ __('Get within 100 m of the clinic, then tap check in.') }}
                </div>
                <button type="button" id="checkin-button"
                        class="w-full inline-flex items-center justify-center gap-2 h-14 rounded-full bg-[var(--ink-900)] px-6 text-base font-semibold text-white hover:bg-[var(--ink-800)] focus:outline-none focus-visible:shadow-[var(--ring-focus)] transition disabled:opacity-50 disabled:cursor-not-allowed">
                    {{ __("I Have Arrived — Check In (Within 100m)") }}
                </button>
                <p id="checkin-status" class="hidden rounded-[16px] px-4 py-3 text-sm" role="alert"></p>
                @if (config('app.demo_mode'))
                    <button type="button" id="demo-checkin-button"
                            class="w-full inline-flex items-center justify-center gap-2 h-12 rounded-full bg-[var(--surface-subtle)] px-6 text-sm font-semibold text-[var(--ink-900)] hover:bg-[#E6F1EE] transition">
                        {{ __('Demo Check-In (Skip GPS)') }}
                    </button>
                @endif
            </section>

            {{-- Room-call alert: full-card transformation (DESIGN.md §9.3) --}}
            <section id="your-turn-overlay" class="hidden rounded-[24px] p-6 text-center text-white ring-pulse"
                     style="background: linear-gradient(135deg, #047857 0%, #059669 100%);" role="alert">
                <svg class="mx-auto h-12 w-12 text-white/90" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 1118 0z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.5 10l1.8 1.8L15 8.2"/>
                </svg>
                <h2 id="your-turn-room" class="mt-3 text-3xl font-extrabold tracking-[-0.01em]">IT'S YOUR TURN</h2>
                <p class="mt-2 text-sm text-white/85">{{ __('Please proceed now. Your consultation room is ready.') }}</p>
            </section>

            {{-- Terminal: completed --}}
            <section id="completed-card" class="hidden rounded-[20px] bg-[var(--teal-50)] border border-[#C9EDE4] p-6 text-center">
                <svg class="mx-auto h-12 w-12 text-[var(--teal-500)]" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <h2 class="mt-3 text-lg font-bold text-[var(--teal-700)]">{{ __('Consultation Completed') }}</h2>
                <p class="mt-2 text-sm text-[var(--teal-700)]/85">{{ __('Thank you for using CareQ. Get well soon!') }}</p>
                <a href="{{ route('patient.queue') }}"
                   class="mt-4 inline-flex items-center justify-center h-12 rounded-full bg-[var(--ink-900)] px-6 text-sm font-semibold text-white hover:bg-[var(--ink-800)] transition">
                    {{ __('Draw New Ticket') }}
                </a>
            </section>

            {{-- Terminal: missed --}}
            <section id="missed-card" class="hidden rounded-[20px] bg-[#FDECEB] border border-[#F87171]/40 p-6 text-center">
                <svg class="mx-auto h-12 w-12 text-[#F87171]" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16 16v1a2 2 0 01-2 2H3m0-18h11a2 2 0 012 2v1m2 12l4-4-4-4M3 6a9 9 0 009 9"/>
                </svg>
                <h2 class="mt-3 text-lg font-bold text-[#B91C1C]">{{ __('Ticket Missed') }}</h2>
                <p class="mt-2 text-sm text-[#B91C1C]/85">{{ __('You were not reachable when called. Please draw a new ticket to rejoin the queue.') }}</p>
                <a href="{{ route('patient.queue') }}"
                   class="mt-4 inline-flex items-center justify-center h-12 rounded-full bg-[var(--ink-900)] px-6 text-sm font-semibold text-white hover:bg-[var(--ink-800)] transition">
                    {{ __('Draw New Ticket') }}
                </a>
            </section>

            {{-- QR: reopen on another device --}}
            <section id="qr-section" class="hidden rounded-[20px] bg-white border border-[var(--border-hairline)] shadow-card p-5 text-center">
                <h2 class="text-sm font-bold text-[var(--ink-900)]">{{ __('Reopen on another device') }}</h2>
                <p class="mt-1 text-xs text-[var(--ink-500)]">{{ __('Scan this code with another phone or tablet to track this ticket there.') }}</p>
                <img id="qr-image" alt="{{ __('Ticket QR code') }}" class="mx-auto mt-3 rounded-[16px] border border-[var(--border-hairline)]">
            </section>

            {{-- Notification permission --}}
            <section class="rounded-[20px] bg-white border border-[var(--border-hairline)] shadow-card p-5 flex items-center justify-between gap-3">
                <p class="text-xs text-[var(--ink-500)]">{{ __('Get an instant alert when it is your turn.') }}</p>
                <button type="button" id="notify-button"
                        class="shrink-0 h-10 rounded-full bg-[var(--surface-subtle)] px-4 text-xs font-bold text-[var(--ink-900)] hover:bg-[#E6F1EE] transition">
                    {{ __('Enable Alerts') }}
                </button>
            </section>
        @endif
    </div>
@endsection
