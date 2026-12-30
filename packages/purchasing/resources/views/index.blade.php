@extends('layouts.app')

@section('title', 'Acquisti')

@section('content')
    @php
        $input = 'rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
    @endphp
    <div class="space-y-4">
        @include('purchasing::_messages')

        @can('purchases.edit')
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('purchasing.orders.create') }}" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Nuovo ordine</a>
                @if ($shortages !== [])
                    <a href="{{ route('purchasing.orders.create', ['shortages' => 1]) }}" class="rounded-xl border border-ink-200 bg-warning-50 px-4 py-2 text-sm font-semibold text-warning-700">Riordina {{ count($shortages) }} {{ count($shortages) === 1 ? 'voce' : 'voci' }} sotto scorta</a>
                @endif
            </div>
        @endcan

        <form method="GET" class="flex flex-wrap gap-2">
            <select name="status" aria-label="Stato" class="{{ $input }}">
                <option value="">Tutti gli stati</option>
                @foreach (\Modules\Purchasing\Models\PurchaseOrder::STATUSES as $value => $label)<option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>@endforeach
            </select>
            <select name="supplier_id" aria-label="Fornitore" class="{{ $input }}">
                <option value="">Tutti i fornitori</option>
                @foreach ($suppliers as $supplier)<option value="{{ $supplier->id }}" @selected((int) ($filters['supplier_id'] ?? 0) === $supplier->id)>{{ $supplier->name }}</option>@endforeach
            </select>
            <button class="{{ $input }} font-semibold">Filtra</button>
        </form>

        <div class="overflow-x-auto rounded-2xl border border-ink-200 bg-white">
            <table class="w-full min-w-[640px] text-left text-sm">
                <thead class="border-b border-ink-200 bg-ink-50 text-xs text-ink-600">
                    <tr>
                        <th scope="col" class="px-3 py-2">Ordine</th><th scope="col" class="px-3 py-2">Fornitore</th><th scope="col" class="px-3 py-2">Stato</th>
                        <th scope="col" class="px-3 py-2">Atteso il</th><th scope="col" class="px-3 py-2 text-right">Totale senza IVA</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink-100 tabular-nums">
                    @forelse ($orders as $order)
                        @php
                            $left = $order->lines->contains(fn ($line) => bccomp($line->received(), (string) $line->quantity, 4) < 0);
                            $any = $order->lines->contains(fn ($line) => bccomp($line->received(), '0', 4) > 0);
                        @endphp
                        <tr>
                            <td class="px-3 py-2"><a href="{{ route('purchasing.orders.show', $order) }}" class="font-semibold text-brand-600 hover:underline">{{ $order->number }}</a></td>
                            <td class="px-3 py-2">{{ $order->supplier->name }}</td>
                            <td class="px-3 py-2">{{ $order->status === 'ordered' && $any ? ($left ? 'Ricevuto in parte' : 'Ricevuto') : \Modules\Purchasing\Models\PurchaseOrder::STATUSES[$order->status] }}</td>
                            <td class="px-3 py-2">{{ $order->expected_on?->format('d/m/Y') }}</td>
                            <td class="px-3 py-2 text-right">{{ number_format((float) $order->total(), 2, ',', '.') }} €</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-6 text-center text-ink-500">Nessun ordine.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $orders->links() }}
    </div>
@endsection
