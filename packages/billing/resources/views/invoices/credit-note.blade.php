@extends('layouts.app')

@section('title', "Nota di credito per {$original->number}")

@section('content')
<div class="mx-auto max-w-4xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-5 flex items-center justify-between">
        <div>
            <h1 class="text-xl font-semibold text-ink-900">Crea nota di credito</h1>
            <p class="text-sm text-ink-500">
                Storno totale o parziale della fattura <strong>{{ $original->number }}</strong> ({{ $original->customer->name }} — € {{ number_format((float) $original->amount, 2, ',', '.') }}).
            </p>
        </div>
        <a href="{{ route('billing.invoices.show', $original) }}" class="text-sm font-medium text-ink-600 hover:underline">Torna alla fattura</a>
    </div>

    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('billing.invoices.credit-note.store', $original) }}" class="space-y-5 rounded-2xl border border-ink-100 bg-white p-6">
        @csrf

        <div>
            <label class="mb-1.5 block text-sm font-medium text-ink-700">Causale nota di credito *</label>
            <input type="text" name="description" value="{{ old('description', "Storno fattura {$original->number}") }}" required class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800" />
        </div>

        <div>
            <label class="mb-1.5 block text-sm font-medium text-ink-700">Modalità di rimborso / compensazione</label>
            <select name="payment_method_code" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 sm:max-w-md">
                @foreach ($paymentMethods as $code => $label)
                    <option value="{{ $code }}" @selected(old('payment_method_code', $original->payment_method_code) === $code)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <p class="mb-2 text-xs text-ink-500">Puoi modificare quantità o prezzi per uno storno parziale. Gli importi verranno registrati con segno negativo nella nota di credito.</p>
            <x-document-lines :customer="$original->customer" :lines="$initialLines" :required="true" />
        </div>

        <div>
            <label class="mb-1.5 block text-sm font-medium text-ink-700">Note</label>
            <textarea name="notes" rows="2" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm text-ink-800">{{ old('notes') }}</textarea>
        </div>

        <label class="flex items-center gap-2 text-sm text-ink-700">
            <input type="checkbox" name="issue_now" value="1" class="rounded border-ink-300 text-brand-600" />
            Emetti subito con numero fiscale (compensa automaticamente la fattura se ancora aperta)
        </label>

        <div class="flex items-center justify-end gap-3 border-t border-ink-100 pt-4">
            <a href="{{ route('billing.invoices.show', $original) }}" class="rounded-xl px-4 py-2 text-sm font-medium text-ink-600 hover:bg-ink-50">Annulla</a>
            <button type="submit" class="rounded-xl bg-critical-600 px-4 py-2 text-sm font-semibold text-white hover:bg-critical-700">Crea nota di credito</button>
        </div>
    </form>
</div>
@endsection
