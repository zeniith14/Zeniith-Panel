@extends('layouts.app')

@section('title', 'Modifica '.$customer->name)

@section('content')

    @php
        $tourSteps = [
            ['selector' => '[data-tour="client-form-anagrafica"]', 'title' => 'Anagrafica', 'text' => 'Ragione sociale, P.IVA, contatti, stato del cliente.'],
        ];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    <a href="{{ route('clients.show', $customer) }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-500 transition hover:text-brand-600">
        <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4"><path d="m15 6-6 6 6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Torna al dettaglio cliente
    </a>

    <h2 class="mb-6 text-xl font-light text-ink-800">Modifica cliente</h2>

    {{-- enctype multipart: serve per il caricamento del logo (Branding Manager). --}}
    <form method="POST" action="{{ route('clients.update', $customer) }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        @include('clients._form', ['customer' => $customer])

        <div class="mt-6 flex justify-end gap-3">
            <a href="{{ route('clients.show', $customer) }}" class="rounded-xl px-4 py-2.5 text-sm font-medium text-ink-600 transition hover:bg-ink-100">
                Annulla
            </a>
            <button
                type="submit"
                class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-700 active:scale-[0.98]"
            >
                <x-icon name="check-circle" class="h-4.5 w-4.5" />
                Salva modifiche
            </button>
        </div>
    </form>

@endsection
