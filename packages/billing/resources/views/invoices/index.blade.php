@extends('layouts.app')

@section('title', 'Fatturazione')

@section('content')
<div class="mx-auto max-w-6xl">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-light text-ink-800">Fatturazione</h1>
            <p class="mt-0.5 text-sm text-ink-500">
                Fatture, note di credito, PDF, invio email, incassi e XML FatturaPA{{ $customer ? " — {$customer->name}" : '' }}.
            </p>
        </div>
        @can('billing.create')
            <button type="button" @click="$dispatch('open-modal', 'new-invoice')" class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-700">
                <x-icon name="plus" class="h-4 w-4" />
                Nuovo documento
            </button>
        @endcan
    </div>

    @include('billing::partials.nav')


    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>
    @endif

    <div class="mb-5 grid grid-cols-2 gap-4 sm:grid-cols-4">
        <div class="rounded-xl border border-ink-100 bg-white p-3">
            <p class="text-xs uppercase tracking-wide text-ink-400">Da incassare</p>
            <p class="mt-1 text-lg font-semibold text-ink-900">€ {{ number_format($totalUnpaid, 2, ',', '.') }}</p>
        </div>
        <div class="rounded-xl border border-critical-100 bg-critical-50/40 p-3">
            <p class="text-xs uppercase tracking-wide text-critical-500">In ritardo</p>
            <p class="mt-1 text-lg font-semibold text-critical-700">€ {{ number_format($totalOverdue, 2, ',', '.') }}</p>
        </div>
        <div class="rounded-xl border border-ink-100 bg-white p-3">
            <p class="text-xs uppercase tracking-wide text-ink-400">Note di credito emesse</p>
            <p class="mt-1 text-lg font-semibold text-ink-900">€ {{ number_format($totalCredited, 2, ',', '.') }}</p>
        </div>
        <div class="rounded-xl border border-warning-100 bg-warning-50/40 p-3">
            <p class="text-xs uppercase tracking-wide text-warning-600">Bozze aperte</p>
            <p class="mt-1 text-lg font-semibold text-warning-800">{{ $totalDrafts }}</p>
        </div>
    </div>

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-2">
            @foreach (['' => 'Tutte', 'draft' => 'Bozze', 'unpaid' => 'Da pagare', 'overdue' => 'In ritardo', 'paid' => 'Pagate', 'cancelled' => 'Annullate'] as $value => $label)
                <a
                    href="{{ route('billing.invoices.index', array_filter(['status' => $value, 'type' => $currentType, 'customer_id' => $currentCustomerId, 'q' => $search])) }}"
                    class="rounded-full px-3 py-1.5 text-xs font-medium {{ $currentStatus === $value ? 'bg-brand-600 text-white' : 'bg-ink-100 text-ink-600 hover:bg-ink-200' }}"
                >{{ $label }}</a>
            @endforeach
            <span class="mx-1 self-center text-ink-300">|</span>
            @foreach (['' => 'Tutti i tipi', 'invoice' => 'Fatture', 'credit_note' => 'Note di credito'] as $value => $label)
                <a
                    href="{{ route('billing.invoices.index', array_filter(['status' => $currentStatus, 'type' => $value, 'customer_id' => $currentCustomerId, 'q' => $search])) }}"
                    class="rounded-full px-3 py-1.5 text-xs font-medium {{ $currentType === $value ? 'bg-ink-800 text-white' : 'bg-ink-100 text-ink-600 hover:bg-ink-200' }}"
                >{{ $label }}</a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('billing.invoices.index') }}" class="flex items-center gap-2">
            @if ($currentStatus)<input type="hidden" name="status" value="{{ $currentStatus }}" />@endif
            @if ($currentType)<input type="hidden" name="type" value="{{ $currentType }}" />@endif
            @if ($currentCustomerId)<input type="hidden" name="customer_id" value="{{ $currentCustomerId }}" />@endif
            <input type="search" name="q" value="{{ $search }}" placeholder="Cerca numero, cliente…" class="rounded-xl border border-ink-200 px-3 py-1.5 text-xs text-ink-800" />
            <button type="submit" class="rounded-xl bg-ink-100 px-3 py-1.5 text-xs font-medium text-ink-700 hover:bg-ink-200">Cerca</button>
        </form>
    </div>

    <div class="overflow-x-auto rounded-2xl border border-ink-100 bg-white">
        <table class="block w-full text-sm md:table">
            <thead class="hidden bg-ink-50 md:table-header-group text-left text-xs uppercase tracking-wide text-ink-400">
                <tr>
                    <th class="px-4 py-2.5">Numero</th>
                    <th class="px-4 py-2.5">Cliente</th>
                    <th class="hidden px-4 py-2.5 md:table-cell">Descrizione</th>
                    <th class="px-4 py-2.5">Importo</th>
                    <th class="px-4 py-2.5">Saldo</th>
                    <th class="hidden px-4 py-2.5 md:table-cell">Scadenza</th>
                    <th class="px-4 py-2.5">Stato / SDI</th>
                    <th class="px-4 py-2.5"></th>
                </tr>
            </thead>
            <tbody class="block divide-y divide-ink-100 md:table-row-group">
                @php
                    $statusColors = ['draft' => 'bg-warning-50 text-warning-700', 'unpaid' => 'bg-ink-100 text-ink-600', 'overdue' => 'bg-critical-50 text-critical-700', 'paid' => 'bg-success-50 text-success-700', 'cancelled' => 'bg-ink-50 text-ink-400'];
                    $statusLabels = ['draft' => 'Bozza', 'unpaid' => 'Da pagare', 'overdue' => 'In ritardo', 'paid' => 'Pagata', 'cancelled' => 'Annullata'];
                @endphp
                @forelse ($invoices as $invoice)
                    <tr class="grid grid-cols-2 gap-x-3 gap-y-2 p-4 hover:bg-ink-50/40 md:table-row md:p-0">
                        <td class="whitespace-nowrap font-mono md:px-4 md:py-3 text-xs text-ink-700">
                            <a href="{{ route('billing.invoices.show', $invoice) }}" class="font-semibold text-brand-700 hover:underline">
                                {{ $invoice->number ?? ($invoice->isCreditNote() ? 'Bozza NC' : '-') }}
                            </a>
                            @if ($invoice->isCreditNote())
                                <span class="mt-0.5 block font-sans text-[11px] font-medium text-critical-600">Nota di credito</span>
                            @endif
                            @if ($invoice->legacy_number)
                                <span class="block font-sans text-ink-500">era {{ $invoice->legacy_number }}</span>
                            @endif
                        </td>
                        <td class="text-right md:px-4 md:py-3 md:text-left">
                            <a href="{{ route('clients.show', $invoice->customer) }}" class="font-medium text-brand-600 hover:underline">{{ $invoice->customer->name }}</a>
                        </td>
                        <td class="hidden px-4 py-3 text-ink-700 md:table-cell">
                            <a href="{{ route('billing.invoices.show', $invoice) }}" class="hover:underline">{{ $invoice->description }}</a>
                            @if ($invoice->creditForInvoice)
                                <span class="block text-xs text-ink-400">Storno di {{ $invoice->creditForInvoice->number }}</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap text-ink-700 md:px-4 md:py-3">
                            € {{ number_format((float) $invoice->amount, 2, ',', '.') }}
                            @if ($invoice->legacy_unsplit)
                                <span class="block text-xs text-ink-400">senza dettaglio IVA</span>
                            @elseif ($invoice->taxSummaries->isNotEmpty())
                                <span class="block text-xs text-ink-400">di cui IVA € {{ number_format((float) $invoice->taxSummaries->sum('tax_total'), 2, ',', '.') }}</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap text-right text-ink-700 md:px-4 md:py-3 md:text-left"><span class="block text-xs text-ink-400 md:hidden">Saldo</span>€ {{ number_format((float) $invoice->balance(), 2, ',', '.') }}</td>
                        <td class="hidden whitespace-nowrap px-4 py-3 text-ink-500 md:table-cell">{{ $invoice->due_date?->format('d/m/Y') ?? '-' }}</td>
                        <td class="col-span-2 md:px-4 md:py-3">
                            <span class="zn-badge {{ $statusColors[$invoice->displayStatus()] }}">{{ $statusLabels[$invoice->displayStatus()] }}</span>
                            @if ($invoice->issued_at && $invoice->sdi_status !== 'not_sent')
                                <span class="mt-1 block text-[11px] text-ink-400">SDI: {{ \Modules\Billing\Models\Invoice::SDI_STATUSES[$invoice->sdi_status] ?? $invoice->sdi_status }}</span>
                            @endif
                            @if ($invoice->sent_at)
                                <span class="block text-[11px] text-success-600">Inviata {{ $invoice->sent_at->toDisplayTimezone()->format('d/m') }}</span>
                            @endif
                        </td>
                        <td class="col-span-2 space-x-3 md:space-x-2 md:px-4 md:py-3 md:text-right">
                            <a href="{{ route('billing.invoices.show', $invoice) }}" class="text-xs font-medium text-ink-600 hover:underline">Apri</a>
                            <a href="{{ route('billing.invoices.pdf', $invoice) }}" target="_blank" class="text-xs font-medium text-ink-600 hover:underline">PDF</a>
                            @can('billing.create')
                                @if ($invoice->status === 'draft')
                                    <button type="button" @click="$dispatch('open-modal', 'issue-invoice-{{ $invoice->id }}')" class="text-xs font-medium text-brand-600 hover:underline">Emetti</button>
                                @endif
                            @endcan
                            @can('billing.delete')
                                @if ($invoice->status === 'draft')
                                    <button type="button" @click="$dispatch('open-modal', 'delete-invoice-{{ $invoice->id }}')" class="text-xs font-medium text-critical-600 hover:underline">Elimina</button>
                                @endif
                            @endcan
                            @can('billing.edit')
                                @if ($invoice->status === 'unpaid' && ! $invoice->payments_exists)
                                    <button type="button" @click="$dispatch('open-modal', 'cancel-invoice-{{ $invoice->id }}')" class="text-xs font-medium text-critical-600 hover:underline">Annulla fattura</button>
                                @endif
                                @if ($invoice->status === 'unpaid')
                                    <button type="button" @click="$dispatch('open-modal', 'pay-invoice-{{ $invoice->id }}')" class="text-xs font-medium text-brand-600 hover:underline">{{ $invoice->isCreditNote() ? 'Registra rimborso' : 'Registra pagamento' }}</button>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr class="block md:table-row">
                        <td colspan="8" class="block md:table-cell px-4 py-6 text-center text-sm text-ink-400">Nessuna fattura.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $invoices->links() }}</div>
