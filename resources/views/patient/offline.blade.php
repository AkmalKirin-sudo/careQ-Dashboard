@extends('layouts.pwa')

@section('title', __('Offline - CareQ'))

@section('content')
    <div class="py-10 px-4 text-center space-y-4">
        <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-[#FEF3C7]">
            <svg class="h-8 w-8 text-[#92400E]" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
            </svg>
        </div>

        <h1 class="text-xl font-bold text-[var(--ink-900)]">{{ __('You are offline') }}</h1>

        <p class="text-sm text-[var(--ink-500)] leading-relaxed max-w-[40ch] mx-auto">
            {{ __('We could not reach the clinic server. Your ticket is safe — check your connection and try again. If you are already at the clinic, the front desk can still call your number.') }}
        </p>

        <a href="{{ route('patient.queue') }}"
           class="inline-flex items-center justify-center h-12 rounded-full bg-[var(--ink-900)] px-6 text-sm font-semibold text-white hover:bg-[var(--ink-800)] transition">
            {{ __('Try Again') }}
        </a>
    </div>
@endsection
