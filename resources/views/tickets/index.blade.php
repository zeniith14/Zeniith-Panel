@extends('layouts.app')

@section('title', 'Tickets')

@section('content')
@php
    $activeState = request()->filled('state_id') ? ($maps['states'][(int) request('state_id')] ?? null) : null;
@endphp
<div class="space-y-4" x-data="{ createOpen: {{ $errors->any() ? 'true' : 'false' }} }">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-light text-ink-800">{{ $activeState ? ucfirst($activeState) : 'Tutti i ticket' }}</h1>
            <p class="text-sm text-ink-500">{{ $tickets->count() }} {{ $tickets->count() === 1 ? 'ticket' : 'ticket' }} · gestiti direttamente dal pannello Zeniith</p>
        </div>
        @can('tickets.create')
            <button type="button" @click="createOpen = true" class="inline-flex items-center gap-1.5 rounded bg-brand-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-brand-700">
                <x-icon name="plus" class="h-4 w-4" />
                Apri ticket
            </button>
        @endcan
    </div>

    @if ($connectionError)
        <div class="border border-warning-200 bg-warning-50 px-4 py-3 text-sm text-warning-800">{{ $connectionError }}</div>
    @endif
    @if ($staleSince)
        <div class="border border-warning-200 bg-warning-50 px-4 py-3 text-sm text-warning-800">Zammad non risponde: dati aggiornati al {{ $staleSince->timezone(config('app.timezone'))->format('d/m/Y H:i') }}.</div>
    @endif
    @if ($errors->any())
        <div class="border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">
            <ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="GET" class="grid gap-2 border border-ink-200 bg-white p-3 md:grid-cols-[minmax(0,2fr)_minmax(0,1.3fr)_minmax(0,1fr)_auto]">
        <input name="search" value="{{ request('search') }}" placeholder="Cerca numero o titolo" class="rounded border border-ink-200 px-3 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
        <select name="customer_id" class="rounded border border-ink-200 bg-white px-3 py-2 text-sm">
            <option value="">Tutti i clienti</option>
            @foreach ($customers as $client)<option value="{{ $client->id }}" @selected((string) request('customer_id') === (string) $client->id)>{{ $client->name }}</option>@endforeach
        </select>
        <select name="state_id" class="rounded border border-ink-200 bg-white px-3 py-2 text-sm">
            <option value="">Tutti gli stati</option>
            @foreach ($metadata['states'] as $state)<option value="{{ $state['id'] }}" @selected((string) request('state_id') === (string) $state['id'])>{{ ucfirst($state['name']) }}</option>@endforeach
        </select>
        <button class="rounded border border-ink-200 bg-white px-4 py-2 text-sm font-medium text-ink-700 hover:bg-ink-50">Filtra</button>
    </form>

    <div class="overflow-hidden border border-ink-200 bg-white">
        {{-- Altezza fissa + scroll qui dentro, non sulla pagina intera:
             con centinaia di ticket (es. le notifiche automatiche di
             backup Proxmox) la pagina diventava lunghissima - richiesto
             esplicitamente uno "scroll a riquadro" invece. --}}
        <div class="max-h-[72vh] overflow-x-auto overflow-y-auto">
            <table class="w-full min-w-[860px] text-left text-sm">
                <thead class="sticky top-0 z-10 border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                    <tr>
                        <th class="px-4 py-2.5">Priorità</th>
                        <th class="px-4 py-2.5">Ticket</th>
                        <th class="px-4 py-2.5">Titolo</th>
                        <th class="px-4 py-2.5">Cliente</th>
                        <th class="px-4 py-2.5">Stato</th>
                        <th class="px-4 py-2.5">Gruppo</th>
                        <th class="px-4 py-2.5">Assegnato a</th>
                        <th class="px-4 py-2.5">Aggiornato</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-ink-100">
                    @forelse ($tickets as $ticket)
                        @php($client = $customersByZammadOrganizationId->get($ticket['organization_id'] ?? ''))
                        <tr @click="window.location.href = '{{ route('tickets.show', $ticket['id']) }}'" class="cursor-pointer hover:bg-brand-50/70">
                            <td class="px-4 py-3"><x-ticket-priority :name="$maps['priorities'][$ticket['priority_id']] ?? 'N/D'" /></td>
                            <td class="px-4 py-3 font-semibold text-brand-700"><a href="{{ route('tickets.show', $ticket['id']) }}">#{{ $ticket['number'] ?? $ticket['id'] }}</a></td>
                            <td class="max-w-md px-4 py-3 font-medium text-ink-900"><span class="line-clamp-2">{{ $ticket['title'] }}</span></td>
                            <td class="px-4 py-3 text-ink-600">{{ $client?->name ?? 'N/D' }}</td>
                            <td class="px-4 py-3"><x-ticket-state-badge :name="$maps['states'][$ticket['state_id']] ?? 'N/D'" /></td>
                            <td class="px-4 py-3 text-ink-600">{{ $maps['groups'][$ticket['group_id'] ?? 0] ?? '—' }}</td>
                            <td class="px-4 py-3 text-ink-600">{{ $maps['users'][$ticket['owner_id'] ?? 0] ?? 'Non assegnato' }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-ink-500">{{ isset($ticket['updated_at']) ? \Illuminate\Support\Carbon::parse($ticket['updated_at'])->diffForHumans() : 'N/D' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-12 text-center text-ink-400">Nessun ticket trovato.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @can('tickets.create')
        <div x-show="createOpen" x-cloak class="fixed inset-0 z-[70] flex items-center justify-center bg-ink-950/60 p-4" @keydown.escape.window="createOpen = false">
            <form method="POST" action="{{ route('tickets.store') }}" class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded bg-white shadow-2xl" @click.outside="createOpen = false">
                @csrf
                <div class="border-b border-ink-200 px-6 py-4"><h2 class="text-lg font-light text-ink-800">Apri un nuovo ticket</h2><p class="mt-1 text-sm text-ink-500">Il ticket viene creato subito su Zammad.</p></div>
                <div class="grid gap-4 p-6 md:grid-cols-2">
                    <div><label class="mb-1.5 block text-sm font-medium">Cliente</label><select name="customer_id" class="w-full rounded border border-ink-200 bg-white px-3 py-2 text-sm"><option value="">Nessuno / non registrato</option>@foreach ($customers as $client)<option value="{{ $client->id }}" @selected((string) old('customer_id', request('customer_id')) === (string) $client->id)>{{ $client->name }}{{ $client->email ? '' : ' - email mancante' }}</option>@endforeach</select></div>
                    <div><label class="mb-1.5 block text-sm font-medium">Email (se il cliente non è registrato)</label><input type="email" name="customer_email" value="{{ old('customer_email') }}" maxlength="255" placeholder="nome@esempio.it" class="w-full rounded border border-ink-200 px-3 py-2 text-sm"></div>
                    <div class="md:col-span-2"><label class="mb-1.5 block text-sm font-medium">Titolo</label><input name="title" value="{{ old('title') }}" required maxlength="255" class="w-full rounded border border-ink-200 px-3 py-2 text-sm"></div>
                    <div><label class="mb-1.5 block text-sm font-medium">Gruppo</label><select name="group" required class="w-full rounded border border-ink-200 bg-white px-3 py-2 text-sm">@foreach ($metadata['groups'] as $group)<option value="{{ $group['name'] }}" @selected(old('group') === $group['name'])>{{ $group['name'] }}</option>@endforeach</select></div>
                    <div><label class="mb-1.5 block text-sm font-medium">Priorità</label><select name="priority" required class="w-full rounded border border-ink-200 bg-white px-3 py-2 text-sm">@foreach ($metadata['priorities'] as $priority)<option value="{{ $priority['name'] }}" @selected(old('priority', '2 normal') === $priority['name'])>{{ ucfirst($priority['name']) }}</option>@endforeach</select></div>
                    <div class="md:col-span-2"><label class="mb-1.5 block text-sm font-medium">Descrizione</label><textarea name="body" rows="7" required maxlength="20000" class="w-full rounded border border-ink-200 px-3 py-2 text-sm">{{ old('body') }}</textarea></div>
                    <label class="flex items-center gap-2 text-sm text-ink-700 md:col-span-2"><input type="checkbox" name="internal" value="1" @checked(old('internal')) class="rounded border-ink-300"> Nota interna, non visibile al cliente</label>
                </div>
                <div class="flex justify-end gap-3 border-t border-ink-200 bg-ink-50 px-6 py-3"><button type="button" @click="createOpen = false" class="px-4 py-2 text-sm font-medium text-ink-600">Annulla</button><button class="rounded bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">Crea ticket</button></div>
            </form>
        </div>
    @endcan
</div>
@endsection
