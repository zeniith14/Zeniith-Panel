@extends('layouts.app')

@section('title', 'Profilo')

@section('content')

    @php
        $tourSteps = [
            ['selector' => '[data-tour="profile-info"]', 'title' => 'I tuoi dati', 'text' => 'Nome ed email dell\'account con cui hai fatto login.'],
            ['selector' => '[data-tour="profile-password"]', 'title' => 'Cambiare password', 'text' => 'Aggiorna la password di accesso quando vuoi.'],
            ['selector' => '[data-tour="profile-delete"]', 'title' => 'Eliminare l\'account', 'text' => 'Azione irreversibile: elimina definitivamente il tuo account. Usala solo se sei sicuro.'],
        ];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    <div class="mx-auto max-w-2xl space-y-6">
        <div data-tour="profile-info" class="rounded-2xl border border-ink-200 bg-white p-6 shadow-sm shadow-ink-900/5">
            @include('profile.partials.update-profile-information-form')
        </div>

        <div data-tour="profile-password" class="rounded-2xl border border-ink-200 bg-white p-6 shadow-sm shadow-ink-900/5">
            @include('profile.partials.update-password-form')
        </div>

        <div data-tour="profile-delete" class="rounded-2xl border border-ink-200 bg-white p-6 shadow-sm shadow-ink-900/5">
            @include('profile.partials.delete-user-form')
        </div>
    </div>

@endsection
