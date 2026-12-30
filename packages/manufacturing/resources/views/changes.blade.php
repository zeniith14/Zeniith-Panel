@extends('layouts.app')

@section('title', 'Modifiche ai prodotti')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <a href="{{ route('manufacturing.index') }}" class="text-sm text-brand-600">← Produzione</a>
        @php $names = $products->pluck('name', 'id'); @endphp
        @can('manufacturing.produce')
            <form method="POST" action="{{ route('manufacturing.changes.store') }}" class="{{ $card }} grid gap-2 text-sm md:grid-cols-2">@csrf
                <label>Distinta<select name="bom_id" required class="{{ $input }}">@foreach ($boms as $bom)<option value="{{ $bom->id }}">{{ $bom->item->name }}</option>@endforeach</select></label>
                <label>Titolo<input name="title" required maxlength="200" class="{{ $input }}"></label>
                <label>Componente<select name="component_id" required class="{{ $input }}">@foreach ($products as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></label>
                <label>Nuova quantità (0 = togli)<input type="number" step="0.0001" min="0" name="quantity" required class="{{ $input }}"></label>
                <label class="md:col-span-2">Motivo<textarea name="reason" rows="2" class="{{ $input }}"></textarea></label>
                <div><button class="{{ $primary }}" @disabled($boms->isEmpty())>Proponi modifica</button></div>
            </form>
        @endcan
        @forelse ($changes as $change)
            <div class="{{ $card }} text-sm">
                <p><strong>{{ $change->title }}</strong> · {{ $change->bom->item->name }} <span class="zn-badge bg-ink-100 text-ink-600">{{ \Modules\Manufacturing\Models\Change::STATUSES[$change->status] }}</span></p>
                <p class="text-ink-500">{{ $change->reason }}</p>
                @foreach ($change->lines as $line)<p>{{ (float) $line['quantity'] }} × {{ $names[$line['catalog_item_id']] ?? 'Articolo rimosso' }}</p>@endforeach
                @if ($change->status === 'open')
                    @can('manufacturing.manage')<form method="POST" action="{{ route('manufacturing.changes.decide', $change->id) }}" class="mt-2 flex gap-2">@csrf<button name="status" value="applied" class="{{ $primary }}">Applica</button><button name="status" value="refused" class="text-critical-600">Rifiuta</button></form>@endcan
                @endif
            </div>
        @empty
            <p class="{{ $card }} text-sm text-ink-500">Nessuna modifica.</p>
        @endforelse
    </div>
@endsection
