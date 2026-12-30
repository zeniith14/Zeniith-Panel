@extends('layouts.app')

@section('title', $item->exists ? 'Modifica '.$item->sku : 'Nuova voce')

@section('content')
    @php $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800'; @endphp
    <div class="max-w-2xl space-y-4">
        <a href="{{ route('catalog.index') }}" class="text-sm font-medium text-brand-600">← Torna al catalogo</a>
        <h1 class="text-xl font-light text-ink-800">{{ $item->exists ? $item->name : 'Nuova voce di catalogo' }}</h1>
        @if ($errors->any())<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

        <form method="POST" action="{{ $item->exists ? route('catalog.update', $item) : route('catalog.store') }}" class="grid gap-4 rounded-2xl border border-ink-200 bg-white p-5 sm:grid-cols-2">
            @csrf
            @if ($item->exists) @method('PUT') @endif
            <label class="text-sm font-medium text-ink-700 sm:col-span-2">Nome
                <input name="name" required maxlength="255" value="{{ old('name', $item->name) }}" class="{{ $input }} mt-1">
            </label>
            <label class="text-sm font-medium text-ink-700">SKU
                <input name="sku" maxlength="30" value="{{ old('sku', $item->sku) }}" placeholder="Automatico" class="{{ $input }} mt-1 font-mono">
            </label>
            <label class="text-sm font-medium text-ink-700">Codice a barre
                <input name="barcode" maxlength="64" value="{{ old('barcode', $item->barcode) }}" class="{{ $input }} mt-1 font-mono">
            </label>
            <label class="text-sm font-medium text-ink-700">Tipo
                <select name="type" class="{{ $input }} mt-1">
                    @foreach ($types as $type)<option value="{{ $type->value }}" @selected(old('type', $item->type->value) === $type->value)>{{ $type->label() }}</option>@endforeach
                </select>
            </label>
            <label class="text-sm font-medium text-ink-700">Prezzo base (€, senza IVA)
                <input type="number" step="any" min="0" name="base_price" required value="{{ old('base_price', $item->exists ? (float) $item->base_price : '') }}" class="{{ $input }} mt-1">
            </label>
            <label class="text-sm font-medium text-ink-700">Unità di misura
                <input name="unit" required maxlength="20" value="{{ old('unit', $item->unit) }}" class="{{ $input }} mt-1">
            </label>
            <label class="text-sm font-medium text-ink-700">IVA
                <select name="tax_rate_id" class="{{ $input }} mt-1">
                    @foreach ($taxRates as $rate)<option value="{{ $rate->id }}" @selected((int) old('tax_rate_id', $item->tax_rate_id) === $rate->id)>{{ $rate->name }}</option>@endforeach
                </select>
            </label>
            <label class="flex items-center gap-2 self-end pb-2.5 text-sm font-medium text-ink-700">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $item->is_active))> Attiva
            </label>
            <label class="text-sm font-medium text-ink-700 sm:col-span-2">Descrizione
                <textarea name="description" rows="3" maxlength="2000" class="{{ $input }} mt-1">{{ old('description', $item->description) }}</textarea>
            </label>
            <button class="rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white sm:col-span-2">Salva</button>
        </form>

        @if ($item->exists)
            @can('catalog.delete')
                <form method="POST" action="{{ route('catalog.destroy', $item) }}" x-data @submit="if (! confirm('Eliminare {{ $item->sku }}? I documenti già creati non cambiano.')) $event.preventDefault()">
                    @csrf @method('DELETE')
                    <button class="text-sm font-medium text-danger-600">Elimina voce</button>
                </form>
            @endcan
        @endif
    </div>
@endsection
