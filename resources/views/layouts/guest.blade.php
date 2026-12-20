<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>@yield('title', config('app.name', 'CareQ'))</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-gray-900 antialiased">
        <div class="min-h-screen bg-careq-50 flex flex-col lg:flex-row">
            {{-- Brand hero panel --}}
            <div class="hidden lg:flex lg:w-[44%] relative overflow-hidden bg-careq-900">
                <img src="{{ asset('images/careq-hero.svg') }}" alt="CareQ clinic illustration"
                     class="absolute inset-0 h-full w-full object-cover">
                <div class="absolute inset-0 bg-gradient-to-br from-careq-900/95 via-careq-900/85 to-careq-900/60"></div>

                <div class="relative z-10 flex w-full flex-col justify-between p-12">
                    <a href="{{ route('dashboard') }}" class="flex items-baseline gap-0.5 select-none" aria-label="CareQ home">
                        <span class="text-2xl font-extrabold tracking-tight text-white">Care</span><span class="text-2xl font-extrabold tracking-tight text-careq-200">Q</span>
                    </a>

                    <div class="max-w-md">
                        <p class="text-xs font-semibold uppercase tracking-widest text-careq-200">{{ __('Geofenced Clinic Queue System') }}</p>
                        <h2 class="mt-2 text-3xl font-extrabold leading-tight text-white">
                            {{ __('Shorter waits. Happier patients.') }}
                        </h2>
                        <ul class="mt-6 space-y-3 text-sm text-careq-100/90">
                            <li class="flex items-center gap-3">
                                <span class="flex h-6 w-6 items-center justify-center rounded-full bg-careq-200/20">
                                    <span class="h-1.5 w-1.5 rounded-full bg-careq-200"></span>
                                </span>
                                {{ __('Live 5-state queue with real-time updates') }}
                            </li>
                            <li class="flex items-center gap-3">
                                <span class="flex h-6 w-6 items-center justify-center rounded-full bg-careq-200/20">
                                    <span class="h-1.5 w-1.5 rounded-full bg-careq-200"></span>
                                </span>
                                {{ __('Mean waiting time tracked against the 60-min MOH target') }}
                            </li>
                            <li class="flex items-center gap-3">
                                <span class="flex h-6 w-6 items-center justify-center rounded-full bg-careq-200/20">
                                    <span class="h-1.5 w-1.5 rounded-full bg-careq-200"></span>
                                </span>
                                {{ __('Complete audit trail for every ticket action') }}
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

            {{-- Form panel --}}
            <div class="flex flex-1 flex-col items-center justify-center px-6 py-12">
                <a href="{{ route('dashboard') }}" class="lg:hidden flex items-baseline gap-0.5 select-none mb-8" aria-label="CareQ home">
                    <span class="text-3xl font-extrabold tracking-tight text-careq-900">Care</span><span class="text-3xl font-extrabold tracking-tight text-careq-500">Q</span>
                </a>

                <div class="w-full max-w-md bg-white rounded-2xl shadow-sm ring-1 ring-gray-100 px-8 py-9">
                    {{ $slot }}
                </div>

                <p class="mt-6 text-xs text-gray-400">
                    © {{ now()->year }} CareQ · {{ __('Geofenced Clinic Queue System') }}
                </p>
            </div>
        </div>
    </body>
</html>
