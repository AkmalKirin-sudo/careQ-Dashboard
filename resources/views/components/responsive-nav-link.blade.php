@props(['active'])

@php
    $classes = ($active ?? false)
                ? 'block w-full ps-3 pe-4 py-2 border-l-4 border-careq-500 text-start text-base font-medium text-careq-900 bg-careq-100 focus:outline-none focus:text-careq-900 focus:bg-careq-200 focus:border-careq-400 transition duration-150 ease-in-out'
                : 'block w-full ps-3 pe-4 py-2 border-l-4 border-transparent text-start text-base font-medium text-gray-600 hover:text-careq-900 hover:bg-careq-50 hover:border-careq-300 focus:outline-none focus:text-careq-900 focus:bg-careq-50 focus:border-careq-300 transition duration-150 ease-in-out';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}>
    {{ $slot }}
</a>