</div>

@foreach ($invoices as $invoice)
    @if ($invoice->status === 'draft')
        @can('billing.create')
            @php($previewNum = $invoice->isCreditNote() ? $nextCreditNoteNumber : $nextNumber)
            <x-billing::confirm name="issue-invoice-{{ $invoice->id }}" :action="route('billing.invoices.issue', $invoice)" title="Emetti la fattura {{ $previewNum }}" button="Emetti">
                <p>{{ $invoice->customer->name }}, {{ $invoice->description }}, € {{ number_format((float) $invoice->amount, 2, ',', '.') }}.</p>
                <p>Dopo l'emissione numero, cliente e importo non si possono più cambiare, e la fattura si può solo annullare.</p>
                @if ($isFirstIssue && ! $invoice->isCreditNote())
                    <p class="rounded-xl border border-warning-200 bg-warning-50 px-3 py-2 text-warning-800">
                        È la prima fattura numerata dal pannello. Se quest'anno ne hai già emesse con un altro programma, imposta prima il numero da cui proseguire in
                        @can('sequences.edit')<a href="{{ route('settings.sequences.index') }}" class="font-semibold underline">Impostazioni, Numerazioni</a>@else Impostazioni, Numerazioni @endcan.
                    </p>
                @endif
            </x-billing::confirm>
        @endcan
        @can('billing.delete')
            <x-billing::confirm name="delete-invoice-{{ $invoice->id }}" :action="route('billing.invoices.destroy', $invoice)" method="DELETE" title="Elimina la bozza" button="Elimina" danger>
                <p>{{ $invoice->customer->name }}, {{ $invoice->description }}. La bozza non ha ancora un numero.</p>
            </x-billing::confirm>
        @endcan
    @elseif ($invoice->status === 'unpaid' && ! $invoice->payments_exists)
        @can('billing.edit')
            <x-billing::confirm name="cancel-invoice-{{ $invoice->id }}" :action="route('billing.invoices.cancel', $invoice)" title="Annulla la fattura {{ $invoice->number }}" button="Annulla fattura" danger>
                <p>{{ $invoice->customer->name }}, {{ $invoice->description }}. Resta nell'elenco come annullata e il suo numero non viene riusato.</p>
            </x-billing::confirm>
        @endcan
    @endif
