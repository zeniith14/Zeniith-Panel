@extends('layouts.app')

@section('title', 'Pianificazione')

@section('content')
    @php
        $input = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $days = collect(range(0, 6))->map(fn (int $i) => $monday->copy()->addDays($i));
        $hours = fn ($items): float => round($items->sum(fn ($item) => abs($item['ends_at']->diffInMinutes($item['starts_at']))) / 60, 1);
        $number = fn (float $value): string => rtrim(rtrim(number_format($value, 1, ',', '.'), '0'), ',');
    @endphp
    <div class="space-y-4">
        @can('planning.edit')
            <x-create-panel title="Assegna turni" :open="$errors->any()">
                <form method="POST" action="{{ route('planning.shifts.store') }}" class="grid gap-3 rounded-2xl border border-ink-200 bg-white p-4 md:grid-cols-4">
                    @csrf
                    <label class="text-sm">Persona<select name="user_id" required class="{{ $input }}">@foreach ($users as $user)<option value="{{ $user->id }}" @selected((int) old('user_id') === $user->id)>{{ $user->name }}</option>@endforeach</select></label>
                    <label class="text-sm">Dalle<input type="time" name="from" required value="{{ old('from', '09:00') }}" class="{{ $input }}"></label>
                    <label class="text-sm">Alle<input type="time" name="to" required value="{{ old('to', '18:00') }}" class="{{ $input }}"></label>
                    <label class="text-sm">Nota<input name="note" maxlength="200" value="{{ old('note') }}" class="{{ $input }}"></label>
                    <fieldset class="md:col-span-4">
                        <legend class="text-sm">Giorni</legend>
                        <div class="flex flex-wrap gap-3 text-sm">
                            @foreach ($days as $day)
                                <label class="flex items-center gap-1"><input type="checkbox" name="dates[]" value="{{ $day->toDateString() }}" @checked(in_array($day->toDateString(), old('dates', []), true))> {{ ucfirst($day->locale('it')->translatedFormat('D j')) }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                    <div><button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">Assegna</button></div>
                </form>
            </x-create-panel>
        @endcan

        @if (session('status'))<div role="status" class="rounded-xl border border-success-200 bg-success-50 p-3 text-sm text-success-800">{{ session('status') }}</div>@endif
        @if ($errors->any())<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif

        <div class="flex flex-wrap items-center gap-2 text-sm">
            <a href="{{ route('planning.index', ['week' => $monday->copy()->subWeek()->toDateString()]) }}" class="rounded-xl border border-ink-200 bg-white px-3 py-2">Settimana prima</a>
            <strong class="text-ink-900">{{ $monday->format('d/m') }} - {{ $monday->copy()->addDays(6)->format('d/m/Y') }}</strong>
            <a href="{{ route('planning.index', ['week' => $monday->copy()->addWeek()->toDateString()]) }}" class="rounded-xl border border-ink-200 bg-white px-3 py-2">Settimana dopo</a>
            @can('planning.edit')
                <form method="POST" action="{{ route('planning.copy', ['week' => $monday->toDateString()]) }}" class="ml-auto">
                    @csrf
                    <button class="rounded-xl border border-ink-200 bg-white px-3 py-2 font-semibold">Copia la settimana prima</button>
                </form>
                <form method="POST" action="{{ route('planning.notify', ['week' => $monday->toDateString()]) }}" onsubmit="return confirm('Mandare a ciascuno i suoi turni di questa settimana?')">
                    @csrf
                    <button class="rounded-xl border border-ink-200 bg-white px-3 py-2 font-semibold">Invia i turni per email</button>
                </form>
            @endcan
        </div>

        <form method="GET" class="flex flex-wrap items-end gap-2 rounded-2xl border border-ink-200 bg-white p-4 text-sm">
            <input type="hidden" name="week" value="{{ $monday->toDateString() }}">
            <h2 class="w-full font-semibold text-ink-900">Chi è libero?</h2>
            <label>Giorno<input type="date" name="free_on" required value="{{ $search['free_on'] ?? '' }}" class="{{ $input }}"></label>
            <label>Dalle<input type="time" name="free_from" required value="{{ $search['free_from'] ?? '09:00' }}" class="{{ $input }}"></label>
            <label>Alle<input type="time" name="free_to" required value="{{ $search['free_to'] ?? '10:00' }}" class="{{ $input }}"></label>
            <button class="rounded-xl border border-ink-200 px-4 py-2 font-semibold">Cerca</button>
            @if ($free !== null)
                <p role="status" class="w-full">{{ $free->isEmpty() ? 'Nessuno di turno e libero in quell’orario.' : 'Liberi: '.$free->pluck('name')->implode(', ') }}</p>
            @endif
        </form>

        <div class="overflow-x-auto rounded-2xl border border-ink-200 bg-white">
            <table class="w-full min-w-[860px] table-fixed text-left text-xs">
                <thead class="border-b border-ink-200 bg-ink-50 text-ink-600">
                    <tr>
                        <th scope="col" class="w-40 px-3 py-2">Persona</th>
                        @foreach ($days as $day)<th scope="col" class="px-2 py-2">{{ ucfirst($day->locale('it')->translatedFormat('D j')) }}</th>@endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink-100 align-top">
                    @foreach ($users as $user)
                        @php
                            $mine = $shifts->where('user_id', $user->id);
                            $busy = $entries->where('user_id', $user->id);
                            $planned = $hours($mine);
                            $booked = $hours($busy->reject(fn ($entry) => $entry['absence'] ?? $entry['all_day'] ?? false));
                        @endphp
                        <tr>
                            <th scope="row" class="px-3 py-2 font-medium text-ink-900">{{ $user->name }}
                                <span class="block font-normal tabular-nums {{ $planned > 0 && $booked > $planned ? 'text-danger-600' : 'text-ink-500' }}">{{ $number($booked) }} h impegnate su {{ $number($planned) }}</span></th>
                            @foreach ($days as $day)
                                <td class="space-y-1 px-2 py-2">
                                    @foreach ($mine->filter(fn ($shift) => $shift->starts_at->isSameDay($day)) as $shift)
                                        <div class="rounded-lg bg-brand-50 p-1.5 text-brand-800">
                                            <p class="font-semibold tabular-nums">{{ $shift->starts_at->format('H:i') }}-{{ $shift->ends_at->format('H:i') }}</p>
                                            @if ($shift->note)<p class="break-words">{{ $shift->note }}</p>@endif
                                            @can('planning.edit')
                                                <form method="POST" action="{{ route('planning.shifts.destroy', $shift) }}">
                                                    @csrf @method('DELETE')
                                                    <button class="text-danger-600">Togli</button>
                                                </form>
                                            @endcan
                                        </div>
                                    @endforeach
                                    @foreach ($busy->filter(fn ($entry) => $entry['starts_at']->isSameDay($day)) as $entry)
                                        <div class="rounded-lg border border-ink-200 p-1.5 text-ink-700">
                                            <p class="tabular-nums">{{ ($entry['all_day'] ?? false) ? 'Assente' : $entry['starts_at']->format('H:i').'-'.$entry['ends_at']->format('H:i') }}</p>
                                            @if ($entry['url'])<a href="{{ $entry['url'] }}" class="break-words text-brand-600">{{ $entry['label'] }}</a>@else<p class="break-words">{{ $entry['label'] }}</p>@endif
                                        </div>
                                    @endforeach
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

    </div>
@endsection
