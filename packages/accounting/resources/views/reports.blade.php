@extends('layouts.app')

@section('title', 'Bilanci e IVA')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        @include('accounting::_nav')
        @php $money = fn ($value) => number_format((float) $value, 2, ',', '.'); @endphp
        <p class="rounded-xl border border-warning-200 bg-warning-50 p-3 text-sm text-warning-800">Sono prospetti di lavoro: bilancio e liquidazione IVA ufficiali vanno controllati dal commercialista.</p>
        <form method="GET" class="flex flex-wrap items-end gap-2 text-sm">
            <label>Dal<input type="date" name="from" value="{{ $from }}" class="{{ $input }}"></label>
            <label>Al<input type="date" name="to" value="{{ $to }}" class="{{ $input }}"></label>
            <button class="rounded-xl border border-ink-200 bg-white px-3 py-2 font-semibold">Mostra</button>
            <a class="px-2 py-2 font-medium text-brand-600" href="{{ route('accounting.export', ['from' => $from, 'to' => $to]) }}">Esporta libro giornale (CSV)</a>
        </form>
        <div class="grid gap-4 md:grid-cols-2">
            <section class="{{ $card }} text-sm"><h2 class="font-semibold">Conto economico</h2>
                @foreach ($income as $row)<p class="flex justify-between border-t border-ink-100 py-1"><span>{{ $row['account']->name }}</span><span class="tabular-nums">{{ $money(-$row['balance']) }}</span></p>@endforeach
                @foreach ($expenses as $row)<p class="flex justify-between border-t border-ink-100 py-1"><span>{{ $row['account']->name }}</span><span class="tabular-nums">− {{ $money($row['balance']) }}</span></p>@endforeach
                <p class="flex justify-between border-t border-ink-200 py-1 font-semibold"><span>{{ (float) $profit >= 0 ? 'Utile' : 'Perdita' }} del periodo</span><span class="tabular-nums">{{ $money($profit) }}</span></p>
            </section>
            <section class="{{ $card }} text-sm"><h2 class="font-semibold">Situazione patrimoniale al {{ \Illuminate\Support\Carbon::parse($to)->format('d/m/Y') }}</h2>
                @foreach (['asset' => 'Attività', 'liability' => 'Passività', 'equity' => 'Patrimonio netto'] as $type => $label)
                    <h3 class="mt-2 font-medium text-ink-600">{{ $label }}</h3>
                    @foreach ($balance->filter(fn ($row) => $row['account']->type === $type) as $row)<p class="flex justify-between border-t border-ink-100 py-1"><span>{{ $row['account']->name }}</span><span class="tabular-nums">{{ $money($type === 'asset' ? $row['balance'] : -$row['balance']) }}</span></p>@endforeach
                @endforeach
                <p class="flex justify-between border-t border-ink-200 py-1 font-semibold"><span>Risultato non ancora chiuso</span><span class="tabular-nums">{{ $money($result) }}</span></p>
            </section>
        </div>
        <section class="{{ $card }} text-sm"><h2 class="font-semibold">IVA del periodo</h2>
            <p class="flex justify-between border-t border-ink-100 py-1"><span>IVA a debito (vendite)</span><span>{{ $money($vatOut) }}</span></p>
            <p class="flex justify-between border-t border-ink-100 py-1"><span>IVA a credito (acquisti)</span><span>{{ $money($vatIn) }}</span></p>
            <p class="flex justify-between border-t border-ink-200 py-1 font-semibold"><span>{{ (float) $vatOut >= (float) $vatIn ? 'Da versare' : 'A credito' }}</span><span>{{ $money(abs((float) $vatOut - (float) $vatIn)) }}</span></p>
        </section>
        <section class="{{ $card }} overflow-x-auto text-sm"><h2 class="font-semibold">Bilancio di verifica</h2>
            <table class="w-full"><thead class="text-left text-ink-500"><tr><th scope="col">Conto</th><th scope="col" class="text-right">Dare</th><th scope="col" class="text-right">Avere</th><th scope="col" class="text-right">Saldo</th></tr></thead>
                <tbody>@foreach ($trial as $row)<tr class="border-t border-ink-100"><td><a class="text-brand-600" href="{{ route('accounting.ledger', [$row['account']->id, 'from' => $from, 'to' => $to]) }}">{{ $row['account']->code }} {{ $row['account']->name }}</a></td><td class="text-right tabular-nums">{{ $money($row['debit']) }}</td><td class="text-right tabular-nums">{{ $money($row['credit']) }}</td><td class="text-right tabular-nums">{{ $money($row['balance']) }}</td></tr>@endforeach</tbody>
            </table>
        </section>
    </div>
@endsection
