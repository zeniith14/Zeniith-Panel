@extends('layouts.app')

@section('title', 'Ordine '.($order->number ?? $order->title))

@section('content')
    @php
        $input = 'rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $qty = fn (string $value): string => rtrim(rtrim(number_format((float) $value, 4, ',', '.'), '0'), ',');
        $openRows = $rows->filter(fn ($row) => bccomp($row['ordered'], $row['delivered'], 4) > 0);
    @endphp
    <div class="space-y-5">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <p class="text-sm text-ink-600">
                <a href="{{ route('sales.orders.index') }}" class="font-medium text-brand-600 hover:underline">Ordini</a>
                · <a href="{{ route('clients.show', $order->customer_id) }}" class="font-medium text-brand-600 hover:underline">{{ $order->customer->name }}</a>
            </p>
        </div>
        @if (session('status'))<div role="status" class="rounded-xl border border-success-200 bg-success-50 p-3 text-sm text-success-800">{{ session('status') }}</div>@endif
        @if ($errors->any())<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

        <section class="overflow-x-auto rounded-2xl border border-ink-200 bg-white">
            <table class="w-full min-w-[560px] text-left text-sm">
                <thead class="border-b border-ink-200 bg-ink-50 text-xs text-ink-600">
                    <tr>
                        <th scope="col" class="px-3 py-2">Voce</th>
                        <th scope="col" class="px-3 py-2 text-right">Ordinato</th>
                        <th scope="col" class="px-3 py-2 text-right">Consegnato</th>
                        <th scope="col" class="px-3 py-2 text-right">Fatturato</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink-100 tabular-nums">
                    @foreach ($rows as $row)
                        <tr>
                            <td class="px-3 py-2">{{ $row['line']->description }}</td>
                            <td class="px-3 py-2 text-right">{{ $qty($row['ordered']) }} {{ $row['line']->unit }}</td>
                            <td class="px-3 py-2 text-right">{{ $qty($row['delivered']) }}</td>
                            <td class="px-3 py-2 text-right">{{ $qty($row['invoiced']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        @if ($canInvoice)
            <section class="flex flex-wrap items-center gap-2 rounded-2xl border border-ink-200 bg-white p-4">
                <h2 class="mr-auto font-semibold text-ink-900">Fattura</h2>
                @foreach (['delivered' => 'Fattura il consegnato', 'ordered' => 'Fattura tutto l’ordine'] as $basis => $label)
                    <form method="POST" action="{{ route('sales.orders.invoice', $order->id) }}">
                        @csrf
                        <input type="hidden" name="basis" value="{{ $basis }}">
                        <button class="rounded-xl border border-ink-200 px-4 py-2 text-sm font-semibold text-ink-800 hover:bg-ink-50">{{ $label }}</button>
                    </form>
                @endforeach
                <form method="POST" action="{{ route('sales.orders.deposit', $order->id) }}" class="flex w-full flex-wrap items-center gap-2 text-sm">
                    @csrf
                    <label for="deposit-percent" class="text-ink-600">Acconto</label>
                    <input id="deposit-percent" type="number" name="percent" min="0.01" max="100" step="0.01" value="30" class="{{ $input }} w-24 text-right">
                    <span class="text-ink-600">% dell’ordine</span>
                    <button class="rounded-xl border border-ink-200 px-4 py-2 text-sm font-semibold text-ink-800 hover:bg-ink-50">Fattura l’acconto</button>
                </form>
                @if ($invoices->isNotEmpty())
                    <p class="w-full text-sm text-ink-600">Create da questo ordine: {{ $invoices->implode(', ') }}</p>
                @endif
            </section>
        @endif

        @can('sales_orders.deliver')
            @if ($openRows->isNotEmpty())
                <form method="POST" action="{{ route('sales.orders.deliver', $order->id) }}" class="rounded-2xl border border-ink-200 bg-white p-4">
                    @csrf
                    <h2 class="font-semibold text-ink-900">Nuova consegna</h2>
                    <ul class="mt-3 divide-y divide-ink-100">
                        @foreach ($openRows as $row)
                            @php $left = bcsub($row['ordered'], $row['delivered'], 4); @endphp
                            <li class="flex items-center justify-between gap-3 py-2 text-sm">
                                <label for="line-{{ $row['line']->id }}">{{ $row['line']->description }}</label>
                                <input id="line-{{ $row['line']->id }}" type="number" step="any" min="0" max="{{ (float) $left }}" name="quantities[{{ $row['line']->id }}]" value="{{ old('quantities.'.$row['line']->id, (float) $left) }}" class="{{ $input }} w-28 text-right">
                            </li>
                        @endforeach
                    </ul>
                    <div class="mt-3 flex flex-wrap items-end gap-3">
                        <label class="text-xs font-medium text-ink-600">Data
                            <input type="date" name="delivered_on" required value="{{ old('delivered_on', $today->toDateString()) }}" class="{{ $input }} mt-1 block">
                        </label>
                        @if ($warehouses !== [])
                            <label class="text-xs font-medium text-ink-600">Scarica da
                                <select name="warehouse_id" class="{{ $input }} mt-1 block">
                                    @foreach ($warehouses as $id => $name)
                                        <option value="{{ $id }}" @selected((int) old('warehouse_id') === $id)>{{ $name }}</option>
                                    @endforeach
                                    <option value="">Non scaricare dal magazzino</option>
                                </select>
                            </label>
                        @endif
                        <label class="min-w-48 flex-1 text-xs font-medium text-ink-600">Note
                            <input type="text" name="notes" maxlength="500" value="{{ old('notes') }}" class="{{ $input }} mt-1 block w-full">
                        </label>
                        <button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Registra consegna</button>
                    </div>
                </form>
            @endif
        @endcan

        @if ($deliveries->isNotEmpty())
            <section class="rounded-2xl border border-ink-200 bg-white p-4">
                <h2 class="font-semibold text-ink-900">Consegne</h2>
                <ul class="mt-2 divide-y divide-ink-100 text-sm">
                    @foreach ($deliveries as $delivery)
                        <li class="py-2">
                            <p class="font-medium text-ink-900">{{ $delivery->number }} del {{ $delivery->delivered_on->format('d/m/Y') }}@if ($delivery->author), {{ $delivery->author->name }}@endif
                                · <a href="{{ route('sales.orders.deliveries.pdf', [$order->id, $delivery->id]) }}" target="_blank" rel="noopener" class="text-brand-600 hover:underline">Documento di trasporto (PDF)</a></p>
                            <p class="text-ink-600">{{ $delivery->lines->map(fn ($line) => $qty((string) $line->quantity).' × '.$line->documentLine->description)->implode('; ') }}</p>
                            @if ($delivery->notes)<p class="text-ink-500">{{ $delivery->notes }}</p>@endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
@endsection
