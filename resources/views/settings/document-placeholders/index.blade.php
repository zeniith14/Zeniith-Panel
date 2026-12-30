@extends('layouts.app')

@section('title', 'Placeholder e campi documento')

@section('content')
    <a href="{{ route('document-templates.index') }}" class="text-sm font-medium text-brand-600">← Torna ai template</a>
    <h2 class="mt-4 text-xl font-light text-ink-800">Placeholder e campi documento</h2>
    <p class="text-sm text-ink-500">
        Il catalogo dei campi usabili nei template (<code>@verbatim{{@endverbatim chiave @verbatim}}@endverbatim</code>).
        "Compilabile a mano" li rende disponibili nel form dinamico di preventivi/ordini. "Formula" li calcola da solo a partire da altri placeholder numerici (es. <code>offer.monthly_price * (1 - quote.discount_percent / 100)</code>).
    </p>
    @if (session('status'))<div class="mt-4 rounded-xl border border-success-200 bg-success-50 p-3 text-sm text-success-800">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="mt-4 rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

    <div class="mt-6 space-y-8">
        @foreach ($placeholders as $category => $items)
            <div>
                <h3 class="text-sm font-semibold uppercase tracking-wide text-ink-500">{{ $category }}</h3>
                <div class="mt-3 space-y-3">
                    @foreach ($items as $placeholder)
                        <form method="POST" action="{{ route('settings.document-placeholders.update', $placeholder) }}" class="rounded-2xl border border-ink-200 bg-white p-4 shadow-sm">
                            @csrf @method('PUT')
                            <div class="grid gap-3 md:grid-cols-4">
                                <input name="key" value="{{ $placeholder->key }}" placeholder="chiave (es. quote.total)" class="rounded-xl border border-ink-200 p-2.5 font-mono text-xs">
                                <select name="category" class="rounded-xl border border-ink-200 p-2.5 text-sm">
                                    @foreach ($categories as $cat)
                                        <option value="{{ $cat->value }}" @selected($placeholder->category === $cat)>{{ $cat->label() }}</option>
                                    @endforeach
                                </select>
                                <input name="label" value="{{ $placeholder->label }}" placeholder="Etichetta" class="rounded-xl border border-ink-200 p-2.5 text-sm">
                                <input name="source" value="{{ $placeholder->source }}" placeholder="percorso dati (es. quote.total)" class="rounded-xl border border-ink-200 p-2.5 font-mono text-xs">
                            </div>
                            <div class="mt-3 grid gap-3 md:grid-cols-2">
                                <input name="default_value" value="{{ $placeholder->default_value }}" placeholder="Valore di default (facoltativo)" class="rounded-xl border border-ink-200 p-2.5 text-sm">
                                <input name="calc_formula" value="{{ $placeholder->calc_formula }}" placeholder="Formula (facoltativa, es. offer.monthly_price * 0.9)" class="rounded-xl border border-ink-200 p-2.5 font-mono text-xs">
                            </div>
                            <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                                <div class="flex min-w-0 flex-wrap items-center gap-4 text-sm">
                                    <label class="flex items-center gap-2"><input type="checkbox" name="is_required" value="1" @checked($placeholder->is_required)> Obbligatorio</label>
                                    <label class="flex items-center gap-2"><input type="checkbox" name="is_manual" value="1" @checked($placeholder->is_manual)> Compilabile a mano</label>
                                    <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" @checked($placeholder->is_active)> Attivo</label>
                                    @if (($usedBy[$placeholder->key] ?? collect())->isNotEmpty())
                                        <span class="zn-badge max-w-full whitespace-normal! bg-ink-100 text-ink-600">Usato in: {{ $usedBy[$placeholder->key]->implode(', ') }}</span>
                                    @endif
                                </div>
                                <div class="flex gap-2">
                                    <button class="rounded-lg bg-ink-800 px-3 py-2 text-sm text-white">Salva</button>
                                </div>
                            </div>
                        </form>
                        <form method="POST" action="{{ route('settings.document-placeholders.destroy', $placeholder) }}" onsubmit="return confirm('Eliminare questo placeholder?')">
                            @csrf @method('DELETE')
                            <button class="text-xs text-danger-600">Elimina "{{ $placeholder->key }}"</button>
                        </form>
                    @endforeach
                </div>
            </div>
        @endforeach

        <form method="POST" action="{{ route('settings.document-placeholders.store') }}" class="rounded-2xl border border-dashed border-ink-200 bg-white p-5">
            @csrf
            <h3 class="font-semibold text-ink-900">Nuovo placeholder</h3>
            <div class="mt-3 grid gap-3 md:grid-cols-4">
                <input name="key" required placeholder="chiave (es. quote.storage_days)" class="rounded-xl border border-ink-200 p-2.5 font-mono text-xs">
                <select name="category" class="rounded-xl border border-ink-200 p-2.5 text-sm">
                    @foreach ($categories as $cat)
                        <option value="{{ $cat->value }}">{{ $cat->label() }}</option>
                    @endforeach
                </select>
                <input name="label" required placeholder="Etichetta" class="rounded-xl border border-ink-200 p-2.5 text-sm">
                <input name="source" placeholder="percorso dati (di solito uguale alla chiave)" class="rounded-xl border border-ink-200 p-2.5 font-mono text-xs">
            </div>
            <div class="mt-3 grid gap-3 md:grid-cols-2">
                <input name="default_value" placeholder="Valore di default (facoltativo)" class="rounded-xl border border-ink-200 p-2.5 text-sm">
                <input name="calc_formula" placeholder="Formula (facoltativa)" class="rounded-xl border border-ink-200 p-2.5 font-mono text-xs">
            </div>
            <div class="mt-3 flex flex-wrap items-center gap-4 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" name="is_required" value="1"> Obbligatorio</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="is_manual" value="1" checked> Compilabile a mano</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" checked> Attivo</label>
            </div>
            <button class="mt-3 rounded-lg bg-ink-800 px-3 py-2 text-sm text-white">Crea</button>
        </form>
    </div>
@endsection
