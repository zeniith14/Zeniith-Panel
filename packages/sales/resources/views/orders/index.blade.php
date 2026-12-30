@extends('layouts.app')

@section('title', 'Ordini')

@section('content')
    @php
        $input = 'rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $percent = function ($rows, string $key): int {
            $ordered = $rows->sum(fn ($row) => (float) $row['ordered']);

            return $ordered > 0 ? (int) floor($rows->sum(fn ($row) => (float) $row[$key]) / $ordered * 100) : 0;
        };
    @endphp
    <div class="space-y-4">
        <form method="GET" class="flex flex-wrap items-center gap-2">
            <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Numero o cliente" aria-label="Cerca per numero o cliente" class="{{ $input }} w-60">
            <select name="status" aria-label="Stato" class="{{ $input }}">
                <option value="">Tutti gli stati</option>
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @if ($owners->count() > 1)
                <select name="owner" aria-label="Venditore" class="{{ $input }}">
                    <option value="">Tutti i venditori</option>
                    @foreach ($owners as $owner)
                        <option value="{{ $owner->id }}" @selected((int) ($filters['owner'] ?? 0) === $owner->id)>{{ $owner->name }}</option>
                    @endforeach
                </select>
            @endif
            <button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Filtra</button>
        </form>

        <div class="overflow-x-auto rounded-2xl border border-ink-200 bg-white">
            <table class="w-full min-w-[640px] text-left text-sm">
                <thead class="border-b border-ink-200 bg-ink-50 text-xs text-ink-600">
                    <tr>
                        <th scope="col" class="px-3 py-2">Ordine</th>
                        <th scope="col" class="px-3 py-2">Cliente</th>
                        <th scope="col" class="px-3 py-2">Venditore</th>
                        <th scope="col" class="px-3 py-2 text-right">Consegnato</th>
                        <th scope="col" class="px-3 py-2 text-right">Fatturato</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink-100 tabular-nums">
                    @forelse ($orders as $order)
                        <tr>
                            <td class="px-3 py-2"><a href="{{ route('sales.orders.show', $order->id) }}" class="font-semibold text-brand-600 hover:underline">{{ $order->number ?? $order->title }}</a></td>
                            <td class="px-3 py-2">{{ $order->customer?->name }}</td>
                            <td class="px-3 py-2 text-ink-600">{{ $order->versions->firstWhere('version_number', 1)?->generatedBy?->name }}</td>
                            <td class="px-3 py-2 text-right">{{ $percent($progress[$order->id], 'delivered') }}%</td>
                            <td class="px-3 py-2 text-right">{{ $percent($progress[$order->id], 'invoiced') }}%</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-3 py-6 text-center text-ink-500">Nessun ordine. Un ordine nasce da un preventivo accettato, nella pagina Preventivi del cliente.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $orders->links() }}
    </div>
@endsection
