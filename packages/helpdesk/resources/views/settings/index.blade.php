@extends('layouts.app')

@section('title', 'Configurazione ticket')

@php
    $inputClass = 'w-full rounded-lg border border-ink-200 bg-white px-2.5 py-1.5 text-sm text-ink-800 focus:border-brand-500 focus:outline-2 focus:outline-brand-200';
    $labelClass = 'mb-1 block text-xs font-medium text-ink-600';
    $focus = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-500';
    $primaryClass = "rounded-lg bg-brand-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-700 {$focus}";
    $secondaryClass = "rounded-lg border border-ink-200 bg-white px-3 py-1.5 text-sm font-semibold text-ink-700 hover:bg-ink-50 {$focus}";
    $dangerClass = "rounded-lg px-2 py-1.5 text-sm font-medium text-critical-600 hover:bg-critical-50 {$focus}";
    $boxClass = 'scroll-mt-4 rounded-xl border border-ink-200 bg-white p-5';
    $styles = compact('inputClass', 'labelClass', 'primaryClass', 'secondaryClass', 'dangerClass');
    $hours = fn (?int $minutes): string => $minutes === null ? '' : (string) round($minutes / 60, 2);
    $categories = \Modules\Helpdesk\Models\Stage::CATEGORIES;
@endphp

