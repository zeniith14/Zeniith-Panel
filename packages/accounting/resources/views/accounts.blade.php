@extends('layouts.app')

@section('title', 'Piano dei conti')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        @include('accounting::_nav')
        <div class="{{ $card }} space-y-2 text-sm">
            @foreach ($accounts as $account)
                @can('accounting.configure')
                    <form method="POST" action="{{ route('accounting.accounts.update', $account->id) }}" class="flex flex-wrap items-center gap-2">@csrf @method('PUT') @include('accounting::_account')<button class="font-medium text-brand-600">Salva</button><a class="text-ink-500" href="{{ route('accounting.ledger', $account->id) }}">Mastrino</a></form>
                @else
                    <p><a class="text-brand-600" href="{{ route('accounting.ledger', $account->id) }}">{{ $account->code }} {{ $account->name }}</a></p>
                @endcan
            @endforeach
            @can('accounting.configure')
                <form method="POST" action="{{ route('accounting.accounts.store') }}" class="flex flex-wrap items-center gap-2 border-t border-ink-100 pt-3">@csrf @include('accounting::_account', ['account' => null])<button class="{{ $primary }}">Aggiungi conto</button></form>
            @endcan
        </div>
        @can('accounting.configure')
            <form method="POST" action="{{ route('accounting.lock') }}" class="{{ $card }} flex flex-wrap items-end gap-2 text-sm" onsubmit="return confirm('Chiudere il periodo? Non si potrà più registrare prima di questa data.')">
                @csrf
                <label>Chiudi le registrazioni fino al<input type="date" name="locked_until" required class="{{ $input }}"></label>
                <button class="rounded-xl border border-ink-200 px-3 py-2 font-semibold">Chiudi periodo</button>
                @if ($lockedUntil)<span class="text-ink-500">Chiuso fino al {{ \Illuminate\Support\Carbon::parse($lockedUntil)->format('d/m/Y') }}</span>@endif
            </form>
        @endcan
    </div>
@endsection
