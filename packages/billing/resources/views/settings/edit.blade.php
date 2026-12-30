@extends('layouts.app')

@section('title', 'Impostazioni Fatturazione')

@section('content')
<div class="mx-auto max-w-4xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-4">
        <h1 class="text-xl font-semibold text-ink-900">Impostazioni fiscali Fatturazione</h1>
        <p class="mt-0.5 text-sm text-ink-500">Dati dell'azienda emittente usati per i PDF delle fatture, le email ai clienti e l'XML FatturaPA.</p>
    </div>

    @include('billing::partials.nav')

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('billing.settings.update') }}" class="space-y-6 rounded-2xl border border-ink-100 bg-white p-6">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Ragione sociale *</label>
                <input type="text" name="company_name" value="{{ old('company_name', $settings->company_name) }}" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm text-ink-800" />
            </div>
            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Partita IVA *</label>
                <input type="text" name="vat_number" value="{{ old('vat_number', $settings->vat_number) }}" placeholder="IT01234567890" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm text-ink-800" />
            </div>
            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Codice Fiscale</label>
                <input type="text" name="fiscal_code" value="{{ old('fiscal_code', $settings->fiscal_code) }}" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm text-ink-800" />
            </div>
            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Regime fiscale *</label>
                <select name="tax_regime" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm text-ink-800">
                    @foreach ($taxRegimes as $code => $label)
                        <option value="{{ $code }}" @selected(old('tax_regime', $settings->tax_regime) === $code)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Nazione (ISO-2) *</label>
                <input type="text" name="country" value="{{ old('country', $settings->country ?: 'IT') }}" maxlength="2" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm uppercase text-ink-800" />
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 border-t border-ink-100 pt-5 sm:grid-cols-6">
            <div class="sm:col-span-6">
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Indirizzo sede legale *</label>
                <input type="text" name="address" value="{{ old('address', $settings->address) }}" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm text-ink-800" />
            </div>
            <div class="sm:col-span-2">
                <label class="mb-1.5 block text-sm font-medium text-ink-700">CAP *</label>
                <input type="text" name="postal_code" value="{{ old('postal_code', $settings->postal_code) }}" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm text-ink-800" />
            </div>
            <div class="sm:col-span-3">
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Comune *</label>
                <input type="text" name="city" value="{{ old('city', $settings->city) }}" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm text-ink-800" />
            </div>
            <div class="sm:col-span-1">
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Prov.</label>
                <input type="text" name="province" value="{{ old('province', $settings->province) }}" maxlength="2" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm uppercase text-ink-800" />
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 border-t border-ink-100 pt-5 sm:grid-cols-3">
            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Email amministrazione</label>
                <input type="email" name="email" value="{{ old('email', $settings->email) }}" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm text-ink-800" />
            </div>
            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">PEC</label>
                <input type="email" name="pec" value="{{ old('pec', $settings->pec) }}" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm text-ink-800" />
            </div>
            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Telefono</label>
                <input type="text" name="phone" value="{{ old('phone', $settings->phone) }}" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm text-ink-800" />
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 border-t border-ink-100 pt-5 sm:grid-cols-2">
            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">IBAN aziendale</label>
                <input type="text" name="iban" value="{{ old('iban', $settings->iban) }}" placeholder="IT60X0542811101000000123456" class="w-full rounded-xl border border-ink-200 px-3 py-2 font-mono text-sm text-ink-800" />
            </div>
            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Banca</label>
                <input type="text" name="bank_name" value="{{ old('bank_name', $settings->bank_name) }}" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm text-ink-800" />
            </div>
            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Scadenza predefinita (giorni) *</label>
                <input type="number" min="0" max="365" name="default_payment_terms_days" value="{{ old('default_payment_terms_days', $settings->default_payment_terms_days) }}" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm text-ink-800" />
            </div>
            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Modalità pagamento predefinita *</label>
                <select name="default_payment_method" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm text-ink-800">
                    @foreach ($paymentMethods as $code => $label)
                        <option value="{{ $code }}" @selected(old('default_payment_method', $settings->default_payment_method) === $code)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Paese trasmittente SDI *</label>
                <input type="text" name="sdi_transmitter_country" value="{{ old('sdi_transmitter_country', $settings->sdi_transmitter_country ?: 'IT') }}" maxlength="2" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm uppercase text-ink-800" />
            </div>
            <div>
                <label class="mb-1.5 block text-sm font-medium text-ink-700">Codice trasmittente SDI (facoltativo)</label>
                <input type="text" name="sdi_transmitter_code" value="{{ old('sdi_transmitter_code', $settings->sdi_transmitter_code) }}" placeholder="Se vuoto usa la Partita IVA" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm text-ink-800" />
            </div>
        </div>

        <div class="border-t border-ink-100 pt-5">
            <label class="mb-1.5 block text-sm font-medium text-ink-700">Note piè di pagina PDF</label>
            <textarea name="footer_notes" rows="2" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm text-ink-800">{{ old('footer_notes', $settings->footer_notes) }}</textarea>
        </div>

        <div class="flex justify-end">
            <button type="submit" class="rounded-xl bg-brand-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-brand-700">Salva impostazioni</button>
        </div>
    </form>
</div>
@endsection
