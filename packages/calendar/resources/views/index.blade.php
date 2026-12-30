@extends('layouts.app')

@section('title', 'Calendario')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $card = 'rounded-2xl border border-ink-200 bg-white p-4';
        $primary = 'rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white';
    @endphp
    <div class="space-y-4">
        @if ($errors->any())<div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 p-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

        <x-create-panel title="Nuovo impegno" :open="$errors->any()">
            <form method="POST" action="{{ route('calendar.store') }}" class="grid gap-2 {{ $card }} text-sm md:grid-cols-2">
                @csrf
                @include('calendar::_form', ['event' => null])
                <div><button class="{{ $primary }}">Aggiungi</button></div>
            </form>
        </x-create-panel>

        <div class="flex flex-wrap items-center gap-3 text-sm">
            <a class="text-brand-600" href="{{ route('calendar.index', ['week' => $week->copy()->subWeek()->toDateString(), 'user_id' => $person->id]) }}">← Settimana prima</a>
            <strong>{{ $week->format('d/m') }} – {{ $week->copy()->endOfWeek()->format('d/m/Y') }}</strong>
            <a class="text-brand-600" href="{{ route('calendar.index', ['week' => $week->copy()->addWeek()->toDateString(), 'user_id' => $person->id]) }}">Settimana dopo →</a>
            @if ($team)
                <form method="GET" class="ml-auto"><input type="hidden" name="week" value="{{ $week->toDateString() }}"><select name="user_id" aria-label="Agenda di" class="{{ $input }}" onchange="this.form.submit()">@foreach ($users as $user)<option value="{{ $user->id }}" @selected($user->id === $person->id)>{{ $user->name }}</option>@endforeach</select></form>
            @endif
        </div>
        <div class="grid gap-2 md:grid-cols-7">
            @foreach ($days as $day)
                <section @class(['rounded-2xl border bg-white p-2 text-sm', 'border-brand-600' => $day->isSameDay($today), 'border-ink-200' => ! $day->isSameDay($today)])>
                    <h2 class="font-semibold">{{ $day->locale('it')->isoFormat('ddd D') }}</h2>
                    @foreach ($entries->filter(fn ($entry) => $entry['starts_at']->toDateString() <= $day->toDateString() && $entry['ends_at']->toDateString() >= $day->toDateString()) as $entry)
                        <p class="mt-1 rounded-lg bg-ink-100 p-1">@unless ($entry['all_day'] ?? false)<span class="text-ink-500">{{ $entry['starts_at']->format('H:i') }}</span>@endunless
                            @if ($entry['url'])<a class="text-brand-600" href="{{ $entry['url'] }}">{{ $entry['label'] }}</a>@else{{ $entry['label'] }}@endif</p>
                    @endforeach
                </section>
            @endforeach
        </div>
        @if ($own->isNotEmpty())
            <div class="{{ $card }} text-sm"><h2 class="font-semibold">I miei impegni da questa settimana</h2>
                @foreach ($own as $event)
                    <details class="border-t border-ink-100 py-1"><summary class="cursor-pointer">{{ $event->starts_at->format('d/m H:i') }} · {{ $event->title }}</summary>
                        <form method="POST" action="{{ route('calendar.update', $event->id) }}" class="mt-2 grid gap-2 md:grid-cols-2">@csrf @method('PUT') @include('calendar::_form')<div><button class="{{ $primary }}">Salva</button></div></form>
                        <form method="POST" action="{{ route('calendar.destroy', $event->id) }}" onsubmit="return confirm('Eliminare l’impegno?')">@csrf @method('DELETE')<button class="mt-1 text-critical-600">Elimina</button></form>
                    </details>
                @endforeach
            </div>
        @endif
    </div>
@endsection
