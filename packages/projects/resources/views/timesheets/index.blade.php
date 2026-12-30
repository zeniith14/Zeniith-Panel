@extends('layouts.app')

@section('title', 'Fogli ore')

@section('content')
    @php
        $input = 'rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm';
        $h = fn (float $value): string => $value > 0 ? rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',') : '';
        $query = fn (\Carbon\CarbonInterface $day): array => ['week' => $day->toDateString(), 'user' => $person->id];
        $selected = old('target', $editing ? $editing->project_id.':'.$editing->project_task_id : '');
    @endphp
    <div class="space-y-4">
        @include('projects::timesheets._tabs')

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('timesheets.index', $query($monday->copy()->subWeek())) }}" class="{{ $input }}">Settimana prima</a>
            <p class="text-sm font-semibold text-ink-900">{{ $monday->format('d/m') }} – {{ $monday->copy()->addDays(6)->format('d/m/Y') }}</p>
            <a href="{{ route('timesheets.index', $query($monday->copy()->addWeek())) }}" class="{{ $input }}">Settimana dopo</a>
            @if ($people->count() > 1)
                <form method="GET" class="ml-auto">
                    <input type="hidden" name="week" value="{{ $monday->toDateString() }}">
                    <label class="text-sm">Persona
                        <select name="user" onchange="this.form.submit()" class="{{ $input }}">
                            @foreach ($people as $option)<option value="{{ $option->id }}" @selected($option->id === $person->id)>{{ $option->name }}</option>@endforeach
                        </select>
                    </label>
                    <noscript><button class="{{ $input }}">Mostra</button></noscript>
                </form>
            @endif
        </div>

        <div class="overflow-x-auto rounded-2xl border border-ink-200 bg-white">
            <table class="w-full min-w-[720px] text-sm tabular-nums">
                <thead class="border-b border-ink-200 bg-ink-50 text-xs text-ink-600">
                    <tr>
                        <th scope="col" class="px-3 py-2 text-left">Progetto e attività</th>
                        @foreach ($days as $day)<th scope="col" class="px-2 py-2 text-right {{ $day->isSameDay($today) ? 'text-brand-600' : '' }}">{{ ucfirst($day->locale('it')->isoFormat('dd D')) }}</th>@endforeach
                        <th scope="col" class="px-3 py-2 text-right">Totale</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink-100">
                    @forelse ($rows as $group)
                        <tr>
                            <th scope="row" class="px-3 py-2 text-left font-medium text-ink-900">{{ $group->first()->project->name }}<span class="block text-xs font-normal text-ink-500">{{ $group->first()->task?->title ?? 'Senza attività' }}</span></th>
                            @foreach ($days as $day)<td class="px-2 py-2 text-right">{{ $h((float) $group->filter(fn ($e) => $e->worked_on->isSameDay($day))->sum('hours')) }}</td>@endforeach
                            <td class="px-3 py-2 text-right font-semibold">{{ $h((float) $group->sum('hours')) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="px-3 py-6 text-center text-ink-500">Nessuna ora in questa settimana.</td></tr>
                    @endforelse
                </tbody>
                @if ($entries->isNotEmpty())
                    <tfoot class="border-t border-ink-200 bg-ink-50 font-semibold">
                        <tr>
                            <th scope="row" class="px-3 py-2 text-left">Totale</th>
                            @foreach ($days as $day)<td class="px-2 py-2 text-right">{{ $h((float) $entries->filter(fn ($e) => $e->worked_on->isSameDay($day))->sum('hours')) }}</td>@endforeach
                            <td class="px-3 py-2 text-right">{{ $h((float) $entries->sum('hours')) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>

        @if ($interventions->isNotEmpty())
            <section class="rounded-2xl border border-ink-200 bg-white p-4 text-sm">
                <h2 class="font-semibold text-ink-900">Interventi della settimana: {{ $h((float) $interventions->sum('hours')) }} h</h2>
                <p class="text-xs text-ink-500">Calcolate dall’avvio alla chiusura dell’intervento. Totale con i progetti: {{ $h((float) $interventions->sum('hours') + (float) $entries->sum('hours')) }} h.</p>
                <ul class="mt-2 divide-y divide-ink-100">
                    @foreach ($interventions as $row)
                        <li class="flex flex-wrap justify-between gap-2 py-2">
                            <span>{{ \Illuminate\Support\Carbon::parse($row['date'])->format('d/m') }} · @if ($row['url'])<a href="{{ $row['url'] }}" class="text-brand-600">{{ $row['label'] }}</a>@else{{ $row['label'] }}@endif</span>
                            <span class="font-semibold tabular-nums">{{ $h($row['hours']) }} h</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($timer)
            <section class="flex flex-wrap items-center gap-3 rounded-2xl border border-brand-600 bg-white p-4 text-sm">
                <p class="mr-auto" role="status">Cronometro acceso dalle {{ $timer->started_at->toDisplayTimezone()->format('H:i') }} del {{ $timer->started_at->toDisplayTimezone()->format('d/m') }}: <strong>{{ $timer->project->name }}@if ($timer->task): {{ $timer->task->title }}@endif</strong></p>
                <form method="POST" action="{{ route('timesheets.timer.stop') }}">@csrf<button class="rounded-xl bg-brand-600 px-4 py-2 font-semibold text-white">Ferma e registra</button></form>
                <form method="POST" action="{{ route('timesheets.timer.discard') }}" onsubmit="return confirm('Buttare il tempo di questo cronometro?')">@csrf @method('DELETE')<button class="font-medium text-danger-600">Annulla</button></form>
            </section>
        @elseif (! $editing && $person->id === auth()->id() && $projects->isNotEmpty())
            <form method="POST" action="{{ route('timesheets.timer.start') }}" class="flex flex-wrap items-center gap-2 rounded-2xl border border-ink-200 bg-white p-4 text-sm">
                @csrf
                <h2 class="font-semibold text-ink-900">Cronometro</h2>
                <select name="target" required aria-label="Progetto e attività del cronometro" class="{{ $input }} min-w-64 flex-1">
                    <option value="">Scegli</option>
                    @foreach ($projects as $project)
                        <optgroup label="{{ $project->number }} {{ $project->name }}">
                            <option value="{{ $project->id }}:">{{ $project->name }} (senza attività)</option>
                            @foreach ($project->tasks as $task)<option value="{{ $project->id }}:{{ $task->id }}">{{ $task->title }}</option>@endforeach
                        </optgroup>
                    @endforeach
                </select>
                <input type="text" name="description" maxlength="500" placeholder="Cosa stai facendo" aria-label="Cosa stai facendo" class="{{ $input }} min-w-48 flex-1">
                <button class="rounded-xl border border-ink-200 px-4 py-2 font-semibold">Avvia</button>
            </form>
        @endif

        @if ($editing || $person->id === auth()->id())
            <x-create-panel :title="$editing ? 'Correggi la riga' : 'Registra ore'" :open="$errors->any() || (bool) $editing">
                <form method="POST" action="{{ $editing ? route('timesheets.update', $editing) : route('timesheets.store') }}" class="flex flex-wrap items-end gap-3 rounded-2xl border border-ink-200 bg-white p-4">
                    @csrf
                    @if ($editing) @method('PATCH') @endif
                    <label class="min-w-64 flex-1 text-xs font-medium text-ink-600">Progetto e attività
                        <select name="target" required class="{{ $input }} mt-1 block w-full">
                            <option value="">Scegli</option>
                            @foreach ($projects as $project)
                                <optgroup label="{{ $project->number }} {{ $project->name }}">
                                    <option value="{{ $project->id }}:" @selected($selected === $project->id.':')>{{ $project->name }} (senza attività)</option>
                                    @foreach ($project->tasks as $task)<option value="{{ $project->id }}:{{ $task->id }}" @selected($selected === $project->id.':'.$task->id)>{{ $task->title }}</option>@endforeach
                                </optgroup>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-xs font-medium text-ink-600">Giorno
                        <input type="date" name="worked_on" required value="{{ old('worked_on', $editing?->worked_on->toDateString() ?? $today->toDateString()) }}" class="{{ $input }} mt-1 block">
                    </label>
                    <label class="text-xs font-medium text-ink-600">Ore
                        <input type="number" name="hours" required min="0.25" max="24" step="0.25" value="{{ old('hours', $editing ? (float) $editing->hours : '') }}" class="{{ $input }} mt-1 block w-24">
                    </label>
                    <label class="min-w-48 flex-1 text-xs font-medium text-ink-600">Cosa hai fatto
                        <input type="text" name="description" maxlength="500" value="{{ old('description', $editing?->description) }}" class="{{ $input }} mt-1 block w-full">
                    </label>
                    <label class="flex items-center gap-1.5 py-2 text-sm"><input type="checkbox" name="billable" value="1" @checked(old('billable', $editing?->billable ?? true))> Da fatturare</label>
                    <button class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white">{{ $editing ? 'Salva' : 'Aggiungi' }}</button>
                    @if ($editing)<a href="{{ route('timesheets.index', $query($monday)) }}" class="py-2 text-sm text-ink-600">Annulla</a>@endif
                </form>
            </x-create-panel>
        @endif

        @if ($entries->isNotEmpty())
            <ul class="divide-y divide-ink-100 rounded-2xl border border-ink-200 bg-white px-4 text-sm">
                @foreach ($entries as $entry)
                    <li class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2">
                        <span class="w-14 text-ink-500">{{ $entry->worked_on->format('d/m') }}</span>
                        <span class="min-w-0 flex-1">{{ $entry->project->name }}@if ($entry->task): {{ $entry->task->title }}@endif @if ($entry->description)<span class="text-ink-500">· {{ $entry->description }}</span>@endif</span>
                        <span class="font-semibold tabular-nums">{{ $h((float) $entry->hours) }} h</span>
                        @if ($entry->invoice_id)
                            <span class="zn-badge bg-success-50 text-success-700">Fatturata</span>
                        @elseif ($canChange($entry))
                            <a href="{{ route('timesheets.index', [...$query($monday), 'edit' => $entry->id]) }}" class="font-medium text-brand-600">Correggi</a>
                            <form method="POST" action="{{ route('timesheets.destroy', $entry) }}" onsubmit="return confirm('Eliminare questa riga?')">
                                @csrf @method('DELETE')
                                <button class="font-medium text-danger-600">Elimina</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endsection
