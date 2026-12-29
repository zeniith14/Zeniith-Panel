@extends('layouts.app')

@section('title', 'Catalogo')

@section('content')
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-light text-ink-800">Catalogo</h1>
                <p class="mt-1 text-sm text-ink-500">Prodotti, servizi e abbonamenti da usare nelle righe di preventivi, contratti e fatture.</p>
            </div>
            @can('catalog.create')
                <a href="{{ route('catalog.create') }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white"><x-icon name="plus" class="h-4 w-4" />Nuova voce</a>
            @endcan
        </div>

        @error('item')<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $message }}</div>@enderror
        @if (session('status'))
            <div role="status" class="rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-800">{{ session('status') }}</div>
        @endif

        <form method="GET" class="flex flex-wrap gap-2">
            <input type="search" name="search" value="{{ $search }}" placeholder="Cerca per nome o SKU" aria-label="Cerca nel catalogo" class="rounded-xl border border-ink-200 px-3 py-2 text-sm">
            <select name="type" aria-label="Tipo" class="rounded-xl border border-ink-200 px-3 py-2 text-sm">
                <option value="">Tutti i tipi</option>
                @foreach (\App\Enums\CatalogItemType::cases() as $case)
                    <option value="{{ $case->value }}" @selected($type === $case)>{{ $case->label() }}</option>
                @endforeach
            </select>
            <button class="rounded-xl border border-ink-200 px-4 py-2 text-sm font-medium text-ink-700">Filtra</button>
        </form>

        <div class="overflow-x-auto rounded-2xl border border-ink-200 bg-white">
            <table class="w-full text-left text-sm">
                <thead class="bg-ink-50 text-xs uppercase tracking-wide text-ink-500">
                    <tr><th class="px-4 py-2.5">SKU</th><th class="px-4 py-2.5">Nome</th><th class="px-4 py-2.5">Tipo</th><th class="px-4 py-2.5 text-right">Prezzo base</th><th class="px-4 py-2.5">IVA</th><th class="px-4 py-2.5"></th></tr>
                </thead>
                <tbody class="divide-y divide-ink-100">
                    @forelse ($items as $item)
                        <tr>
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-ink-600">{{ $item->sku }}</td>
                            <td class="px-4 py-3 text-ink-900">{{ $item->name }} @unless ($item->is_active)<span class="zn-badge bg-ink-100 text-ink-500">Non attiva</span>@endunless</td>
                            <td class="px-4 py-3 text-ink-600">{{ $item->type->label() }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right text-ink-800">€ {{ number_format((float) $item->base_price, 2, ',', '.') }} / {{ $item->unit }}</td>
                            <td class="px-4 py-3 text-ink-600">{{ $item->taxRate->name }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                @can('catalog.edit')<a href="{{ route('catalog.edit', $item) }}" class="text-xs font-medium text-brand-600">Modifica</a>@endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-ink-400">Nessuna voce in catalogo.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $items->links() }}
    </div>
@endsection
