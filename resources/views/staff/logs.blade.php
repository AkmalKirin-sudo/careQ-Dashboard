<x-app-layout>
    <x-slot name="header">
        <div class="w-full">
            <p class="text-xs font-semibold uppercase tracking-widest text-teal-600">{{ now()->translatedFormat('l, d F Y') }}</p>
            <h1 class="mt-1 font-extrabold text-2xl text-careq-900 leading-tight">
                {{ __('Queue Audit Log') }} — {{ $clinic->name }}
            </h1>
        </div>
    </x-slot>

    <div class="py-10 px-4 sm:px-6 lg:px-8">
        {{-- Filter tabs + search --}}
        <div class="flex flex-wrap items-center gap-3 mb-6">
            <a href="{{ route('queue.logs', array_filter(['q' => $search])) }}"
               class="rounded-full px-5 py-2.5 text-sm font-semibold transition {{ $filter === null ? 'bg-careq-900 text-white shadow-sm shadow-careq-900/30' : 'bg-white text-gray-600 ring-1 ring-gray-200 hover:text-careq-900 hover:ring-gray-300' }}">
                All Events
            </a>
            <a href="{{ route('queue.logs', array_filter(['event' => 'void', 'q' => $search])) }}"
               class="rounded-full px-5 py-2.5 text-sm font-semibold transition {{ $filter === 'void' ? 'bg-rose-600 text-white shadow-sm shadow-rose-600/30' : 'bg-white text-gray-600 ring-1 ring-gray-200 hover:text-careq-900 hover:ring-gray-300' }}">
                Voided Only
            </a>

            <form method="GET" action="{{ route('queue.logs') }}" class="relative ml-2">
                @if ($filter)
                    <input type="hidden" name="event" value="{{ $filter }}">
                @endif
                <svg class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 h-4 w-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 10.5a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z"/>
                </svg>
                <input type="search" name="q" value="{{ $search }}"
                       placeholder="{{ __('Search ticket or patient…') }}"
                       aria-label="{{ __('Search audit log') }}"
                       class="w-64 rounded-full border-gray-200 bg-white pl-10 pr-4 py-2.5 text-sm text-gray-900 placeholder-gray-400 shadow-sm focus:border-careq-500 focus:ring-careq-500/25 focus:outline-none">
            </form>

            <a href="{{ route('dashboard') }}"
               class="ms-auto inline-flex items-center gap-1 rounded-full px-4 py-2 text-sm font-medium text-gray-500 hover:text-careq-900 hover:bg-gray-50">
                ← Back to Dashboard
            </a>
        </div>

        <div class="rounded-2xl bg-white shadow-sm ring-1 ring-gray-100 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="text-left text-[11px] font-semibold uppercase tracking-wider text-gray-400 bg-gray-50/70">
                            <th class="py-3 px-4">Time</th>
                            <th class="py-3 px-4">Ticket</th>
                            <th class="py-3 px-4">Transition</th>
                            <th class="py-3 px-4">Event</th>
                            <th class="py-3 px-4">Actor</th>
                            <th class="py-3 px-4">Notes</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        @forelse ($logs as $log)
                            <tr class="text-gray-800 transition hover:bg-gray-50/70 {{ $log->event_name === 'ticket_voided' ? 'bg-rose-50/50' : '' }}">
                                <td class="py-3 px-4 whitespace-nowrap tabular-nums text-gray-500">
                                    {{ $log->created_at?->format('d M Y, H:i') }}
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span class="font-semibold text-careq-900">{{ $log->ticket?->ticket_number ?? '—' }}</span>
                                    @if ($log->ticket?->trashed())
                                        <span class="ms-1 inline-flex items-center rounded-full bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-rose-600">voided</span>
                                    @endif
                                    <div class="text-xs text-gray-500">{{ $log->ticket?->patient?->full_name }}</div>
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    @if ($log->from_state && $log->from_state->value !== $log->to_state->value)
                                        <span class="text-gray-400">{{ $log->from_state->value }}</span>
                                        <span class="text-gray-300">→</span>
                                    @endif
                                    <span class="font-medium text-gray-700">{{ $log->to_state->value }}</span>
                                </td>
                                <td class="py-3 px-4">
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{
                                        $log->event_name === 'ticket_voided'
                                            ? 'bg-rose-50 text-rose-700'
                                            : 'bg-gray-100 text-gray-600'
                                    }}">
                                        {{ str_replace('_', ' ', $log->event_name) }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span class="text-xs uppercase tracking-wide text-gray-400">{{ $log->actor_type }}</span>
                                    @if ($log->triggeredBy)
                                        <div class="text-xs text-gray-500">{{ $log->triggeredBy->name }}</div>
                                    @endif
                                </td>
                                <td class="py-3 px-4 text-gray-500 max-w-xs">
                                    {{ $log->notes ?? '—' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-12 text-center text-sm text-gray-400">
                                    {{ $search
                                        ? __('No log entries match ":search".', ['search' => $search])
                                        : ($event === 'void' ? __('No voided tickets in the audit trail.') : __('No log entries yet.')) }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="border-t border-gray-100 px-4 py-3">
                {{ $logs->links() }}
            </div>
        </div>
    </div>
</x-app-layout>
