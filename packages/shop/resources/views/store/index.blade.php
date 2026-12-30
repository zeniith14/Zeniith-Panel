@extends('layouts.public')

@section('title', 'Negozio')

@section('content')
    @php $input = 'mt-1 w-full rounded-xl border border-ink-200 bg-white px-3 py-2'; $card = 'rounded-2xl border border-ink-200 bg-white p-4'; @endphp
    <p><a class="text-brand-600" href="{{ route('store.cart') }}">Carrello ({{ $count }})</a></p>
    <form method="GET" class="flex gap-2"><input type="search" name="search" value="{{ $search }}" aria-label="Cerca" placeholder="Cerca" class="{{ $input }}"><button class="rounded-xl border border-ink-200 px-3 font-semibold">Cerca</button></form>
    @forelse ($products as $product)
        <article class="{{ $card }}">
            <h2 class="font-semibold">{{ $product->item->name }}</h2>
            <p class="whitespace-pre-line text-ink-600">{{ $product->description }}</p>
            <form method="POST" action="{{ route('store.update') }}" class="mt-2 flex items-center gap-2">@csrf<input type="hidden" name="product_id" value="{{ $product->id }}"><strong class="mr-auto">€ {{ number_format((float) $product->price(), 2, ',', '.') }}</strong>
                <input type="number" name="quantity" min="1" max="999" value="1" aria-label="Quantità di {{ $product->item->name }}" class="w-20 rounded-xl border border-ink-200 px-2 py-1"><button class="rounded-xl bg-brand-600 px-3 py-1.5 font-semibold text-white">Aggiungi</button></form>
        </article>
    @empty
        <p class="{{ $card }}">Nessun articolo.</p>
    @endforelse
    {{ $products->links() }}
@endsection
