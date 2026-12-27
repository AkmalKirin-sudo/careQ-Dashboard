@php
    $startsAtValue = old('starts_at', isset($announcement) && $announcement->starts_at
        ? $announcement->starts_at->timezone($timezone)->format('Y-m-d\TH:i')
        : '');
    $endsAtValue = old('ends_at', isset($announcement) && $announcement->ends_at
        ? $announcement->ends_at->timezone($timezone)->format('Y-m-d\TH:i')
        : '');
    $isActiveChecked = (bool) old('is_active', isset($announcement) ? $announcement->is_active : true);
    $severityValue = old('severity', $announcement->severity ?? 'info');
@endphp

<div class="space-y-5">
    <div>
        <label for="title" class="block text-xs font-semibold uppercase tracking-wider text-[var(--slate-500)]">
            {{ __('Title') }} <span class="text-[#B91C1C]">*</span>
        </label>
        <input id="title" name="title" type="text" maxlength="120" required
               value="{{ old('title', $announcement->title ?? '') }}"
               placeholder="{{ __('e.g. Pharmacy counter closes at 4:30 PM today') }}"
               class="mt-1.5 block w-full h-12 rounded-full border border-transparent bg-[var(--surface-subtle)] px-4 text-sm text-[var(--ink-900)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition">
        <x-input-error :messages="$errors->get('title')" class="mt-1.5" />
    </div>

    <div>
        <label for="body" class="block text-xs font-semibold uppercase tracking-wider text-[var(--slate-500)]">
            {{ __('Message') }} <span class="text-[#B91C1C]">*</span>
        </label>
        <textarea id="body" name="body" rows="4" maxlength="1000" required
                  placeholder="{{ __('Share clear, concise instructions for waiting patients…') }}"
                  class="mt-1.5 block w-full rounded-[20px] border border-transparent bg-[var(--surface-subtle)] p-4 text-sm text-[var(--ink-900)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition">{{ old('body', $announcement->body ?? '') }}</textarea>
        <p class="mt-1 text-xs text-[var(--slate-500)]">{{ __('Maximum 1,000 characters. Plain text only.') }}</p>
        <x-input-error :messages="$errors->get('body')" class="mt-1.5" />
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div>
            <label for="severity" class="block text-xs font-semibold uppercase tracking-wider text-[var(--slate-500)]">
                {{ __('Severity') }} <span class="text-[#B91C1C]">*</span>
            </label>
            <select id="severity" name="severity" required
                    class="careq-select mt-1.5 block w-full h-12 rounded-full border border-transparent bg-[var(--surface-subtle)] px-4 text-sm font-medium text-[var(--ink-900)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition">
                <option value="info" @selected($severityValue === 'info')>{{ __('Info — General clinic notice') }}</option>
                <option value="warning" @selected($severityValue === 'warning')>{{ __('Warning — Delay or service change') }}</option>
                <option value="urgent" @selected($severityValue === 'urgent')>{{ __('Urgent — High-priority alert') }}</option>
            </select>
            <x-input-error :messages="$errors->get('severity')" class="mt-1.5" />
        </div>

        <div class="flex items-end pb-1.5">
            <label class="inline-flex items-center gap-3 cursor-pointer select-none rounded-full bg-[var(--surface-subtle)] px-4 h-12 w-full">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked($isActiveChecked)
                       class="h-4 w-4 rounded border-[var(--border-strong)] text-[var(--teal-700)] focus:ring-[var(--teal-500)]">
                <span class="text-sm font-semibold text-[var(--ink-900)]">{{ __('Active (visible during schedule window)') }}</span>
            </label>
            <x-input-error :messages="$errors->get('is_active')" class="mt-1.5" />
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div>
            <label for="starts_at" class="block text-xs font-semibold uppercase tracking-wider text-[var(--slate-500)]">
                {{ __('Starts At') }} <span class="font-normal normal-case text-[var(--slate-400)]">({{ __('optional, MYT') }})</span>
            </label>
            <input id="starts_at" name="starts_at" type="datetime-local"
                   value="{{ $startsAtValue }}"
                   class="mt-1.5 block w-full h-12 rounded-full border border-transparent bg-[var(--surface-subtle)] px-4 text-sm text-[var(--ink-900)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition">
            <p class="mt-1 text-xs text-[var(--slate-500)]">{{ __('Leave blank to publish immediately.') }}</p>
            <x-input-error :messages="$errors->get('starts_at')" class="mt-1.5" />
        </div>

        <div>
            <label for="ends_at" class="block text-xs font-semibold uppercase tracking-wider text-[var(--slate-500)]">
                {{ __('Ends At') }} <span class="font-normal normal-case text-[var(--slate-400)]">({{ __('optional, MYT') }})</span>
            </label>
            <input id="ends_at" name="ends_at" type="datetime-local"
                   value="{{ $endsAtValue }}"
                   class="mt-1.5 block w-full h-12 rounded-full border border-transparent bg-[var(--surface-subtle)] px-4 text-sm text-[var(--ink-900)] focus:bg-white focus:border-[var(--border-strong)] focus:outline-none transition">
            <p class="mt-1 text-xs text-[var(--slate-500)]">{{ __('Leave blank for no automatic expiry.') }}</p>
            <x-input-error :messages="$errors->get('ends_at')" class="mt-1.5" />
        </div>
    </div>
</div>