@section('content')
    <div class="mx-auto max-w-4xl space-y-5">
        <nav aria-label="Sezioni" class="flex flex-wrap gap-x-4 gap-y-1 text-sm font-medium text-brand-600">
            @foreach (['teams' => 'Team', 'mailbox' => 'Casella email', 'stages' => 'Stati', 'types' => 'Tipologie', 'sla' => 'SLA'] as $anchor => $label)
                <a href="#{{ $anchor }}" class="hover:underline {{ $focus }}">{{ $label }}</a>
            @endforeach
        </nav>

        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">
                @foreach (array_unique($errors->all()) as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <section id="teams" class="{{ $boxClass }}">
            <h2 class="text-base font-semibold text-ink-900">Team</h2>
            <p class="mt-0.5 text-sm text-ink-600">Le scadenze contano solo le ore di lavoro del team. I ticket senza un team indicato vanno al primo attivo.</p>
            <div class="mt-3 divide-y divide-ink-100 border-y border-ink-100">
                @foreach ($teams as $team)
                    <details class="group py-2">
                        <summary class="flex cursor-pointer items-center justify-between gap-3 text-sm {{ $focus }}">
                            <span class="flex items-center gap-1.5 font-medium text-ink-900"><x-icon name="chevron-down" class="h-3.5 w-3.5 -rotate-90 text-ink-500 transition-transform duration-150 group-open:rotate-0 motion-reduce:transition-none" />{{ $team->name }}{{ $team->is_active ? '' : ' (disattivato)' }}</span>
                            <span class="text-xs text-ink-600">{{ trans_choice('{0} nessun componente|{1} 1 componente|[2,*] :count componenti', $team->members->count()) }}, {{ $team->tickets_count }} ticket</span>
                        </summary>
                        <div class="pb-2 pt-4">
                            @include('helpdesk::settings.team-form', ['team' => $team, ...$styles])
                            @if ($team->tickets_count === 0)
                                <form method="POST" action="{{ route('settings.helpdesk.teams.destroy', $team) }}" onsubmit="return confirm('Eliminare il team?')" class="mt-2">
                                    @csrf @method('DELETE')
                                    <button class="{{ $dangerClass }}">Elimina team</button>
                                </form>
                            @endif
                        </div>
                    </details>
                @endforeach
            </div>
            <details class="mt-3">
                <summary class="cursor-pointer text-sm font-medium text-brand-600 {{ $focus }}">Nuovo team</summary>
                <div class="pt-4">@include('helpdesk::settings.team-form', ['team' => null, ...$styles])</div>
            </details>
        </section>

        @if ($ratings->isNotEmpty())
            <section id="ratings" class="{{ $boxClass }}">
                <h2 class="text-base font-semibold text-ink-900">Soddisfazione, ultimi 90 giorni</h2>
                <ul class="mt-2 divide-y divide-ink-100 text-sm">
                    @foreach ($ratings as $teamId => $rows)
                        @php $byRating = $rows->pluck('total', 'rating'); @endphp
                        <li class="flex flex-wrap justify-between gap-2 py-2">
                            <span class="font-medium text-ink-900">{{ $teams->firstWhere('id', $teamId)?->name ?? 'Senza team' }}</span>
                            <span class="tabular-nums text-ink-600">@foreach (array_reverse(\Modules\Helpdesk\Models\Ticket::RATINGS, true) as $value => $label){{ $label }}: {{ (int) $byRating->get($value, 0) }}@if (! $loop->last) · @endif @endforeach</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section id="mailbox" class="{{ $boxClass }}">
            <h2 class="text-base font-semibold text-ink-900">Casella email</h2>
            <p class="mt-0.5 text-sm text-ink-600">
                Ogni nuova email diventa un ticket del team, le risposte dei clienti tornano nel ticket giusto. La casella viene letta ogni minuto via IMAP e i messaggi restano dove sono.
                Se il gestore usa la verifica in due passaggi serve una password per le app. Le caselle Microsoft 365 non accettano più l’accesso con password.
            </p>
            <div class="mt-3 divide-y divide-ink-100 border-y border-ink-100">
                @foreach ($teams as $team)
                    @php
                        $mailbox = $team->mailbox;
                        $isOld = old('mailbox_team') === (string) $team->id;
                        $value = fn (string $field, mixed $default = null): mixed => $isOld ? old($field) : ($mailbox?->$field ?? $default);
                    @endphp
                    <details class="group py-2" @if ($isOld || $mailbox?->last_error) open @endif>
                        <summary class="flex cursor-pointer items-center justify-between gap-3 text-sm {{ $focus }}">
                            <span class="flex items-center gap-1.5 font-medium text-ink-900"><x-icon name="chevron-down" class="h-3.5 w-3.5 -rotate-90 text-ink-500 transition-transform duration-150 group-open:rotate-0 motion-reduce:transition-none" />{{ $team->name }}</span>
                            <span class="text-xs text-ink-600">
                                @if ($mailbox === null)
                                    Nessuna casella
                                @else
                                    {{ $mailbox->address }}{{ $mailbox->is_active ? ', letta '.($mailbox->checked_at?->locale('it')->diffForHumans() ?? 'tra poco') : ', in pausa' }}
                                @endif
                            </span>
                        </summary>
                        @if ($mailbox?->last_error)
                            <p class="mt-2 rounded-lg bg-critical-50 px-3 py-2 text-sm text-critical-700">Ultima lettura non riuscita: {{ $mailbox->last_error }}</p>
                        @endif
                        <form method="POST" action="{{ route('settings.helpdesk.mailbox.update', $team) }}" class="grid gap-4 pb-2 pt-4 sm:grid-cols-2">
                            @csrf @method('PUT')
                            <input type="hidden" name="mailbox_team" value="{{ $team->id }}">
                            <label class="block"><span class="{{ $labelClass }}">Indirizzo</span><input type="email" name="address" required value="{{ $value('address') }}" placeholder="assistenza@example.com" class="{{ $inputClass }}"></label>
                            <label class="block"><span class="{{ $labelClass }}">Server IMAP</span><input name="host" required value="{{ $value('host') }}" placeholder="imap.example.com" class="{{ $inputClass }}"></label>
                            <label class="block">
                                <span class="{{ $labelClass }}">Protezione</span>
                                <select name="encryption" class="{{ $inputClass }}">
                                    @foreach (\Modules\Helpdesk\Models\Mailbox::ENCRYPTIONS as $id => $label)
                                        <option value="{{ $id }}" @selected($value('encryption', 'ssl') === $id)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="block"><span class="{{ $labelClass }}">Porta</span><input type="number" name="port" required min="1" max="65535" value="{{ $value('port', 993) }}" class="{{ $inputClass }}"></label>
                            <label class="block"><span class="{{ $labelClass }}">Nome utente</span><input name="username" required autocomplete="off" value="{{ $value('username') }}" class="{{ $inputClass }}"></label>
                            <label class="block"><span class="{{ $labelClass }}">Password{{ $mailbox ? ' (vuota: resta quella salvata)' : '' }}</span><input type="password" name="password" autocomplete="new-password" @required($mailbox === null) class="{{ $inputClass }}"></label>
                            <div class="flex items-center justify-between gap-3 sm:col-span-2">
                                <label class="flex items-center gap-1.5 text-sm text-ink-800"><input type="checkbox" name="is_active" value="1" @checked($value('is_active', true))> Leggi la casella</label>
                                <button class="{{ $primaryClass }}">Prova e salva</button>
                            </div>
                        </form>
                        @if ($mailbox)
                            <form method="POST" action="{{ route('settings.helpdesk.mailbox.destroy', $team) }}" onsubmit="return confirm('Scollegare la casella?')">
                                @csrf @method('DELETE')
                                <button class="{{ $dangerClass }}">Scollega casella</button>
                            </form>
                        @endif
                    </details>
                @endforeach
            </div>
        </section>

        <section id="stages" class="{{ $boxClass }}">
            <h2 class="text-base font-semibold text-ink-900">Stati</h2>
            <p class="mt-0.5 text-sm text-ink-600">Sono le colonne della board, in quest’ordine. Il significato dice al pannello quando fermare le scadenze e quando il ticket è chiuso.</p>
            <ul class="mt-3 divide-y divide-ink-100 border-y border-ink-100">
                @foreach ($stages as $stage)
                    <li class="flex flex-wrap items-center gap-2 py-2">
                        <form method="POST" action="{{ route('settings.helpdesk.stages.move', $stage) }}" class="flex">
                            @csrf @method('PATCH')
                            <button name="direction" value="up" aria-label="Sposta su {{ $stage->name }}" @disabled($loop->first) class="rounded px-1.5 py-1 text-ink-600 hover:bg-ink-100 disabled:opacity-30 {{ $focus }}">↑</button>
                            <button name="direction" value="down" aria-label="Sposta giù {{ $stage->name }}" @disabled($loop->last) class="rounded px-1.5 py-1 text-ink-600 hover:bg-ink-100 disabled:opacity-30 {{ $focus }}">↓</button>
                        </form>
                        <form method="POST" action="{{ route('settings.helpdesk.stages.update', $stage) }}" class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
                            @csrf @method('PUT')
                            <input name="name" aria-label="Nome dello stato" required maxlength="60" value="{{ $stage->name }}" class="{{ $inputClass }} min-w-40 flex-1">
                            <select name="category" aria-label="Significato di {{ $stage->name }}" class="{{ $inputClass }} sm:w-56">
                                @foreach ($categories as $id => $label)
                                    <option value="{{ $id }}" @selected($stage->category === $id)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <button class="{{ $secondaryClass }}">Salva</button>
                        </form>
                        <form method="POST" action="{{ route('settings.helpdesk.stages.destroy', $stage) }}" onsubmit="return confirm('Eliminare lo stato?')">
                            @csrf @method('DELETE')
                            <button aria-label="Elimina {{ $stage->name }}" @disabled($stage->tickets_count > 0) title="{{ $stage->tickets_count > 0 ? "Contiene {$stage->tickets_count} ticket" : '' }}" class="{{ $dangerClass }} disabled:pointer-events-none disabled:opacity-30">Elimina</button>
                        </form>
                    </li>
                @endforeach
            </ul>
            <form method="POST" action="{{ route('settings.helpdesk.stages.store') }}" class="mt-3 flex flex-wrap items-end gap-2">
                @csrf
                <label class="min-w-40 flex-1"><span class="{{ $labelClass }}">Nuovo stato</span><input name="name" required maxlength="60" class="{{ $inputClass }}"></label>
                <label class="sm:w-56">
                    <span class="{{ $labelClass }}">Significato</span>
                    <select name="category" class="{{ $inputClass }}">
                        @foreach ($categories as $id => $label)
                            <option value="{{ $id }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="{{ $primaryClass }}">Aggiungi</button>
            </form>
        </section>

        <section id="types" class="{{ $boxClass }}">
            <h2 class="text-base font-semibold text-ink-900">Tipologie</h2>
            <ul class="mt-3 divide-y divide-ink-100 border-y border-ink-100">
                @forelse ($types as $type)
                    <li class="flex items-center gap-2 py-2">
                        <form method="POST" action="{{ route('settings.helpdesk.types.update', $type) }}" class="flex min-w-0 flex-1 gap-2">
                            @csrf @method('PUT')
                            <input name="name" aria-label="Nome della tipologia" required maxlength="60" value="{{ $type->name }}" class="{{ $inputClass }}">
                            <button class="{{ $secondaryClass }}">Salva</button>
                        </form>
                        <form method="POST" action="{{ route('settings.helpdesk.types.destroy', $type) }}" onsubmit="return confirm('Eliminare la tipologia? I ticket restano, senza tipologia.')">
                            @csrf @method('DELETE')
                            <button aria-label="Elimina {{ $type->name }}" class="{{ $dangerClass }}">Elimina</button>
                        </form>
                    </li>
                @empty
                    <li class="py-2 text-sm text-ink-600">Nessuna tipologia.</li>
                @endforelse
            </ul>
            <form method="POST" action="{{ route('settings.helpdesk.types.store') }}" class="mt-3 flex items-end gap-2">
                @csrf
                <label class="flex-1"><span class="{{ $labelClass }}">Nuova tipologia</span><input name="name" required maxlength="60" class="{{ $inputClass }}"></label>
                <button class="{{ $primaryClass }}">Aggiungi</button>
            </form>
        </section>

        <section id="sla" class="{{ $boxClass }}">
            <h2 class="text-base font-semibold text-ink-900">SLA</h2>
            <p class="mt-0.5 text-sm text-ink-600">Ore lavorative entro cui rispondere e risolvere. I tempi di un team valgono al posto di quelli generali. Una riga vuota non dà scadenze proprie.</p>
            <div class="mt-3 divide-y divide-ink-100 border-y border-ink-100">
                @foreach ([null, ...$teams] as $team)
                    @php $rules = ($policies[(string) $team?->id] ?? collect())->keyBy('priority'); @endphp
                    <details class="group py-2" @if ($team === null) open @endif>
                        <summary class="flex cursor-pointer items-center justify-between gap-3 text-sm {{ $focus }}">
                            <span class="flex items-center gap-1.5 font-medium text-ink-900"><x-icon name="chevron-down" class="h-3.5 w-3.5 -rotate-90 text-ink-500 transition-transform duration-150 group-open:rotate-0 motion-reduce:transition-none" />{{ $team->name ?? 'Tempi generali' }}</span>
                            <span class="text-xs text-ink-600">{{ $team === null ? 'Per tutti i team' : ($rules->isEmpty() ? 'Usa i tempi generali' : 'Tempi propri') }}</span>
                        </summary>
                        <form method="POST" action="{{ route('settings.helpdesk.sla.update') }}" class="pb-2 pt-3">
                            @csrf @method('PUT')
                            <input type="hidden" name="team_id" value="{{ $team?->id }}">
                            <table class="w-full max-w-lg text-sm">
                                <thead class="text-left text-xs text-ink-600"><tr><th scope="col" class="pb-1 font-medium">Priorità</th><th scope="col" class="pb-1 font-medium">Prima risposta (ore)</th><th scope="col" class="pb-1 font-medium">Risoluzione (ore)</th></tr></thead>
                                <tbody>
                                    @foreach (array_reverse(\Modules\Helpdesk\Models\Ticket::PRIORITIES) as $priority => $label)
                                        <tr>
                                            <th scope="row" class="py-1 pr-3 text-left font-medium text-ink-800">{{ $label }}</th>
                                            <td class="py-1 pr-3"><input type="number" step="0.25" min="0.25" max="1000" name="policies[{{ $priority }}][first_response]" aria-label="Prima risposta, priorità {{ $label }}" value="{{ $hours($rules->get($priority)?->first_response_minutes) }}" class="{{ $inputClass }}"></td>
                                            <td class="py-1"><input type="number" step="0.25" min="0.25" max="1000" name="policies[{{ $priority }}][resolution]" aria-label="Risoluzione, priorità {{ $label }}" value="{{ $hours($rules->get($priority)?->resolution_minutes) }}" class="{{ $inputClass }}"></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            <button class="{{ $primaryClass }} mt-3">Salva tempi</button>
                        </form>
                    </details>
                @endforeach
            </div>
        </section>
    </div>
@endsection
