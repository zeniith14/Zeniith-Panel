@extends('layouts.app')

@section('title', $order->exists ? 'Bozza '.$order->number : 'Nuovo ordine al fornitore')

@section('content')
    @php $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm'; @endphp
    <div class="space-y-4">
        <a href="{{ route('purchasing.orders.index') }}" class="text-sm font-medium text-brand-600">Acquisti</a>
        @include('purchasing::_messages')

        <form method="POST" action="{{ $order->exists ? route('purchasing.orders.update', $order) : route('purchasing.orders.store') }}"
            x-data="{ lines: @js($lines), add() { this.lines.push({ catalog_item_id: '', description: '', quantity: '1', unit_price: '' }) } }"
            class="space-y-4 rounded-2xl border border-ink-200 bg-white p-4">
            @csrf
            @if ($order->exists) @method('PUT') @endif
            <div class="grid gap-3 md:grid-cols-3">
                <label class="text-sm">Fornitore
                    <select name="supplier_id" required class="{{ $input }}">
                        <option value="">Scegli</option>
                        @foreach ($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected((int) old('supplier_id', $order->supplier_id) === $supplier->id)>{{ $supplier->name }}</option>@endforeach
                    </select>
                </label>
                <label class="text-sm">Merce attesa il<input type="date" name="expected_on" value="{{ old('expected_on', $order->expected_on?->toDateString()) }}" class="{{ $input }}"></label>
                <label class="text-sm">Note<input name="notes" maxlength="500" value="{{ old('notes', $order->notes) }}" class="{{ $input }}"></label>
            </div>

            <fieldset class="space-y-2">
                <legend class="text-sm font-semibold text-ink-900">Righe (prezzi IVA esclusa; lasciato vuoto, vale l’ultimo pagato)</legend>
                <template x-for="(line, index) in lines" :key="index">
                    <div class="grid gap-2 md:grid-cols-[2fr_2fr_1fr_1fr_auto]">
                        <select :name="`lines[${index}][catalog_item_id]`" x-model="line.catalog_item_id" aria-label="Voce del catalogo" class="{{ $input }}">
                            <option value="">Fuori catalogo</option>
                            @foreach ($items as $item)<option value="{{ $item->id }}">{{ $item->sku }} · {{ $item->name }}</option>@endforeach
                        </select>
                        <input :name="`lines[${index}][description]`" x-model="line.description" maxlength="255" placeholder="Descrizione (facoltativa se è a catalogo)" aria-label="Descrizione" class="{{ $input }}">
                        <input :name="`lines[${index}][quantity]`" x-model="line.quantity" type="number" step="any" min="0" required aria-label="Quantità" placeholder="Quantità" class="{{ $input }}">
                        <input :name="`lines[${index}][unit_price]`" x-model="line.unit_price" type="number" step="any" min="0" aria-label="Prezzo unitario" placeholder="Prezzo" class="{{ $input }}">
                        <button type="button" @click="lines.splice(index, 1)" x-show="lines.length > 1" class="text-sm font-medium text-danger-600">Togli</button>
                    </div>
                </template>
                <button type="button" @click="add()" class="text-sm font-semibold text-brand-600">Aggiungi riga</button>
            </fieldset>

            <button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Salva bozza</button>
        </form>

        @if ($order->exists)
            <div class="flex gap-2">
                <form method="POST" action="{{ route('purchasing.orders.status', $order) }}">
                    @csrf
                    <input type="hidden" name="status" value="ordered">
                    <button class="rounded-xl border border-ink-200 bg-white px-4 py-2 text-sm font-semibold">Conferma l’ordine</button>
                </form>
                <form method="POST" action="{{ route('purchasing.orders.status', $order) }}" onsubmit="return confirm('Annullare l’ordine?')">
                    @csrf
                    <input type="hidden" name="status" value="cancelled">
                    <button class="px-2 py-2 text-sm font-medium text-danger-600">Annulla l’ordine</button>
                </form>
                <p class="self-center text-xs text-ink-500">Salva le modifiche prima di confermare.</p>
            </div>
        @endif
    </div>
@endsection
