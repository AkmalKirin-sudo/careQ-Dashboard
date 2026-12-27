<x-app-layout>
    <x-slot name="header">
        <div class="w-full flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-4 min-w-0">
            <div class="min-w-0">
                <h1 class="truncate text-xl sm:text-2xl font-bold leading-tight tracking-[-0.01em] text-[var(--ink-900)]">
                    {{ __('Clinic Announcements') }}
                </h1>
                <p class="mt-0.5 text-sm text-[var(--slate-500)]">
                    {{ $clinic->name }} · {{ __('Live patient notices displayed on the PWA entry screen') }}
                </p>
            </div>
            <span class="flex-1"></span>
            <a href="{{ route('announcements.create') }}"
               class="shrink-0 inline-flex items-center justify-center gap-2 rounded-full bg-[var(--ink-900)] hover:bg-[var(--ink-800)] px-5 py-2.5 text-sm font-semibold text-white transition">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                </svg>
                {{ __('New Announcement') }}
            </a>
        </div>
    </x-slot>

    <div class="space-y-5" x-data="{ deleteUrl: null, deleteTitle: '' }">
        {{-- Flash notification --}}
        @if (session('status'))
            <div class="rounded-[16px] bg-[var(--teal-50)] border border-[#C9EDE4] px-4 py-3 text-sm font-semibold text-[var(--teal-700)] flex items-center gap-2" role="status">
                <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span>{{ session('status') }}</span>
            </div>
        @endif

        {{-- Status filter pills + search & severity filter bar --}}
        <section class="bg-white rounded-[20px] border border-[var(--border-hairline)] shadow-card p-5 space-y-4">
            <div class="flex flex-wrap items-center gap-2" role="navigation" aria-label="{{ __('Announcement status filters') }}">
                @foreach ([
                    'all' => ['label' => __('All'), 'dot' => '#64748B'],
                    'active' => ['label' => __('Active'), 'dot' => '#2AB3A6'],
                    'scheduled' => ['label' => __('Scheduled'), 'dot' => '#4A9EE5'],
                    'expired' => ['label' => __('Expired'), 'dot' => '#F7C948'],
                    'inactive' => ['label' => __('Inactive'), 'dot' => '#94A3B8'],
                ] as $key => $meta)
                    @php
                        $isCurrent = $status === $key;
                    @endphp
                    <a href="{{ route('announcements.index', array_filter(['q' => $search ?: null, 'severity' => $severity !== 'all' ? $severity : null, 'status' => $key !== 'all' ? $key : null])) }}"
                       class="inline-flex items-center gap-2 rounded-full px-4 h-10 text-sm font-semibold transition
                              {{ $isCurrent ? 'bg-[var(--ink-900)] text-white shadow-xs' : 'bg-[var(--surface-subtle)] text-[var(--slate-600)] hover:bg-[#E6F1EE]' }}">
                        <span class="h-2 w-2 rounded-full" style="background: {{ $meta['dot'] }};"></span>
                        {{ $meta['label'] }}
                        <span class="inline-flex items-center rounded-full h-5 min-w-5 px-1.5 text-[11px] font-bold tabular-nums
                                     {{ $isCurrent ? 'bg-white/25 text-white' : 'bg-white text-[var(--ink-900)]' }}">
                            {{ $statusCounts[$key] ?? 0 }}
                        </span>
                    </a>
                @endforeach
            </div>

            <form method="GET" action="{{ route('announcements.index') }}" class="flex flex-wrap items-center gap-3">
                @if ($status !== 'all')
                    <input type="hidden" name="status" value="{{ $status }}">
                @endif

                <div class="relative flex-1 min-w-[220px] max-w-md">
                    <svg class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 h-4 w-4 text-[var(--slate-400)]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z"/>
                    </svg>
                    <input type="search" name="q" value="{{ $search }}"
                           placeholder="{{ __('Search title or message…') }}"
                           aria-label="{{ __('Search announcements') }}"
                           class="w-full rounded-full border border-transparent bg-[var(--surface-subtle)] pl-10 pr-4 h-10 text-sm text-[var(--ink-900)] placeholder-[var(--slate-500)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition">
                </div>

                <select name="severity" aria-label="{{ __('Filter by severity') }}"
                        class="careq-select rounded-full border border-transparent bg-[var(--surface-subtle)] h-10 pl-4 pr-8 text-sm font-medium text-[var(--ink-900)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition">
                    <option value="all" @selected($severity === 'all')>{{ __('All severities') }}</option>
                    <option value="urgent" @selected($severity === 'urgent')>{{ __('Urgent') }}</option>
                    <option value="warning" @selected($severity === 'warning')>{{ __('Warning') }}</option>
                    <option value="info" @selected($severity === 'info')>{{ __('Info') }}</option>
                </select>

                <button type="submit"
                        class="inline-flex items-center justify-center rounded-full bg-[var(--teal-700)] hover:bg-[#0B5F58] px-5 h-10 text-sm font-semibold text-white transition">
                    {{ __('Apply') }}
                </button>

                @if ($search !== '' || $severity !== 'all' || $status !== 'all')
                    <a href="{{ route('announcements.index') }}"
                       class="inline-flex items-center justify-center rounded-full bg-[var(--surface-subtle)] hover:bg-[#E6F1EE] px-4 h-10 text-sm font-medium text-[var(--slate-600)] transition">
                        {{ __('Reset') }}
                    </a>
                @endif
            </form>
        </section>

        {{-- Announcements table --}}
        <section class="bg-white rounded-[20px] border border-[var(--border-hairline)] shadow-card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="text-left text-[11px] font-semibold uppercase tracking-wider text-[var(--slate-500)] bg-[var(--surface-subtle)] border-b border-[var(--border-hairline)]">
                            <th class="py-3.5 px-5">{{ __('Announcement') }}</th>
                            <th class="py-3.5 px-4">{{ __('Severity') }}</th>
                            <th class="py-3.5 px-4">{{ __('Schedule (MYT)') }}</th>
                            <th class="py-3.5 px-4">{{ __('Status') }}</th>
                            <th class="py-3.5 px-4">{{ __('Created By') }}</th>
                            <th class="py-3.5 px-5 text-right">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--border-hairline)]">
                        @forelse ($announcements as $announcement)
                            @php
                                $computed = $announcement->computed_status;
                                $severityBadge = match ($announcement->severity) {
                                    'urgent' => 'bg-[#FDECEB] text-[#B91C1C]',
                                    'warning' => 'bg-[#FEF3C7] text-[#92400E]',
                                    default => 'bg-[#E8F4FD] text-[#1D6FA5]',
                                };
                                $statusBadge = match ($computed) {
                                    'active' => 'bg-[#E3F8F2] text-[#0F766E]',
                                    'scheduled' => 'bg-[#E8F4FD] text-[#1D6FA5]',
                                    'expired' => 'bg-[#FEF3C7] text-[#92400E]',
                                    default => 'bg-[#F1F5F9] text-[#475569]',
                                };
                            @endphp
                            <tr class="hover:bg-[var(--surface-subtle)]/60 transition align-top">
                                <td class="py-4 px-5 max-w-md">
                                    <div class="font-semibold text-[var(--ink-900)]">{{ $announcement->title }}</div>
                                    <p class="mt-1 text-xs text-[var(--slate-500)] line-clamp-2 leading-relaxed">{{ $announcement->body }}</p>
                                </td>
                                <td class="py-4 px-4 whitespace-nowrap">
                                    <span class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold {{ $severityBadge }}">
                                        {{ ucfirst($announcement->severity) }}
                                    </span>
                                </td>
                                <td class="py-4 px-4 whitespace-nowrap text-xs text-[var(--slate-600)] tabular-nums">
                                    <div>
                                        <span class="text-[var(--slate-400)]">{{ __('From:') }}</span>
                                        {{ $announcement->starts_at ? $announcement->starts_at->timezone($timezone)->format('d M Y, H:i') : __('Immediate') }}
                                    </div>
                                    <div class="mt-0.5">
                                        <span class="text-[var(--slate-400)]">{{ __('Until:') }}</span>
                                        {{ $announcement->ends_at ? $announcement->ends_at->timezone($timezone)->format('d M Y, H:i') : __('No expiry') }}
                                    </div>
                                </td>
                                <td class="py-4 px-4 whitespace-nowrap">
                                    <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-bold {{ $statusBadge }}">
                                        {{ ucfirst($computed) }}
                                    </span>
                                </td>
                                <td class="py-4 px-4 whitespace-nowrap">
                                    @if ($announcement->creator)
                                        <div class="text-xs font-semibold text-[var(--ink-900)]">{{ $announcement->creator->name }}</div>
                                        <div class="text-[11px] text-[var(--slate-500)]">{{ ucfirst($announcement->creator->role?->value ?? 'staff') }}</div>
                                    @else
                                        <span class="text-xs text-[var(--slate-400)]">{{ __('System') }}</span>
                                    @endif
                                </td>
                                <td class="py-4 px-5 whitespace-nowrap text-right">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <form method="POST" action="{{ route('announcements.toggle', $announcement) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit"
                                                    class="inline-flex items-center rounded-full px-3 h-8 text-xs font-semibold transition
                                                           {{ $announcement->is_active ? 'bg-[var(--surface-subtle)] text-[var(--slate-600)] hover:bg-[#E6F1EE]' : 'bg-[var(--teal-50)] text-[var(--teal-700)] hover:bg-[#C9EDE4]' }}">
                                                {{ $announcement->is_active ? __('Deactivate') : __('Activate') }}
                                            </button>
                                        </form>
                                        <a href="{{ route('announcements.edit', $announcement) }}"
                                           class="inline-flex items-center rounded-full bg-[var(--surface-subtle)] hover:bg-[#E6F1EE] px-3 h-8 text-xs font-semibold text-[var(--ink-900)] transition">
                                            {{ __('Edit') }}
                                        </a>
                                        <button type="button"
                                                @click="deleteUrl = '{{ route('announcements.destroy', $announcement) }}'; deleteTitle = @js($announcement->title)"
                                                class="inline-flex items-center rounded-full bg-[#FDECEB] hover:bg-[#FAC9C6] px-3 h-8 text-xs font-semibold text-[#B91C1C] transition">
                                            {{ __('Delete') }}
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-12 px-5 text-center text-sm text-[var(--slate-500)]">
                                    {{ __('No announcements found matching your filters.') }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($announcements->hasPages())
                <div class="border-t border-[var(--border-hairline)] px-5 py-3">
                    {{ $announcements->links() }}
                </div>
            @endif
        </section>

        {{-- Accessible delete confirmation modal --}}
        <div x-show="deleteUrl !== null"
             x-cloak
             @keydown.escape.window="deleteUrl = null"
             class="fixed inset-0 z-[60]"
             role="dialog"
             aria-modal="true"
             aria-labelledby="delete-announcement-title">
            <div class="absolute inset-0" style="background: rgba(24, 33, 45, 0.4);" @click="deleteUrl = null"></div>
            <div class="relative min-h-full flex items-center justify-center p-4">
                <div class="w-full max-w-md rounded-[24px] bg-white p-6" style="box-shadow: var(--shadow-float);">
                    <h2 id="delete-announcement-title" class="text-lg font-bold text-[var(--ink-900)]">{{ __('Delete Announcement?') }}</h2>
                    <p class="mt-2 text-sm text-[var(--slate-500)]">
                        {{ __('This will permanently remove') }}
                        <span class="font-semibold text-[var(--ink-900)]" x-text="deleteTitle"></span>
                        {{ __('from the clinic announcement board.') }}
                    </p>
                    <form method="POST" :action="deleteUrl" class="mt-5 flex items-center justify-end gap-2">
                        @csrf
                        @method('DELETE')
                        <button type="button" @click="deleteUrl = null"
                                class="rounded-full bg-[var(--surface-subtle)] hover:bg-[#E6F1EE] px-5 py-2.5 text-sm font-medium text-[var(--ink-900)] transition">
                            {{ __('Cancel') }}
                        </button>
                        <button type="submit"
                                class="rounded-full bg-[#B91C1C] hover:bg-[#991B1B] px-5 py-2.5 text-sm font-semibold text-white transition">
                            {{ __('Delete') }}
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
