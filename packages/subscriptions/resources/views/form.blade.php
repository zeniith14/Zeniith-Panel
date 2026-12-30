@extends('layouts.app')

@section('title', $subscription ? $subscription->number : 'Nuovo abbonamento')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $lines = $subscription?->storedTotals()->lines ?? [];
    @endphp
    <div class="max-w-4xl space-y-4">
        <h1 class="text-xl font-light text-ink-800">{{ $subscription ? "Modifica {$subscription->number}" : 'Nuovo abbonamento' }}</h1>
        @if ($errors->any())<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

        <form method="POST" action="{{ $subscription ? route('subscriptions.update', $subscription) : route('subscriptions.store') }}" class="space-y-4 rounded-2xl border border-ink-200 bg-white p-5">
            @csrf
            @if ($subscription) @method('PUT') @endif

            <div class="grid gap-3 md:grid-cols-2">
                @unless ($subscription)
                    <label class="text-sm">Cliente
                        <select name="customer_id" required class="{{ $input }}">
                            <option value="">Scegli</option>
                            @foreach ($customers as $option)<option value="{{ $option->id }}" @selected((int) old('customer_id', $customer?->id) === $option->id)>{{ $option->name }}</option>@endforeach
                        </select>
                    </label>
                    <label class="text-sm">Periodicità
                        <select name="period" required class="{{ $input }}">
                            @foreach (\Modules\Subscriptions\Models\Subscription::PERIODS as $value => [$label])<option value="{{ $value }}" @selected(old('period', 'monthly') === $value)>{{ $label }}</option>@endforeach
                        </select>
                    </label>
                    <label class="text-sm">Primo periodo dal
                        <input type="date" name="start_date" required value="{{ old('start_date', \App\Support\LocalDate::today()->toDateString()) }}" class="{{ $input }}">
                    </label>
                @endunless
                @if ($customer && $customer->sites->isNotEmpty())
                    <label class="text-sm">Sede
                        <select name="customer_site_id" class="{{ $input }}">
                            <option value="">Nessuna in particolare</option>
                            @foreach ($customer->sites as $site)<option value="{{ $site->id }}" @selected((int) old('customer_site_id', $subscription?->customer_site_id) === $site->id)>{{ $site->name }}</option>@endforeach
                        </select>
                    </label>
                @endif
                <label class="text-sm">Nome<input name="name" required maxlength="150" value="{{ old('name', $subscription?->name) }}" class="{{ $input }}"></label>
                <label class="text-sm">Fine (facoltativa)<input type="date" name="end_date" value="{{ old('end_date', $subscription?->end_date?->toDateString()) }}" class="{{ $input }}"></label>
                <label class="text-sm">Giorni per pagare<input type="number" name="payment_days" min="0" max="365" required value="{{ old('payment_days', $subscription?->payment_days ?? 30) }}" class="{{ $input }}"></label>
                <label class="text-sm">Avviso di scadenza (giorni prima)<input type="number" name="notice_days" min="0" max="365" required value="{{ old('notice_days', $subscription?->notice_days ?? 30) }}" class="{{ $input }}"></label>
            </div>

            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="auto_renew" value="1" @checked(old('_token') ? old('auto_renew') : ($subscription?->auto_renew ?? true))> Rinnovo automatico</label>
            @unless ($subscription)
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="align_to_calendar" value="1" @checked(old('align_to_calendar'))> Segui il calendario: rinnovi dal primo del periodo, primo periodo in proporzione ai giorni</label>
            @endunless
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="auto_issue" value="1" @checked(old('_token') ? old('auto_issue') : ($subscription?->auto_issue ?? false))> Emetti subito la fattura, senza lasciarla in bozza</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="auto_send" value="1" @checked(old('_token') ? old('auto_send') : ($subscription?->auto_send ?? false))> Inviala per email al cliente appena emessa</label>

            <p class="text-sm text-ink-500">Le righe sono ciò che viene fatturato a ogni periodo.</p>
            <x-document-lines :customer="$customer" :required="true" :lines="$lines" />

            <label class="block text-sm">Note<textarea name="notes" rows="2" maxlength="2000" class="{{ $input }}">{{ old('notes', $subscription?->notes) }}</textarea></label>

            <button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Salva</button>
        </form>
    </div>
@endsection
