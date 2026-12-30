@extends('layouts.app')

@section('title', "Modifica bozza #{$invoice->id}")

@section('content')
<div class="mx-auto max-w-4xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-5 flex items-center justify-between">
        <div>
            <h1 class="text-xl font-semibold text-ink-900">Modifica bozza — {{ $invoice->documentLabel() }}</h1>
            <p class="text-sm text-ink-500">Finché non emetti il documento puoi modificare righe, scadenze e note.</p>
        </div>
        <a href="{{ route('billing.invoices.show', $invoice) }}" class="text-sm font-medium text-ink-600 hover:underline">Torna al documento</a>
    </div>

    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('billing.invoices.update', $invoice) }}" class="space-y-5 rounded-2xl border border-ink-100 bg-white p-6">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Cliente *</label>
                <select name="customer_id" required class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800">
                    @foreach ($customers as $option)
                        <option value="{{ $option->id }}" @selected(old('customer_id', $invoice->customer_id) == $option->id)>{{ $option->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Modalità di pagamento</label>
                <select name="payment_method_code" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800">
                    @foreach ($paymentMethods as $code => $label)
                        <option value="{{ $code }}" @selected(old('payment_method_code', $invoice->payment_method_code) === $code)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div>
            <label class="mb-1.5 block text-sm font-medium text-ink-700">Descrizione / Causale *</label>
            <input type="text" name="description" value="{{ old('description', $invoice->description) }}" required class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800" />
        </div>

        <div>
            <label class="mb-1.5 block text-sm font-medium text-ink-700">Scadenza principale</label>
            <input type="date" name="due_date" value="{{ old('due_date', $invoice->due_date?->format('Y-m-d')) }}" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 sm:max-w-xs" />
        </div>

        <x-document-lines :customer="$invoice->customer" :lines="$initialLines" :required="true" />

        @if (! $invoice->isCreditNote())
            @php
                $initialInstallments = old('installments', $invoice->installments->map(fn ($item): array => [
                    'due_date' => $item->due_date->format('Y-m-d'),
                    'amount' => (string) $item->amount,
                    'note' => (string) ($item->note ?? ''),
                ])->all());
            @endphp
            <fieldset class="space-y-2 border-t border-ink-100 pt-4" x-data="{ rows: @js($initialInstallments), add() { this.rows.push({ due_date: '', amount: '', note: '' }) } }">
                <div class="flex items-center justify-between">
                    <div>
                        <legend class="text-sm font-semibold text-ink-800">Rate / Scadenze multiple (facoltativo)</legend>
                        <p class="text-xs text-ink-500">Se lasci vuoto vale la scadenza principale unica.</p>
                    </div>
                    <button type="button" @click="add()" class="rounded-lg bg-ink-100 px-2.5 py-1 text-xs font-medium text-ink-700 hover:bg-ink-200">+ Aggiungi rata</button>
                </div>
                <template x-for="(row, i) in rows" :key="i">
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-12">
                        <input type="date" :name="`installments[${i}][due_date]`" x-model="row.due_date" class="rounded-lg border border-ink-200 px-2.5 py-1.5 text-sm sm:col-span-3" />
                        <input type="number" step="0.01" min="0.01" :name="`installments[${i}][amount]`" x-model="row.amount" placeholder="Importo €" class="rounded-lg border border-ink-200 px-2.5 py-1.5 text-sm sm:col-span-3" />
                        <input type="text" :name="`installments[${i}][note]`" x-model="row.note" placeholder="Nota (es. Acconto 50%)" class="rounded-lg border border-ink-200 px-2.5 py-1.5 text-sm sm:col-span-5" />
                        <button type="button" @click="rows.splice(i, 1)" class="rounded-lg text-xs text-critical-600 hover:bg-critical-50 sm:col-span-1">Togli</button>
                    </div>
                </template>
            </fieldset>
        @endif

        <div>
            <label class="mb-1.5 block text-sm font-medium text-ink-700">Note</label>
            <textarea name="notes" rows="2" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm text-ink-800">{{ old('notes', $invoice->notes) }}</textarea>
        </div>

        <div class="flex items-center justify-end gap-3 border-t border-ink-100 pt-4">
            <a href="{{ route('billing.invoices.show', $invoice) }}" class="rounded-xl px-4 py-2 text-sm font-medium text-ink-600 hover:bg-ink-50">Annulla</a>
            <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">Salva modifiche</button>
        </div>
    </form>
</div>
@endsection
