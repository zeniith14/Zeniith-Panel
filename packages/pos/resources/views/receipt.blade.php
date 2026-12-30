@extends('layouts.app')

@section('title', $sale->number)

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <div class="{{ $card }} mx-auto max-w-sm text-sm">
            <p class="text-center font-semibold">{{ $sale->session->register->name }}</p>
            <p class="text-center text-ink-500">{{ $sale->number }} · {{ $sale->paid_at->toDisplayTimezone()->format('d/m/Y H:i') }}</p>
            @foreach ($sale->lines as $line)<p class="flex justify-between border-t border-ink-100 py-1"><span>{{ (float) $line['quantity'] }} × {{ $line['description'] }}</span><span>{{ number_format((float) $line['amount'], 2, ',', '.') }}</span></p>@endforeach
            <p class="flex justify-between text-base font-semibold"><span>Totale</span><span>€ {{ number_format((float) $sale->total, 2, ',', '.') }}</span></p>
            <p class="text-ink-500">di cui IVA € {{ number_format((float) $sale->tax_total, 2, ',', '.') }} · {{ \Modules\Pos\Models\Sale::PAYMENTS[$sale->payment] }}@if ($sale->payment === 'cash') · resto € {{ number_format((float) $sale->received - (float) $sale->total, 2, ',', '.') }}@endif</p>
            <p class="mt-2 text-center text-ink-500">Documento non fiscale</p>
        </div>
        <div class="flex justify-center gap-3 print:hidden">
            <button type="button" onclick="window.print()" class="rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm font-semibold">Stampa</button>
            @if (! $sale->session->closed_at)<a href="{{ route('pos.sell', $sale->session_id) }}" class="{{ $primary }}">Nuova vendita</a>@endif
        </div>
    </div>
@endsection
