@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'border-gray-200 bg-white rounded-xl px-4 py-2.5 text-sm text-gray-900 placeholder-gray-400 focus:border-careq-500 focus:ring-careq-500/25 focus:outline-none shadow-sm']) }}>
