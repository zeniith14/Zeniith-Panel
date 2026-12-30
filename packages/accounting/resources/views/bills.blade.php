@extends('layouts.app')

@section('title', 'Fatture di acquisto')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        @include('accounting::_nav')
        @can('accounting.post')
            <form method="POST" action="{{ route('accounting.bills.store') }}" class="grid gap-3 {{ $card }} text-sm md:grid-cols-3">
                @csrf
                <label>Fornitore<input name="supplier" required maxlength="200" value="{{ old('supplier') }}" class="{{ $input }}"></label>
                <label>Numero<input name="number" required maxlength="60" value="{{ old('number') }}" class="{{ $input }}"></label>
                <label>Conto di costo<select name="account_id" class="{{ $input }}">@foreach ($accounts as $account)<option value="{{ $account->id }}" @selected((int) old('account_id') === $account->id)>{{ $account->code }} {{ $account->name }}</option>@endforeach</select></label>
                <label>Data<input type="date" name="bill_date" required value="{{ old('bill_date', $today->toDateString()) }}" class="{{ $input }}"></label>
                <label>Scadenza<input type="date" name="due_date" value="{{ old('due_date') }}" class="{{ $input }}"></label>
                <label>Imponibile €<input type="number" step="0.01" min="0.01" name="net" required value="{{ old('net') }}" class="{{ $input }}"></label>
                <label>IVA €<input type="number" step="0.01" min="0" name="tax" required value="{{ old('tax') }}" class="{{ $input }}"></label>
                <div class="self-end"><button class="{{ $primary }}">Registra fattura</button></div>
            </form>
        @endcan
        <nav class="flex gap-3 text-sm" aria-label="Stato"><a href="{{ route('accounting.bills') }}" @class(['font-semibold text-brand-600' => ! $paid])>Da pagare</a><a href="{{ route('accounting.bills', ['paid' => 1]) }}" @class(['font-semibold text-brand-600' => $paid])>Pagate</a></nav>
        <ul class="divide-y divide-ink-100 {{ $card }} text-sm">
            @forelse ($bills as $bill)
                <li class="flex flex-wrap items-center gap-3 py-2">
                    <span class="mr-auto"><strong>{{ $bill->supplier }}</strong> · {{ $bill->number }} del {{ $bill->bill_date->format('d/m/Y') }}@if ($bill->due_date) · <span @class(['text-critical-700' => ! $paid && $bill->due_date->lt($today)])>scade il {{ $bill->due_date->format('d/m/Y') }}</span>@endif</span>
                    <strong class="tabular-nums">€ {{ number_format((float) $bill->gross(), 2, ',', '.') }}</strong>
                    @if (! $paid)
                        @can('accounting.post')<form method="POST" action="{{ route('accounting.bills.pay', $bill->id) }}" class="flex gap-2">@csrf<input type="date" name="entry_date" aria-label="Data del pagamento" value="{{ $today->toDateString() }}" class="{{ $input }}"><select name="method" aria-label="Metodo" class="{{ $input }}"><option value="bank">Banca</option><option value="cash">Cassa</option></select><button class="font-medium text-brand-600">Paga</button></form>@endcan
                    @endif
                </li>
            @empty
                <li class="py-4 text-center text-ink-500">Nessuna fattura.</li>
            @endforelse
        </ul>
        {{ $bills->links() }}
    </div>
@endsection
