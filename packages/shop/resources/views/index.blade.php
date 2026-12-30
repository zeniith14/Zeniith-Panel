@extends('layouts.app')

@section('title', 'Negozio online')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <p class="text-sm"><a class="text-brand-600" href="{{ route('store.index') }}">Apri il negozio</a></p>
        <div class="{{ $card }} text-sm"><h2 class="font-semibold">Ordini</h2>
            @forelse ($orders as $order)
                <div class="border-t border-ink-100 py-2">
                    <p><strong>{{ $order->number }}</strong> · {{ $order->name }} · {{ $order->email }} {{ $order->phone }} · € {{ number_format((float) $order->total, 2, ',', '.') }} · {{ \Modules\Shop\Models\Order::PAYMENTS[$order->payment] }}</p>
                    <p class="text-ink-500">{{ $order->address }}</p>
                    @foreach ($order->lines as $line)<p>{{ $line['quantity'] }} × {{ $line['description'] }}</p>@endforeach
                    <div class="mt-1 flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('shop.orders.update', $order->id) }}" class="flex gap-2">@csrf @method('PUT')<select name="status" aria-label="Stato dell’ordine" class="{{ $input }}">@foreach (\Modules\Shop\Models\Order::STATUSES as $key => $label)<option value="{{ $key }}" @selected($order->status === $key)>{{ $label }}</option>@endforeach</select><button class="font-medium text-brand-600">Salva</button></form>
                        @if ($canDraft && ! $order->invoice_id && $order->status !== 'cancelled')<form method="POST" action="{{ route('shop.orders.invoice', $order->id) }}">@csrf<button class="font-medium text-brand-600">Crea bozza di fattura</button></form>@endif
                    </div>
                </div>
            @empty
                <p class="text-ink-500">Nessun ordine.</p>
            @endforelse
        </div>
        {{ $orders->links() }}
        <div class="{{ $card }} text-sm"><h2 class="font-semibold">Vetrina</h2>
            @foreach ($products as $product)
                <div class="flex gap-3 border-t border-ink-100 py-1"><span class="mr-auto">{{ $product->item->name }}</span><form method="POST" action="{{ route('shop.products.toggle', $product->id) }}">@csrf<button class="font-medium text-brand-600">{{ $product->is_published ? 'Nascondi' : 'Pubblica' }}</button></form></div>
            @endforeach
            <form method="POST" action="{{ route('shop.products.store') }}" class="mt-3 space-y-2 border-t border-ink-100 pt-3">
                @csrf
                <label class="block">Articolo del catalogo<select name="catalog_item_id" required class="{{ $input }}">@foreach ($items as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></label>
                <label class="block">Descrizione per il negozio<textarea name="description" rows="2" class="{{ $input }}"></textarea></label>
                <button class="{{ $primary }}" @disabled($items->isEmpty())>Metti in vetrina</button>
            </form>
        </div>
    </div>
@endsection
