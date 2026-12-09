<x-guest-layout>
    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <div class="mb-8">
        <p class="text-xs font-semibold uppercase tracking-widest text-careq-500">{{ __('Staff Access') }}</p>
        <h1 class="mt-1 text-2xl font-extrabold text-careq-900">{{ __('Welcome back') }}</h1>
        <p class="mt-1.5 text-sm text-gray-500">{{ __('Log in to manage your clinic queue.') }}</p>
    </div>

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email')" class="text-sm font-semibold text-gray-700" />
            <x-text-input id="email" class="block mt-1.5 w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" placeholder="staff@careq.test" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-5">
            <x-input-label for="password" :value="__('Password')" class="text-sm font-semibold text-gray-700" />

            <x-text-input id="password" class="block mt-1.5 w-full"
                            type="password"
                            name="password"
                            required autocomplete="current-password" placeholder="••••••••" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Remember Me -->
        <div class="block mt-5">
            <label for="remember_me" class="inline-flex items-center">
                <input id="remember_me" type="checkbox" class="rounded border-gray-300 text-careq-600 focus:ring-careq-500/30 shadow-sm" name="remember">
                <span class="ms-2 text-sm text-gray-600">{{ __('Remember me') }}</span>
            </label>
        </div>

        <div class="flex flex-col gap-4 mt-7 items-stretch">
            <x-primary-button class="w-full justify-center">
                {{ __('Log in') }}
            </x-primary-button>

            <div class="flex items-center justify-between">
                @if (Route::has('password.request'))
                    <a class="text-sm font-medium text-careq-600 hover:text-careq-900 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-careq-500" href="{{ route('password.request') }}">
                        {{ __('Forgot your password?') }}
                    </a>
                @endif

                <a class="text-sm text-gray-500 hover:text-careq-900 rounded-md focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-careq-500" href="{{ route('register') }}">
                    {{ __('Need an account?') }}
                </a>
            </div>
        </div>
    </form>
</x-guest-layout>
