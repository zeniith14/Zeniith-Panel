@extends('layouts.app')

@section('title', 'Fatturazione Danea')

@section('content')
@php
    $tourSteps = [
        ['selector' => '[data-tour="danea-status"]', 'title' => 'Integrazione Danea', 'text' => 'Qui controlli lo stato dell’allineamento automatico delle anagrafiche da Danea Easyfatt.'],
    ];
@endphp
<x-tour-steps :steps="$tourSteps" />
<div class="space-y-6">

    {{-- Intestazione --}}
    <div>
        <h1 class="text-xl font-light text-ink-800">
            Fatturazione Danea
        </h1>

        <p class="mt-1 text-sm text-ink-500">
            Integrazione con Danea Easyfatt
        </p>
    </div>

    {{-- Stato integrazione --}}
    <div data-tour="danea-status" class="grid gap-4 md:grid-cols-3">

        <div class="rounded-2xl bg-white p-5 border border-ink-200">
            <div class="text-sm font-medium text-ink-500">
                Stato integrazione
            </div>

            <div class="mt-2 text-lg font-semibold text-ink-900">
                {{ $lastSync ? 'Operativa' : 'Da configurare' }}
            </div>

            <p class="mt-1 text-sm text-ink-500">
                {{ $lastSync ? 'Ultimo collegamento completato correttamente.' : 'Nessuna sincronizzazione ricevuta dal PC Danea.' }}
            </p>
        </div>

        <div class="rounded-2xl bg-white p-5 border border-ink-200">
            <div class="text-sm font-medium text-ink-500">
                Ultima sincronizzazione
            </div>

            <div class="mt-2 text-lg font-semibold text-ink-900">
                {{ $lastSync?->completed_at?->timezone('Europe/Rome')->format('d/m/Y H:i') ?? '-' }}
            </div>

            <p class="mt-1 text-sm text-ink-500">
                @if ($lastSync)
                    {{ $lastSync->created_count }} creati, {{ $lastSync->updated_count }} aggiornati, {{ $lastSync->excluded_count }} esclusi.
                @else
                    Nessuna sincronizzazione registrata.
                @endif
            </p>
        </div>

        <div class="rounded-2xl bg-white p-5 border border-ink-200">
            <div class="text-sm font-medium text-ink-500">
                Clienti Danea
            </div>

            <div class="mt-2 text-lg font-semibold text-ink-900">
                {{ $syncedCustomersCount }}
            </div>

            <p class="mt-1 text-sm text-ink-500">
                {{ $connectivityCustomersCount }} con servizi di connettività Zeniith.
            </p>
        </div>

    </div>

    {{-- Area principale --}}
    <div class="rounded-2xl bg-white border border-ink-200">

        <div class="border-b border-ink-100 px-6 py-4">
            <h2 class="text-lg font-semibold text-ink-900">
                Sincronizzazione anagrafiche
            </h2>

            <p class="mt-1 text-sm text-ink-500">
                I clienti con Libero 1 = NO restano esclusi; ZENIITH identifica i clienti con connettività.
            </p>
        </div>

        <div class="px-6 py-12 text-center">
            <div class="text-base font-medium text-ink-700">
                @if ($lastSync)
                    Ultimo allineamento completato: {{ $lastSync->received_count }} record elaborati.
                @else
                    In attesa del primo collegamento dal PC Danea
                @endif
            </div>
            <p class="mt-2 text-sm text-ink-500">Fatture, DDT e pagamenti verranno collegati nella fase documentale successiva.</p>
        </div>

    </div>

</div>
@endsection