@endforeach

@can('billing.edit')
    @foreach ($invoices as $invoice)
        @if ($invoice->status === 'unpaid')
            <x-modal name="pay-invoice-{{ $invoice->id }}" max-width="md">
                <form method="POST" action="{{ route('billing.invoices.payments.store', $invoice) }}">
                    @csrf
                    <div class="border-b border-ink-100 px-6 py-5">
                        <h3 class="text-base font-semibold text-ink-900">{{ $invoice->isCreditNote() ? 'Registra rimborso' : 'Registra pagamento' }} — {{ $invoice->customer->name }}</h3>
                        <p class="mt-1 text-xs text-ink-500">Saldo residuo: € {{ number_format((float) $invoice->payableAmount(), 2, ',', '.') }}</p>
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
                            <input type="text" name="method" placeholder="Bonifico, contanti, ..." class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800" />
                        </div>
                        <div>
                            <label class="mb-1.5 block text-sm font-medium text-ink-700">Note</label>
                            <input type="text" name="note" placeholder="Riferimento CRO / distinta" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800" />
                        </div>
                    </div>
                    <div class="flex items-center justify-end gap-3 border-t border-ink-100 px-6 py-4">
                        <button type="button" @click="$dispatch('close-modal', 'pay-invoice-{{ $invoice->id }}')" class="rounded-xl px-4 py-2 text-sm font-medium text-ink-600 transition hover:bg-ink-50">Annulla</button>
                        <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-700">Registra</button>
                    </div>
                </form>
            </x-modal>
        @endif
    @endforeach
