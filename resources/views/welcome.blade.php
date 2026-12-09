<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="description" content="CareQ — a geofenced outpatient queue system for Malaysian public clinics. Live 5-state queue management, real-time updates, and MOH waiting-time analytics.">

        <title>CareQ — {{ __('Geofenced Clinic Queue System') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css'])
    </head>
    <body class="font-sans text-gray-900 antialiased bg-white">
        {{-- Navigation --}}
        <header class="absolute inset-x-0 top-0 z-20">
            <nav class="flex items-center justify-between px-6 py-5 lg:px-12">
                <a href="{{ url('/') }}" class="flex items-baseline gap-0.5 select-none" aria-label="CareQ home">
                    <span class="text-2xl font-extrabold tracking-tight text-white">Care</span><span class="text-2xl font-extrabold tracking-tight text-careq-200">Q</span>
                </a>
                <div class="flex items-center gap-3 sm:gap-6">
                    <a href="{{ route('login') }}"
                       class="text-sm font-medium text-careq-100/90 hover:text-white rounded-full px-3 py-2 transition">
                        {{ __('Log in') }}
                    </a>
                    <a href="{{ route('register') }}"
                       class="inline-flex items-center rounded-full bg-careq-200 px-5 py-2.5 text-sm font-semibold text-careq-900 hover:bg-careq-300 shadow-sm transition">
                        {{ __('Register') }}
                    </a>
                </div>
            </nav>
        </header>

        {{-- Hero --}}
        <section class="relative overflow-hidden bg-careq-900">
            <img src="{{ asset('images/careq-hero.svg') }}" alt=""
                 aria-hidden="true"
                 class="absolute inset-0 h-full w-full object-cover opacity-40">
            <div class="absolute inset-0 bg-gradient-to-br from-careq-900/90 via-careq-900/75 to-careq-700/60"></div>

            <div class="relative z-10 mx-auto max-w-6xl px-6 py-24 sm:py-32 lg:px-8">
                <div class="max-w-2xl">
                    <p class="text-xs font-semibold uppercase tracking-widest text-careq-200">
                        {{ __('Geofenced Clinic Queue System') }}
                    </p>
                    <h1 class="mt-3 text-4xl sm:text-5xl font-extrabold leading-tight text-white">
                        {{ __('Shorter waits for patients. Clearer control for clinics.') }}
                    </h1>
                    <p class="mt-5 text-lg text-careq-100/90 leading-relaxed max-w-xl">
                        {{ __('CareQ digitises the outpatient queue of Malaysian public clinics — from geofenced check-in to a live 5-state dashboard with MOH waiting-time analytics.') }}
                    </p>
                    <div class="mt-8 flex flex-wrap items-center gap-4">
                        <a href="{{ route('register') }}"
                           class="inline-flex items-center rounded-full bg-careq-200 px-7 py-3.5 text-sm font-bold text-careq-900 hover:bg-careq-300 shadow-lg shadow-careq-950/30 transition">
                            {{ __('Get Started') }}
                        </a>
                        <a href="{{ route('login') }}"
                           class="inline-flex items-center rounded-full border border-careq-200/40 px-7 py-3.5 text-sm font-semibold text-white hover:bg-white/10 transition">
                            {{ __('Staff Login') }}
                        </a>
                    </div>
                </div>
            </div>
        </section>

        {{-- Features --}}
        <section class="bg-careq-50 py-20">
            <div class="mx-auto max-w-6xl px-6 lg:px-8">
                <div class="text-center max-w-2xl mx-auto">
                    <p class="text-xs font-semibold uppercase tracking-widest text-careq-500">{{ __('Built for Klinik Kesihatan') }}</p>
                    <h2 class="mt-2 text-3xl font-extrabold text-careq-900">{{ __('Everything your counter needs') }}</h2>
                </div>

                <div class="mt-12 grid grid-cols-1 sm:grid-cols-3 gap-6">
                    <div class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-100 p-8 text-center">
                        <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-careq-100">
                            <svg class="h-7 w-7 text-careq-900" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4M7 4v16m10-16v16M4 4h4M16 4h4M4 20h4M16 20h4" />
                            </svg>
                        </span>
                        <h3 class="mt-5 text-lg font-bold text-careq-900">{{ __('Live 5-State Dashboard') }}</h3>
                        <p class="mt-2 text-sm text-gray-500 leading-relaxed">
                            {{ __('Scheduled, waiting, engaged, completed, missed — every ticket follows a strict state machine with one-click actions.') }}
                        </p>
                    </div>
                    <div class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-100 p-8 text-center">
                        <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-careq-200">
                            <svg class="h-7 w-7 text-careq-900" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
                            </svg>
                        </span>
                        <h3 class="mt-5 text-lg font-bold text-careq-900">{{ __('Real-Time Updates') }}</h3>
                        <p class="mt-2 text-sm text-gray-500 leading-relaxed">
                            {{ __('WebSockets push every queue change to all staff screens instantly — no refresh, no double calls.') }}
                        </p>
                    </div>
                    <div class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-100 p-8 text-center">
                        <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-careq-100">
                            <svg class="h-7 w-7 text-careq-900" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 17V9m4 8V5m4 12v-6M4 21h16" />
                            </svg>
                        </span>
                        <h3 class="mt-5 text-lg font-bold text-careq-900">{{ __('MOH Wait-Time Analytics') }}</h3>
                        <p class="mt-2 text-sm text-gray-500 leading-relaxed">
                            {{ __('Mean waiting time and no-show ratios tracked against the 60-minute MOH benchmark, charted hourly.') }}
                        </p>
                    </div>
                </div>
            </div>
        </section>

        {{-- Stats strip --}}
        <section class="bg-careq-900 py-14">
            <div class="mx-auto max-w-6xl px-6 lg:px-8 grid grid-cols-1 sm:grid-cols-3 gap-10 text-center">
                <div>
                    <p class="text-4xl font-extrabold text-careq-200 tabular-nums">5</p>
                    <p class="mt-1 text-sm text-careq-100/80">{{ __('Deterministic queue states') }}</p>
                </div>
                <div>
                    <p class="text-4xl font-extrabold text-careq-200 tabular-nums">&le; 60 min</p>
                    <p class="mt-1 text-sm text-careq-100/80">{{ __('MOH waiting-time target') }}</p>
                </div>
                <div>
                    <p class="text-4xl font-extrabold text-careq-200 tabular-nums">100%</p>
                    <p class="mt-1 text-sm text-careq-100/80">{{ __('Audit-logged ticket actions') }}</p>
                </div>
            </div>
        </section>

        {{-- Footer --}}
        <footer class="bg-white border-t border-gray-100">
            <div class="mx-auto max-w-6xl px-6 lg:px-8 py-10 flex flex-col sm:flex-row items-center justify-between gap-4">
                <div class="flex items-baseline gap-0.5 select-none">
                    <span class="text-lg font-extrabold tracking-tight text-careq-900">Care</span><span class="text-lg font-extrabold tracking-tight text-careq-500">Q</span>
                </div>
                <p class="text-xs text-gray-400">
                    © {{ now()->year }} CareQ · {{ __('Geofenced Clinic Queue System') }} · {{ __('Final Year Project') }}
                </p>
            </div>
        </footer>
    </body>
</html>
