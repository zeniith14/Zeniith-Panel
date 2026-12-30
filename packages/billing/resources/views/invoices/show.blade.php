@extends('layouts.app')

@section('title', $invoice->number ? "{$invoice->documentLabel()} {$invoice->number}" : "Bozza {$invoice->documentLabel()}")

@section('content')
@php
    $statusColors = ['draft' => 'bg-warning-50 text-warning-700', 'unpaid' => 'bg-ink-100 text-ink-600', 'overdue' => 'bg-critical-50 text-critical-700', 'paid' => 'bg-success-50 text-success-700', 'cancelled' => 'bg-ink-50 text-ink-400'];
    $statusLabels = ['draft' => 'Bozza', 'unpaid' => $invoice->isCreditNote() ? 'Da rimborsare' : 'Da pagare', 'overdue' => 'In ritardo', 'paid' => $invoice->isCreditNote() ? 'Compensata / Rimborsata' : 'Pagata', 'cancelled' => 'Annullata'];
@endphp
<div class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 text-xs text-ink-500">
                <a href="{{ route('billing.invoices.index') }}" class="hover:underline">Fatturazione</a>
                <span>/</span>
                <span>{{ $invoice->documentLabel() }}</span>
            </div>
            <div class="mt-1 flex flex-wrap items-center gap-2.5">
                <h1 class="text-xl font-semibold text-ink-900">
                    {{ $invoice->number ?? "Bozza {$invoice->documentLabel()} #{$invoice->id}" }}
                </h1>
                <span class="zn-badge {{ $statusColors[$invoice->displayStatus()] }}">{{ $statusLabels[$invoice->displayStatus()] }}</span>
                @if ($invoice->isCreditNote())
                    <span class="zn-badge bg-critical-50 text-critical-700">TD04</span>
                @endif
            </div>
            <p class="mt-1 text-sm text-ink-600">{{ $invoice->description }}</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('billing.invoices.pdf', $invoice) }}" target="_blank" class="rounded-xl border border-ink-200 bg-white px-3 py-2 text-xs font-semibold text-ink-700 hover:bg-ink-50">
                Scarica PDF
            </a>

            @if ($invoice->issued_at)
                <a href="{{ route('billing.invoices.xml', $invoice) }}" class="rounded-xl border border-ink-200 bg-white px-3 py-2 text-xs font-semibold text-ink-700 hover:bg-ink-50">
                    XML FatturaPA
                </a>
            @endif

            @can('billing.send')
                @if ($invoice->issued_at)
                    <button type="button" @click="$dispatch('open-modal', 'send-invoice')" class="rounded-xl border border-brand-200 bg-brand-50 px-3 py-2 text-xs font-semibold text-brand-700 hover:bg-brand-100">
                        Invia email
                    </button>
                @endif
                @if (! $invoice->isCreditNote() && $invoice->status === 'unpaid')
                    <button type="button" @click="$dispatch('open-modal', 'remind-invoice')" class="rounded-xl border border-warning-200 bg-warning-50 px-3 py-2 text-xs font-semibold text-warning-800 hover:bg-warning-100">
                        Sollecito
                    </button>
                @endif
            @endcan

            @can('billing.create')
                @if ($invoice->status === 'draft')
                    <a href="{{ route('billing.invoices.edit', $invoice) }}" class="rounded-xl border border-ink-200 bg-white px-3 py-2 text-xs font-semibold text-ink-700 hover:bg-ink-50">
                        Modifica bozza
                    </a>
                    <button type="button" @click="$dispatch('open-modal', 'issue-invoice')" class="rounded-xl bg-brand-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-brand-700">
                        Emetti ({{ $nextNumber }})
                    </button>
                @elseif (! $invoice->isCreditNote() && $invoice->status !== 'cancelled')
                    <a href="{{ route('billing.invoices.credit-note.create', $invoice) }}" class="rounded-xl border border-critical-200 bg-white px-3 py-2 text-xs font-semibold text-critical-700 hover:bg-critical-50">
                        Crea nota di credito
                    </a>
                @endif
            @endcan

            @can('billing.edit')
                @if ($invoice->status === 'unpaid')
                    <button type="button" @click="$dispatch('open-modal', 'pay-invoice')" class="rounded-xl bg-success-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-success-700">
                        {{ $invoice->isCreditNote() ? 'Registra rimborso' : 'Registra incasso' }}
                    </button>
                @endif
            @endcan
        </div>
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- Dati cliente e riepilogo testata --}}
            <div class="rounded-2xl border border-ink-100 bg-white p-5">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-ink-400">Cliente</p>
                        <a href="{{ route('clients.show', $invoice->customer) }}" class="mt-1 block text-base font-semibold text-brand-700 hover:underline">
                            {{ $snapshot['name'] ?? $invoice->customer->name }}
                        </a>
                        @if (! empty($snapshot['vat_number']))
                            <p class="text-xs text-ink-600">P.IVA: {{ $snapshot['vat_number'] }}</p>
                        @endif
                        @if (! empty($snapshot['fiscal_code']))
                            <p class="text-xs text-ink-600">C.F.: {{ $snapshot['fiscal_code'] }}</p>
                        @endif
                        @if (! empty($snapshot['sdi_code']))
                            <p class="text-xs text-ink-600">Codice SDI: {{ $snapshot['sdi_code'] }}</p>
                        @endif
                        @if (! empty($snapshot['pec']))
                            <p class="text-xs text-ink-600">PEC: {{ $snapshot['pec'] }}</p>
                        @endif
                        @if (! empty($snapshot['address']))
                            <p class="mt-1 text-xs text-ink-500">{{ $snapshot['address'] }}</p>
                        @endif
                    </div>

                    <div class="space-y-1 text-sm text-ink-700">
                        <p><span class="text-ink-400">Data emissione:</span> {{ $invoice->issued_at?->toDisplayTimezone()->format('d/m/Y') ?? 'In bozza' }}</p>
                        <p><span class="text-ink-400">Scadenza:</span> {{ $invoice->due_date?->format('d/m/Y') ?? '—' }}</p>
                        <p><span class="text-ink-400">Modalità:</span> {{ $paymentMethods[$invoice->payment_method_code] ?? $invoice->payment_method_code }}</p>
                        @if ($invoice->creditForInvoice)
                            <p>
                                <span class="text-ink-400">Storno fattura:</span>
                                <a href="{{ route('billing.invoices.show', $invoice->creditForInvoice) }}" class="font-medium text-brand-600 hover:underline">{{ $invoice->creditForInvoice->number }}</a>
                            </p>
                        @endif
                        @if ($invoice->sent_at)
                            <p class="text-xs text-success-700">Inviata il {{ $invoice->sent_at->toDisplayTimezone()->format('d/m/Y H:i') }} a {{ $invoice->sent_to }}</p>
                        @endif
                        @if ($invoice->reminder_sent_at)
                            <p class="text-xs text-warning-700">Solleciti inviati: {{ $invoice->reminder_count }} (ultimo {{ $invoice->reminder_sent_at->toDisplayTimezone()->format('d/m/Y H:i') }})</p>
                        @endif
                    </div>
                </div>

                @if ($invoice->notes)
                    <div class="mt-4 rounded-xl bg-ink-50 px-3.5 py-2.5 text-xs text-ink-600">
                        <span class="font-semibold text-ink-700">Note:</span> {{ $invoice->notes }}
                    </div>
                @endif
            </div>

            {{-- Righe documento e riepilogo IVA --}}
            <div class="overflow-hidden rounded-2xl border border-ink-100 bg-white">
                <div class="border-b border-ink-100 px-5 py-3">
                    <h2 class="text-sm font-semibold text-ink-900">Dettaglio righe</h2>
                </div>
                @if ($invoice->lines->isNotEmpty())
                    <table class="w-full text-sm">
                        <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-400">
                            <tr>
                                <th class="px-4 py-2">Descrizione</th>
                                <th class="px-4 py-2 text-right">Q.tà</th>
                                <th class="px-4 py-2 text-right">Prezzo</th>
                                <th class="px-4 py-2 text-right">Sc.%</th>
                                <th class="px-4 py-2 text-right">IVA</th>
                                <th class="px-4 py-2 text-right">Imponibile</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-ink-100">
                            @foreach ($invoice->lines as $line)
                                <tr>
                                    <td class="px-4 py-2.5 text-ink-800">
                                        {{ $line->description }}
                                        @if ($line->sku)<span class="ml-1 font-mono text-xs text-ink-400">{{ $line->sku }}</span>@endif
                                    </td>
                                    <td class="px-4 py-2.5 text-right tabular-nums text-ink-600">{{ rtrim(rtrim(number_format((float) $line->quantity, 4, ',', '.'), '0'), ',') }} {{ $line->unit }}</td>
                                    <td class="px-4 py-2.5 text-right tabular-nums text-ink-600">€ {{ number_format((float) $line->unit_price, 2, ',', '.') }}</td>
                                    <td class="px-4 py-2.5 text-right tabular-nums text-ink-500">{{ (float) $line->discount_percent > 0 ? number_format((float) $line->discount_percent, 2, ',', '.').'%' : '—' }}</td>
                                    <td class="px-4 py-2.5 text-right tabular-nums text-ink-500">{{ number_format((float) $line->tax_rate, 0) }}%{{ $line->tax_natura ? " ({$line->tax_natura})" : '' }}</td>
                                    <td class="px-4 py-2.5 text-right font-medium tabular-nums text-ink-900">€ {{ number_format((float) $line->net_total, 2, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <div class="border-t border-ink-100 bg-ink-50/60 px-5 py-4">
                        <div class="ml-auto max-w-xs space-y-1 text-sm">
                            @foreach ($invoice->taxSummaries as $summary)
                                <div class="flex justify-between text-xs text-ink-600">
                                    <span>Imponibile IVA {{ number_format((float) $summary->tax_rate, 0) }}%{{ $summary->tax_natura ? " ({$summary->tax_natura})" : '' }}</span>
                                    <span class="tabular-nums">€ {{ number_format((float) $summary->taxable_total, 2, ',', '.') }} (IVA € {{ number_format((float) $summary->tax_total, 2, ',', '.') }})</span>
                                </div>
                            @endforeach
                            <div class="flex justify-between border-t border-ink-200 pt-2 text-base font-semibold text-ink-900">
                                <span>Totale documento</span>
                                <span class="tabular-nums">€ {{ number_format((float) $invoice->amount, 2, ',', '.') }}</span>
                            </div>
                        </div>
                    </div>
                @else
                    <div class="px-5 py-4 text-sm text-ink-500">
                        Documento registrato senza righe dettagliate — Totale: <strong class="text-ink-900">€ {{ number_format((float) $invoice->amount, 2, ',', '.') }}</strong>.
                    </div>
                @endif
            </div>

            {{-- Scadenze / Rate --}}
            @if (! $invoice->isCreditNote())
                <div class="rounded-2xl border border-ink-100 bg-white p-5">
                    <h2 class="mb-3 text-sm font-semibold text-ink-900">Piano scadenze</h2>
                    <div class="divide-y divide-ink-100 text-sm">
                        @foreach ($schedule as $row)
                            <div class="flex flex-wrap items-center justify-between gap-2 py-2">
                                <div>
                                    <span class="font-medium text-ink-800">Rata {{ $row['position'] }}</span>
                                    <span class="ml-2 text-xs text-ink-500">{{ $row['due_date']?->format('d/m/Y') ?? 'Senza scadenza' }}</span>
                                    @if ($row['note'])<span class="ml-2 text-xs text-ink-400">· {{ $row['note'] }}</span>@endif
                                </div>
                                <div class="flex items-center gap-3">
                                    <span class="tabular-nums text-ink-700">€ {{ number_format((float) $row['amount'], 2, ',', '.') }}</span>
                                    <span class="text-xs text-ink-500">Residuo € {{ number_format((float) $row['remaining'], 2, ',', '.') }}</span>
                                    <span class="zn-badge {{ $statusColors[$row['status']] ?? 'bg-ink-100 text-ink-600' }}">{{ $statusLabels[$row['status']] ?? $row['status'] }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Incassi / Rimborsi --}}
            <div class="rounded-2xl border border-ink-100 bg-white p-5">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-ink-900">{{ $invoice->isCreditNote() ? 'Rimborsi registrati' : 'Incassi registrati' }}</h2>
                    <span class="text-xs text-ink-500">Saldo residuo: <strong class="text-ink-900">€ {{ number_format((float) $invoice->balance(), 2, ',', '.') }}</strong></span>
                </div>
                @forelse ($invoice->payments as $payment)
                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-ink-100 py-2.5 text-sm">
                        <div>
                            <span class="font-medium text-ink-900">€ {{ number_format((float) $payment->amount, 2, ',', '.') }}</span>
                            <span class="ml-2 text-xs text-ink-500">{{ $payment->paid_at->format('d/m/Y') }}</span>
                            @if ($payment->method)<span class="ml-2 text-xs text-ink-500">· {{ $payment->method }}</span>@endif
                            @if ($payment->note)<span class="block text-xs text-ink-400">{{ $payment->note }}</span>@endif
                        </div>
                        @can('billing.edit')
                            @if ($invoice->status !== 'cancelled')
                                <form method="POST" action="{{ route('billing.invoices.payments.destroy', [$invoice, $payment]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-xs font-medium text-critical-600 hover:underline">Rimuovi</button>
                                </form>
                            @endif
                        @endcan
                    </div>
                @empty
                    <p class="text-sm text-ink-400">Nessun movimento registrato.</p>
                @endforelse
            </div>
        </div>

        {{-- Colonna destra: SDI, Note di credito collegate, Documenti --}}
        <div class="space-y-6">
            @if ($invoice->issued_at)
                <div class="rounded-2xl border border-ink-100 bg-white p-5">
                    <h2 class="text-sm font-semibold text-ink-900">Fattura elettronica (SDI)</h2>
                    <p class="mt-1 text-xs text-ink-500">
                        Stato attuale: <strong class="text-ink-800">{{ $sdiStatuses[$invoice->sdi_status] ?? $invoice->sdi_status }}</strong>
                    </p>
                    @if ($invoice->sdi_transmission_id)
                        <p class="mt-0.5 font-mono text-xs text-ink-500">Progressivo invio: {{ $invoice->sdi_transmission_id }}</p>
                    @endif
                    @if ($invoice->sdi_generated_at)
                        <p class="mt-0.5 text-xs text-ink-400">Ultimo XML: {{ $invoice->sdi_generated_at->toDisplayTimezone()->format('d/m/Y H:i') }}</p>
                    @endif

                    @can('billing.edit')
                        <form method="POST" action="{{ route('billing.invoices.sdi-status', $invoice) }}" class="mt-3 flex gap-2">
                            @csrf
                            @method('PATCH')
                            <select name="sdi_status" class="min-w-0 flex-1 rounded-xl border border-ink-200 px-2.5 py-1.5 text-xs text-ink-800">
                                @foreach ($sdiStatuses as $code => $label)
                                    <option value="{{ $code }}" @selected($invoice->sdi_status === $code)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="rounded-xl bg-ink-800 px-3 py-1.5 text-xs font-semibold text-white hover:bg-ink-900">Aggiorna</button>
                        </form>
                    @endcan
                </div>
            @endif

            @if (! $invoice->isCreditNote())
                <div class="rounded-2xl border border-ink-100 bg-white p-5">
                    <h2 class="text-sm font-semibold text-ink-900">Note di credito collegate</h2>
                    @forelse ($invoice->creditNotes as $cn)
                        <div class="mt-2.5 flex items-center justify-between border-t border-ink-100 pt-2 text-xs">
                            <a href="{{ route('billing.invoices.show', $cn) }}" class="font-semibold text-brand-600 hover:underline">
                                {{ $cn->number ?? "Bozza NC #{$cn->id}" }}
                            </a>
                            <span class="tabular-nums text-critical-700">€ {{ number_format((float) $cn->amount, 2, ',', '.') }}</span>
                        </div>
                    @empty
                        <p class="mt-2 text-xs text-ink-400">Nessuna nota di credito emessa per questa fattura.</p>
                    @endforelse
                </div>
            @endif

            <div class="rounded-2xl border border-ink-100 bg-white p-5">
                <h2 class="text-sm font-semibold text-ink-900">Documenti collegati</h2>
                @forelse ($linkedDocuments as $doc)
                    <div class="mt-2 border-t border-ink-100 pt-2 text-xs">
                        <a href="{{ route('documents.show', $doc) }}" class="font-medium text-brand-600 hover:underline">{{ $doc->number ? "{$doc->number} — " : '' }}{{ $doc->title }}</a>
                    </div>
                @empty
                    <p class="mt-2 text-xs text-ink-400">Nessun documento collegato dall'archivio.</p>
                @endforelse
            </div>

            @if ($invoice->status === 'draft')
                @can('billing.delete')
                    <div class="rounded-2xl border border-critical-100 bg-critical-50/40 p-4">
                        <button type="button" @click="$dispatch('open-modal', 'delete-invoice')" class="w-full rounded-xl bg-critical-600 px-3 py-2 text-xs font-semibold text-white hover:bg-critical-700">
                            Elimina bozza
                        </button>
                    </div>
                @endcan
            @elseif ($invoice->status === 'unpaid' && $invoice->payments->isEmpty())
                @can('billing.edit')
                    <div class="rounded-2xl border border-critical-100 bg-critical-50/40 p-4">
                        <button type="button" @click="$dispatch('open-modal', 'cancel-invoice')" class="w-full rounded-xl border border-critical-300 bg-white px-3 py-2 text-xs font-semibold text-critical-700 hover:bg-critical-50">
                            Annulla documento
                        </button>
                    </div>
                @endcan
            @endif
        </div>
    </div>
</div>

@if ($invoice->status === 'draft')
    @can('billing.create')
        <x-billing::confirm name="issue-invoice" :action="route('billing.invoices.issue', $invoice)" title="Emetti {{ $invoice->documentLabel() }} {{ $nextNumber }}" button="Emetti">
            <p>{{ $invoice->customer->name }}, {{ $invoice->description }}, € {{ number_format((float) $invoice->amount, 2, ',', '.') }}.</p>
            <p>Dopo l'emissione numero, cliente, righe e importo vengono bloccati.</p>
        </x-billing::confirm>
    @endcan
    @can('billing.delete')
        <x-billing::confirm name="delete-invoice" :action="route('billing.invoices.destroy', $invoice)" method="DELETE" title="Elimina la bozza" button="Elimina" danger>
            <p>La bozza non ha ancora un numero fiscale e verrà rimossa definitivamente.</p>
        </x-billing::confirm>
    @endcan
@elseif ($invoice->status === 'unpaid' && $invoice->payments->isEmpty())
    @can('billing.edit')
        <x-billing::confirm name="cancel-invoice" :action="route('billing.invoices.cancel', $invoice)" title="Annulla {{ $invoice->number }}" button="Annulla" danger>
            <p>Il documento resterà nello storico come annullato e il numero non verrà riutilizzato.</p>
        </x-billing::confirm>
    @endcan
@endif

@can('billing.edit')
    @if ($invoice->status === 'unpaid')
        <x-modal name="pay-invoice" max-width="md">
            <form method="POST" action="{{ route('billing.invoices.payments.store', $invoice) }}">
                @csrf
                <div class="border-b border-ink-100 px-6 py-5">
                    <h3 class="text-base font-semibold text-ink-900">{{ $invoice->isCreditNote() ? 'Registra rimborso' : 'Registra incasso' }}</h3>
                    <p class="mt-1 text-xs text-ink-500">Importo residuo: € {{ number_format((float) $invoice->payableAmount(), 2, ',', '.') }}</p>
                </div>
                <div class="space-y-4 px-6 py-5">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="mb-1.5 block text-sm font-medium text-ink-700">Importo *</label>
                            <input type="number" step="0.01" name="amount" value="{{ $invoice->payableAmount() }}" required class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800" />
                        </div>
                        <div>
                            <label class="mb-1.5 block text-sm font-medium text-ink-700">Data *</label>
                            <input type="date" name="paid_at" value="{{ \App\Support\LocalDate::today()->format('Y-m-d') }}" required class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800" />
                        </div>
                    </div>
                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-ink-700">Metodo</label>
                        <input type="text" name="method" value="{{ $paymentMethods[$invoice->payment_method_code] ?? '' }}" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800" />
                    </div>
                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-ink-700">Note</label>
                        <input type="text" name="note" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800" />
                    </div>
                </div>
                <div class="flex items-center justify-end gap-3 border-t border-ink-100 px-6 py-4">
                    <button type="button" @click="$dispatch('close-modal', 'pay-invoice')" class="rounded-xl px-4 py-2 text-sm font-medium text-ink-600 hover:bg-ink-50">Annulla</button>
                    <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">Salva</button>
                </div>
            </form>
        </x-modal>
    @endif
@endcan

@can('billing.send')
    @if ($invoice->issued_at)
        <x-modal name="send-invoice" max-width="md">
            <form method="POST" action="{{ route('billing.invoices.send', $invoice) }}">
                @csrf
                <div class="border-b border-ink-100 px-6 py-5">
                    <h3 class="text-base font-semibold text-ink-900">Invia {{ $invoice->documentLabel() }} {{ $invoice->number }}</h3>
                </div>
                <div class="space-y-4 px-6 py-5">
                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-ink-700">Email destinatario *</label>
                        <input type="email" name="email" value="{{ old('email', $snapshot['email'] ?? $invoice->customer->email) }}" required class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800" />
                    </div>
                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-ink-700">Messaggio personalizzato</label>
                        <textarea name="message" rows="3" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm text-ink-800" placeholder="In allegato il documento fiscale..."></textarea>
                    </div>
                    <label class="flex items-center gap-2 text-sm text-ink-700">
                        <input type="checkbox" name="attach_xml" value="1" class="rounded border-ink-300 text-brand-600" />
                        Allega anche il file XML FatturaPA
                    </label>
                </div>
                <div class="flex items-center justify-end gap-3 border-t border-ink-100 px-6 py-4">
                    <button type="button" @click="$dispatch('close-modal', 'send-invoice')" class="rounded-xl px-4 py-2 text-sm font-medium text-ink-600 hover:bg-ink-50">Annulla</button>
                    <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">Invia email</button>
                </div>
            </form>
        </x-modal>
    @endif

    @if (! $invoice->isCreditNote() && $invoice->status === 'unpaid')
        <x-modal name="remind-invoice" max-width="md">
            <form method="POST" action="{{ route('billing.invoices.remind', $invoice) }}">
                @csrf
                <div class="border-b border-ink-100 px-6 py-5">
                    <h3 class="text-base font-semibold text-ink-900">Invia sollecito — {{ $invoice->number }}</h3>
                </div>
                <div class="space-y-4 px-6 py-5">
                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-ink-700">Email destinatario *</label>
                        <input type="email" name="email" value="{{ old('email', $snapshot['email'] ?? $invoice->customer->email) }}" required class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800" />
                    </div>
                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-ink-700">Testo aggiuntivo</label>
                        <textarea name="message" rows="3" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm text-ink-800" placeholder="Le ricordiamo la scadenza del saldo residuo..."></textarea>
                    </div>
                </div>
                <div class="flex items-center justify-end gap-3 border-t border-ink-100 px-6 py-4">
                    <button type="button" @click="$dispatch('close-modal', 'remind-invoice')" class="rounded-xl px-4 py-2 text-sm font-medium text-ink-600 hover:bg-ink-50">Annulla</button>
                    <button type="submit" class="rounded-xl bg-warning-600 px-4 py-2 text-sm font-semibold text-white hover:bg-warning-700">Invia sollecito</button>
                </div>
            </form>
        </x-modal>
    @endif
@endcan
@endsection