@endcan

@can('billing.create')
    <x-modal name="new-invoice" max-width="2xl" :show="$errors->hasAny(['lines', 'lines.*', 'description', 'customer_id']) || request()->boolean('nuovo')">
        <form method="POST" action="{{ route('billing.invoices.store') }}">
            @csrf
            <div class="border-b border-ink-100 px-6 py-5">
                <h3 class="text-base font-semibold text-ink-900">Nuovo documento fiscale</h3>
                @if ($errors->any())<p role="alert" class="mt-1 text-sm text-critical-600">{{ $errors->first() }}</p>@endif
            </div>
            <div class="space-y-4 px-6 py-5">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-ink-700">Tipo documento</label>
                        <select name="document_type" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800">
                            <option value="invoice" @selected(old('document_type', 'invoice') === 'invoice')>Fattura (TD01)</option>
                            <option value="credit_note" @selected(old('document_type') === 'credit_note')>Nota di credito (TD04)</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-ink-700">Cliente *</label>
                        <select name="customer_id" required class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800">
                            <option value="">Seleziona...</option>
                            @foreach ($customers as $option)
                                <option value="{{ $option->id }}" @selected(old('customer_id', $currentCustomerId) == $option->id)>{{ $option->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="mb-1.5 block text-sm font-medium text-ink-700">Descrizione / Causale *</label>
                    <input type="text" name="description" value="{{ old('description') }}" required class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800" />
                </div>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-ink-700" for="invoice-due">Scadenza</label>
                        <input type="date" id="invoice-due" name="due_date" value="{{ old('due_date', \App\Support\LocalDate::today()->addDays($settings->default_payment_terms_days)->format('Y-m-d')) }}" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800" />
                    </div>
                    <div>
                        <label class="mb-1.5 block text-sm font-medium text-ink-700">Modalità di pagamento</label>
                        <select name="payment_method_code" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800">
                            @foreach ($paymentMethods as $code => $label)
                                <option value="{{ $code }}" @selected(old('payment_method_code', $settings->default_payment_method) === $code)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <x-document-lines :required="true" />
                <div>
                    <label class="mb-1.5 block text-sm font-medium text-ink-700">Note in fattura</label>
                    <textarea name="notes" rows="2" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm text-ink-800">{{ old('notes') }}</textarea>
                </div>
            </div>
            <div class="flex items-center justify-end gap-3 border-t border-ink-100 px-6 py-4">
                <button type="button" @click="$dispatch('close-modal', 'new-invoice')" class="rounded-xl px-4 py-2 text-sm font-medium text-ink-600 transition hover:bg-ink-50">Annulla</button>
                <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-700">Salva bozza</button>
            </div>
        </form>
    </x-modal>
@endcan
@endsection
