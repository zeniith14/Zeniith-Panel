@extends('layouts.app')

@section('title', 'Email automatiche')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @include('marketing::partials.nav')
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <p class="text-sm text-ink-600">Una serie di email che parte da sola quando qualcuno si iscrive a una lista. Scrivi {nome} dove vuoi il nome.</p>
        @foreach ($automations as $automation)
            <div class="{{ $card }} space-y-2 text-sm">
                <div class="flex flex-wrap items-center gap-3"><p class="mr-auto"><strong>{{ $automation->name }}</strong> · {{ $automation->list->name }} <span class="zn-badge bg-ink-100 text-ink-600">{{ $automation->active_since ? 'Accesa' : 'Spenta' }}</span></p>
                    @can('marketing.send')<form method="POST" action="{{ route('marketing.automations.toggle', $automation->id) }}">@csrf<button class="font-medium text-brand-600">{{ $automation->active_since ? 'Spegni' : 'Accendi' }}</button></form>@endcan</div>
                @foreach ($automation->steps as $step)<p class="border-t border-ink-100 py-1">Dopo {{ $step->delay_days }} giorni · {{ $step->subject }}</p>@endforeach
                @can('marketing.send')
                    <form method="POST" action="{{ route('marketing.automations.steps.store', $automation->id) }}" class="space-y-2 border-t border-ink-100 pt-2">@csrf
                        <div class="flex flex-wrap gap-2"><label>Dopo giorni<input type="number" name="delay_days" min="0" max="365" value="0" required class="{{ $input }}"></label><label class="grow">Oggetto<input name="subject" required maxlength="200" class="{{ $input }}"></label></div>
                        <label class="block">Testo<textarea name="body" rows="3" required class="{{ $input }}"></textarea></label>
                        <button class="rounded-xl border border-ink-200 px-3 py-2 font-semibold">Aggiungi email</button></form>
                @endcan
            </div>
        @endforeach
        @can('marketing.send')
            <form method="POST" action="{{ route('marketing.automations.store') }}" class="{{ $card }} flex flex-wrap items-end gap-2 text-sm">@csrf
                <label>Nome<input name="name" required maxlength="150" class="{{ $input }}"></label>
                <label>Lista<select name="list_id" required class="{{ $input }}">@foreach ($lists as $list)<option value="{{ $list->id }}">{{ $list->name }}</option>@endforeach</select></label>
                <button class="{{ $primary }}" @disabled($lists->isEmpty())>Nuova sequenza</button></form>
        @endcan
    </div>
@endsection
