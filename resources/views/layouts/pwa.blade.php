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
        <link rel="apple-touch-icon" href="/icons/careq-icon.svg">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700&display=swap" rel="stylesheet" />

        <!-- Runtime broadcast config (Pusher connection for Laravel Echo) -->
        <script>
            window.__BROADCAST__ = @json([
                'key' => config('broadcasting.connections.pusher.key'),
                'cluster' => config('broadcasting.connections.pusher.options.cluster'),
            ]);
        </script>

        <!-- Scripts -->
        <script>
            window.__BROADCAST__ = @json([
                'key' => config('broadcasting.connections.pusher.key'),
                'cluster' => config('broadcasting.connections.pusher.options.cluster'),
            ]);
        </script>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-gray-900 antialiased bg-careq-50">
        <div class="mx-auto max-w-md min-h-screen bg-white shadow-sm flex flex-col">
            <header class="bg-careq-900 text-white px-5 py-4 flex items-center justify-between sticky top-0 z-20">
                <a href="{{ route('patient.queue') }}" class="flex items-baseline gap-0.5 select-none" aria-label="CareQ home">
                    <span class="text-xl font-extrabold tracking-tight text-white">Care</span><span class="text-xl font-extrabold tracking-tight text-careq-200">Q</span>
                </a>
                <span class="text-[11px] uppercase tracking-widest text-careq-200/80">{{ __('Patient Queue') }}</span>
            </header>

            <main class="flex-1 px-5 py-6">
                @yield('content')
            </main>

            <footer class="px-5 py-4 text-center text-xs text-gray-400">
                © {{ now()->year }} CareQ · {{ __('Geofenced Clinic Queue System') }}
            </footer>
        </div>
    </body>
</html>
