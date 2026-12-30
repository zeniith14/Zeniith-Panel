@extends('layouts.app')

@section('title', 'Produzione')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        @can('manufacturing.manage')
            <x-create-panel title="Nuova distinta (sostituisce quella del prodotto)" :open="$errors->any()">
                <form method="POST" action="{{ route('manufacturing.boms.store') }}" class="{{ $card }} space-y-2 text-sm">
                    @csrf
                    <div class="grid gap-2 md:grid-cols-2">
                        <label>Prodotto<select name="catalog_item_id" required class="{{ $input }}">@foreach ($products as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></label>
                        <label>Quantità prodotta<input type="number" step="0.0001" min="0.0001" name="quantity" value="1" required class="{{ $input }}"></label>
                    </div>
                    <div x-data="{ rows: 3 }" class="space-y-2">
                        <template x-for="index in rows" :key="index">
                            <div class="flex gap-2">
                                <select :name="`lines[${index}][catalog_item_id]`" aria-label="Componente" class="{{ $input }}"><option value="">—</option>@foreach ($products as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select>
                                <input type="number" step="0.0001" min="0.0001" :name="`lines[${index}][quantity]`" aria-label="Quantità del componente" placeholder="Quantità" class="{{ $input }} max-w-32">
                            </div>
                        </template>
                        <button type="button" @click="rows++" class="font-medium text-brand-600">Aggiungi componente</button>
                    </div>
                    <label class="block">Lavorazioni, una per riga<textarea name="operations" rows="3" class="{{ $input }}"></textarea></label>
                    <button class="{{ $primary }}">Salva distinta</button>
                </form>
            </x-create-panel>
        @endcan

        @can('manufacturing.produce')
            <form method="POST" action="{{ route('manufacturing.store') }}" class="{{ $card }} flex flex-wrap items-end gap-2 text-sm">
                @csrf
                <label>Cosa produrre<select name="bom_id" required class="{{ $input }}">@foreach ($boms->where('is_active', true) as $bom)<option value="{{ $bom->id }}">{{ $bom->item->name }}</option>@endforeach</select></label>
                <label>Quantità<input type="number" step="0.0001" min="0.0001" name="quantity" value="1" required class="{{ $input }}"></label>
                <label>Prevista il<input type="date" name="planned_on" class="{{ $input }}"></label>
                <button class="{{ $primary }}" @disabled($boms->where('is_active', true)->isEmpty())>Nuovo ordine</button>
                @if ($boms->isEmpty())<p class="text-ink-500">Serve prima una distinta base.</p>@endif
            </form>
        @endcan
        <ul class="divide-y divide-ink-100 {{ $card }} text-sm">
            @forelse ($orders as $order)
                <li class="flex flex-wrap gap-3 py-2"><a href="{{ route('manufacturing.show', $order->id) }}" class="mr-auto font-semibold text-brand-600">{{ $order->number }} · {{ $order->item->name }} × {{ (float) $order->quantity }}</a>
                    <span class="text-ink-500">{{ $order->planned_on?->format('d/m/Y') }}</span><span class="zn-badge bg-ink-100 text-ink-600">{{ \Modules\Manufacturing\Models\Production::STATUSES[$order->status] }}</span></li>
            @empty
                <li class="py-4 text-center text-ink-500">Nessun ordine di produzione.</li>
            @endforelse
        </ul>
        {{ $orders->links() }}

        <div class="{{ $card }} text-sm">
            <div class="flex gap-3"><h2 class="mr-auto font-semibold">Distinte base</h2><a class="text-brand-600" href="{{ route('manufacturing.changes.index') }}">Modifiche ai prodotti</a></div>
            @forelse ($boms->where('is_active', true) as $bom)
                <details class="border-t border-ink-100 py-1"><summary class="cursor-pointer">{{ $bom->item->name }} (per {{ (float) $bom->quantity }})</summary>
                    @foreach ($bom->lines as $line)<p class="text-ink-600">{{ (float) $line->quantity }} × {{ $line->item->name }}</p>@endforeach
                    @foreach ($bom->steps() as $step)<p class="text-ink-500">Lavorazione: {{ $step }}</p>@endforeach
                </details>
            @empty
                <p class="text-ink-500">Nessuna distinta.</p>
            @endforelse
        </div>
    </div>
@endsection
