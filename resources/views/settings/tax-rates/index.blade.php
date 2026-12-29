@extends('layouts.app')

@section('title', 'Aliquote IVA')

@section('content')
    <div class="space-y-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-ink-400">Impostazioni</p>
            <h1 class="mt-1 text-xl font-light text-ink-800">Aliquote IVA</h1>
            <p class="mt-1 text-sm text-ink-500">Le modifiche valgono per i documenti nuovi.</p>
        </div>
        @if (session('status'))<div role="status" class="rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-800">{{ session('status') }}</div>@endif
        @if ($errors->any())<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

        @foreach ([...$taxRates, new \App\Models\TaxRate(['esigibilita' => 'I', 'is_active' => true])] as $rate)
            <form method="POST" action="{{ $rate->exists ? route('settings.tax-rates.update', $rate) : route('settings.tax-rates.store') }}" class="flex flex-wrap items-end gap-3 rounded-2xl border border-ink-200 bg-white p-4">
                @csrf
                @if ($rate->exists) @method('PUT') @else <p class="w-full text-sm font-semibold text-ink-800">Nuova aliquota</p> @endif
                <label class="text-xs font-semibold text-ink-600">Nome<input name="name" required maxlength="80" value="{{ $rate->name }}" class="mt-1 block rounded-xl border border-ink-200 px-3 py-2 text-sm"></label>
                <label class="text-xs font-semibold text-ink-600">Aliquota %<input type="number" step="0.01" min="0" max="100" name="rate" required value="{{ $rate->rate }}" class="mt-1 block w-24 rounded-xl border border-ink-200 px-3 py-2 text-sm"></label>
                <label class="text-xs font-semibold text-ink-600">Natura (se 0%)
                    <select name="natura" class="mt-1 block rounded-xl border border-ink-200 px-3 py-2 text-sm">
                        <option value="">Nessuna</option>
                        @foreach (\App\Models\TaxRate::NATURE as $natura)<option @selected($rate->natura === $natura)>{{ $natura }}</option>@endforeach
                    </select>
                </label>
                <label class="text-xs font-semibold text-ink-600">Esigibilità
                    <select name="esigibilita" class="mt-1 block rounded-xl border border-ink-200 px-3 py-2 text-sm">
                        @foreach (\App\Models\TaxRate::ESIGIBILITA as $code => $label)<option value="{{ $code }}" @selected($rate->esigibilita === $code)>{{ $label }}</option>@endforeach
                    </select>
                </label>
                <label class="flex items-center gap-1.5 pb-2 text-sm text-ink-700"><input type="checkbox" name="is_default" value="1" @checked($rate->is_default)> Predefinita</label>
                <label class="flex items-center gap-1.5 pb-2 text-sm text-ink-700"><input type="checkbox" name="is_active" value="1" @checked($rate->is_active)> Attiva</label>
                <button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">{{ $rate->exists ? 'Salva' : 'Aggiungi' }}</button>
            </form>
        @endforeach
    </div>
@endsection
