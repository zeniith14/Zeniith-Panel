@extends('layouts.app')

@section('title', $repair->number)

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <a href="{{ route('repairs.index') }}" class="text-sm text-brand-600">← Riparazioni</a>
        <div class="{{ $card }} flex flex-wrap items-center gap-3 text-sm">
            <p class="mr-auto"><strong>{{ $repair->number }}</strong> · {{ $repair->customer->name }} <span class="zn-badge bg-ink-100 text-ink-600">{{ \Modules\Repairs\Models\Repair::STATUSES[$repair->status] }}</span>@if ($invoiceLabel) · {{ $invoiceLabel }}@endif</p>
            @can('repairs.manage')
                @foreach (\Modules\Repairs\Models\Repair::TRANSITIONS[$repair->status] as $next)
                    <form method="POST" action="{{ route('repairs.move', $repair) }}" class="flex items-center gap-2" @if ($next === 'cancelled') onsubmit="return confirm('Annullare la riparazione?')" @endif>
                        @csrf
                        <input type="hidden" name="status" value="{{ $next }}">
                        @if ($next === 'done' && $warehouses !== [])
                            <select name="warehouse_id" aria-label="Magazzino da cui scaricare i ricambi" class="{{ $input }}"><option value="">Senza scarico</option>@foreach ($warehouses as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
                        @endif
                        <button class="{{ $next === 'cancelled' ? 'text-critical-600' : $primary }}">{{ ['confirmed' => 'Segna accettata', 'in_progress' => 'Inizia', 'done' => 'Completata', 'cancelled' => 'Annulla'][$next] }}</button>
                    </form>
                @endforeach
            @endcan
            @can('repairs.invoice')
                @if ($canDraft && $repair->status === 'done' && ! $repair->under_warranty && ! $invoiceLabel)
                    <form method="POST" action="{{ route('repairs.invoice', $repair) }}">@csrf<button class="{{ $primary }}">Crea bozza di fattura</button></form>
                @endif
            @endcan
        </div>

        @if ($repair->isOpen() && auth()->user()->can('repairs.manage'))
            <form method="POST" action="{{ route('repairs.update', $repair) }}" class="grid gap-3 {{ $card }} text-sm md:grid-cols-2">
                @csrf @method('PUT')
                @include('repairs::_form')
                <label>Tecnico<select name="technician_id" class="{{ $input }}"><option value="">Nessuno</option>@foreach ($users as $person)<option value="{{ $person->id }}" @selected($repair->technician_id === $person->id)>{{ $person->name }}</option>@endforeach</select></label>
                <label class="md:col-span-2">Lavoro eseguito<textarea name="work_done" rows="2" class="{{ $input }}">{{ old('work_done', $repair->work_done) }}</textarea></label>
                <div class="md:col-span-2"><button class="{{ $primary }}">Salva</button></div>
            </form>
        @else
            <div class="{{ $card }} text-sm"><p><strong>{{ $repair->device }}</strong> {{ $repair->serial }}</p><p>{{ $repair->problem }}</p>@if ($repair->work_done)<p class="text-ink-500">{{ $repair->work_done }}</p>@endif</div>
        @endif

        <div class="{{ $card }} text-sm">
            <h2 class="font-semibold">Ricambi e manodopera</h2>
            @forelse ($repair->parts as $part)
                <div class="flex flex-wrap items-center gap-3 border-t border-ink-100 py-1">
                    <span class="mr-auto">{{ $part->description }}</span>
                    <span>{{ (float) $part->quantity }} × € {{ number_format((float) $part->unit_price, 2, ',', '.') }}</span>
                    @if ($repair->isOpen())
                        @can('repairs.manage')<form method="POST" action="{{ route('repairs.parts.destroy', [$repair, $part->id]) }}">@csrf @method('DELETE')<button class="text-critical-600">Togli</button></form>@endcan
                    @endif
                </div>
            @empty
                <p class="text-ink-500">Nessuna riga.</p>
            @endforelse
            @if ($repair->isOpen())
                @can('repairs.manage')
                    <form method="POST" action="{{ route('repairs.parts.store', $repair) }}" class="mt-3 flex flex-wrap items-end gap-2">
                        @csrf
                        <label>Dal catalogo<select name="catalog_item_id" class="{{ $input }}"><option value="">—</option>@foreach ($items as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></label>
                        <label>Descrizione<input name="description" maxlength="255" class="{{ $input }}"></label>
                        <label>Quantità<input type="number" step="0.0001" min="0.0001" name="quantity" value="1" required class="{{ $input }}"></label>
                        <label>Prezzo € (IVA esclusa)<input type="number" step="0.01" min="0" name="unit_price" class="{{ $input }}"></label>
                        <label>IVA<select name="tax_rate_id" class="{{ $input }}"><option value="">Come da catalogo</option>@foreach ($taxRates as $rate)<option value="{{ $rate->id }}">{{ $rate->name }}</option>@endforeach</select></label>
                        <button class="{{ $primary }}">Aggiungi riga</button>
                    </form>
                @endcan
            @endif
        </div>
    </div>
@endsection
