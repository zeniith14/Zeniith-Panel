@extends('layouts.app')

@section('title', 'Scadenziario e Incassi')

@section('content')
<div class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-4">
        <h1 class="text-xl font-semibold text-ink-900">Scadenziario e Incassi</h1>
        <p class="mt-0.5 text-sm text-ink-500">Panoramica scadenze aperte per fascia di ritardo e registro degli ultimi incassi.</p>
    </div>

    @include('billing::partials.nav')

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('status') }}</div>
    @endif

    <div class="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-5">
        @php
            $cards = [
                ['key' => 'over_60', 'label' => 'Scadute > 60 gg', 'tone' => 'border-critical-200 bg-critical-50/70 text-critical-800'],
                ['key' => 'over_30', 'label' => 'Scadute 31-60 gg', 'tone' => 'border-critical-100 bg-critical-50/40 text-critical-700'],
                ['key' => 'over_1', 'label' => 'Scadute 1-30 gg', 'tone' => 'border-warning-200 bg-warning-50/60 text-warning-800'],
                ['key' => 'due_30', 'label' => 'In scadenza (30 gg)', 'tone' => 'border-brand-200 bg-brand-50/40 text-brand-800'],
                ['key' => 'upcoming', 'label' => 'Oltre 30 giorni', 'tone' => 'border-ink-100 bg-white text-ink-800'],
            ];
        @endphp
        @foreach ($cards as $card)
            <a
                href="{{ route('billing.schedule.index', $currentBucket === $card['key'] ? [] : ['bucket' => $card['key']]) }}"
                class="rounded-xl border p-3 transition {{ $card['tone'] }} {{ $currentBucket === $card['key'] ? 'ring-2 ring-brand-500' : '' }}"
            >
                <p class="text-[11px] font-medium uppercase tracking-wide opacity-80">{{ $card['label'] }}</p>
                <p class="mt-1 text-base font-semibold tabular-nums">€ {{ number_format($buckets[$card['key']], 2, ',', '.') }}</p>
            </a>
        @endforeach
    </div>

    <div class="mb-8 overflow-x-auto rounded-2xl border border-ink-100 bg-white">
        <div class="flex items-center justify-between border-b border-ink-100 px-4 py-3">
            <h2 class="text-sm font-semibold text-ink-900">Scadenze aperte (totale € {{ number_format($totalOpen, 2, ',', '.') }})</h2>
            @if ($currentBucket)
                <a href="{{ route('billing.schedule.index') }}" class="text-xs font-medium text-brand-600 hover:underline">Mostra tutte le fasce</a>
            @endif
        </div>
        <table class="w-full text-sm">
            <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-400">
                <tr>
                    <th class="px-4 py-2.5">Scadenza</th>
                    <th class="px-4 py-2.5">Documento</th>
                    <th class="px-4 py-2.5">Cliente</th>
                    <th class="px-4 py-2.5 text-right">Importo rata</th>
                    <th class="px-4 py-2.5 text-right">Residuo</th>
                    <th class="px-4 py-2.5">Ritardo</th>
                    <th class="px-4 py-2.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                @forelse ($entries as $row)
                    <tr>
                        <td class="whitespace-nowrap px-4 py-3 text-ink-700">{{ $row['due_date']?->format('d/m/Y') ?? '—' }}</td>
                        <td class="whitespace-nowrap px-4 py-3">
                            <a href="{{ route('billing.invoices.show', $row['invoice']) }}" class="font-mono text-xs font-semibold text-brand-700 hover:underline">{{ $row['invoice']->number }}</a>
                            @if ($row['note'])<span class="block text-xs text-ink-400">{{ $row['note'] }}</span>@endif
                        </td>
                        <td class="px-4 py-3 text-ink-800">{{ $row['invoice']->customer->name }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-ink-600">€ {{ number_format($row['amount'], 2, ',', '.') }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums text-ink-900">€ {{ number_format($row['remaining'], 2, ',', '.') }}</td>
                        <td class="whitespace-nowrap px-4 py-3">
                            @if ($row['days_late'] > 0)
                                <span class="zn-badge bg-critical-50 text-critical-700">{{ $row['days_late'] }} gg</span>
                            @else
                                <span class="zn-badge bg-ink-100 text-ink-600">In tempo</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            <a href="{{ route('billing.invoices.show', $row['invoice']) }}" class="text-xs font-medium text-brand-600 hover:underline">Gestisci</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-6 text-center text-sm text-ink-400">Nessuna scadenza aperta in questa fascia.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="overflow-x-auto rounded-2xl border border-ink-100 bg-white">
        <div class="border-b border-ink-100 px-4 py-3">
            <h2 class="text-sm font-semibold text-ink-900">Ultimi incassi e rimborsi registrati</h2>
        </div>
        <table class="w-full text-sm">
            <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-400">
                <tr>
                    <th class="px-4 py-2.5">Data</th>
                    <th class="px-4 py-2.5">Documento</th>
                    <th class="px-4 py-2.5">Cliente</th>
                    <th class="px-4 py-2.5">Metodo / Note</th>
                    <th class="px-4 py-2.5 text-right">Importo</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                @forelse ($recentPayments as $payment)
                    <tr>
                        <td class="whitespace-nowrap px-4 py-2.5 text-ink-600">{{ $payment->paid_at->format('d/m/Y') }}</td>
                        <td class="whitespace-nowrap px-4 py-2.5">
                            <a href="{{ route('billing.invoices.show', $payment->invoice_id) }}" class="font-mono text-xs font-semibold text-brand-700 hover:underline">{{ $payment->invoice->number ?? "#{$payment->invoice_id}" }}</a>
                        </td>
                        <td class="px-4 py-2.5 text-ink-800">{{ $payment->invoice->customer->name }}</td>
                        <td class="px-4 py-2.5 text-xs text-ink-500">{{ collect([$payment->method, $payment->note])->filter()->implode(' — ') ?: '—' }}</td>
                        <td class="whitespace-nowrap px-4 py-2.5 text-right font-semibold tabular-nums {{ (float) $payment->amount < 0 ? 'text-critical-700' : 'text-success-700' }}">
                            € {{ number_format((float) $payment->amount, 2, ',', '.') }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-6 text-center text-sm text-ink-400">Nessun movimento registrato.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
