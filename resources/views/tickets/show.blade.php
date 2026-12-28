@extends('layouts.app')

@section('title', 'Ticket #'.($ticket['number'] ?? $ticket['id']))

@section('content')
@php
    $stateName = $maps['states'][$ticket['state_id']] ?? 'N/D';
    $priorityName = $maps['priorities'][$ticket['priority_id']] ?? 'N/D';
@endphp
<div class="space-y-4">
    <div class="flex flex-wrap items-start justify-between gap-3 border border-ink-200 bg-white px-5 py-4">
        <div class="min-w-0">
            <a href="{{ route('tickets.index') }}" class="text-xs font-medium text-brand-600 hover:underline">← Torna ai ticket</a>
            <h1 class="mt-1 text-xl font-light text-ink-800">{{ $ticket['title'] }}</h1>
            <p class="mt-0.5 text-sm text-ink-500">#{{ $ticket['number'] ?? $ticket['id'] }} · {{ $customer?->name ?? 'Cliente non collegato' }}@if (isset($ticket['created_at'])) · creato il {{ \Illuminate\Support\Carbon::parse($ticket['created_at'])->format('d/m/Y H:i') }}@endif</p>
        </div>
        <div class="flex items-center gap-3">
            <x-ticket-priority :name="$priorityName" />
            <x-ticket-state-badge :name="$stateName" />
        </div>
    </div>

    @if ($errors->any())<div class="border border-critical-200 bg-critical-50 px-5 py-4 text-sm text-critical-700"><ul class="list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <div class="grid gap-4 lg:grid-cols-[240px_minmax(0,1fr)] xl:grid-cols-[240px_minmax(0,1fr)_280px]">
        {{-- Sinistra: cliente e riepilogo --}}
        <aside class="space-y-4">
            <div class="border border-ink-200 bg-white p-4">
                <h2 class="text-xs font-semibold uppercase tracking-wide text-ink-700">Cliente</h2>
                @if ($customer)
                    <div class="mt-3 flex items-center gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand-500 text-sm font-semibold text-white">{{ strtoupper(mb_substr($customer->name, 0, 2)) }}</span>
                        <div class="min-w-0">
                            @can('clients.view')
                                <a href="{{ route('clients.show', $customer) }}" class="block truncate text-sm font-semibold text-brand-600 hover:underline">{{ $customer->name }}</a>
                            @else
                                <span class="block truncate text-sm font-semibold text-ink-800">{{ $customer->name }}</span>
                            @endcan
                        </div>
                    </div>
                    <dl class="mt-3 space-y-2 text-sm">
                        @if ($customer->email)<div><dt class="text-xs text-ink-400">Email</dt><dd class="truncate text-ink-800">{{ $customer->email }}</dd></div>@endif
                        @if ($customer->phone)<div><dt class="text-xs text-ink-400">Telefono</dt><dd class="text-ink-800">{{ $customer->phone }}</dd></div>@endif
                    </dl>
                @else
                    <p class="mt-3 text-sm text-ink-500">Cliente non collegato al gestionale.</p>
                @endif
            </div>

            <div class="border border-ink-200 bg-white p-4">
                <h2 class="text-xs font-semibold uppercase tracking-wide text-ink-700">Riepilogo</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-ink-500">Numero</dt><dd class="font-medium text-ink-800">#{{ $ticket['number'] ?? $ticket['id'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-500">Gruppo</dt><dd class="truncate text-ink-800">{{ $maps['groups'][$ticket['group_id'] ?? 0] ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-500">Assegnato</dt><dd class="truncate text-ink-800">{{ $maps['users'][$ticket['owner_id'] ?? 0] ?? 'Non assegnato' }}</dd></div>
                    @if (isset($ticket['created_at']))<div class="flex justify-between gap-3"><dt class="text-ink-500">Creato</dt><dd class="text-ink-800">{{ \Illuminate\Support\Carbon::parse($ticket['created_at'])->format('d/m/Y H:i') }}</dd></div>@endif
                    @if (isset($ticket['updated_at']))<div class="flex justify-between gap-3"><dt class="text-ink-500">Aggiornato</dt><dd class="text-ink-800">{{ \Illuminate\Support\Carbon::parse($ticket['updated_at'])->format('d/m/Y H:i') }}</dd></div>@endif
                </dl>
            </div>
        </aside>

        {{-- Centro: conversazione e risposta --}}
        <section class="min-w-0 space-y-3">
            @forelse ($articles as $article)
                @php($author = $article['created_by'] ?? $article['from'] ?? 'Operatore')
                @php($isInternal = (bool) ($article['internal'] ?? false))
                <article class="flex gap-3 border {{ $isInternal ? 'border-warning-200 bg-warning-50/60' : 'border-ink-200 bg-white' }} p-4">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-500 text-xs font-semibold text-white">{{ strtoupper(mb_substr(preg_replace('/[^\p{L}\p{N}]/u', '', (string) $author) ?: '?', 0, 2)) }}</span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-ink-500">
                            <span class="text-sm font-semibold text-ink-800">{{ $author }}@if ($isInternal) <span class="zn-badge ml-1 bg-warning-100 text-warning-800">Nota interna</span>@endif</span>
                            <span>{{ isset($article['created_at']) ? \Illuminate\Support\Carbon::parse($article['created_at'])->translatedFormat('d/m/Y H:i') : '' }}</span>
                        </div>
                        <div class="mt-2 whitespace-pre-wrap text-sm leading-6 text-ink-800">{!! nl2br(e(strip_tags((string) ($article['body'] ?? '')))) !!}</div>
                        @if (filled($article['time_unit'] ?? null))<p class="mt-2 text-xs font-medium text-ink-500">Tempo registrato: {{ $article['time_unit'] }} minuti</p>@endif
                    </div>
                </article>
            @empty
                <div class="border border-dashed border-ink-200 bg-white p-10 text-center text-sm text-ink-400">Nessun messaggio disponibile.</div>
            @endforelse

            @can('tickets.reply')
                <form method="POST" action="{{ route('tickets.articles.store', $ticket['id']) }}" x-data="{ internal: {{ old('internal') ? 'true' : 'false' }} }" class="border bg-white" :class="internal ? 'border-warning-300' : 'border-ink-200'">
                    @csrf
                    <input type="hidden" name="internal" value="1" :disabled="!internal">
                    <div class="flex border-b" :class="internal ? 'border-warning-200 bg-warning-50/60' : 'border-ink-200 bg-ink-50'">
                        <button type="button" @click="internal = false" :class="!internal ? 'border-b-2 border-brand-600 bg-white font-medium text-brand-700' : 'text-ink-500 hover:text-ink-800'" class="px-4 py-2.5 text-sm">Rispondi al cliente</button>
                        <button type="button" @click="internal = true" :class="internal ? 'border-b-2 border-warning-500 bg-white font-medium text-warning-700' : 'text-ink-500 hover:text-ink-800'" class="px-4 py-2.5 text-sm">Nota interna</button>
                    </div>
                    <div class="p-4">
                        <textarea name="body" rows="6" required maxlength="20000" class="w-full rounded border border-ink-200 px-3 py-2 text-sm focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60" placeholder="Scrivi l'aggiornamento...">{{ old('body') }}</textarea>
                        <p class="mt-2 text-xs text-ink-500" x-show="!internal">La risposta viene inviata via email al contatto del ticket.</p>
                        <p class="mt-2 text-xs text-warning-700" x-show="internal" x-cloak>Nota visibile solo agli operatori, non viene inviata al cliente.</p>
                        <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                            <label class="flex items-center gap-2 text-sm text-ink-600">Minuti <input type="number" name="time_unit" min="0" max="1440" step="0.1" class="w-24 rounded border border-ink-200 px-2 py-1.5"></label>
                            <button class="rounded bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700" x-text="internal ? 'Salva nota' : 'Invia risposta'">Aggiungi</button>
                        </div>
                    </div>
                </form>
            @endcan
        </section>

        {{-- Destra: attributi del ticket --}}
        <aside class="lg:col-span-2 xl:col-span-1">
            @can('tickets.update')
                <form method="POST" action="{{ route('tickets.update', $ticket['id']) }}" class="space-y-3 border border-ink-200 bg-white p-4">
                    @csrf @method('PUT')
                    <h2 class="text-xs font-semibold uppercase tracking-wide text-ink-700">Gestione ticket</h2>
                    <div><label class="mb-1 block text-xs font-semibold uppercase text-ink-500">Stato</label><select name="state" required class="w-full rounded border border-ink-200 bg-white px-3 py-2 text-sm">@foreach ($metadata['states'] as $state)<option value="{{ $state['name'] }}" @selected((int) $ticket['state_id'] === (int) $state['id'])>{{ ucfirst($state['name']) }}</option>@endforeach</select></div>
                    <div><label class="mb-1 block text-xs font-semibold uppercase text-ink-500">Priorità</label><select name="priority" required class="w-full rounded border border-ink-200 bg-white px-3 py-2 text-sm">@foreach ($metadata['priorities'] as $priority)<option value="{{ $priority['name'] }}" @selected((int) $ticket['priority_id'] === (int) $priority['id'])>{{ ucfirst($priority['name']) }}</option>@endforeach</select></div>
                    <div><label class="mb-1 block text-xs font-semibold uppercase text-ink-500">Gruppo</label><select name="group" required class="w-full rounded border border-ink-200 bg-white px-3 py-2 text-sm">@foreach ($metadata['groups'] as $group)<option value="{{ $group['name'] }}" @selected((int) $ticket['group_id'] === (int) $group['id'])>{{ $group['name'] }}</option>@endforeach</select></div>
                    <div><label class="mb-1 block text-xs font-semibold uppercase text-ink-500">Assegnato a</label><select name="owner_id" class="w-full rounded border border-ink-200 bg-white px-3 py-2 text-sm"><option value="">Non assegnato</option>@foreach ($metadata['users'] as $user)<option value="{{ $user['id'] }}" @selected((int) ($ticket['owner_id'] ?? 0) === (int) $user['id'])>{{ trim(($user['firstname'] ?? '').' '.($user['lastname'] ?? '')) ?: ($user['login'] ?? 'Utente') }}</option>@endforeach</select></div>
                    <button class="w-full rounded bg-brand-600 px-4 py-2 text-sm font-medium text-white hover:bg-brand-700">Salva modifiche</button>
                </form>
            @endcan
        </aside>
    </div>
</div>
@endsection
