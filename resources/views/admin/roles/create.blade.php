@extends('layouts.app')

@section('title', 'Nuova azione')

@section('content')

    @php
        $tourSteps = [
            ['selector' => '[data-tour="role-form"]', 'title' => 'Scegliere i permessi', 'text' => 'Per ogni modulo del gestionale (Clienti, Ordini di lavoro, ecc.) decidi cosa può fare chi avrà questa azione: vedere, creare, modificare, eliminare.'],
            ['selector' => '[data-tour="role-form-save"]', 'title' => 'Salvare e assegnare', 'text' => 'Dopo aver creato l\'azione, assegnala a uno o più utenti da Gestione utenti.'],
        ];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    <a href="{{ route('admin.roles.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-500 transition hover:text-brand-600">
        <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4"><path d="m15 6-6 6 6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Torna alle azioni
    </a>

    <div class="mb-6">
        <h2 class="text-xl font-light text-ink-800">Nuova azione</h2>
        <p class="mt-1 text-sm text-ink-500">Scegli cosa può vedere/creare/modificare/eliminare chi avrà questa azione.</p>
    </div>

    <form method="POST" action="{{ route('admin.roles.store') }}">
        @csrf
        @include('admin.roles._form', ['role' => null, 'modules' => $modules, 'selectedPermissions' => $selectedPermissions])
    </form>

@endsection
