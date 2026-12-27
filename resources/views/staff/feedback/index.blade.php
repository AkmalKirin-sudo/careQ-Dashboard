<x-app-layout>
    <x-slot name="header">
        <div class="w-full flex flex-col sm:flex-row sm:items-center gap-2 sm:gap-4 min-w-0">
            <div class="min-w-0">
                <h1 class="truncate text-xl sm:text-2xl font-bold leading-tight tracking-[-0.01em] text-[var(--ink-900)]">
                    {{ __('Anonymous Patient Feedback') }}
                </h1>
                <p class="mt-0.5 text-sm text-[var(--slate-500)]">
                    {{ $clinic->name }} · {{ __('Aggregated satisfaction metrics · zero patient PII') }}
                </p>
            </div>
            <span class="flex-1"></span>
            <a href="{{ route('feedback.export', ['from' => $from, 'to' => $to, 'rating' => $ratingFilter]) }}"
               class="shrink-0 inline-flex items-center justify-center gap-2 rounded-full bg-[var(--ink-900)] hover:bg-[var(--ink-800)] px-5 py-2.5 text-sm font-semibold text-white transition">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 12l-4-4m4 4l4-4M4 20h16"/>
                </svg>
                {{ __('Export CSV') }}
            </a>
        </div>
    </x-slot>

    <div class="space-y-5">
        {{-- Filter bar --}}
        <section class="bg-white rounded-[20px] border border-[var(--border-hairline)] shadow-card p-5">
            <form method="GET" action="{{ route('feedback.index') }}" class="flex flex-wrap items-end gap-3">
                <div>
                    <label for="from" class="block text-[11px] font-semibold uppercase tracking-wider text-[var(--slate-500)]">{{ __('From Date') }}</label>
                    <input id="from" name="from" type="date" value="{{ $from }}"
                           class="mt-1 rounded-full border border-transparent bg-[var(--surface-subtle)] h-10 px-4 text-sm text-[var(--ink-900)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition">
                </div>

                <div>
                    <label for="to" class="block text-[11px] font-semibold uppercase tracking-wider text-[var(--slate-500)]">{{ __('To Date') }}</label>
                    <input id="to" name="to" type="date" value="{{ $to }}"
                           class="mt-1 rounded-full border border-transparent bg-[var(--surface-subtle)] h-10 px-4 text-sm text-[var(--ink-900)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition">
                </div>

                <div>
                    <label for="rating" class="block text-[11px] font-semibold uppercase tracking-wider text-[var(--slate-500)]">{{ __('Rating') }}</label>
                    <select id="rating" name="rating"
                            class="careq-select mt-1 rounded-full border border-transparent bg-[var(--surface-subtle)] h-10 pl-4 pr-8 text-sm font-medium text-[var(--ink-900)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition">
                        <option value="all" @selected($ratingFilter === 'all')>{{ __('All ratings') }}</option>
                        @foreach ([5, 4, 3, 2, 1] as $star)
                            <option value="{{ $star }}" @selected($ratingFilter === (string) $star)>{{ $star }} {{ $star === 1 ? __('Star') : __('Stars') }}</option>
                        @endforeach
                    </select>
                </div>

                <button type="submit"
                        class="inline-flex items-center justify-center rounded-full bg-[var(--teal-700)] hover:bg-[#0B5F58] px-5 h-10 text-sm font-semibold text-white transition">
                    {{ __('Apply') }}
                </button>

                <a href="{{ route('feedback.index') }}"
                   class="inline-flex items-center justify-center rounded-full bg-[var(--surface-subtle)] hover:bg-[#E6F1EE] px-4 h-10 text-sm font-medium text-[var(--slate-600)] transition">
                    {{ __('Last 30 Days') }}
                </a>
            </form>
        </section>

        {{-- Top 3 KPI Bento Cards --}}
        <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
            <section class="rounded-[20px] p-5 text-white flex flex-col justify-between"
                     style="background: var(--gradient-hero); box-shadow: var(--shadow-hero);">
                <p class="text-xs font-semibold uppercase tracking-widest text-white/80">{{ __('Average Rating') }}</p>
                <div class="mt-3 flex items-baseline gap-2">
                    <span class="text-4xl font-extrabold tabular-nums leading-none">
                        {{ $averageRating !== null ? number_format($averageRating, 2) : '—' }}
                    </span>
                    @if ($averageRating !== null)
                        <span class="text-sm font-semibold text-white/80">/ 5.00</span>
                    @endif
                </div>
                <p class="mt-2 text-xs text-white/80">
                    {{ $totalResponses > 0 ? __('Across selected date range') : __('No ratings recorded in this period') }}
                </p>
            </section>

            <section class="bg-white rounded-[20px] border border-[var(--border-hairline)] shadow-card p-5 flex flex-col justify-between">
                <p class="text-xs font-semibold uppercase tracking-widest text-[var(--slate-500)]">{{ __('Total Responses') }}</p>
                <div class="mt-3 text-4xl font-extrabold tabular-nums leading-none text-[var(--ink-900)]">
                    {{ number_format($totalResponses) }}
                </div>
                <p class="mt-2 text-xs text-[var(--slate-500)]">
                    {{ __('Strictly anonymous submissions') }}
                </p>
            </section>

            <section class="bg-white rounded-[20px] border border-[var(--border-hairline)] shadow-card p-5 flex flex-col justify-between">
                <p class="text-xs font-semibold uppercase tracking-widest text-[var(--slate-500)]">{{ __('Response Rate') }}</p>
                <div class="mt-3 text-4xl font-extrabold tabular-nums leading-none text-[var(--teal-700)]">
                    {{ $totalCompleted > 0 ? number_format($responseRate, 1).'%' : '0%' }}
                </div>
                <p class="mt-2 text-xs text-[var(--slate-500)] tabular-nums">
                    {{ number_format($totalResponses) }} {{ __('of') }} {{ number_format($totalCompleted) }} {{ __('completed visits') }}
                </p>
            </section>
        </div>

        {{-- Distribution Chart + Breakdown --}}
        <div class="grid grid-cols-1 xl:grid-cols-12 gap-5">
            <section class="xl:col-span-5 bg-white rounded-[20px] border border-[var(--border-hairline)] shadow-card p-5">
                <h2 class="text-base font-semibold text-[var(--ink-900)]">{{ __('Rating Distribution') }}</h2>
                <p class="mt-0.5 text-xs text-[var(--slate-500)]">{{ __('Breakdown by star rating (5 stars to 1 star)') }}</p>

                <div class="relative h-56 mt-4">
                    <canvas id="feedback-distribution-chart"
                            data-distribution='@json($distribution)'
                            aria-label="{{ __('Star rating distribution chart') }}"></canvas>
                </div>

                <dl class="mt-4 space-y-2 border-t border-[var(--border-hairline)] pt-4">
                    @foreach ($distribution as $row)
                        <div class="flex items-center justify-between text-xs">
                            <dt class="font-semibold text-[var(--ink-900)]">{{ $row['rating'] }} {{ $row['rating'] === 1 ? __('Star') : __('Stars') }}</dt>
                            <dd class="tabular-nums text-[var(--slate-600)]">
                                <span class="font-bold text-[var(--ink-900)]">{{ $row['count'] }}</span>
                                <span class="text-[var(--slate-400)]">({{ number_format($row['percentage'], 1) }}%)</span>
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            {{-- Paginated Anonymous Comments --}}
            <section class="xl:col-span-7 bg-white rounded-[20px] border border-[var(--border-hairline)] shadow-card overflow-hidden flex flex-col">
                <div class="px-5 py-4 border-b border-[var(--border-hairline)] flex items-center justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold text-[var(--ink-900)]">{{ __('Anonymous Patient Comments') }}</h2>
                        <p class="text-xs text-[var(--slate-500)]">{{ __('Patient names, phone numbers, and ticket numbers are never displayed or exported.') }}</p>
                    </div>
                    <span class="shrink-0 inline-flex items-center rounded-full bg-[var(--teal-50)] px-3 py-1 text-xs font-semibold text-[var(--teal-700)] tabular-nums">
                        {{ $comments->total() }} {{ __('shown') }}
                    </span>
                </div>

                <div class="divide-y divide-[var(--border-hairline)] flex-1">
                    @forelse ($comments as $item)
                        <article class="px-5 py-4 hover:bg-[var(--surface-subtle)]/60 transition">
                            <div class="flex items-center justify-between gap-3">
                                <div class="inline-flex items-center gap-1" aria-label="{{ $item->rating }} out of 5 stars">
                                    @for ($star = 1; $star <= 5; $star++)
                                        <svg class="h-4 w-4 {{ $star <= $item->rating ? 'text-[#F59E0B]' : 'text-[#CBD5E1]' }}"
                                             fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                                            <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                                        </svg>
                                    @endfor
                                    <span class="ms-1.5 inline-flex items-center rounded-full bg-[var(--surface-subtle)] px-2 py-0.5 text-[11px] font-bold text-[var(--ink-900)] tabular-nums">
                                        {{ $item->rating }}/5
                                    </span>
                                </div>
                                <time class="text-xs text-[var(--slate-500)] tabular-nums">
                                    {{ $item->created_at?->timezone($timezone)->format('d M Y, H:i') }} MYT
                                </time>
                            </div>

                            @if (filled($item->comment))
                                <p class="mt-2 text-sm text-[var(--ink-900)] leading-relaxed">{{ $item->comment }}</p>
                            @else
                                <p class="mt-2 text-sm italic text-[var(--slate-400)]">{{ __('No written comment') }}</p>
                            @endif
                        </article>
                    @empty
                        <div class="py-12 px-5 text-center text-sm text-[var(--slate-500)]">
                            {{ __('No feedback responses found for the selected filters.') }}
                        </div>
                    @endforelse
                </div>

                @if ($comments->hasPages())
                    <div class="border-t border-[var(--border-hairline)] px-5 py-3">
                        {{ $comments->links() }}
                    </div>
                @endif
            </section>
        </div>
    </div>

    @vite(['resources/js/feedback.js'])
</x-app-layout>
