@extends('layouts.app')

@section('title', 'Report Zabbix '.$report->period_start->format('m/Y').' - '.$customer->name)

@section('content')
    @php
        $networkClasses = [
            'green' => 'bg-success-50 text-success-700',
            'yellow' => 'bg-warning-50 text-warning-700',
            'red' => 'bg-critical-50 text-critical-700',
            // Collegamento WiFi (richiesto esplicitamente, 17/09/2026): mai
            // verde/giallo/rosso in base a una soglia Mbps - il WiFi ha un
            // colore proprio, distinto, perché non è confrontabile con le
            // soglie pensate per un collegamento cablato.
            'blue' => 'bg-brand-50 text-brand-700',
            'unknown' => 'bg-ink-100 text-ink-600',
        ];

        // Colonna "Aggiornamenti" (richiesto esplicitamente, 17/09/2026):
        // rosso = almeno un aggiornamento critico/importante, arancione =
        // solo facoltativi, verde = nessuno in sospeso.
        $updatesClasses = [
            'green' => 'bg-success-50 text-success-700',
            'orange' => 'bg-orange-50 text-orange-700',
            'red' => 'bg-critical-50 text-critical-700',
            'unknown' => 'bg-ink-100 text-ink-600',
        ];
        $updatesLabels = [
            'green' => 'Aggiornato',
            'orange' => 'Facoltativi',
            'red' => 'Da aggiornare',
            // "Dati non disponibili al momento della scansione" (richiesto
            // esplicitamente, 17/09/2026): un dato vuoto perché lo
            // snapshot non l'ha ricevuto, non perché "non configurato" -
            // stessa convenzione già usata altrove nel gestionale per
            // questo esatto caso.
            'unknown' => 'Dati non disponibili al momento della scansione',
        ];

        $scoreClass = fn (?int $score): string => match (true) {
            $score === null => 'bg-ink-100 text-ink-500',
            $score >= 4 => 'bg-success-50 text-success-700',
            $score === 3 => 'bg-warning-50 text-warning-700',
            default => 'bg-critical-50 text-critical-700',
        };

        $formatHours = function (array $pc): array {
            $hours = data_get($pc, 'active_unlocked_hours');

            if ($hours === null) {
                return ['label' => 'Dato non disponibile', 'hint' => 'Configura eventi lock/unlock 4800/4801 in Zabbix.'];
            }

            if ((float) $hours >= 700) {
                return ['label' => $hours.' h stimate', 'hint' => 'Dato parziale: mancano eventi lock/unlock affidabili.'];
            }

            return ['label' => $hours.' h', 'hint' => null];
        };

        $pcs = collect(data_get($report->content, 'pcs', []));
        $completePcs = $pcs->filter(fn (array $pc): bool => data_get($pc, 'data_quality.status', 'complete') === 'complete')->values();
        $incompletePcs = $pcs->reject(fn (array $pc): bool => data_get($pc, 'data_quality.status', 'complete') === 'complete')->values();
    @endphp

    <a href="{{ route('monitoring-reports.index', $customer) }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-500 transition hover:text-brand-600">
        <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4"><path d="m15 6-6 6 6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Torna ai report Zabbix
    </a>

    @php
        $reportStatusBadge = match ($report->status) {
            'sent' => ['bg-success-50 text-success-700', 'Inviato'],
            'approved' => ['bg-brand-50 text-brand-700', 'Approvato'],
            default => ['bg-ink-100 text-ink-600', 'Bozza'],
        };
    @endphp

    <div class="mb-6 rounded-2xl border border-ink-200 bg-white p-6 shadow-sm shadow-ink-900/5">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-brand-600">{{ $customer->name }}</p>
                <h2 class="mt-1 text-xl font-light text-ink-800">Report Zabbix {{ $report->period_start->format('m/Y') }}</h2>
                <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-ink-500">
                    Generato il {{ $report->prepared_at?->toDisplayTimezone()->format('d/m/Y H:i') ?? '-' }}
                    <span class="zn-badge {{ $reportStatusBadge[0] }}">{{ $reportStatusBadge[1] }}</span>
                </p>
                @if ($report->approved_at)
                    <p class="mt-1 text-xs text-ink-500">Approvato il {{ $report->approved_at->toDisplayTimezone()->format('d/m/Y H:i') }} da {{ $report->approvedBy?->name ?? '-' }}</p>
                @endif
                @if ($report->sent_at)
                    <p class="mt-1 text-xs text-ink-500">Inviato il {{ $report->sent_at->toDisplayTimezone()->format('d/m/Y H:i') }} a {{ $report->sent_to ?? $customer->email ?? '-' }} da {{ $report->sentBy?->name ?? '-' }}</p>
                @endif
                @if ($report->last_send_error)
                    <p class="mt-1 text-xs font-medium text-critical-700">Ultimo invio fallito: {{ $report->last_send_error }}</p>
                @endif
                @if ($archivedItem)
                    <p class="mt-1 text-xs text-ink-500">
                        Archiviato in
                        <a href="{{ route('customer-folders.show', [$customer, $archivedItem->parent_id]) }}" class="font-medium text-brand-600 hover:underline">Cartelle · Report · PC · {{ $report->period_start->format('Y') }}</a>
                    </p>
                @elseif ($report->archive_error)
                    <p class="mt-1 text-xs font-medium text-critical-700">Archiviazione nelle Cartelle fallita: {{ $report->archive_error }}</p>
                @endif

                <div class="mt-4 flex flex-wrap items-center gap-3">
                    <a href="{{ route('monitoring-reports.preview', [$customer, $report]) }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700">
                        <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4"><path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M12 15.2a3.2 3.2 0 1 0 0-6.4 3.2 3.2 0 0 0 0 6.4Z" stroke="currentColor" stroke-width="1.8"/></svg>
                        Anteprima report
                    </a>

                    @can('monitoring_reports.approve')
                        @if (! $report->approved_at)
                            <form method="POST" action="{{ route('monitoring-reports.approve', [$customer, $report]) }}">
                                @csrf
                                <button type="submit" class="inline-flex items-center gap-2 rounded-xl border border-ink-200 bg-white px-4 py-2 text-sm font-semibold text-ink-700 shadow-sm transition hover:bg-ink-50">
                                    Approva report
                                </button>
                            </form>
                        @endif
                    @endcan

                    @can('monitoring_reports.send')
                        @if ($report->approved_at && ! $report->sent_at)
                            @php $selectableRecipients = $customer->selectableReportRecipients(); @endphp
                            <div x-data="{ open: false }">
                                <button type="button" @click="open = ! open" class="inline-flex items-center gap-2 rounded-xl bg-success-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-success-700">
                                    Invia al cliente
                                </button>
                                <div x-show="open" x-cloak class="mt-3 w-full max-w-sm rounded-xl border border-ink-100 bg-ink-50/70 p-4">
                                    <form method="POST" action="{{ route('monitoring-reports.send', [$customer, $report]) }}">
                                        @csrf
                                        <p class="text-xs font-semibold uppercase tracking-wide text-ink-500">Destinatari di questo invio</p>
                                        <p class="mt-1 text-xs text-ink-500">Seleziona a chi mandarlo - nessun indirizzo è incluso di default.</p>
                                        @if ($selectableRecipients !== [])
                                            <div class="mt-2 space-y-1.5">
                                                @foreach ($selectableRecipients as $recipientEmail)
                                                    <label class="flex items-center gap-2 text-sm text-ink-700">
                                                        <input type="checkbox" name="emails[]" value="{{ $recipientEmail }}" class="rounded border-ink-300 text-brand-600 focus:ring-brand-200">
                                                        {{ $recipientEmail }}
                                                        @if ($recipientEmail === $customer->email)
                                                            <span class="text-xs text-ink-400">(principale)</span>
                                                        @endif
                                                    </label>
                                                @endforeach
                                            </div>
                                        @else
                                            <p class="mt-2 text-xs font-medium text-critical-700">Nessun indirizzo configurato per questo cliente (né principale né aggiuntivo).</p>
                                        @endif
                                        <button type="submit" class="mt-3 inline-flex items-center gap-2 rounded-xl bg-success-600 px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition hover:bg-success-700" @disabled($selectableRecipients === [])>
                                            Conferma invio
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @endif
                    @endcan
                </div>
            </div>
            <div class="grid grid-cols-1 gap-3 text-center">
                <div class="rounded-xl border border-ink-100 px-4 py-3">
                    <p class="text-lg font-semibold text-ink-900">{{ data_get($report->content, 'totals.pcs', 0) }}</p>
                    <p class="text-xs text-ink-500">PC</p>
                </div>
            </div>
        </div>
    </div>

    <div class="mb-6 overflow-hidden border border-ink-200 bg-white">
        <div class="border-b border-ink-100 px-5 py-4">
            <h3 class="text-sm font-semibold text-ink-900">Report PC</h3>
            <p class="text-xs text-ink-500">Utente abituale, hostname tecnico e controlli principali raccolti da Zabbix.</p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[900px] text-left text-sm">
                <thead class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                    <tr class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                        <th class="px-5 py-3">Nome PC</th>
                        <th class="px-5 py-3">Punteggio</th>
                        <th class="px-5 py-3">Aggiornamenti</th>
                        <th class="px-5 py-3">Rete</th>
                        <th class="px-5 py-3">Ore attive</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink-100">
                    @forelse ($completePcs as $pc)
                        @include('monitoring-reports.partials._pc-row', ['pc' => $pc])
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-10 text-center text-sm text-ink-400">
                                Nessun PC trovato nei dati Zabbix del periodo.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($incompletePcs->isNotEmpty())
        <div class="mb-6 overflow-hidden rounded-2xl border border-warning-100 bg-white shadow-sm shadow-ink-900/5">
            <div class="border-b border-warning-100 bg-warning-50/60 px-5 py-4">
                <h3 class="text-sm font-semibold text-warning-900">PC con dati parziali o mancanti</h3>
                <p class="text-xs text-warning-800">Questi PC sono separati dal report principale perché Zabbix non ha raccolto tutti i dati necessari.</p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[900px] text-left text-sm">
                    <thead class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                        <tr class="border-b border-warning-100 bg-warning-50 text-xs font-semibold uppercase tracking-wide text-warning-800">
                            <th class="px-5 py-3">Nome PC</th>
                            <th class="px-5 py-3">Punteggio</th>
                            <th class="px-5 py-3">Aggiornamenti</th>
                            <th class="px-5 py-3">Rete</th>
                            <th class="px-5 py-3">Ore attive</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-warning-100">
                        @foreach ($incompletePcs as $pc)
                            @include('monitoring-reports.partials._pc-row', ['pc' => $pc])
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="rounded-2xl border border-warning-100 bg-warning-50/60 p-5 text-sm text-warning-800">
        <h3 class="font-semibold text-warning-900">Dati da completare</h3>
        <p class="mt-1">
            Aggiornamenti Windows e ore sbloccate diventano precisi solo quando Zabbix raccoglie gli item/eventi dedicati:
            Windows Update, lock/unlock 4800/4801 e marker ZeniithGPO 999.
        </p>
    </div>
@endsection
