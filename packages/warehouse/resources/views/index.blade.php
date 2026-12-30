@extends('layouts.app')

@section('title', 'Magazzino')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $qty = fn (string|float $value): string => rtrim(rtrim(number_format((float) $value, 4, ',', '.'), '0'), ',');
    @endphp
    <div class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-xl font-light text-ink-800">Magazzino</h1>
                <p class="text-sm text-ink-600">Valore delle scorte al costo medio: <strong class="tabular-nums text-ink-900">{{ number_format($stockValue, 2, ',', '.') }} €</strong>@if ($withoutCost) · {{ $withoutCost }} {{ $withoutCost === 1 ? 'voce senza costo' : 'voci senza costo' }}@endif</p>
            </div>
            <form method="GET" action="{{ route('warehouse.index') }}" class="flex flex-wrap gap-2">
                <input name="code" placeholder="Codice a barre o SKU" aria-label="Cerca per codice a barre o SKU" class="rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm">
                <button class="rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm font-semibold">Cerca</button>
                @can('warehouse.move')<a href="{{ route('warehouse.inventory') }}" class="rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm font-semibold">Inventario</a>@endcan
                <a href="{{ route('warehouse.export') }}" class="rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm font-semibold">Esporta CSV</a>
            </form>
        </div>

        @can('warehouse.move')
            <x-create-panel title="Nuovo movimento" :open="$errors->any()">
                <form method="POST" action="{{ route('warehouse.movements.store') }}" x-data="{ type: @js(old('type', 'in')), site: @js((string) old('customer_site_id', '')) }" class="space-y-3 rounded-2xl border border-ink-200 bg-white p-5">
                    @csrf
                    <div class="grid gap-3 md:grid-cols-3">
                        <label class="text-sm">Tipo
                            <select name="type" x-model="type" class="{{ $input }}">
                                @foreach (\Modules\Warehouse\Models\StockMovement::TYPES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                            </select>
                        </label>
                        <label class="text-sm">Prodotto
                            <select name="catalog_item_id" required class="{{ $input }}">
                                <option value="">Scegli</option>
                                @foreach ($products as $product)<option value="{{ $product->id }}" @selected((int) old('catalog_item_id') === $product->id)>{{ $product->sku }} · {{ $product->name }}</option>@endforeach
                            </select>
                        </label>
                        <label class="text-sm"><span x-text="type === 'in' || type === 'return' ? 'In magazzino' : 'Magazzino'">Magazzino</span>
                            <select name="warehouse_id" required class="{{ $input }}">
                                @foreach ($warehouses->where('is_active', true) as $warehouse)<option value="{{ $warehouse->id }}" @selected((int) old('warehouse_id') === $warehouse->id)>{{ $warehouse->name }}</option>@endforeach
                            </select>
                        </label>
                        <label class="text-sm" x-show="type === 'transfer'" x-cloak>Verso
                            <select name="to_warehouse_id" class="{{ $input }}" :disabled="type !== 'transfer'">
                                @foreach ($warehouses->where('is_active', true) as $warehouse)<option value="{{ $warehouse->id }}" @selected((int) old('to_warehouse_id') === $warehouse->id)>{{ $warehouse->name }}</option>@endforeach
                            </select>
                        </label>
                        <label class="text-sm">Quantità
                            <input type="number" step="0.0001" name="quantity" value="{{ old('quantity') }}" class="{{ $input }}">
                        </label>
                        <label class="text-sm" x-show="type === 'in'">Costo unitario senza IVA
                            <input type="number" step="any" min="0" name="unit_cost" value="{{ old('unit_cost') }}" class="{{ $input }}" :disabled="type !== 'in'">
                        </label>
                        <label class="text-sm">Causale<input name="reason" required maxlength="255" value="{{ old('reason') }}" class="{{ $input }}"></label>
                        <label class="text-sm">Riferimento a
                            <select name="reference_type" class="{{ $input }}">
                                <option value="">Nessuno</option>
                                @foreach (\Modules\Warehouse\Models\StockMovement::REFERENCES as $value => $label)<option value="{{ $value }}" @selected(old('reference_type') === $value)>{{ $label }}</option>@endforeach
                            </select>
                        </label>
                        <label class="text-sm">Codice riferimento<input name="reference" maxlength="100" value="{{ old('reference') }}" placeholder="WO-..., TK-..." class="{{ $input }}"></label>
                        <label class="text-sm" x-show="type === 'out'" x-cloak>Consegnato al cliente (sede)
                            <select name="customer_site_id" x-model="site" class="{{ $input }}" :disabled="type !== 'out'">
                                <option value="">No</option>
                                @foreach ($sites as $site)<option value="{{ $site->id }}">{{ $site->customer->name }} · {{ $site->name }}</option>@endforeach
                            </select>
                        </label>
                        <label class="text-sm" x-show="type === 'out' && site" x-cloak>Tipo di apparato (con seriali)
                            <select name="asset_profile_id" class="{{ $input }}">
                                <option value="">Scegli</option>
                                @foreach ($profiles as $profile)<option value="{{ $profile->id }}" @selected((int) old('asset_profile_id') === $profile->id)>{{ $profile->label }}</option>@endforeach
                            </select>
                        </label>
                    </div>
                    <label class="block text-sm">Numeri di serie (uno per riga, facoltativo il MAC dopo un punto e virgola)
                        <textarea name="serials" rows="3" class="{{ $input }} font-mono">{{ old('serials') }}</textarea>
                    </label>
                    <p class="text-xs text-ink-500">Con i seriali la quantità è il loro numero; in una rettifica in meno scrivi -1. Un movimento registrato non si modifica: per correggerlo si fa una rettifica.</p>
                    <button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Registra</button>
                </form>
            </x-create-panel>
        @endcan
        @if ($errors->any())<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif
        @if ($lowCount)
            <p role="alert" class="rounded-xl border border-ink-200 bg-warning-50 px-4 py-3 text-sm text-warning-700">
                {{ $lowCount }} {{ $lowCount === 1 ? 'giacenza è' : 'giacenze sono' }} sotto la scorta minima.
                <a href="{{ route('warehouse.index', ['low' => 1]) }}" class="font-medium underline">Mostra</a>
            </p>
        @endif


        <section class="overflow-x-auto rounded-2xl border border-ink-200 bg-white">
            <div class="flex flex-wrap items-center justify-between gap-2 px-5 py-4">
                <h2 class="font-semibold text-ink-900">Giacenze</h2>
                <form method="GET" class="text-sm">
                    <label>Magazzino
                        <select name="warehouse_id" class="rounded-xl border border-ink-200 px-3 py-1.5" onchange="this.form.submit()">
                            <option value="">Tutti</option>
                            @foreach ($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected((int) ($filters['warehouse_id'] ?? 0) === $warehouse->id)>{{ $warehouse->name }}</option>@endforeach
                        </select>
                    </label>
                </form>
            </div>
            <table class="w-full min-w-[560px] text-left text-sm">
                <thead class="bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                    <tr><th class="px-5 py-2">Prodotto</th><th class="px-5 py-2">Magazzino</th><th class="px-5 py-2 text-right">Quantità</th><th class="px-5 py-2 text-right">Minima</th></tr>
                </thead>
                <tbody class="divide-y divide-ink-100">
                    @forelse ($levels as $level)
                        <tr>
                            <td class="px-5 py-2"><a href="{{ route('warehouse.items.show', $level->item) }}" class="font-medium text-brand-600">{{ $level->item->sku }}</a> {{ $level->item->name }}</td>
                            <td class="px-5 py-2">{{ $level->warehouse->name }}</td>
                            <td class="px-5 py-2 text-right {{ $level->isBelowMinimum() ? 'font-semibold text-danger-600' : '' }}">{{ $qty($level->quantity) }} @if ($level->isBelowMinimum())<span class="sr-only">sotto scorta</span>@endif</td>
                            <td class="px-5 py-2 text-right text-ink-500">{{ $qty($level->min_quantity) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-5 py-8 text-center text-ink-400">Nessuna giacenza. Inizia con un carico.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <section class="rounded-2xl border border-ink-200 bg-white p-5 text-sm">
            <h2 class="font-semibold text-ink-900">Movimenti</h2>
            <ul class="mt-2 divide-y divide-ink-100">
                @forelse ($movements as $movement)
                    <li class="py-2">
                        <span class="font-medium">{{ $movement->number }}</span>
                        {{ \Modules\Warehouse\Models\StockMovement::TYPES[$movement->type] }}:
                        {{ $movement->item->name }} × {{ $qty($movement->quantity) }},
                        {{ $movement->warehouse->name }}{{ $movement->toWarehouse ? ' → '.$movement->toWarehouse->name : '' }}
                        <span class="block text-xs text-ink-500">{{ $movement->created_at->toDisplayTimezone()->format('d/m/Y H:i') }} · {{ $movement->user?->name }} · {{ $movement->reason }}
                            @if ($movement->reference) · {{ \Modules\Warehouse\Models\StockMovement::REFERENCES[$movement->reference_type] ?? '' }} {{ $movement->reference }} @endif
                            @if ($movement->units->isNotEmpty()) · {{ $movement->units->pluck('serial_number')->implode(', ') }} @endif
                        </span>
                    </li>
                @empty
                    <li class="py-2 text-ink-400">Nessun movimento.</li>
                @endforelse
            </ul>
            {{ $movements->links() }}
        </section>

        <section class="rounded-2xl border border-ink-200 bg-white p-5">
            <h2 class="font-semibold text-ink-900">Magazzini</h2>
            @can('warehouse.edit')
                @foreach ([...$warehouses, new \Modules\Warehouse\Models\Warehouse] as $warehouse)
                    <form method="POST" action="{{ $warehouse->exists ? route('warehouse.warehouses.update', $warehouse) : route('warehouse.warehouses.store') }}" class="mt-3 flex flex-wrap items-center gap-2">
                        @csrf
                        @if ($warehouse->exists) @method('PUT') @endif
                        <input name="name" required maxlength="100" value="{{ $warehouse->name }}" placeholder="Nuovo magazzino" aria-label="Nome del magazzino" class="rounded-xl border border-ink-200 px-3 py-2 text-sm">
                        <input name="location" maxlength="200" value="{{ $warehouse->location }}" placeholder="Dove si trova" aria-label="Dove si trova" class="rounded-xl border border-ink-200 px-3 py-2 text-sm">
                        @if ($warehouse->exists)<label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="is_active" value="1" @checked($warehouse->is_active)> Attivo</label>@endif
                        <button class="text-sm font-medium text-brand-600">{{ $warehouse->exists ? 'Salva' : 'Aggiungi' }}</button>
                    </form>
                @endforeach
            @else
                <ul class="mt-2 text-sm">@foreach ($warehouses as $warehouse)<li>{{ $warehouse->name }}</li>@endforeach</ul>
            @endcan
        </section>
    </div>
@endsection
