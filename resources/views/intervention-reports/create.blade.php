@extends('layouts.app')

@section('title', 'Rapporto di intervento')

@section('content')

    @php
        $tourSteps = [
            ['selector' => '[data-tour="report-summary"]', 'title' => 'Riepilogo del lavoro svolto', 'text' => 'Descrivi cosa è stato fatto: anomalie riscontrate, soluzioni applicate.'],
            ['selector' => '[data-tour="report-details"]', 'title' => 'Dettagli tecnici', 'text' => 'Voci libere a piacere: potenza segnale, materiali usati, misure. Usa "Aggiungi voce" per ognuna.'],
            ['selector' => '[data-tour="report-signatures"]', 'title' => 'Firme e completamento', 'text' => 'Firma testuale del tecnico (obbligatoria) e del cliente presente. "Completa e Genera PDF" chiude il rapporto e produce il PDF scaricabile.'],
        ];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    <a href="{{ route('work-orders.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-500 transition hover:text-brand-600">
        <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4"><path d="m15 6-6 6 6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Torna al calendario
    </a>

    {{-- Riepilogo intervento --}}
    <div class="mb-6 rounded-2xl border border-ink-200 bg-white p-6 shadow-sm shadow-ink-900/5">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h2 class="text-xl font-light text-ink-800">{{ $workOrder->title }}</h2>
                <p class="mt-1 text-sm text-ink-500">
                    {{ $workOrder->site->customer->name }} · {{ $workOrder->site->name }}
                </p>
            </div>
            <span class="rounded-full bg-brand-50 px-3 py-1 text-xs font-medium text-brand-700">
                {{ $workOrder->scheduled_start->translatedFormat('d M Y, H:i') }}
            </span>
        </div>
        <div class="mt-4 flex flex-wrap gap-6 text-sm text-ink-600">
            <div><span class="text-ink-400">Tecnico:</span> {{ $workOrder->technician_name ?? 'Non assegnato' }}</div>
            <div><span class="text-ink-400">Stato ordine:</span> {{ ucfirst($workOrder->status) }}</div>
            @if ($report)
                <div class="font-medium text-success-600">Rapporto già completato il {{ $report->completed_at?->toDisplayTimezone()->translatedFormat('d M Y, H:i') }}</div>
            @endif
        </div>
    </div>

    {{-- Form dinamico --}}
    <form
        method="POST"
        action="{{ route('intervention-reports.store', $workOrder) }}"
        x-data="interventionReportForm(@js($report?->details ?? []))"
        @submit="detailsJson = JSON.stringify(details)"
        class="space-y-6"
    >
        @csrf

        <div data-tour="report-summary" class="rounded-2xl border border-ink-200 bg-white p-6 shadow-sm shadow-ink-900/5">
            <label class="mb-2 block text-sm font-medium text-ink-700">Riepilogo del lavoro svolto</label>
            <textarea
                name="summary"
                rows="4"
                required
                placeholder="Descrivi l'intervento eseguito, eventuali anomalie riscontrate e soluzioni applicate…"
                class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
            >{{ old('summary', $report->summary ?? '') }}</textarea>
        </div>

        {{-- Dettagli dinamici (checklist / misurazioni) --}}
        <div data-tour="report-details" class="rounded-2xl border border-ink-200 bg-white p-6 shadow-sm shadow-ink-900/5">
            <div class="mb-4 flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-semibold text-ink-900">Dettagli tecnici</h3>
                    <p class="text-xs text-ink-500">Aggiungi voci libere: potenza segnale, materiali usati, misure, ecc.</p>
                </div>
                <button
                    @click="addRow()"
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-ink-200 px-3 py-1.5 text-xs font-medium text-ink-600 transition hover:bg-ink-50"
                >
                    <x-icon name="plus" class="h-3.5 w-3.5" />
                    Aggiungi voce
                </button>
            </div>

            <div class="space-y-2">
                <template x-for="(row, index) in details" :key="index">
                    <div
                        x-transition:enter="transition ease-spring duration-200"
                        x-transition:enter-start="opacity-0 -translate-y-1"
                        x-transition:enter-end="opacity-100 translate-y-0"
                        x-transition:leave="transition ease-in duration-150"
                        x-transition:leave-start="opacity-100"
                        x-transition:leave-end="opacity-0 scale-95"
                        class="flex items-center gap-2"
                    >
                        <input
                            type="text"
                            x-model="row.label"
                            placeholder="Es. Potenza segnale (dBm)"
                            class="w-1/3 rounded-lg border border-ink-200 px-3 py-2 text-sm text-ink-800 placeholder:text-ink-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                        />
                        <input
                            type="text"
                            x-model="row.value"
                            placeholder="Valore"
                            class="flex-1 rounded-lg border border-ink-200 px-3 py-2 text-sm text-ink-800 placeholder:text-ink-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                        />
                        <button
                            @click="removeRow(index)"
                            type="button"
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-ink-400 transition hover:bg-critical-50 hover:text-critical-600"
                        >
                            <x-icon name="x" class="h-4 w-4" />
                        </button>
                    </div>
                </template>

                <p x-show="details.length === 0" class="text-sm text-ink-400">Nessun dettaglio aggiunto. Usa "Aggiungi voce" per iniziare.</p>
            </div>

            <input type="hidden" name="details_json" x-model="detailsJson" />
        </div>

        {{-- Firme --}}
        <div data-tour="report-signatures" class="grid grid-cols-1 gap-6 sm:grid-cols-2">
            <div class="rounded-2xl border border-ink-200 bg-white p-6 shadow-sm shadow-ink-900/5">
                <label class="mb-2 block text-sm font-medium text-ink-700">Firma tecnico</label>
                <input
                    type="text"
                    name="technician_signature"
                    required
                    value="{{ old('technician_signature', $report->technician_signature ?? $workOrder->technician_name) }}"
                    placeholder="Nome e cognome del tecnico"
                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                />
                <p class="mt-1.5 text-xs text-ink-400">Firma digitale testuale. La cattura firma su tablet sarà aggiunta in una fase successiva.</p>
            </div>
            <div class="rounded-2xl border border-ink-200 bg-white p-6 shadow-sm shadow-ink-900/5">
                <label class="mb-2 block text-sm font-medium text-ink-700">Firma cliente</label>
                <input
                    type="text"
                    name="customer_signature"
                    value="{{ old('customer_signature', $report->customer_signature ?? '') }}"
                    placeholder="Nome e cognome del cliente presente"
                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                />
            </div>
        </div>

        <div class="flex justify-end gap-3">
            <a href="{{ route('work-orders.index') }}" class="rounded-xl px-4 py-2.5 text-sm font-medium text-ink-600 transition hover:bg-ink-100">
                Annulla
            </a>
            <button
                type="submit"
                class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-700 active:scale-[0.98]"
            >
                <x-icon name="check-circle" class="h-4.5 w-4.5" />
                Completa e Genera PDF
            </button>
        </div>
    </form>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('interventionReportForm', (initialDetails) => ({
                details: initialDetails && initialDetails.length ? initialDetails : [{ label: '', value: '' }],
                detailsJson: '[]',

                addRow() {
                    this.details.push({ label: '', value: '' });
                },

                removeRow(index) {
                    this.details.splice(index, 1);
                },
            }));
        });
    </script>

@endsection
