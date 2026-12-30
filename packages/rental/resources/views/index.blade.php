@extends('layouts.app')

@section('title', 'Noleggio')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        @can('rental.manage')
            <x-create-panel title="Nuova prenotazione" :open="$errors->any()">
                <form method="POST" action="{{ route('rental.store') }}" class="grid gap-3 {{ $card }} text-sm md:grid-cols-2">
                    @csrf
                    <label>Bene<select name="asset_id" required class="{{ $input }}">@foreach ($assets->where('is_active', true) as $asset)<option value="{{ $asset->id }}" @selected((int) old('asset_id') === $asset->id)>{{ $asset->name }} · € {{ $asset->daily_price }}/giorno</option>@endforeach</select></label>
                    <label>Cliente<select name="customer_id" required class="{{ $input }}">@foreach ($customers as $customer)<option value="{{ $customer->id }}" @selected((int) old('customer_id') === $customer->id)>{{ $customer->name }}</option>@endforeach</select></label>
                    <label>Dal<input type="date" name="starts_on" required value="{{ old('starts_on') }}" class="{{ $input }}"></label>
                    <label>Al<input type="date" name="ends_on" required value="{{ old('ends_on') }}" class="{{ $input }}"></label>
                    <label class="md:col-span-2">Note<input name="notes" maxlength="1000" value="{{ old('notes') }}" class="{{ $input }}"></label>
                    <div><button class="{{ $primary }}">Prenota</button></div>
                </form>
            </x-create-panel>
        @endcan
        <nav class="flex gap-3 text-sm" aria-label="Filtro noleggi">
            <a href="{{ route('rental.index') }}" @class(['font-semibold text-brand-600' => ! $closed])>In corso</a>
            <a href="{{ route('rental.index', ['closed' => 1]) }}" @class(['font-semibold text-brand-600' => $closed])>Chiusi</a>
        </nav>
        <ul class="divide-y divide-ink-100 {{ $card }} text-sm">
            @forelse ($rentals as $rental)
                <li class="flex flex-wrap items-center gap-3 py-2">
                    <span class="mr-auto"><strong>{{ $rental->number }}</strong> · {{ $rental->asset->name }} · {{ $rental->customer->name }}
                        <span class="block text-ink-500">{{ $rental->starts_on->format('d/m/Y') }} – {{ $rental->ends_on->format('d/m/Y') }} · {{ $rental->days() }} giorni · € {{ number_format((float) $rental->total(), 2, ',', '.') }}</span></span>
                    <span class="zn-badge bg-ink-100 text-ink-600">{{ \Modules\Rental\Models\Rental::STATUSES[$rental->status] }}</span>
                    @if ($rental->status === 'out' && $rental->ends_on->lt($today))<span class="zn-badge bg-critical-50 text-critical-700">In ritardo</span>@endif
                    @can('rental.manage')
                        @foreach (['reserved' => ['deliver' => 'Consegna', 'cancel' => 'Annulla'], 'out' => ['return' => 'Rientrato']][$rental->status] ?? [] as $action => $label)
                            <form method="POST" action="{{ route('rental.move', $rental->id) }}">@csrf<input type="hidden" name="action" value="{{ $action }}"><button class="font-medium text-brand-600">{{ $label }}</button></form>
                        @endforeach
                    @endcan
                    @can('rental.invoice')
                        @if ($canInvoice && $rental->status === 'returned' && ! $rental->invoice_id)<form method="POST" action="{{ route('rental.invoice', $rental->id) }}">@csrf<button class="font-medium text-brand-600">Crea fattura</button></form>@endif
                    @endcan
                </li>
            @empty
                <li class="py-4 text-center text-ink-500">Nessun noleggio.</li>
            @endforelse
        </ul>
        {{ $rentals->links() }}
        @can('rental.manage')
            <div class="{{ $card }} space-y-2 text-sm"><h2 class="font-semibold">Beni</h2>
                @foreach ($assets as $asset)
                    <details class="border-t border-ink-100 py-1"><summary class="cursor-pointer">{{ $asset->name }} {{ $asset->serial }}</summary>
                        <form method="POST" action="{{ route('rental.assets.update', $asset->id) }}" class="mt-2 grid gap-2 md:grid-cols-3">@csrf @method('PUT') @include('rental::_asset')<div><button class="{{ $primary }}">Salva</button></div></form>
                    </details>
                @endforeach
                <form method="POST" action="{{ route('rental.assets.store') }}" class="grid gap-2 border-t border-ink-100 pt-3 md:grid-cols-3">@csrf @include('rental::_asset', ['asset' => null])<div><button class="{{ $primary }}">Aggiungi bene</button></div></form>
            </div>
        @endcan
    </div>
@endsection
