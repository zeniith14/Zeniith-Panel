@extends('layouts.app')

@section('title', $item->name)

@section('content')
    <div class="max-w-4xl space-y-4">
        <div>
            <a href="{{ route('warehouse.index') }}" class="text-sm font-medium text-brand-600">Magazzino</a>
            <h1 class="text-xl font-light text-ink-800">{{ $item->sku }} · {{ $item->name }}</h1>
        </div>
        @if ($errors->any())<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

        <section class="rounded-2xl border border-ink-200 bg-white p-5 text-sm">
            <h2 class="font-semibold text-ink-900">Giacenza e scorta minima</h2>
            @foreach ($warehouses as $warehouse)
                <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                    <span>{{ $warehouse->name }}: <strong>{{ (float) ($levels[$warehouse->id]->quantity ?? 0) }}</strong> {{ $item->unit }}</span>
                    @can('warehouse.edit')
                        <form method="POST" action="{{ route('warehouse.items.minimum', $item) }}" class="flex items-center gap-2">
                            @csrf
                            <input type="hidden" name="warehouse_id" value="{{ $warehouse->id }}">
                            <label>Minima <input type="number" step="0.0001" min="0" name="min_quantity" value="{{ (float) ($levels[$warehouse->id]->min_quantity ?? 0) }}" class="w-28 rounded-lg border border-ink-200 px-2 py-1"></label>
                            <label>Massima <input type="number" step="0.0001" min="0" name="max_quantity" value="{{ ($levels[$warehouse->id]->max_quantity ?? null) !== null ? (float) $levels[$warehouse->id]->max_quantity : '' }}" class="w-28 rounded-lg border border-ink-200 px-2 py-1"></label>
                            <button class="font-medium text-brand-600">Salva</button>
                        </form>
                    @endcan
                </div>
            @endforeach
        </section>

        @if ($units->total())
            <section class="rounded-2xl border border-ink-200 bg-white p-5 text-sm">
                <h2 class="font-semibold text-ink-900">Numeri di serie</h2>
                <ul class="mt-2 divide-y divide-ink-100">
                    @foreach ($units as $unit)
                        <li class="flex flex-wrap justify-between gap-2 py-2">
                            <span class="font-mono text-xs">{{ $unit->serial_number }} {{ $unit->mac_address }}</span>
                            <span class="text-ink-500">{{ \Modules\Warehouse\Models\StockUnit::STATUSES[$unit->status] }}{{ $unit->warehouse ? ' · '.$unit->warehouse->name : '' }}</span>
                        </li>
                    @endforeach
                </ul>
                {{ $units->links() }}
            </section>
        @endif
    </div>
@endsection
