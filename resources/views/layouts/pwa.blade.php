<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#161D6F">

        <title>@yield('title', 'CareQ — Clinic Queue')</title>

        <!-- PWA -->
        <link rel="manifest" href="/manifest.json">
        <link rel="icon" href="/icons/careq-icon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">

        <!-- Runtime broadcast config (Pusher connection for Laravel Echo) -->
        <script>
            window.__BROADCAST__ = @json([
                'key' => config('broadcasting.connections.pusher.key'),
                'cluster' => config('broadcasting.connections.pusher.options.cluster'),
            ]);
        </script>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-[var(--ink-900)] antialiased">
        {{-- Single-column mobile shell over the ambient gradient (DESIGN.md §6.4).
            No backdrop-blur on the PWA — solid frosted fallback for low-end devices. --}}
        <div class="mx-auto max-w-md min-h-screen flex flex-col"
             style="background: var(--surface-frosted-solid); padding-bottom: env(safe-area-inset-bottom);">
            <header class="sticky top-0 z-20 flex h-14 items-center justify-between px-5"
                    style="background: var(--surface-frosted-solid); border-bottom: 1px solid var(--border-hairline);">
                <a href="{{ route('patient.queue') }}" class="flex items-baseline gap-0.5 select-none" aria-label="CareQ home">
                    <span class="text-xl font-extrabold tracking-tight text-[var(--ink-900)]">Care</span><span class="text-xl font-extrabold tracking-tight text-[var(--teal-500)]">Q</span>
                </a>
                <span class="text-[11px] font-semibold uppercase tracking-widest text-[var(--ink-500)]">{{ __('Patient Queue') }}</span>
            </header>

            <main class="flex-1 px-4 py-5 sm:px-5">
                @yield('content')
            </main>

            <footer class="px-5 pb-4 pt-2 text-center text-xs text-[var(--ink-500)]">
                © {{ now()->year }} CareQ · {{ __('Geofenced Clinic Queue System') }}
            </footer>
        </div>
    </body>
</html>
