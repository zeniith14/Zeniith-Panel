@extends('layouts.app')

@section('title', 'Nuova richiesta di firma')

@section('content')
@php
    $defaultSigners = old('signers', [
        [
            'name' => $selectedDocument?->customer?->name ?? '',
            'email' => $selectedDocument?->customer?->email ?? '',
            'role_label' => 'Cliente',
        ],
    ]);
@endphp
<div class="mx-auto max-w-4xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-5 flex items-center justify-between">
        <div>
            <h1 class="text-xl font-semibold text-ink-900">Nuova richiesta di firma</h1>
            <p class="text-sm text-ink-500">Seleziona un documento dall'archivio e indica uno o più firmatari.</p>
        </div>
        <a href="{{ route('signatures.index') }}" class="text-sm font-medium text-ink-600 hover:underline">Torna all'elenco</a>
    </div>

    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('signatures.store') }}" class="space-y-5 rounded-2xl border border-ink-100 bg-white p-6">
        @csrf

        <div>
            <label class="mb-1.5 block text-sm font-medium text-ink-700">Documento da firmare *</label>
            <select name="document_id" required class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800">
                <option value="">Seleziona un documento...</option>
                @foreach ($documents as $doc)
                    <option value="{{ $doc->id }}" @selected(old('document_id', $selectedDocument?->id) == $doc->id)>
                        {{ $doc->number ? "{$doc->number} · " : '' }}{{ $doc->title }}{{ $doc->customer ? " ({$doc->customer->name})" : '' }}
                    </option>
                @endforeach
            </select>
            @if ($selectedVersion)
                <input type="hidden" name="document_version_id" value="{{ $selectedVersion->id }}" />
                <p class="mt-1 text-xs text-ink-500">Versione selezionata: v{{ $selectedVersion->version_number }}</p>
            @endif
        </div>

        <div>
            <label class="mb-1.5 block text-sm font-medium text-ink-700">Titolo richiesta *</label>
            <input type="text" name="title" value="{{ old('title', $selectedDocument?->title) }}" required maxlength="200" placeholder="es. Contratto fornitura servizi 2026" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm" />
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Ordine di firma *</label>
                <select name="signing_order" required class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm">
                    <option value="parallel" @selected(old('signing_order', 'parallel') === 'parallel')>Parallelo (tutti firmano in qualsiasi ordine)</option>
                    <option value="sequential" @selected(old('signing_order') === 'sequential')>Sequenziale (un firmatario alla volta nell'ordine sotto)</option>
                </select>
            </div>
            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Validità link (giorni) *</label>
                <input type="number" name="expires_days" min="1" max="180" value="{{ old('expires_days', 14) }}" required class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm" />
            </div>
        </div>

        <fieldset class="space-y-3 border-t border-ink-100 pt-4" x-data="{ signers: @js($defaultSigners), add() { this.signers.push({ name: '', email: '', role_label: '' }) } }">
            <div class="flex items-center justify-between">
                <legend class="text-sm font-semibold text-ink-900">Firmatari *</legend>
                <button type="button" @click="add()" class="rounded-lg bg-ink-100 px-3 py-1 text-xs font-medium text-ink-700 hover:bg-ink-200">+ Aggiungi firmatario</button>
            </div>
            <template x-for="(s, idx) in signers" :key="idx">
                <div class="grid grid-cols-1 gap-2 sm:grid-cols-12">
                    <input type="text" :name="`signers[${idx}][name]`" x-model="s.name" required placeholder="Nome e cognome *" class="rounded-xl border border-ink-200 px-3 py-2 text-sm sm:col-span-4" />
                    <input type="email" :name="`signers[${idx}][email]`" x-model="s.email" required placeholder="Email *" class="rounded-xl border border-ink-200 px-3 py-2 text-sm sm:col-span-4" />
                    <input type="text" :name="`signers[${idx}][role_label]`" x-model="s.role_label" placeholder="Ruolo (es. Cliente)" class="rounded-xl border border-ink-200 px-3 py-2 text-sm sm:col-span-3" />
                    <button type="button" x-show="signers.length > 1" @click="signers.splice(idx, 1)" class="rounded-xl text-xs font-medium text-critical-600 hover:bg-critical-50 sm:col-span-1">Togli</button>
                </div>
            </template>
        </fieldset>

        <div>
            <label class="mb-1.5 block text-sm font-medium text-ink-700">Messaggio ai firmatari</label>
            <textarea name="message" rows="3" placeholder="Le inviamo il documento da visionare e firmare..." class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">{{ old('message') }}</textarea>
        </div>

        <div class="flex justify-end gap-3 border-t border-ink-100 pt-4">
            <a href="{{ route('signatures.index') }}" class="rounded-xl px-4 py-2 text-sm font-medium text-ink-600 hover:bg-ink-50">Annulla</a>
            <button type="submit" class="rounded-xl bg-brand-600 px-5 py-2 text-sm font-semibold text-white hover:bg-brand-700">Crea e invia richiesta</button>
        </div>
    </form>
</div>
@endsection
