@extends('layouts.app')

@section('title', 'Richieste di acquisto')

@section('content')
    @php
        $input = 'rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $qty = fn (string|float $value): string => rtrim(rtrim(number_format((float) $value, 4, ',', '.'), '0'), ',');
    @endphp
    <div class="space-y-4">
        @include('purchasing::_messages')
        @if ($approves && app()->bound(\App\Contracts\StockShortages::class))
            <a href="{{ route('purchasing.reorder.index') }}" class="text-sm font-medium text-brand-600">Da riordinare (scorte sotto la minima)</a>
        @endif

        <form method="POST" action="{{ route('purchasing.requests.store') }}" class="flex flex-wrap items-end gap-3 rounded-2xl border border-ink-200 bg-white p-4">
            @csrf
            <h2 class="w-full font-semibold text-ink-900">Cosa serve?</h2>
            <label class="text-xs font-medium text-ink-600">Voce del catalogo
                <select name="catalog_item_id" class="{{ $input }} mt-1 block">
                    <option value="">Altro</option>
                    @foreach ($items as $item)<option value="{{ $item->id }}" @selected((int) old('catalog_item_id') === $item->id)>{{ $item->sku }} · {{ $item->name }}</option>@endforeach
                </select>
            </label>
            <label class="min-w-48 flex-1 text-xs font-medium text-ink-600">Descrizione<input name="description" maxlength="255" value="{{ old('description') }}" class="{{ $input }} mt-1 block w-full"></label>
            <label class="text-xs font-medium text-ink-600">Quantità<input type="number" step="any" min="0" name="quantity" required value="{{ old('quantity', 1) }}" class="{{ $input }} mt-1 block w-24"></label>
            <label class="min-w-48 flex-1 text-xs font-medium text-ink-600">Perché<input name="reason" maxlength="500" value="{{ old('reason') }}" class="{{ $input }} mt-1 block w-full"></label>
            <button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Chiedi</button>
        </form>

        <form method="POST" action="{{ route($approves ? 'purchasing.requests.decide' : 'purchasing.requests.store') }}" class="rounded-2xl border border-ink-200 bg-white p-4">
            @csrf
            <ul class="divide-y divide-ink-100 text-sm">
                @forelse ($requests as $row)
                    <li class="flex flex-wrap items-center gap-3 py-2">
                        @if ($approves && $row->status === 'pending')
                            <input type="checkbox" name="requests[]" value="{{ $row->id }}" id="request-{{ $row->id }}">
                        @endif
                        <label for="request-{{ $row->id }}" class="mr-auto">{{ $qty($row->quantity) }} × {{ $row->description }}
                            <span class="block text-xs text-ink-500">{{ $row->requester?->name }} · {{ $row->created_at->toDisplayTimezone()->format('d/m/Y') }}@if ($row->reason) · {{ $row->reason }}@endif</span></label>
                        <span class="text-ink-500">{{ \Modules\Purchasing\Models\PurchaseRequest::STATUSES[$row->status] }}@if ($row->decision_note): {{ $row->decision_note }}@endif</span>
                        @if ($row->order && $approves)<a href="{{ route('purchasing.orders.show', $row->order) }}" class="text-brand-600">{{ $row->order->number }}</a>@endif
                    </li>
                @empty
                    <li class="py-4 text-center text-ink-500">Nessuna richiesta.</li>
                @endforelse
            </ul>
            @if ($approves && $requests->contains('status', 'pending'))
                <div class="mt-3 flex flex-wrap items-end gap-3">
                    <label class="text-xs font-medium text-ink-600">Fornitore
                        <select name="supplier_id" class="{{ $input }} mt-1 block"><option value="">Scegli</option>@foreach ($suppliers as $supplier)<option value="{{ $supplier->id }}">{{ $supplier->name }}</option>@endforeach</select>
                    </label>
                    <label class="min-w-48 flex-1 text-xs font-medium text-ink-600">Nota<input name="decision_note" maxlength="500" class="{{ $input }} mt-1 block w-full"></label>
                    <button name="decision" value="approve" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Approva e prepara l’ordine</button>
                    <button name="decision" value="reject" class="rounded-xl border border-ink-200 px-4 py-2 text-sm font-semibold text-danger-600">Rifiuta</button>
                </div>
            @endif
        </form>
        {{ $requests->links() }}
    </div>
@endsection
