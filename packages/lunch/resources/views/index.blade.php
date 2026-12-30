@extends('layouts.app')

@section('title', 'Pranzi')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <div class="{{ $card }} text-sm"><h2 class="font-semibold">Menu</h2>
            @forelse ($dishes as $dish)
                <div class="flex flex-wrap items-center gap-3 border-t border-ink-100 py-2">
                    <span class="mr-auto">{{ $dish->served_on->isSameDay($today) ? 'Oggi' : $dish->served_on->format('d/m') }} · <strong>{{ $dish->name }}</strong> {{ $dish->supplier }} · € {{ number_format((float) $dish->price, 2, ',', '.') }}<span class="block text-ink-500">ordini entro le {{ substr($dish->order_by, 0, 5) }}</span></span>
                    @if ($dish->isOpen())
                        <form method="POST" action="{{ route('lunch.order', $dish->id) }}" class="flex gap-2">@csrf<input type="number" name="quantity" min="0" max="10" value="{{ $mine[$dish->id]->quantity ?? 1 }}" aria-label="Quantità di {{ $dish->name }}" class="w-16 rounded-xl border border-ink-200 px-2"><input name="note" maxlength="255" value="{{ $mine[$dish->id]->note ?? '' }}" placeholder="Note" aria-label="Note" class="{{ $input }} max-w-40"><button class="{{ $primary }}">{{ isset($mine[$dish->id]) ? 'Aggiorna' : 'Ordina' }}</button></form>
                    @else
                        <span class="text-ink-500">{{ isset($mine[$dish->id]) ? 'Ordinato × '.$mine[$dish->id]->quantity : 'Chiuso' }}</span>
                    @endif
                </div>
            @empty
                <p class="text-ink-500">Nessun menu.</p>
            @endforelse
        </div>
        <div class="{{ $card }} text-sm"><h2 class="font-semibold">Conto del mese</h2>
            @forelse ($totals as $total)<p class="flex justify-between border-t border-ink-100 py-1"><span>{{ $total['name'] }}</span><span>€ {{ number_format((float) $total['total'], 2, ',', '.') }}</span></p>@empty<p class="text-ink-500">Nessun ordine.</p>@endforelse
        </div>
        @can('lunch.manage')
            @if ($todays->isNotEmpty())
                <div class="{{ $card }} text-sm"><h2 class="font-semibold">Da ordinare oggi</h2>
                    @foreach ($todays as $order)<p class="border-t border-ink-100 py-1">{{ $order->quantity }} × {{ $order->dish->name }} · {{ $order->user->name }} {{ $order->note }}</p>@endforeach
                </div>
            @endif
            <form method="POST" action="{{ route('lunch.dishes.store') }}" class="{{ $card }} flex flex-wrap items-end gap-2 text-sm">
                @csrf
                <label>Giorno<input type="date" name="served_on" required value="{{ $today->toDateString() }}" class="{{ $input }}"></label>
                <label>Piatto<input name="name" required maxlength="150" class="{{ $input }}"></label>
                <label>Da chi<input name="supplier" maxlength="150" class="{{ $input }}"></label>
                <label>Prezzo €<input type="number" step="0.01" min="0" name="price" required class="{{ $input }}"></label>
                <label>Ordini entro<input type="time" name="order_by" value="11:00" required class="{{ $input }}"></label>
                <button class="{{ $primary }}">Aggiungi piatto</button>
            </form>
        @endcan
    </div>
@endsection
