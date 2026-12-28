<x-guest-layout>
    <div class="mb-5 text-center">
        <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-brand-50 text-brand-600">
            <x-icon name="check-circle" class="h-6 w-6" />
        </div>
        <h2 class="text-lg font-semibold text-ink-900">Conferma il tuo account</h2>
        <p class="mt-1.5 text-sm text-ink-500">
            Abbiamo inviato un codice a 6 cifre a <strong>{{ auth()->user()->email }}</strong>. Inseriscilo qui sotto per attivare l'account.
        </p>
    </div>

    @if (session('status') === 'verification-code-sent')
        <div class="mb-4 rounded-xl bg-success-50 px-4 py-3 text-sm font-medium text-success-700">
            Un nuovo codice è stato inviato all'indirizzo email indicato in fase di registrazione.
        </div>
    @endif

    <form method="POST" action="{{ route('verification.confirm') }}">
        @csrf

        <x-input-label for="code" value="Codice di attivazione" class="sr-only" />
        <input
            id="code"
            name="code"
            type="text"
            inputmode="numeric"
            autocomplete="one-time-code"
            maxlength="6"
            required
            autofocus
            placeholder="123456"
            class="w-full rounded-xl border border-ink-200 px-4 py-3 text-center font-mono text-2xl tracking-[0.5em] text-ink-800 placeholder:tracking-normal placeholder:text-ink-300 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
        />
        <x-input-error :messages="$errors->get('code')" class="mt-2 text-center" />

        <x-primary-button class="mt-5 w-full justify-center">
            Attiva account
        </x-primary-button>
    </form>

    <form method="POST" action="{{ route('verification.send') }}" class="mt-4 text-center">
        @csrf
        <button type="submit" class="text-sm font-medium text-brand-600 hover:underline">
            Non hai ricevuto il codice? Invialo di nuovo
        </button>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="mt-3 text-center">
        @csrf
        <button type="submit" class="text-sm text-ink-400 hover:text-ink-600 hover:underline">
            Esci
        </button>
    </form>
</x-guest-layout>
