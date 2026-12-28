@extends('layouts.app')

@section('title', 'Modifica azione')

@section('content')

    @php
        $tourSteps = [
            ['selector' => '[data-tour="role-form"]', 'title' => 'Cambiare i permessi', 'text' => 'Spunta o togli i permessi modulo per modulo. Chi ha già questa azione riceve subito i nuovi permessi al salvataggio.'],
            ['selector' => '[data-tour="role-form-save"]', 'title' => 'Salvare le modifiche', 'text' => 'Conferma per applicare i cambiamenti a tutti gli utenti che hanno questa azione.'],
        ];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    <a href="{{ route('admin.roles.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-500 transition hover:text-brand-600">
        <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4"><path d="m15 6-6 6 6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Torna alle azioni
    </a>

    <div class="mb-6">
        <h2 class="text-xl font-light text-ink-800">Modifica «{{ $role->name }}»</h2>
        <p class="mt-1 text-sm text-ink-500">Cosa può vedere/creare/modificare/eliminare chi ha questa azione.</p>
    </div>

    <form method="POST" action="{{ route('admin.roles.update', $role) }}">
        @csrf
        @method('put')
        @include('admin.roles._form', ['role' => $role, 'modules' => $modules, 'selectedPermissions' => $selectedPermissions])
    </form>

@endsection
