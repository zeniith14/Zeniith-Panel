@extends('layouts.app')

@section('title', 'Ordine '.$order->number)

@section('content')
    @php
        $input = 'rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $qty = fn (string $value): string => rtrim(rtrim(number_format((float) $value, 4, ',', '.'), '0'), ',');
        $open = $order->status === 'ordered' ? $order->lines->filter(fn ($line) => bccomp($line->received(), (string) $line->quantity, 4) < 0) : collect();
    @endphp
    <div class="space-y-4">
        <p class="text-sm text-ink-600"><a href="{{ route('purchasing.orders.index') }}" class="font-medium text-brand-600">Acquisti</a> · {{ $order->supplier->name }} · {{ \Modules\Purchasing\Models\PurchaseOrder::STATUSES[$order->status] }} il {{ $order->ordered_on->format('d/m/Y') }}@if ($order->expected_on) · atteso il {{ $order->expected_on->format('d/m/Y') }}@endif</p>
        @include('purchasing::_messages')

        <div class="overflow-x-auto rounded-2xl border border-ink-200 bg-white">
            <table class="w-full min-w-[560px] text-left text-sm">
                <thead class="border-b border-ink-200 bg-ink-50 text-xs text-ink-600">
                    <tr><th scope="col" class="px-3 py-2">Voce</th><th scope="col" class="px-3 py-2 text-right">Ordinato</th><th scope="col" class="px-3 py-2 text-right">Ricevuto</th><th scope="col" class="px-3 py-2 text-right">Prezzo</th></tr>
                </thead>
                <tbody class="divide-y divide-ink-100 tabular-nums">
                    @foreach ($order->lines as $line)
                        <tr><td class="px-3 py-2">{{ $line->description }}</td><td class="px-3 py-2 text-right">{{ $qty((string) $line->quantity) }}</td><td class="px-3 py-2 text-right">{{ $qty($line->received()) }}</td><td class="px-3 py-2 text-right">{{ number_format((float) $line->unit_price, 2, ',', '.') }} €</td></tr>
                    @endforeach
                </tbody>
                <tfoot class="border-t border-ink-200 bg-ink-50 font-semibold"><tr><th scope="row" colspan="3" class="px-3 py-2 text-left">Totale senza IVA</th><td class="px-3 py-2 text-right">{{ number_format((float) $order->total(), 2, ',', '.') }} €</td></tr></tfoot>
            </table>
        </div>
        @if ($order->notes)<p class="text-sm text-ink-600">{{ $order->notes }}</p>@endif

        @if ($order->status === 'ordered')
            <div class="flex flex-wrap items-center gap-3 text-sm">
                <a href="{{ route('purchasing.orders.pdf', $order) }}" target="_blank" rel="noopener" class="{{ $input }} font-semibold">Ordine in PDF</a>
                @can('purchases.edit')
                    <form method="POST" action="{{ route('purchasing.orders.send', $order) }}" class="flex flex-wrap items-center gap-2">
                        @csrf
                        <input type="email" name="to" required value="{{ $order->supplier->email }}" aria-label="Email del fornitore" class="{{ $input }}">
                        <input type="text" name="note" maxlength="2000" placeholder="Due righe (facoltative)" aria-label="Messaggio" class="{{ $input }}">
                        <button class="{{ $input }} font-semibold">Invia al fornitore</button>
                    </form>
                @endcan
            </div>
        @endif

        @can('purchases.receive')
            @if ($open->isNotEmpty())
                <form method="POST" action="{{ route('purchasing.orders.receive', $order) }}" class="rounded-2xl border border-ink-200 bg-white p-4">
                    @csrf
                    <h2 class="font-semibold text-ink-900">Merce arrivata</h2>
                    <ul class="mt-2 divide-y divide-ink-100">
                        @foreach ($open as $line)
                            @php $left = (float) bcsub((string) $line->quantity, $line->received(), 4); @endphp
                            <li class="flex items-center justify-between gap-3 py-2 text-sm">
                                <label for="line-{{ $line->id }}">{{ $line->description }}</label>
                                <input id="line-{{ $line->id }}" type="number" step="any" min="0" max="{{ $left }}" name="quantities[{{ $line->id }}]" value="{{ old('quantities.'.$line->id, $left) }}" class="{{ $input }} w-28 text-right">
                            </li>
                        @endforeach
                    </ul>
                    <div class="mt-3 flex flex-wrap items-end gap-3">
                        <label class="text-xs font-medium text-ink-600">Data<input type="date" name="received_on" required value="{{ old('received_on', $today->toDateString()) }}" class="{{ $input }} mt-1 block"></label>
                        @if ($warehouses !== [])
                            <label class="text-xs font-medium text-ink-600">Carica in
                                <select name="warehouse_id" class="{{ $input }} mt-1 block">
                                    @foreach ($warehouses as $id => $name)<option value="{{ $id }}" @selected((int) old('warehouse_id') === $id)>{{ $name }}</option>@endforeach
                                    <option value="">Non caricare in magazzino</option>
                                </select>
                            </label>
                        @endif
                        <label class="text-xs font-medium text-ink-600">Documento del fornitore<input name="supplier_document" maxlength="100" value="{{ old('supplier_document') }}" class="{{ $input }} mt-1 block"></label>
                        <button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Registra</button>
                    </div>
                </form>
            @endif
        @endcan

        @if ($order->receipts->isNotEmpty())
            <section class="rounded-2xl border border-ink-200 bg-white p-4">
                <h2 class="font-semibold text-ink-900">Ricezioni</h2>
                <ul class="mt-2 divide-y divide-ink-100 text-sm">
                    @foreach ($order->receipts as $receipt)
                        <li class="py-2">
                            <p class="font-medium">{{ $receipt->number }} del {{ $receipt->received_on->format('d/m/Y') }}@if ($receipt->supplier_document) · {{ $receipt->supplier_document }}@endif @if ($receipt->author) · {{ $receipt->author->name }}@endif</p>
                            <p class="text-ink-600">{{ $receipt->lines->map(fn ($line) => $qty((string) $line->quantity).' × '.$line->orderLine->description)->implode('; ') }}</p>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @can('purchases.receive')
            @php $returnable = $order->lines->filter(fn ($line) => bccomp($line->received(), '0', 4) > 0); @endphp
            @if ($returnable->isNotEmpty())
                <details class="rounded-2xl border border-ink-200 bg-white p-4 text-sm">
                    <summary class="cursor-pointer font-semibold text-ink-900">Reso al fornitore</summary>
                    <form method="POST" action="{{ route('purchasing.orders.return', $order) }}" class="mt-3 space-y-3" onsubmit="return confirm('Registrare il reso?')">
                        @csrf
                        @foreach ($returnable as $line)
                            <div class="flex items-center justify-between gap-3">
                                <label for="return-{{ $line->id }}">{{ $line->description }} (ricevuti {{ $qty($line->received()) }})</label>
                                <input id="return-{{ $line->id }}" type="number" step="any" min="0" max="{{ (float) $line->received() }}" name="quantities[{{ $line->id }}]" class="{{ $input }} w-28 text-right">
                            </div>
                        @endforeach
                        <div class="flex flex-wrap items-end gap-3">
                            @if ($warehouses !== [])
                                <label class="text-xs font-medium text-ink-600">Scarica da
                                    <select name="warehouse_id" class="{{ $input }} mt-1 block">
                                        @foreach ($warehouses as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                                        <option value="">Non scaricare dal magazzino</option>
                                    </select>
                                </label>
                            @endif
                            <label class="min-w-48 flex-1 text-xs font-medium text-ink-600">Motivo<input name="reason" required maxlength="100" class="{{ $input }} mt-1 block w-full"></label>
                            <button class="{{ $input }} font-semibold">Registra il reso</button>
                        </div>
                    </form>
                </details>
            @endif
        @endcan

        @can('purchases.edit')
            @if ($order->status === 'ordered' && $order->receipts->isEmpty())
                <form method="POST" action="{{ route('purchasing.orders.status', $order) }}" onsubmit="return confirm('Annullare l’ordine?')">
                    @csrf
                    <input type="hidden" name="status" value="cancelled">
                    <button class="text-sm font-medium text-danger-600">Annulla l’ordine</button>
                </form>
            @endif
        @endcan
    </div>
@endsection
