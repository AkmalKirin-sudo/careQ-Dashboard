<x-app-layout>
    <x-slot name="header">
        <div class="w-full flex items-center gap-4 min-w-0">
            <div class="min-w-0">
                <h1 class="truncate text-xl sm:text-2xl font-bold leading-tight tracking-[-0.01em] text-[var(--ink-900)]">
                    {{ __('Edit Announcement') }}
                </h1>
                <p class="mt-0.5 text-sm text-[var(--slate-500)]">{{ $clinic->name }} · {{ __('Timezone: Asia/Kuala_Lumpur (MYT)') }}</p>
            </div>
            <span class="flex-1"></span>
            <a href="{{ route('announcements.index') }}"
               class="shrink-0 inline-flex items-center rounded-full bg-[var(--surface-subtle)] hover:bg-[#E6F1EE] px-4 py-2 text-sm font-semibold text-[var(--ink-900)] transition">
                ← {{ __('Back to Announcements') }}
            </a>
        </div>
    </x-slot>

    <div class="max-w-3xl">
        <section class="bg-white rounded-[20px] border border-[var(--border-hairline)] shadow-card p-6">
            <form method="POST" action="{{ route('announcements.update', $announcement) }}" class="space-y-6">
                @csrf
                @method('PUT')

                @include('staff.announcements._form', ['announcement' => $announcement])

                <div class="flex items-center justify-end gap-2 pt-2 border-t border-[var(--border-hairline)]">
                    <a href="{{ route('announcements.index') }}"
                       class="rounded-full bg-[var(--surface-subtle)] hover:bg-[#E6F1EE] px-5 py-2.5 text-sm font-medium text-[var(--ink-900)] transition">
                        {{ __('Cancel') }}
                    </a>
                    <button type="submit"
                            class="rounded-full bg-[var(--ink-900)] hover:bg-[var(--ink-800)] px-6 py-2.5 text-sm font-semibold text-white transition">
                        {{ __('Save Changes') }}
                    </button>
                </div>
            </form>
        </section>
    </div>
</x-app-layout>
