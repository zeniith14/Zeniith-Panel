@extends('layouts.app')

@section('title', $account->code.' '.$account->name)

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        @include('accounting::_nav')
        @php $running = $opening; $money = fn ($value) => number_format((float) $value, 2, ',', '.'); @endphp
        <form method="GET" class="flex flex-wrap items-end gap-2 text-sm"><label>Dal<input type="date" name="from" value="{{ $from }}" class="{{ $input }}"></label><label>Al<input type="date" name="to" value="{{ $to }}" class="{{ $input }}"></label><button class="rounded-xl border border-ink-200 bg-white px-3 py-2 font-semibold">Mostra</button></form>
        <div class="{{ $card }} overflow-x-auto text-sm">
            <p>Saldo iniziale: <strong>{{ $money($opening) }}</strong></p>
            <table class="w-full"><thead class="text-left text-ink-500"><tr><th scope="col">Data</th><th scope="col">Registrazione</th><th scope="col" class="text-right">Dare</th><th scope="col" class="text-right">Avere</th><th scope="col" class="text-right">Saldo</th></tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        @php $running = bcadd($running, bcsub((string) $row->debit, (string) $row->credit, 2), 2); @endphp
                        <tr class="border-t border-ink-100"><td>{{ \Illuminate\Support\Carbon::parse($row->entry_date)->format('d/m/Y') }}</td><td>{{ $row->number }} · {{ $row->description }} {{ $row->partner }}</td><td class="text-right tabular-nums">{{ $money($row->debit) }}</td><td class="text-right tabular-nums">{{ $money($row->credit) }}</td><td class="text-right tabular-nums">{{ $money($running) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
