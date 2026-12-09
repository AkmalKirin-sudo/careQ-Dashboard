<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex items-center justify-center px-6 py-2.5 bg-careq-900 border border-transparent rounded-full font-semibold text-sm text-white tracking-wide hover:bg-careq-700 focus:bg-careq-700 active:bg-careq-950 focus:outline-none focus:ring-2 focus:ring-careq-500 focus:ring-offset-2 shadow-sm shadow-careq-900/25 transition ease-in-out duration-150']) }}>
    {{ $slot }}
</button>
