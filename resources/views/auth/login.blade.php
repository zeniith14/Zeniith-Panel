<x-guest-layout>
    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    @if (config('demo.enabled'))
        <div class="mb-4 rounded-lg border border-brand-600 p-3 text-sm text-ink-600">
            <p class="font-semibold">Demo pubblica: dati finti, ripristinati ogni notte.</p>
            <p>Email: <code>{{ config('demo.email') }}</code></p>
            <p>Password: <code>{{ config('demo.password') }}</code></p>
        </div>
    @endif

    <form method="POST" action="{{ route('login') }}">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div class="mt-4">
            <x-input-label for="password" :value="__('Password')" />

            <x-text-input id="password" class="block mt-1 w-full"
                            type="password"
                            name="password"
                            required autocomplete="current-password" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Remember Me -->
        <div class="block mt-4">
            <label for="remember_me" class="inline-flex items-center">
                <input id="remember_me" type="checkbox" class="rounded border-ink-300 text-brand-600 focus:ring-accent-300" name="remember">
                <span class="ms-2 text-sm text-ink-600">{{ __('Remember me') }}</span>
            </label>
        </div>

        <div class="mt-5 flex flex-col gap-3">
            <x-primary-button class="w-full">
                {{ __('Log in') }}
            </x-primary-button>

            @if (Route::has('password.request'))
                <a class="block truncate text-center text-sm text-brand-600 hover:underline focus:outline-none focus:ring-2 focus:ring-accent-300" href="{{ route('password.request') }}">
                    {{ __('Forgot your password?') }}
                </a>
            @endif
        </div>
    </form>

    @if (Route::has('password.request'))
        <x-slot name="footer">
            <p>Se hai già contattato il nostro supporto sei già registrato con il tuo indirizzo email.<br>
            Puoi richiedere la password <a href="{{ route('password.request') }}">qui</a>.</p>
        </x-slot>
    @endif
</x-guest-layout>
