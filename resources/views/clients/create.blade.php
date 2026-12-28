@extends('layouts.app')

@section('title', 'Nuovo cliente')

@section('content')

    @php
        $tourSteps = [
            ['selector' => '[data-tour="client-form-anagrafica"]', 'title' => 'Anagrafica', 'text' => 'Ragione sociale, P.IVA, contatti. Il codice Danea si può lasciare vuoto: se il cliente arriva da Danea viene sincronizzato automaticamente.'],
            ['selector' => '[data-tour="client-form-audit"]', 'title' => 'Agente di monitoraggio', 'text' => 'Il bot per questo cliente: attiva solo i moduli che paga (ore, sicurezza, diagnostica di rete, OSINT). La configurazione Zabbix vera e propria si fa dopo, per sede, dalla scheda cliente.'],
        ];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    <a href="{{ route('clients.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-500 transition hover:text-brand-600">
        <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4"><path d="m15 6-6 6 6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Torna all'elenco clienti
    </a>

    <h2 class="mb-6 text-xl font-light text-ink-800">Nuovo cliente</h2>

    <form method="POST" action="{{ route('clients.store') }}">
        @csrf

        @include('clients._form')

        <div class="mt-6 flex justify-end gap-3">
            <a href="{{ route('clients.index') }}" class="rounded-xl px-4 py-2.5 text-sm font-medium text-ink-600 transition hover:bg-ink-100">
                Annulla
            </a>
            <button
                type="submit"
                class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-700 active:scale-[0.98]"
            >
                <x-icon name="check-circle" class="h-4.5 w-4.5" />
                Crea cliente
            </button>
        </div>
    </form>

@endsection
