@extends('layouts.pwa')

@section('title', 'Offline — CareQ')

@section('content')
    <div class="py-12 text-center">
        <svg class="mx-auto h-16 w-16 text-careq-300" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 15a4 4 0 004 4h9a5 5 0 10-.1-9.999 5.002 5.002 0 10-9.78 2.096A4.001 4.001 0 003 15z"/>
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 20h18"/>
        </svg>
        <h1 class="mt-4 text-xl font-extrabold text-careq-900">{{ __('You are offline') }}</h1>
        <p class="mt-2 text-sm text-gray-500 leading-relaxed max-w-xs mx-auto">
            {{ __('Your queue ticket is safe. We will reconnect as soon as your mobile signal returns — no action needed.') }}
        </p>
        <button type="button" onclick="window.location.reload()"
                class="mt-6 inline-flex items-center justify-center rounded-full bg-careq-900 px-6 py-3 text-sm font-bold text-white">
            {{ __('Try Again') }}
        </button>
    </div>
@endsection
