@extends('layouts.pwa')

@section('title', $ticket->ticket_number.' — CareQ')

@section('content')
    <div data-ticket-page
         data-uuid="{{ $ticket->uuid }}"
         data-clinic-lat="{{ $clinic->latitude }}"
         data-clinic-lon="{{ $clinic->longitude }}"
         data-has-feedback="{{ ($hasFeedback ?? false) ? '1' : '0' }}"
         data-demo="{{ request()->boolean('demo') ? '1' : '0' }}" class="space-y-2">

        {{-- In-app back navigation --}}
        <a href="{{ route('patient.queue') }}"
           class="inline-flex items-center gap-1.5 -mt-1 text-sm font-semibold text-[var(--ink-900)] hover:text-[var(--teal-700)] transition">
            <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
            </svg>
            {{ __('Back to queue') }}
        </a>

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
            {{-- Stage 1+2: the gradient ticket card (scheduled + waiting) --}}
            <section id="ticket-card" class="rounded-[20px] overflow-hidden shadow-card hidden">
                <div class="p-5 text-white" style="background: linear-gradient(135deg, #0F7F7B, #2E78C2);">
                    <div class="flex items-center justify-between gap-2">
                        <span id="state-badge" class="text-sm font-bold rounded-full px-3 py-1 bg-white/15 text-white">{{ $ticket->state?->value ?? '—' }}</span>
                        <span class="text-xs font-semibold text-white/80 truncate">{{ $clinic->name }}</span>
                    </div>
                    <p class="mt-2 text-[11px] font-semibold uppercase tracking-widest text-white/75">{{ __('Your Virtual Ticket') }}</p>
                    <p id="ticket-number" class="text-5xl font-extrabold tabular-nums leading-[52px] tracking-[-0.01em]">{{ $ticket->ticket_number }}</p>
                    <div class="mt-2 inline-flex items-center gap-2 rounded-full bg-white/12 px-4 py-1.5">
                        <span id="ws-status" class="h-2.5 w-2.5 rounded-full bg-[var(--amber-400)]"></span>
                        <span id="ws-status-text" class="text-xs font-semibold">Auto-refresh (5 s)</span>
                        <span class="text-white/40">·</span>
                        <span class="text-xs text-white/85">{{ __('Last updated') }} <span id="last-updated" class="font-medium tabular-nums">—</span></span>
                    </div>
                </div>
                {{-- Geofence stepper: 5 km → 100 m --}}
                <div class="bg-white px-4 py-3 border-b border-[var(--border-hairline)]">
                    <div class="grid grid-cols-2 gap-3">
                        <div id="chip-outer" class="rounded-[16px] px-3 py-2.5 text-center text-xs font-semibold bg-[var(--surface-subtle)] text-[#5F6E84]">
                            5 km Remote Zone
                        </div>
                        <div id="chip-inner" class="rounded-[16px] px-3 py-2.5 text-center text-xs font-semibold bg-[var(--surface-subtle)] text-[#5F6E84]">
                            100 m Check-In
                        </div>
                    </div>
                </div>
            </section>

            {{-- Stage 3: the room call card (engaged) --}}
            <section id="room-card" class="room-card hidden" role="alert">
                <span class="mx-auto mb-2 flex h-14 w-14 items-center justify-center rounded-full bg-white/95">
                    <img src="/bear/bear-point.svg" alt="" class="h-12 w-12">
                </span>
                <p id="your-turn-room" class="room-number">IT'S YOUR TURN</p>
                <p class="mt-1 text-sm text-white/90">{{ __('Please proceed now. Your consultation room is ready.') }}</p>
                <p class="mt-2 text-xs text-white/75">🔔 {{ __('Sound + vibration alert sent') }}</p>
            </section>

            {{-- Stage 4: completed (mint card) --}}
            <section id="completed-card" class="hidden rounded-[20px] bg-[var(--teal-50)] border border-[#C9EDE4] p-6 text-center">
                <img src="/bear/bear-wave.svg" alt="" class="mx-auto h-20 w-20">
                <h2 class="mt-2 text-lg font-bold text-[var(--teal-700)]">{{ __('Consultation Completed') }}</h2>
                <p class="mt-1.5 text-sm text-[var(--teal-700)]/85 leading-relaxed">{{ __('Thank you for using CareQ. Get well soon!') }}</p>
                <a href="{{ route('patient.queue') }}"
                   class="mt-4 inline-flex items-center justify-center h-12 rounded-full bg-[var(--ink-900)] px-6 text-sm font-semibold text-white hover:bg-[var(--ink-800)] transition">
                    {{ __('Draw New Ticket') }}
                </a>
            </section>

            {{-- Anonymous post-visit feedback (shown ONLY in completed state) --}}
            <section id="feedback-card" class="hidden rounded-[20px] bg-white border border-[var(--border-hairline)] shadow-card p-5" aria-label="{{ __('Post-visit feedback') }}">
                <div id="feedback-form-wrap">
                    <h2 class="text-base font-bold text-[var(--ink-900)] text-center">{{ __('How was your visit today?') }}</h2>

                    <form id="feedback-form" class="mt-3 space-y-3" novalidate>
                        <div>
                            <div id="feedback-stars" class="flex items-center justify-center gap-1.5" role="group" aria-label="{{ __('Rate your visit from 1 to 5 stars') }}">
                                @foreach ([1 => 'Poor', 2 => 'Fair', 3 => 'Good', 4 => 'Very Good', 5 => 'Excellent'] as $value => $label)
                                    <button type="button"
                                            data-rating="{{ $value }}"
                                            aria-label="{{ __('Rate') }} {{ $value }} {{ $value === 1 ? __('star') : __('stars') }} — {{ __($label) }}"
                                            aria-pressed="false"
                                            class="feedback-star-btn inline-flex items-center justify-center h-12 w-12 rounded-full bg-[var(--surface-subtle)] text-[#CBD5E1] hover:bg-[#FEF3C7] transition">
                                        <svg class="h-7 w-7 pointer-events-none" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                                            <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                                        </svg>
                                    </button>
                                @endforeach
                            </div>
                            <p id="feedback-rating-label" class="mt-2 text-center text-xs font-semibold text-[#5F6E84] min-h-[16px]" aria-live="polite">
                                {{ __('Tap a star to rate your visit') }}
                            </p>
                        </div>

                        <div>
                            <div class="flex items-center justify-between text-xs">
                                <label for="feedback-comment" class="font-semibold text-[var(--ink-900)]">
                                    {{ __('Comment') }} <span class="font-normal text-[#5F6E84]">({{ __('optional') }})</span>
                                </label>
                                <span id="feedback-char-count" class="text-[#5F6E84] tabular-nums">0 / 500</span>
                            </div>
                            <textarea id="feedback-comment" rows="3" maxlength="500"
                                      placeholder="{{ __('Tell us what went well or how we can improve…') }}"
                                      class="mt-1.5 block w-full rounded-[16px] border border-transparent bg-[var(--surface-subtle)] p-3 text-sm text-[var(--ink-900)] placeholder:text-[#5F6E84] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition"></textarea>
                        </div>

                        <p class="text-center text-[11px] leading-relaxed text-[#5F6E84]">
                            {{ __('Anonymous — your name and phone number are never shown to clinic staff.') }}
                        </p>

                        <p id="feedback-error" class="hidden rounded-[14px] bg-[#FDECEB] border border-[#F87171]/40 px-3.5 py-2 text-xs font-medium text-[#B91C1C]" role="alert"></p>

                        <button type="submit" id="feedback-submit"
                                class="w-full inline-flex items-center justify-center h-12 rounded-full bg-[var(--teal-700)] hover:bg-[#0B5F58] px-6 text-sm font-semibold text-white transition disabled:opacity-50 disabled:cursor-not-allowed">
                            {{ __('Submit Feedback') }}
                        </button>
                    </form>
                </div>

                <div id="feedback-thanks" class="hidden text-center py-2">
                    <span class="mx-auto flex h-11 w-11 items-center justify-center rounded-full bg-[var(--teal-50)] text-[var(--teal-700)]">
                        <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                        </svg>
                    </span>
                    <h2 class="mt-2.5 text-base font-bold text-[var(--teal-700)]">{{ __('Thank you for your feedback!') }}</h2>
                    <p class="mt-1 text-xs text-[#5F6E84]">{{ __('Your anonymous response has been recorded to help improve clinic services.') }}</p>
                </div>
            </section>

            {{-- Terminal: missed --}}
            <section id="missed-card" class="hidden rounded-[20px] bg-[#FDECEB] border border-[#F87171]/40 p-5 text-center">
                <img src="/bear/bear-pin.svg" alt="" class="mx-auto h-16 w-16">
                <h2 class="mt-2 text-lg font-bold text-[#B91C1C]">{{ __('Ticket Missed') }}</h2>
                <p class="mt-1.5 text-sm text-[#B91C1C]/85">{{ __('You were not reachable when called. Please draw a new ticket to rejoin the queue.') }}</p>
                <a href="{{ route('patient.queue') }}"
                   class="mt-4 inline-flex items-center justify-center h-12 rounded-full bg-[var(--ink-900)] px-6 text-sm font-semibold text-white hover:bg-[var(--ink-800)] transition">
                    {{ __('Draw New Ticket') }}
                </a>
            </section>

            {{-- Dr. Bear explains what to do now (aria-live: changes are read) --}}
            <section class="bear-row" aria-live="polite">
                <img id="bear-pose" src="/bear/bear-pin.svg" alt="" class="bear-img">
                <div class="bear-bubble">
                    <h1 id="bubble-title">{{ __('Your ticket') }}</h1>
                    <p id="bubble-text">—</p>
                    <p id="travel-pill" class="hidden mt-1.5">
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-white px-3 py-1 text-xs font-semibold text-[#5F6E84] border border-[var(--border-hairline)]">
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 11l9-8 9 8M5 9v11h14V9"/>
                            </svg>
                            <span id="travel-pill-text">—</span>
                        </span>
                    </p>
                </div>
            </section>

            {{-- "Time to Leave Now" departure alert (amber) --}}
            <section id="departure-banner" class="hidden rounded-[20px] p-4 border" role="alert"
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

            {{-- Metrics: waiting gets the focus layout (ahead is the
                 number a waiting patient checks); other states compact --}}
            <section id="metrics" class="grid grid-cols-3 gap-2">
                <div class="rounded-[16px] bg-white border border-[var(--border-hairline)] shadow-card p-3 text-center">
                    <div id="waiting-ahead" class="text-2xl font-extrabold text-[var(--ink-900)] tabular-nums">
                        <span class="inline-block h-7 w-11 rounded-[10px] skeleton" aria-hidden="true"></span>
                    </div>
                    <div class="mt-1 text-[10px] font-semibold uppercase tracking-wide text-[#5F6E84]">{{ __('Ahead of you') }}</div>
                </div>
                <div class="rounded-[16px] bg-white border border-[var(--border-hairline)] shadow-card p-3 text-center">
                    <div id="engaged-count" class="text-2xl font-extrabold text-[var(--ink-900)] tabular-nums">
                        <span class="inline-block h-7 w-11 rounded-[10px] skeleton" aria-hidden="true"></span>
                    </div>
                    <div class="mt-1 text-[10px] font-semibold uppercase tracking-wide text-[#5F6E84]">{{ __('In room now') }}</div>
                </div>
                <div class="rounded-[16px] bg-white border border-[var(--border-hairline)] shadow-card p-3 text-center">
                    <div id="waiting-total" class="text-2xl font-extrabold text-[var(--ink-900)] tabular-nums">
                        <span class="inline-block h-7 w-11 rounded-[10px] skeleton" aria-hidden="true"></span>
                    </div>
                    <div class="mt-1 text-[10px] font-semibold uppercase tracking-wide text-[#5F6E84]">{{ __('Total waiting') }}</div>
                </div>
            </section>

            {{-- Waiting focus layout: big "ahead" number --}}
            <section id="waiting-focus" class="hidden gap-2 items-stretch flex">
                <div class="flex-1 rounded-[16px] bg-white border border-[var(--border-hairline)] shadow-card p-4 text-center">
                    <div id="focus-ahead" class="text-4xl font-extrabold tabular-nums leading-9 text-[var(--ink-900)]">0</div>
                    <div class="mt-1 text-[11px] font-semibold uppercase tracking-wide text-[#5F6E84]">{{ __('Ahead of you') }}</div>
                </div>
                <div class="w-[40%] flex flex-col gap-2">
                    <div class="flex-1 rounded-[16px] bg-white border border-[var(--border-hairline)] shadow-card p-2.5 text-center flex flex-col justify-center">
                        <div id="focus-engaged" class="text-[17px] font-bold tabular-nums leading-5 text-[var(--ink-900)]">—</div>
                        <div class="text-[10px] font-semibold uppercase tracking-wide text-[#5F6E84]">{{ __('In room') }}</div>
                    </div>
                    <div class="flex-1 rounded-[16px] bg-white border border-[var(--border-hairline)] shadow-card p-2.5 text-center flex flex-col justify-center">
                        <div id="focus-waiting" class="text-[17px] font-bold tabular-nums leading-5 text-[var(--ink-900)]">—</div>
                        <div class="text-[10px] font-semibold uppercase tracking-wide text-[#5F6E84]">{{ __('Waiting') }}</div>
                    </div>
                </div>
            </section>

            {{-- Extras: alerts + QR + demo (scheduled + waiting) --}}
            <div id="extras-row" class="space-y-2">
                <section class="rounded-[16px] bg-white border border-[var(--border-hairline)] shadow-card p-3 flex items-center justify-between gap-3">
                    <p class="text-xs text-[#5F6E84]">{{ __('Get an instant alert when it is your turn.') }}</p>
                    <button type="button" id="notify-button"
                            class="shrink-0 h-11 min-w-11 px-4 rounded-full bg-[var(--surface-subtle)] text-xs font-bold text-[var(--ink-900)] hover:bg-[#E6F1EE] transition">
                        {{ __('Enable Alerts') }}
                    </button>
                </section>
                <button type="button" class="demo-pill" data-sheet-open="qr" aria-haspopup="dialog">
                    <span>{{ __('Reopen on another device') }}</span>
                    <svg class="h-4 w-4 shrink-0 text-[#5F6E84]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                    </svg>
                </button>
                @if (config('app.demo_mode'))
                    <button type="button" class="demo-pill" data-sheet-open="gps" aria-haspopup="dialog">
                        <span>{{ __('Viva Demo GPS Toggle') }}</span>
                        <span id="ticket-demo-mode" class="demo-mode">Real Device GPS</span>
                    </button>
                @endif
            </div>

            {{-- "More" (consultation + completed): the extras collapse into a sheet --}}
            <button type="button" id="more-row" class="demo-pill hidden" data-sheet-open="extras" aria-haspopup="dialog">
                <span>{{ __('More') }}</span>
                <svg class="h-4 w-4 shrink-0 text-[#5F6E84]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 9l6 6 6-6"/>
                </svg>
            </button>

            {{-- Sticky check-in (scheduled only) --}}
            <div id="checkin-section" class="sticky-bar hidden">
                <div id="distance-status" class="hidden rounded-[16px] bg-[var(--teal-50)] px-4 py-2.5 text-center text-sm font-medium text-[var(--teal-700)] mb-2">
                    {{ __('Get within 100 m of the clinic, then tap check in.') }}
                </div>
                <button type="button" id="checkin-button"
                        class="w-full inline-flex items-center justify-center gap-2 h-14 rounded-full bg-[var(--ink-900)] px-6 text-[15px] font-semibold text-white hover:bg-[var(--ink-800)] focus:outline-none focus-visible:shadow-[var(--ring-focus)] transition disabled:opacity-50 disabled:cursor-not-allowed whitespace-nowrap">
                    {{ __("I Have Arrived — Check In (Within 100m)") }}
                </button>
                <p id="checkin-status" class="hidden rounded-[16px] px-4 py-2.5 text-sm mt-2" role="alert"></p>
            </div>

            {{-- QR sheet --}}
            <div id="sheet-qr" class="hidden">
                <div class="sheet-backdrop" data-sheet-close></div>
                <div class="sheet" role="dialog" aria-modal="true" aria-labelledby="sheet-qr-title">
                    <div class="sheet-handle"></div>
                    <button type="button" class="sheet-close" data-sheet-close aria-label="{{ __('Close') }}">✕</button>
                    <h2 id="sheet-qr-title" class="text-[11px] font-semibold uppercase tracking-widest text-[#5F6E84]">{{ __('Reopen on another device') }}</h2>
                    <p class="mt-1 text-sm text-[#5F6E84]">{{ __('Scan this code with another phone or tablet to track this ticket there.') }}</p>
                    <div class="mt-3 rounded-[16px] bg-white border border-[var(--border-hairline)] p-4 text-center" id="qr-section">
                        <img id="qr-image" alt="{{ __('Ticket QR code') }}" class="mx-auto rounded-[12px] w-[200px] h-[200px]">
                    </div>
                </div>
            </div>

            {{-- Viva demo sheet (ticket screen: also holds Demo Check-In) --}}
            @if (config('app.demo_mode'))
                <div id="sheet-gps" class="hidden">
                    <div class="sheet-backdrop" data-sheet-close></div>
                    <div class="sheet" role="dialog" aria-modal="true" aria-labelledby="sheet-gps-title">
                        <div class="sheet-handle"></div>
                        <button type="button" class="sheet-close" data-sheet-close aria-label="{{ __('Close') }}">✕</button>
                        <h2 id="sheet-gps-title" class="text-[11px] font-semibold uppercase tracking-widest text-[#5F6E84]">{{ __('Viva Demo GPS Toggle') }}</h2>
                        <p class="mt-1 text-sm text-[#5F6E84]">{{ __('Simulates the patient position for the geofence check; the demo check-in skips GPS entirely (server-side attestation).') }}</p>
                        <div class="mt-3 grid grid-cols-2 gap-2" id="demo-gps-toggle">
                            <button type="button" data-gps="real" class="rounded-full min-h-11 px-3 text-xs font-semibold transition">{{ __('Real Device GPS') }}</button>
                            <button type="button" data-gps="hospital" class="rounded-full min-h-11 px-3 text-xs font-semibold transition">{{ __('Jasin Hospital') }}</button>
                            <button type="button" data-gps="2800" class="rounded-full min-h-11 px-3 text-xs font-semibold transition">{{ __('Simulated 2.8 km') }}</button>
                            <button type="button" data-gps="45" class="rounded-full min-h-11 px-3 text-xs font-semibold transition">{{ __('Simulated 45 m') }}</button>
                            <button type="button" data-gps="6500" class="rounded-full min-h-11 px-3 text-xs font-semibold transition col-span-2">{{ __('Simulated 6.5 km') }}</button>
                        </div>
                        <button type="button" id="demo-checkin-button"
                                class="mt-3 w-full inline-flex items-center justify-center gap-2 h-12 rounded-full bg-[var(--surface-subtle)] px-6 text-sm font-semibold text-[var(--ink-900)] hover:bg-[#E6F1EE] transition">
                            {{ __('Demo Check-In (Skip GPS)') }}
                        </button>
                    </div>
                </div>
            @endif

            {{-- Extras sheet (consultation + completed) --}}
            <div id="sheet-extras" class="hidden">
                <div class="sheet-backdrop" data-sheet-close></div>
                <div class="sheet" role="dialog" aria-modal="true" aria-labelledby="sheet-extras-title">
                    <div class="sheet-handle"></div>
                    <button type="button" class="sheet-close" data-sheet-close aria-label="{{ __('Close') }}">✕</button>
                    <h2 id="sheet-extras-title" class="text-[11px] font-semibold uppercase tracking-widest text-[#5F6E84]">{{ __('More') }}</h2>
                    <div class="mt-3 space-y-2">
                        <section class="rounded-[16px] bg-white border border-[var(--border-hairline)] shadow-card p-3 flex items-center justify-between gap-3">
                            <p class="text-xs text-[#5F6E84]">{{ __('Get an instant alert when it is your turn.') }}</p>
                            <button type="button" id="notify-button-extras"
                                    class="shrink-0 h-11 min-w-11 px-4 rounded-full bg-[var(--surface-subtle)] text-xs font-bold text-[var(--ink-900)] hover:bg-[#E6F1EE] transition">
                                {{ __('Enable Alerts') }}
                            </button>
                        </section>
                        <button type="button" class="demo-pill" data-sheet-open="qr" aria-haspopup="dialog">
                            <span>{{ __('Reopen on another device') }}</span>
                            <svg class="h-4 w-4 shrink-0 text-[#5F6E84]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                            </svg>
                        </button>
                        @if (config('app.demo_mode'))
                            <button type="button" class="demo-pill" data-sheet-open="gps" aria-haspopup="dialog">
                                <span>{{ __('Viva Demo GPS Toggle') }}</span>
                                <span class="demo-mode">{{ __('Demo tools') }}</span>
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection
