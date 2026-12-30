@extends('layouts.app')

@section('title', 'Punto vendita')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <p class="rounded-xl border border-warning-200 bg-warning-50 p-3 text-sm text-warning-800">La ricevuta stampata qui non è un documento fiscale: lo scontrino va emesso con il registratore telematico.</p>
        <div class="grid gap-3 md:grid-cols-2">
            @foreach ($registers->where('is_active', true) as $register)
                <div class="{{ $card }} text-sm">
                    <h2 class="font-semibold">{{ $register->name }}</h2>
                    @can('pos.sell')
                        @if ($open->has($register->id))
                            <a href="{{ route('pos.sell', $open[$register->id]->id) }}" class="mt-2 inline-block {{ $primary }}">Riprendi la vendita</a>
                        @else
                            <form method="POST" action="{{ route('pos.open', $register->id) }}" class="mt-2 flex flex-wrap items-end gap-2">@csrf
                                <label>Fondo cassa €<input type="number" step="0.01" min="0" name="opening_cash" value="0" required class="{{ $input }}"></label>
                                <button class="{{ $primary }}">Apri cassa</button></form>
                        @endif
                    @endcan
                </div>
            @endforeach
        </div>
        @if ($closed->isNotEmpty())
            <div class="{{ $card }} text-sm"><h2 class="font-semibold">Chiusure</h2>
                @foreach ($closed as $session)
                    @php $difference = bcsub((string) $session->counted_cash, (string) $session->expected_cash, 2); @endphp
                    <p class="flex flex-wrap justify-between gap-2 border-t border-ink-100 py-1"><span>{{ $session->register->name }} · {{ $session->closed_at->toDisplayTimezone()->format('d/m/Y H:i') }}</span>
                        <span>attesi € {{ $session->expected_cash }} · contati € {{ $session->counted_cash }} · <strong @class(['text-critical-700' => bccomp($difference, '0', 2) !== 0])>differenza € {{ $difference }}</strong></span></p>
                @endforeach
            </div>
        @endif
        @can('pos.manage')
            <div class="{{ $card }} space-y-2 text-sm"><h2 class="font-semibold">Casse</h2>
                @foreach ($registers as $register)
                    <form method="POST" action="{{ route('pos.registers.update', $register->id) }}" class="flex flex-wrap items-end gap-2">@csrf @method('PUT') @include('pos::_register')<button class="font-medium text-brand-600">Salva</button></form>
                @endforeach
                <form method="POST" action="{{ route('pos.registers.store') }}" class="flex flex-wrap items-end gap-2 border-t border-ink-100 pt-3">@csrf @include('pos::_register', ['register' => null])<button class="{{ $primary }}">Aggiungi cassa</button></form>
            </div>
        @endcan
    </div>
@endsection
