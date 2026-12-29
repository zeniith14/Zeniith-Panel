@extends('layouts.app')

@section('title', 'Listino '.$list->name)

@section('content')
    @php $input = 'rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm'; @endphp
    <div class="space-y-4">
        <a href="{{ route('sales.price-lists.index') }}" class="text-sm font-medium text-brand-600">← Listini</a>
        <h1 class="text-xl font-light text-ink-800">{{ $list->name }}</h1>
        @if (session('status'))<div role="status" class="rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-800">{{ session('status') }}</div>@endif
        @if ($errors->any())<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

        <form method="POST" action="{{ route('sales.price-lists.update', $list) }}" class="flex flex-wrap items-end gap-3 rounded-2xl border border-ink-200 bg-white p-4">
            @csrf @method('PUT')
            <label class="text-xs font-semibold text-ink-600">Nome<input name="name" required maxlength="100" value="{{ $list->name }}" class="{{ $input }} mt-1 block"></label>
            <label class="text-xs font-semibold text-ink-600">Valido dal<input type="date" name="valid_from" value="{{ $list->valid_from?->format('Y-m-d') }}" class="{{ $input }} mt-1 block"></label>
            <label class="text-xs font-semibold text-ink-600">al<input type="date" name="valid_to" value="{{ $list->valid_to?->format('Y-m-d') }}" class="{{ $input }} mt-1 block"></label>
            <label class="flex items-center gap-1.5 pb-2 text-sm"><input type="checkbox" name="is_default" value="1" @checked($list->is_default)> Predefinito</label>
            <label class="flex items-center gap-1.5 pb-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($list->is_active)> Attivo</label>
            <button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Salva</button>
        </form>

        <form method="POST" action="{{ route('sales.price-lists.items.store', $list) }}" class="flex flex-wrap items-center gap-2 rounded-2xl border border-ink-200 bg-white p-4">
            @csrf
            <select name="catalog_item_id" required aria-label="Voce di catalogo" class="{{ $input }}">
                <option value="">Voce di catalogo</option>
                @foreach ($catalog as $item)<option value="{{ $item->id }}">{{ $item->sku }} · {{ $item->name }}</option>@endforeach
            </select>
            <input type="number" step="any" min="0" name="price" placeholder="Prezzo (vuoto = base)" aria-label="Prezzo" class="{{ $input }}">
            <input type="number" step="0.01" min="0" max="100" name="discount_percent" placeholder="Sconto %" aria-label="Sconto percentuale" class="{{ $input }} w-28">
            <button class="rounded-xl bg-ink-800 px-4 py-2 text-sm font-semibold text-white">Aggiungi o aggiorna</button>
        </form>

        <div class="overflow-x-auto rounded-2xl border border-ink-200 bg-white">
            <table class="w-full text-left text-sm">
                <thead class="bg-ink-50 text-xs uppercase tracking-wide text-ink-500"><tr><th class="px-4 py-2">Voce</th><th class="px-4 py-2 text-right">Prezzo</th><th class="px-4 py-2 text-right">Sconto</th><th class="px-4 py-2"></th></tr></thead>
                <tbody class="divide-y divide-ink-100">
                    @forelse ($rows as $row)
                        <tr>
                            <td class="px-4 py-2">{{ $row->catalogItem->sku }} · {{ $row->catalogItem->name }}</td>
                            <td class="px-4 py-2 text-right">{{ $row->price === null ? 'Base' : '€ '.number_format((float) $row->price, 2, ',', '.') }}</td>
                            <td class="px-4 py-2 text-right">{{ (float) $row->discount_percent }}%</td>
                            <td class="px-4 py-2 text-right"><form method="POST" action="{{ route('sales.price-lists.items.destroy', [$list, $row]) }}">@csrf @method('DELETE')<button class="text-xs text-danger-600">Togli</button></form></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-6 text-center text-ink-400">Nessuna voce.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <form method="POST" action="{{ route('sales.price-lists.destroy', $list) }}" x-data @submit="if (! confirm('Eliminare il listino?')) $event.preventDefault()">
            @csrf @method('DELETE')
            <button class="text-sm font-medium text-danger-600">Elimina listino</button>
        </form>
    </div>
@endsection
