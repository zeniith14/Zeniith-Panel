@extends('layouts.app')

@section('title', 'Contabilità')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        @include('accounting::_nav')
        @if ($lockedUntil)<p class="text-sm text-ink-500">Periodo chiuso fino al {{ \Illuminate\Support\Carbon::parse($lockedUntil)->format('d/m/Y') }}.</p>@endif
        @can('accounting.post')
            <form method="POST" action="{{ route('accounting.import') }}" class="{{ $card }} flex flex-wrap items-end gap-2 text-sm">
                @csrf
                <p class="w-full text-ink-600">Registra le fatture emesse e gli incassi del periodo. Quelli già registrati si saltano.</p>
                <label>Dal<input type="date" name="from" required value="{{ $today->copy()->startOfMonth()->toDateString() }}" class="{{ $input }}"></label>
                <label>Al<input type="date" name="to" required value="{{ $today->toDateString() }}" class="{{ $input }}"></label>
                <button class="{{ $primary }}">Registra vendite e incassi</button>
            </form>
            <details class="{{ $card }} text-sm" @if ($errors->any()) open @endif>
                <summary class="cursor-pointer font-semibold">Nuova registrazione</summary>
                <form method="POST" action="{{ route('accounting.store') }}" class="mt-3 space-y-3" x-data="{ rows: {{ max(2, count(old('lines', []))) }}, old: @js(array_values(old('lines', []))) }">
                    @csrf
                    <div class="grid gap-2 md:grid-cols-4">
                        <label>Data<input type="date" name="entry_date" required value="{{ old('entry_date', $today->toDateString()) }}" class="{{ $input }}"></label>
                        <label>Sezionale<select name="journal" class="{{ $input }}">@foreach (\Modules\Accounting\Models\Entry::JOURNALS as $key => $label)<option value="{{ $key }}" @selected(old('journal', 'misc') === $key)>{{ $label }}</option>@endforeach</select></label>
                        <label>Descrizione<input name="description" required maxlength="255" value="{{ old('description') }}" class="{{ $input }}"></label>
                        <label>Soggetto<input name="partner" maxlength="200" value="{{ old('partner') }}" class="{{ $input }}"></label>
                    </div>
                    <template x-for="index in rows" :key="index">
                        <div class="flex flex-wrap gap-2">
                            <select :name="`lines[${index}][account_id]`" aria-label="Conto" class="{{ $input }} max-w-sm" x-init="$el.value = old[index - 1]?.account_id ?? ''"><option value="">— conto —</option>@foreach ($accounts as $account)<option value="{{ $account->id }}">{{ $account->code }} {{ $account->name }}</option>@endforeach</select>
                            <input type="number" step="0.01" min="0" :name="`lines[${index}][debit]`" :value="old[index - 1]?.debit ?? ''" placeholder="Dare" aria-label="Dare" class="{{ $input }} max-w-32">
                            <input type="number" step="0.01" min="0" :name="`lines[${index}][credit]`" :value="old[index - 1]?.credit ?? ''" placeholder="Avere" aria-label="Avere" class="{{ $input }} max-w-32">
                        </div>
                    </template>
                    <button type="button" @click="rows++" class="font-medium text-brand-600">Aggiungi riga</button>
                    <div><button class="{{ $primary }}">Registra</button></div>
                </form>
            </details>
        @endcan
        <nav class="flex flex-wrap gap-3 text-sm" aria-label="Sezionale">
            <a href="{{ route('accounting.index') }}" @class(['font-semibold text-brand-600' => ! $journal])>Tutti</a>
            @foreach (\Modules\Accounting\Models\Entry::JOURNALS as $key => $label)<a href="{{ route('accounting.index', ['journal' => $key]) }}" @class(['font-semibold text-brand-600' => $journal === $key])>{{ $label }}</a>@endforeach
        </nav>
        @forelse ($entries as $entry)
            <article class="{{ $card }} text-sm">
                <header class="flex flex-wrap items-center gap-3">
                    <p class="mr-auto"><strong>{{ $entry->number }}</strong> · {{ $entry->entry_date->format('d/m/Y') }} · {{ $entry->description }}@if ($entry->partner) · {{ $entry->partner }}@endif</p>
                    @if ($entry->reversal)<span class="zn-badge bg-ink-100 text-ink-500">Stornata da {{ $entry->reversal->number }}</span>
                    @elseif (! $entry->reversal_of_id)
                        @can('accounting.post')<form method="POST" action="{{ route('accounting.reverse', $entry->id) }}" class="flex gap-2" onsubmit="return confirm('Stornare la registrazione?')">@csrf<input type="date" name="entry_date" aria-label="Data dello storno" value="{{ $today->toDateString() }}" class="{{ $input }}"><button class="text-critical-600">Storna</button></form>@endcan
                    @endif
                </header>
                <table class="mt-2 w-full">
                    <thead class="text-left text-ink-500"><tr><th scope="col">Conto</th><th scope="col" class="text-right">Dare</th><th scope="col" class="text-right">Avere</th></tr></thead>
                    <tbody>@foreach ($entry->lines as $line)<tr class="border-t border-ink-100"><td><a class="text-brand-600" href="{{ route('accounting.ledger', $line->account_id) }}">{{ $line->account->code }} {{ $line->account->name }}</a></td><td class="text-right tabular-nums">{{ (float) $line->debit ? number_format((float) $line->debit, 2, ',', '.') : '' }}</td><td class="text-right tabular-nums">{{ (float) $line->credit ? number_format((float) $line->credit, 2, ',', '.') : '' }}</td></tr>@endforeach</tbody>
                </table>
            </article>
        @empty
            <p class="{{ $card }} text-center text-sm text-ink-500">Nessuna registrazione.</p>
        @endforelse
        {{ $entries->links() }}
    </div>
@endsection
