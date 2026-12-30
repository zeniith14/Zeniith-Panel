@extends('layouts.app')

@section('title', $session->register->name)

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <a href="{{ route('pos.index') }}" class="text-sm text-brand-600">← Casse</a>
        @if ($session->closed_at)
            <p class="{{ $card }} text-sm">La cassa è chiusa.</p>
        @else
        @if ($session->register->has_tables)
            <div class="{{ $card }} flex flex-wrap items-center gap-2 text-sm">
                <span class="font-semibold">Tavoli aperti:</span>
                @forelse ($parked as $sale)<a href="{{ route('pos.sell', [$session->id, 'table' => $sale->table_name]) }}" class="rounded-xl border border-ink-200 px-3 py-1">{{ $sale->table_name }} · € {{ $sale->total }}</a>@empty<span class="text-ink-500">nessuno</span>@endforelse
            </div>
        @endif
        <div class="grid gap-4 lg:grid-cols-2" x-data="{
                products: @js($products), cart: @js($current), search: '', received: '',
                get found() { const term = this.search.trim().toLowerCase(); return this.products.filter(p => !term || p.name.toLowerCase().includes(term) || p.code.toLowerCase() === term).slice(0, 60); },
                get total() { return this.cart.reduce((sum, row) => sum + Math.round(row.price * row.quantity * 100), 0) / 100; },
                add(product) { const row = this.cart.find(r => r.id === product.id); row ? row.quantity++ : this.cart.push({ id: product.id, name: product.name, price: product.price, quantity: 1 }); },
                scan() { const hit = this.products.find(p => p.code && p.code.toLowerCase() === this.search.trim().toLowerCase()) || (this.found.length === 1 ? this.found[0] : null); if (hit) { this.add(hit); this.search = ''; } },
                euro(value) { return value.toLocaleString('it-IT', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
            }">
            <section class="{{ $card }}" aria-label="Articoli">
                <input type="search" x-model="search" @keydown.enter.prevent="scan()" autofocus placeholder="Cerca o leggi un codice a barre" aria-label="Cerca articolo" class="{{ $input }}">
                <div class="mt-3 grid grid-cols-2 gap-2 md:grid-cols-3">
                    <template x-for="product in found" :key="product.id">
                        <button type="button" @click="add(product)" class="rounded-xl border border-ink-200 p-3 text-left text-sm transition duration-150 hover:border-brand-600 motion-reduce:transition-none">
                            <span class="block font-semibold" x-text="product.name"></span><span class="text-ink-500" x-text="'€ ' + euro(product.price)"></span>
                        </button>
                    </template>
                </div>
            </section>
            <form method="POST" action="{{ route('pos.sale', $session->id) }}" class="{{ $card }} space-y-3 text-sm">
                @csrf
                @if ($session->register->has_tables)
                    <label class="block">Tavolo<input name="table" maxlength="50" value="{{ $table }}" class="{{ $input }}"></label>
                @endif
                <ul class="divide-y divide-ink-100" aria-live="polite">
                    <template x-for="(row, index) in cart" :key="row.id">
                        <li class="flex items-center gap-2 py-1">
                            <input type="hidden" :name="`lines[${index}][catalog_item_id]`" :value="row.id">
                            <span class="mr-auto" x-text="row.name"></span>
                            <input type="number" step="0.001" min="0.001" :name="`lines[${index}][quantity]`" x-model.number="row.quantity" :aria-label="'Quantità di ' + row.name" class="w-20 rounded-lg border border-ink-200 px-2 py-1">
                            <span class="w-20 text-right tabular-nums" x-text="euro(row.price * row.quantity)"></span>
                            <button type="button" @click="cart.splice(index, 1)" class="text-critical-600" :aria-label="'Togli ' + row.name">×</button>
                        </li>
                    </template>
                </ul>
                <p x-show="!cart.length" class="text-ink-500">Il conto è vuoto.</p>
                <p class="flex justify-between text-lg font-semibold"><span>Totale</span><span x-text="'€ ' + euro(total)"></span></p>
                <label class="block">Contanti ricevuti €<input type="number" step="0.01" min="0" name="received" x-model="received" class="{{ $input }}"></label>
                <p x-show="received !== '' && received - total >= 0" class="font-semibold" x-text="'Resto € ' + euro(received - total)"></p>
                <input type="hidden" name="action" value="pay" x-ref="action">
                <div class="flex flex-wrap gap-2">
                    <button name="payment" value="cash" @click="$refs.action.value = 'pay'" :disabled="!cart.length" class="{{ $primary }} disabled:opacity-50">Contanti</button>
                    <button name="payment" value="card" @click="$refs.action.value = 'pay'" :disabled="!cart.length" class="{{ $primary }} disabled:opacity-50">Carta (POS esterno)</button>
                    @if ($session->register->has_tables)<button @click="$refs.action.value = 'park'" :disabled="!cart.length" class="rounded-xl border border-ink-200 px-3 py-2 font-semibold disabled:opacity-50">Salva sul tavolo</button>@endif
                </div>
            </form>
        </div>
        <div class="grid gap-4 md:grid-cols-2">
            <div class="{{ $card }} text-sm"><h2 class="font-semibold">Ultime vendite</h2>
                @forelse ($last as $sale)<a href="{{ route('pos.receipt', $sale->id) }}" class="flex justify-between border-t border-ink-100 py-1"><span class="text-brand-600">{{ $sale->number }}</span><span>€ {{ $sale->total }}</span></a>@empty<p class="text-ink-500">Nessuna.</p>@endforelse
            </div>
            <form method="POST" action="{{ route('pos.close', $session->id) }}" class="{{ $card }} space-y-2 text-sm" onsubmit="return confirm('Chiudere la cassa?')">
                @csrf
                <h2 class="font-semibold">Chiusura</h2>
                <p class="text-ink-600">Contanti attesi: € {{ $expected }}</p>
                <label class="block">Contanti contati €<input type="number" step="0.01" min="0" name="counted_cash" required class="{{ $input }}"></label>
                <button class="rounded-xl border border-ink-200 px-3 py-2 font-semibold">Chiudi cassa</button>
            </form>
        </div>
        @endif
    </div>
@endsection
