@extends('layouts.app')

@section('title', 'Inventario')

@section('content')
    @php $qty = fn (string|float $value): string => rtrim(rtrim(number_format((float) $value, 4, ',', '.'), '0'), ','); @endphp
    <div class="max-w-3xl space-y-4">
        <div class="flex flex-wrap items-baseline justify-between gap-3">
            <h1 class="text-xl font-light text-ink-800">Inventario</h1>
            <a href="{{ route('warehouse.index') }}" class="text-sm font-medium text-brand-600">Torna al magazzino</a>
        </div>
        @if (session('status'))<div role="status" class="rounded-xl border border-success-200 bg-success-50 p-3 text-sm text-success-800">{{ session('status') }}</div>@endif
        @if ($errors->any())<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

        @if ($warehouse === null)
            <p class="rounded-2xl border border-ink-200 bg-white p-5 text-sm text-ink-500">Crea prima un magazzino.</p>
        @else
            <form method="GET" class="text-sm">
                <label>Magazzino
                    <select name="warehouse_id" class="rounded-xl border border-ink-200 bg-white px-3 py-2" onchange="this.form.submit()">
                        @foreach ($warehouses as $option)<option value="{{ $option->id }}" @selected($option->id === $warehouse->id)>{{ $option->name }}</option>@endforeach
                    </select>
                </label>
                <noscript><button class="rounded-xl border border-ink-200 px-3 py-2">Mostra</button></noscript>
            </form>

            <form method="POST" action="{{ route('warehouse.inventory.store') }}" class="rounded-2xl border border-ink-200 bg-white p-4" onsubmit="return confirm('Registrare le rettifiche per le differenze?')">
                @csrf
                <input type="hidden" name="warehouse_id" value="{{ $warehouse->id }}">
                <p class="text-sm text-ink-500">Scrivi quanto hai contato. I campi vuoti restano invariati; per ogni differenza nasce una rettifica.</p>
                <table class="mt-3 w-full text-left text-sm tabular-nums">
                    <thead class="text-xs text-ink-600"><tr><th scope="col" class="py-1">Prodotto</th><th scope="col" class="py-1 text-right">Risulta</th><th scope="col" class="py-1 text-right">Contato</th></tr></thead>
                    <tbody class="divide-y divide-ink-100">
                        @foreach ($products as $product)
                            <tr>
                                <td class="py-2"><label for="count-{{ $product->id }}">{{ $product->sku }} · {{ $product->name }}</label></td>
                                <td class="py-2 text-right">{{ $qty($levels[$product->id] ?? 0) }}</td>
                                <td class="py-2 text-right"><input id="count-{{ $product->id }}" type="number" step="any" min="0" name="counted[{{ $product->id }}]" value="{{ old('counted.'.$product->id) }}" class="w-28 rounded-xl border border-ink-200 px-3 py-1.5 text-right"></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <button class="mt-3 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Registra la conta</button>
            </form>
        @endif
    </div>
@endsection
