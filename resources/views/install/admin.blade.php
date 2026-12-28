<x-guest-layout>
    <h1 class="mb-1 text-center text-lg font-semibold text-ink-900">Crea l'account amministratore</h1>
    <p class="mb-6 text-center text-sm text-ink-500">Passo 3 di 3 — questo sarà l'utente root, può fare tutto nel gestionale.</p>

    <form
        method="POST"
        action="{{ route('install.admin.store') }}"
        x-data="{ submitting: false }"
        @pageshow.window="if ($event.persisted) submitting = false"
        @submit="if (submitting) { $event.preventDefault(); return; } submitting = true"
    >
        @csrf

        <div>
            <x-input-label for="name" value="Nome" />
            <x-text-input id="name" name="name" class="mt-1 block w-full" :value="old('name')" required autofocus />
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label for="email" value="Email" />
            <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email')" required autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label for="password" value="Password" />
            <x-text-input id="password" name="password" type="password" class="mt-1 block w-full" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="mt-4">
            <x-input-label for="password_confirmation" value="Conferma password" />
            <x-text-input id="password_confirmation" name="password_confirmation" type="password" class="mt-1 block w-full" required autocomplete="new-password" />
        </div>

        <div class="mt-6">
            <x-primary-button class="w-full" x-bind:disabled="submitting" x-bind:aria-busy="submitting">
                <span x-show="!submitting">Crea account e completa l'installazione</span>
                <span x-show="submitting" x-cloak>Creazione in corso…</span>
            </x-primary-button>
            <p x-show="submitting" x-cloak role="status" class="mt-2 text-center text-xs text-ink-500">Può richiedere qualche secondo: non chiudere e non ricaricare la pagina.</p>
        </div>
    </form>
</x-guest-layout>
