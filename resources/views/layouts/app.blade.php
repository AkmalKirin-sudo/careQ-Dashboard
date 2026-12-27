<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <!-- Runtime broadcast config (Pusher connection for Laravel Echo) -->
        <script>
            window.__BROADCAST__ = @json([
                'key' => config('broadcasting.connections.pusher.key'),
                'cluster' => config('broadcasting.connections.pusher.options.cluster'),
            ]);
        </script>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased text-[var(--ink-900)]">

        {{-- Skip link for keyboard users (DESIGN.md §12) --}}
        <a href="#queue-main" class="sr-only focus:not-sr-only focus:absolute focus:z-[60] focus:top-2 focus:left-2 focus:rounded-full focus:bg-[var(--ink-900)] focus:px-4 focus:py-2 focus:text-sm focus:text-white">
            {{ __('Skip to queue') }}
        </a>

        <div class="flex min-h-screen">
            {{-- Navigation rail (obsidian, 72px — DESIGN.md §7.1) --}}
            <aside class="hidden md:flex w-[72px] fixed inset-y-0 left-0 z-40 flex-col items-center bg-[var(--surface-obsidian)] py-6 gap-2">
                <a href="{{ route('dashboard') }}" class="mb-4" aria-label="{{ __('CareQ home') }}">
                    <span class="flex h-9 w-9 items-center justify-center rounded-full bg-white/10">
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="12" cy="12" r="9" stroke="#98DED9" stroke-width="1.75"/>
                            <path d="M12 8.4v7.2M8.4 12h7.2" stroke="#F6F6F6" stroke-width="2" stroke-linecap="round"/>
                        </svg>
                    </span>
                </a>

                @php
                    $userRole = auth()->user()->role?->value;
                    $canManageSupportingModules = in_array($userRole, ['admin', 'staff'], true);

                    $navItems = [
                        ['route' => 'dashboard', 'active' => request()->routeIs('dashboard'), 'label' => __('Queue'), 'title' => __('Queue Control')],
                        ['route' => 'queue.logs', 'active' => request()->routeIs('queue.logs'), 'label' => __('Logs'), 'title' => __('Audit Logs')],
                    ];

                    if ($canManageSupportingModules) {
                        $navItems[] = ['route' => 'announcements.index', 'active' => request()->routeIs('announcements.*'), 'label' => __('Announcements'), 'title' => __('Announcements')];
                        $navItems[] = ['route' => 'feedback.index', 'active' => request()->routeIs('feedback.*'), 'label' => __('Feedback'), 'title' => __('Feedback')];
                    }

                    // Admin-only management surface (RBAC separation).
                    if ($userRole === 'admin') {
                        $navItems[] = ['route' => 'admin.settings', 'active' => request()->routeIs('admin.settings'), 'label' => __('Admin'), 'title' => __('Clinic Settings')];
                    }
                @endphp

                @foreach ($navItems as $item)
                    <a href="{{ route($item['route']) }}"
                       title="{{ $item['title'] }}"
                       aria-label="{{ $item['title'] }}"
                       aria-current="{{ $item['active'] ? 'page' : 'false' }}"
                       class="group flex flex-col items-center gap-1 py-1">
                        <span class="flex h-11 w-11 items-center justify-center rounded-full transition
                                     {{ $item['active'] ? 'bg-white' : 'group-hover:bg-white/8' }}">
                            @if ($item['route'] === 'dashboard')
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true"
                                     style="color: {{ $item['active'] ? 'var(--teal-700)' : '#CBD5E1' }}">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h10M4 18h7"/>
                                    <circle cx="18" cy="16.5" r="3"/>
                                </svg>
                            @elseif ($item['route'] === 'queue.logs')
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true"
                                     style="color: {{ $item['active'] ? 'var(--teal-700)' : '#CBD5E1' }}">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M14 3v5h5M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8l-5-5z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 13h6M9 17h4"/>
                                </svg>
                            @elseif ($item['route'] === 'announcements.index')
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true"
                                     style="color: {{ $item['active'] ? 'var(--teal-700)' : '#CBD5E1' }}">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"/>
                                </svg>
                            @elseif ($item['route'] === 'feedback.index')
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true"
                                     style="color: {{ $item['active'] ? 'var(--teal-700)' : '#CBD5E1' }}">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z"/>
                                </svg>
                            @else
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true"
                                     style="color: {{ $item['active'] ? 'var(--teal-700)' : '#CBD5E1' }}">
                                    <circle cx="12" cy="12" r="3"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 11-2.83 2.83l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 11-4 0v-.09a1.65 1.65 0 00-1-1.51 1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 11-2.83-2.83l.06-.06a1.65 1.65 0 00.33-1.82 1.65 1.65 0 00-1.51-1H3a2 2 0 110-4h.09a1.65 1.65 0 001.51-1 1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 112.83-2.83l.06.06a1.65 1.65 0 001.82.33h0a1.65 1.65 0 001-1.51V3a2 2 0 114 0v.09a1.65 1.65 0 001 1.51h0a1.65 1.65 0 001.82-.33l.06-.06a2 2 0 112.83 2.83l-.06.06a1.65 1.65 0 00-.33 1.82v0a1.65 1.65 0 001.51 1H21a2 2 0 110 4h-.09a1.65 1.65 0 00-1.51 1z"/>
                                </svg>
                            @endif
                        </span>
                        <span class="text-[9px] leading-tight text-center font-semibold {{ $item['active'] ? 'text-white' : 'text-slate-300' }}">{{ $item['label'] }}</span>
                    </a>
                @endforeach

                <span class="flex-1"></span>

                {{-- User avatar (opens Profile) + logout pinned to the bottom (DESIGN.md §7.1) --}}
                <a href="{{ route('profile.edit') }}" title="{{ __('Profile') }} — {{ auth()->user()->name }}"
                   aria-label="{{ __('Profile') }} — {{ auth()->user()->name }}"
                   class="flex h-11 w-11 items-center justify-center rounded-full bg-white/10 text-[12px] font-bold text-white hover:bg-white/20 transition">
                    {{ strtoupper(mb_substr(auth()->user()->name, 0, 2)) }}
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" title="{{ __('Log Out') }}" aria-label="{{ __('Log Out') }}"
                            class="mt-1 flex h-11 w-11 items-center justify-center rounded-full transition hover:bg-white/8">
                        <svg class="h-6 w-6" fill="none" stroke="var(--slate-400)" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4m7 14l4-4-4-4m4 4H9"/>
                        </svg>
                    </button>
                </form>
            </aside>

            <div class="flex-1 md:pl-[72px] flex min-h-screen flex-col">

                {{-- Top utility header (64px, sticky, frosted — DESIGN.md §7.2) --}}
                @isset($header)
                    <header class="sticky top-0 z-30 frosted border-b border-[var(--border-hairline)]"
                            style="background: var(--surface-frosted); backdrop-filter: blur(12px);">
                        {{-- Mobile-only compact nav (rail hidden below md) --}}
                        <nav class="md:hidden flex items-center gap-3 overflow-x-auto px-4 py-2 border-b border-[var(--border-hairline)]">
                            <a href="{{ route('dashboard') }}" class="flex items-baseline gap-0.5 shrink-0" aria-label="CareQ home">
                                <span class="text-lg font-extrabold tracking-tight text-[var(--ink-900)]">Care</span><span class="text-lg font-extrabold tracking-tight text-[var(--teal-500)]">Q</span>
                            </a>
                            <a href="{{ route('dashboard') }}" class="text-sm font-semibold shrink-0 {{ request()->routeIs('dashboard') ? 'text-[var(--ink-900)]' : 'text-[var(--slate-500)]' }}">{{ __('Queue') }}</a>
                            <a href="{{ route('queue.logs') }}" class="text-sm font-semibold shrink-0 {{ request()->routeIs('queue.logs') ? 'text-[var(--ink-900)]' : 'text-[var(--slate-500)]' }}">{{ __('Logs') }}</a>
                            @if ($canManageSupportingModules)
                                <a href="{{ route('announcements.index') }}" class="text-sm font-semibold shrink-0 {{ request()->routeIs('announcements.*') ? 'text-[var(--ink-900)]' : 'text-[var(--slate-500)]' }}">{{ __('Announcements') }}</a>
                                <a href="{{ route('feedback.index') }}" class="text-sm font-semibold shrink-0 {{ request()->routeIs('feedback.*') ? 'text-[var(--ink-900)]' : 'text-[var(--slate-500)]' }}">{{ __('Feedback') }}</a>
                            @endif
                            <span class="flex-1"></span>
                            <form method="POST" action="{{ route('logout') }}" class="shrink-0">
                                @csrf
                                <button type="submit" class="text-xs font-semibold text-[var(--slate-500)]">{{ __('Log Out') }}</button>
                            </form>
                        </nav>
                        <div class="min-h-16 py-3 px-4 sm:px-6 flex items-center gap-4">
                            {{ $header }}
                        </div>
                    </header>
                @endisset

                {{-- Page Content --}}
                <main id="queue-main" class="flex-1 w-full max-w-[1600px] mx-auto px-4 sm:px-6 py-6">
                    {{ $slot }}
                </main>
            </div>
        </div>
    </body>
</html>
