@extends('layouts.app')

@section('title', 'Analisi')

@section('content')
<div class="mx-auto max-w-6xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
    <div>
        <h1 class="text-xl font-semibold text-ink-900">Analisi</h1>
        <p class="mt-0.5 text-sm text-ink-500">Dati calcolati al volo dai moduli installati, nessuno storico dedicato.</p>
    </div>

    <div class="rounded-2xl border border-ink-100 p-5">
        <h2 class="text-sm font-semibold text-ink-900">Ricavo ricorrente mensile (MRR) per piano</h2>
        <p class="mt-0.5 text-xs text-ink-400">Canone dei piani sulle sedi con servizio attivo - non è l'incassato, vedi la sezione fatturato.</p>
        <div class="mt-4 space-y-2.5">
            @php $maxMrr = max(1, $mrrByPlan->max('mrr')); @endphp
            @forelse ($mrrByPlan as $row)
                <div>
                    <div class="mb-1 flex items-center justify-between text-xs">
                        <span class="font-medium text-ink-700">{{ $row['plan'] }} <span class="text-ink-400">({{ $row['count'] }} sedi)</span></span>
                        <span class="font-medium text-ink-900">€ {{ number_format($row['mrr'], 0, ',', '.') }}/mese</span>
                    </div>
                    <div class="h-2 overflow-hidden rounded-full bg-ink-100">
                        <div class="h-full rounded-full bg-brand-600" style="width: {{ max(2, $row['mrr'] / $maxMrr * 100) }}%"></div>
                    </div>
                </div>
            @empty
                <p class="text-sm text-ink-400">Nessun piano con sedi attive.</p>
            @endforelse
        </div>
    </div>

    <div class="rounded-2xl border border-ink-100 p-5">
        <h2 class="text-sm font-semibold text-ink-900">Churn (approssimato)</h2>
        <p class="mt-0.5 text-xs text-ink-400">Clienti sospesi/archiviati negli ultimi 90 giorni, stimato dalla data di ultima modifica (non è un evento tracciato dedicato).</p>
        <div class="mt-4 grid grid-cols-3 gap-4 text-center">
            <div>
                <p class="text-2xl font-semibold text-ink-900">{{ $churn['total_customers'] }}</p>
                <p class="text-xs text-ink-400">Clienti totali</p>
            </div>
            <div>
                <p class="text-2xl font-semibold text-critical-600">{{ $churn['churned_last_90_days'] }}</p>
                <p class="text-xs text-ink-400">Persi (90gg)</p>
            </div>
            <div>
                <p class="text-2xl font-semibold text-ink-900">{{ $churn['rate'] }}%</p>
                <p class="text-xs text-ink-400">Tasso stimato</p>
            </div>
        </div>
    </div>

    @if ($billing)
        <div class="rounded-2xl border border-ink-100 p-5">
            <h2 class="text-sm font-semibold text-ink-900">Fatturato vs incassato (ultimi 6 mesi)</h2>
            <div class="mt-4 space-y-2.5">
                @php $maxAmount = max(1, $billing['months']->max('invoiced'), $billing['months']->max('collected')); @endphp
                @foreach ($billing['months'] as $month)
                    <div>
                        <div class="mb-1 flex items-center justify-between text-xs">
                            <span class="font-medium text-ink-700">{{ ucfirst($month['label']) }}</span>
                            <span class="text-ink-500">Fatturato € {{ number_format($month['invoiced'], 0, ',', '.') }} · Incassato € {{ number_format($month['collected'], 0, ',', '.') }}</span>
                        </div>
                        <div class="flex h-2 gap-1">
                            <div class="h-full rounded-full bg-ink-200" style="width: {{ max(2, $month['invoiced'] / $maxAmount * 100) }}%"></div>
                            <div class="h-full rounded-full bg-success-500" style="width: {{ max(2, $month['collected'] / $maxAmount * 100) }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="mt-4 flex gap-6 text-xs text-ink-500">
                <span>Da incassare: <strong class="text-ink-800">€ {{ number_format($billing['total_unpaid'], 0, ',', '.') }}</strong></span>
                <span>In ritardo: <strong class="text-critical-600">€ {{ number_format($billing['total_overdue'], 0, ',', '.') }}</strong></span>
            </div>
            @can('billing.view')
                <a href="{{ route('billing.invoices.index') }}" class="mt-3 inline-block text-xs font-medium text-brand-600 hover:underline">Vai allo scadenziario →</a>
            @endcan
        </div>
    @endif

    @if ($pipeline)
        <div class="rounded-2xl border border-ink-100 p-5">
            <h2 class="text-sm font-semibold text-ink-900">Pipeline commerciale</h2>
            <div class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div>
                    <p class="text-2xl font-semibold text-ink-900">{{ $pipeline['conversion_rate'] }}%</p>
                    <p class="text-xs text-ink-400">Conversion rate ({{ $pipeline['won'] }}/{{ $pipeline['closed'] }} chiusi)</p>
                </div>
                <div>
                    <p class="text-2xl font-semibold text-ink-900">€ {{ number_format($pipeline['open_value'], 0, ',', '.') }}</p>
                    <p class="text-xs text-ink-400">Valore pipeline aperta</p>
                </div>
            </div>
            <div class="mt-4 space-y-1.5">
                @foreach (['new' => 'Nuovo', 'qualified' => 'Qualificato', 'proposal' => 'Proposta', 'won' => 'Vinto', 'lost' => 'Perso'] as $stage => $label)
                    <div class="flex items-center justify-between text-xs">
                        <span class="text-ink-600">{{ $label }}</span>
                        <span class="font-medium text-ink-800">{{ $pipeline['by_stage'][$stage]->total ?? 0 }}</span>
                    </div>
                @endforeach
            </div>
            @can('leads.view')
                <a href="{{ route('leads.index') }}" class="mt-3 inline-block text-xs font-medium text-brand-600 hover:underline">Vai alla pipeline →</a>
            @endcan
        </div>
    @endif
</div>
@endsection
