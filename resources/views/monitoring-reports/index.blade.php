@extends('layouts.app')

@section('title', 'Report Zabbix - '.$customer->name)

@section('content')
    <a href="{{ route('clients.show', $customer) }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-500 transition hover:text-brand-600">
        <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4"><path d="m15 6-6 6 6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Torna a {{ $customer->name }}
    </a>

    <div class="mb-6 rounded-2xl border border-ink-200 bg-white p-6 shadow-sm shadow-ink-900/5">
        <div class="flex flex-wrap items-start justify-between gap-5">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-brand-600">Monitoraggio clienti</p>
                <h2 class="mt-1 text-xl font-light text-ink-800">Report Zabbix</h2>
                <p class="mt-1 max-w-2xl text-sm text-ink-500">
                    Genera il report PC usando solo host, item ed eventi raccolti da Zabbix.
                </p>
            </div>

            @can('monitoring_reports.edit')
                @php
                    $reportColumns = [
                        'pc' => 'PC',
                        'score' => 'Stato',
                        'updates' => 'Aggiornamenti',
                        'network' => 'Scheda di rete',
                        'hours' => 'Ore',
                    ];
                    $selectedColumns = old('columns', array_keys($reportColumns));
                @endphp
                <form method="POST" action="{{ route('monitoring-reports.store', $customer) }}" class="flex max-w-3xl flex-wrap items-end gap-3">
                    @csrf
                    <div>
                        <label for="month" class="mb-1.5 block text-xs font-medium uppercase tracking-wide text-ink-500">Mese</label>
                        <input
                            id="month"
                            type="month"
                            name="month"
                            value="{{ old('month', $defaultMonth) }}"
                            required
                            class="rounded-xl border border-ink-200 px-3 py-2 text-sm text-ink-800 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                        />
                        @error('month')
                            <p class="mt-1 text-xs text-critical-700">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="min-w-[320px] flex-1">
                        <p class="mb-1.5 text-xs font-medium uppercase tracking-wide text-ink-500">Colonne report finale</p>
                        <div class="flex flex-wrap gap-2 rounded-2xl border border-ink-100 bg-ink-50/70 p-2">
                            @foreach ($reportColumns as $value => $label)
                                <label class="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-ink-200 bg-white px-3 py-2 text-xs font-semibold text-ink-700 shadow-sm transition hover:border-brand-200 hover:text-brand-700">
                                    <input
                                        type="checkbox"
                                        name="columns[]"
                                        value="{{ $value }}"
                                        @checked(in_array($value, $selectedColumns, true))
                                        class="h-4 w-4 rounded border-ink-300 text-brand-600 focus:ring-brand-500"
                                    >
                                    <span>{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('columns')
                            <p class="mt-1 text-xs text-critical-700">{{ $message }}</p>
                        @enderror
                    </div>
                    <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-700">
                        Rigenera
                    </button>
                </form>
            @endcan
        </div>
    </div>

    <div class="overflow-hidden border border-ink-200 bg-white">
        <div class="border-b border-ink-100 px-5 py-4">
            <h3 class="text-sm font-semibold text-ink-900">Report disponibili</h3>
            <p class="text-xs text-ink-500">Storico mensile del nuovo sistema Zabbix.</p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                    <tr class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                        <th class="px-5 py-3">Periodo</th>
                        <th class="px-5 py-3">Stato</th>
                        <th class="px-5 py-3">PC</th>
                        <th class="px-5 py-3">Preparato</th>
                        <th class="px-5 py-3 text-right">Azioni</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink-100">
                    @forelse ($reports as $report)
                        <tr class="hover:bg-brand-50/70">
                            <td class="px-5 py-3.5 font-medium text-ink-800">
                                {{ $report->period_start->format('m/Y') }}
                            </td>
                            <td class="px-5 py-3.5">
                                <span class="zn-badge bg-ink-100 text-ink-700">{{ $report->status }}</span>
                            </td>
                            <td class="px-5 py-3.5 text-ink-600">{{ data_get($report->content, 'totals.pcs', 0) }}</td>
                            <td class="px-5 py-3.5 text-xs text-ink-500">{{ $report->prepared_at?->toDisplayTimezone()->format('d/m/Y H:i') ?? '-' }}</td>
                            <td class="px-5 py-3.5 text-right">
                                <a href="{{ route('monitoring-reports.show', [$customer, $report]) }}" class="text-sm font-medium text-brand-600 hover:underline">
                                    Apri
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-10 text-center text-sm text-ink-400">
                                Nessun report Zabbix generato per questo cliente.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($reports->hasPages())
            <div class="border-t border-ink-100 px-5 py-4">
                {{ $reports->links() }}
            </div>
        @endif
    </div>
@endsection
