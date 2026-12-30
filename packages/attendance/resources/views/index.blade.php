@extends('layouts.app')

@section('title', 'Presenze')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        @can('attendance.use')
            <form method="POST" action="{{ route('attendance.toggle') }}" class="{{ $card }} flex flex-wrap items-center gap-3">
                @csrf
                <p class="mr-auto text-sm text-ink-600">{{ $open ? 'Sei dentro dalle '.$open->check_in->toDisplayTimezone()->format('H:i').'.' : 'Non risulti presente.' }}</p>
                <button class="{{ $primary }}">{{ $open ? 'Timbra uscita' : 'Timbra entrata' }}</button>
            </form>
        @endcan

        <form method="GET" class="flex flex-wrap items-end gap-2">
            <label class="text-sm">Mese<input type="month" name="month" value="{{ $month }}" class="{{ $input }}"></label>
            @if ($seesAll)
                <label class="text-sm">Persona
                    <select name="user_id" class="{{ $input }}">
                        <option value="">Tutti</option>
                        @foreach ($users as $person)<option value="{{ $person->id }}" @selected($userId === $person->id)>{{ $person->name }}</option>@endforeach
                    </select>
                </label>
            @endif
            <button class="rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm font-semibold">Mostra</button>
            @can('attendance.view')<a href="{{ route('attendance.export', ['month' => $month]) }}" class="px-2 py-2 text-sm font-medium text-brand-600">Esporta CSV</a><a href="{{ route('attendance.payroll', ['month' => $month]) }}" class="px-2 py-2 text-sm font-medium text-brand-600">Riepilogo per il consulente del lavoro</a>@endcan
        </form>

        <div class="{{ $card }} text-sm">
            <h2 class="font-semibold text-ink-900">Ore del mese</h2>
            @forelse ($totals as $total)
                <p class="flex justify-between border-t border-ink-100 py-1"><span>{{ $total['name'] }}</span><strong>{{ intdiv($total['minutes'], 60) }} h {{ $total['minutes'] % 60 }} min</strong></p>
            @empty
                <p class="text-ink-500">Nessuna timbratura.</p>
            @endforelse
        </div>

        <ul class="divide-y divide-ink-100 {{ $card }} text-sm">
            @forelse ($rows as $row)
                <li class="py-2">
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="mr-auto"><strong>{{ $row->user->name }}</strong> {{ $row->check_in->toDisplayTimezone()->format('d/m/Y H:i') }} – {{ $row->check_out?->toDisplayTimezone()->format('H:i') ?? 'in corso' }}
                            @if ($row->note)<span class="text-ink-500">· {{ $row->note }}</span>@endif
                            @if ($row->edited_by_id)<span class="zn-badge bg-warning-50 text-warning-700">Corretta</span>@endif</span>
                        @can('attendance.manage')
                            <form method="POST" action="{{ route('attendance.destroy', $row->id) }}" onsubmit="return confirm('Eliminare la timbratura?')">@csrf @method('DELETE')<button class="text-critical-600">Elimina</button></form>
                        @endcan
                    </div>
                    @can('attendance.manage')
                        <details class="mt-1">
                            <summary class="cursor-pointer text-brand-600">Correggi</summary>
                            <form method="POST" action="{{ route('attendance.update', $row->id) }}" class="mt-2 flex flex-wrap items-end gap-2">
                                @csrf @method('PUT')
                                <label>Entrata<input type="datetime-local" name="check_in" required value="{{ $row->check_in->toDisplayTimezone()->format('Y-m-d\TH:i') }}" class="{{ $input }}"></label>
                                <label>Uscita<input type="datetime-local" name="check_out" value="{{ $row->check_out?->toDisplayTimezone()->format('Y-m-d\TH:i') }}" class="{{ $input }}"></label>
                                <label>Nota<input name="note" maxlength="255" value="{{ $row->note }}" class="{{ $input }}"></label>
                                <button class="{{ $primary }}">Salva</button>
                            </form>
                        </details>
                    @endcan
                </li>
            @empty
                <li class="py-4 text-center text-ink-500">Nessuna timbratura in questo mese.</li>
            @endforelse
        </ul>

        @can('attendance.manage')
            <form method="POST" action="{{ route('attendance.store') }}" class="{{ $card }} flex flex-wrap items-end gap-2">
                @csrf
                <h2 class="w-full text-sm font-semibold">Inserisci una timbratura dimenticata</h2>
                <label class="text-sm">Persona<select name="user_id" required class="{{ $input }}">@foreach ($users as $person)<option value="{{ $person->id }}">{{ $person->name }}</option>@endforeach</select></label>
                <label class="text-sm">Entrata<input type="datetime-local" name="check_in" required class="{{ $input }}"></label>
                <label class="text-sm">Uscita<input type="datetime-local" name="check_out" class="{{ $input }}"></label>
                <label class="text-sm">Nota<input name="note" maxlength="255" class="{{ $input }}"></label>
                <button class="{{ $primary }}">Inserisci</button>
            </form>
        @endcan
    </div>
@endsection
