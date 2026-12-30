@extends('layouts.app')

@section('title', 'Telefono — Registro chiamate')

@section('content')
<div class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-8">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-ink-900">Telefono e Registro chiamate</h1>
            <p class="text-sm text-ink-500">Chiamate ricevute, effettuate, perse da richiamare e collegamento con clienti e ticket.</p>
        </div>
        @can('communications.reply')
            <button type="button" @click="$dispatch('open-modal', 'log-call')" class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">
                <x-icon name="phone" class="h-4 w-4" />
                Registra chiamata
            </button>
        @endcan
    </div>

    @include('communications::partials.nav')

    @if (session('status'))
        <div class="mb-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>
    @endif

    <div class="mb-5 grid grid-cols-2 gap-4 sm:grid-cols-4">
        <div class="rounded-xl border border-ink-100 bg-white p-3">
            <p class="text-xs uppercase tracking-wide text-ink-400">Chiamate oggi</p>
            <p class="mt-1 text-lg font-semibold text-ink-900">{{ $stats['today'] }}</p>
        </div>
        <div class="rounded-xl border border-success-100 bg-success-50/40 p-3">
            <p class="text-xs uppercase tracking-wide text-success-700">Risposte</p>
            <p class="mt-1 text-lg font-semibold text-success-800">{{ $stats['answered'] }}</p>
        </div>
        <div class="rounded-xl border border-critical-100 bg-critical-50/40 p-3">
            <p class="text-xs uppercase tracking-wide text-critical-600">Perse da richiamare</p>
            <p class="mt-1 text-lg font-semibold text-critical-700">{{ $stats['pending_callbacks'] }}</p>
        </div>
        <div class="rounded-xl border border-ink-100 bg-white p-3">
            <p class="text-xs uppercase tracking-wide text-ink-400">Durata media</p>
            <p class="mt-1 text-lg font-semibold tabular-nums text-ink-900">{{ $stats['avg_duration'] }}</p>
        </div>
    </div>

    <form method="GET" action="{{ route('communications.phone.index') }}" class="mb-4 flex flex-wrap items-center gap-2">
        <select name="direction" aria-label="Direzione" class="rounded-xl border border-ink-200 bg-white px-3 py-1.5 text-xs text-ink-800">
            <option value="">Tutte le direzioni</option>
            @foreach ($directions as $k => $label)
                <option value="{{ $k }}" @selected($filters['direction'] === $k)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="status" aria-label="Esito" class="rounded-xl border border-ink-200 bg-white px-3 py-1.5 text-xs text-ink-800">
            <option value="">Tutti gli esiti</option>
            @foreach ($statuses as $k => $label)
                <option value="{{ $k }}" @selected($filters['status'] === $k)>{{ $label }}</option>
            @endforeach
        </select>
        <label class="inline-flex items-center gap-1.5 rounded-xl border border-ink-200 bg-white px-3 py-1.5 text-xs text-ink-700">
            <input type="checkbox" name="pending_callback" value="1" @checked($filters['pending_callback']) />
            Solo da richiamare
        </label>
        <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Numero, cliente, note…" class="rounded-xl border border-ink-200 bg-white px-3 py-1.5 text-xs text-ink-800" />
        <button type="submit" class="rounded-xl bg-ink-800 px-3 py-1.5 text-xs font-medium text-white hover:bg-ink-900">Filtra</button>
        @if ($filters['direction'] || $filters['status'] || $filters['pending_callback'] || $filters['q'])
            <a href="{{ route('communications.phone.index') }}" class="text-xs text-ink-500 hover:underline">Reset</a>
        @endif
    </form>

    <div class="overflow-x-auto rounded-2xl border border-ink-100 bg-white">
        <table class="w-full text-sm">
            <thead class="bg-ink-50 text-left text-xs uppercase tracking-wide text-ink-400">
                <tr>
                    <th class="px-4 py-2.5">Data e ora</th>
                    <th class="px-4 py-2.5">Direzione / Esito</th>
                    <th class="px-4 py-2.5">Numero e Cliente</th>
                    <th class="px-4 py-2.5">Durata</th>
                    <th class="px-4 py-2.5">Note</th>
                    <th class="px-4 py-2.5 text-right">Azioni</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-ink-100">
                @php
                    $statusStyles = [
                        'answered' => 'bg-success-50 text-success-700',
                        'missed' => 'bg-critical-50 text-critical-700',
                        'busy' => 'bg-warning-50 text-warning-700',
                        'voicemail' => 'bg-ink-100 text-ink-700',
                    ];
                @endphp
                @forelse ($calls as $call)
                    <tr class="{{ $call->needsCallback() ? 'bg-critical-50/30' : '' }}">
                        <td class="whitespace-nowrap px-4 py-3 text-xs text-ink-600">
                            {{ $call->started_at->toDisplayTimezone()->format('d/m/Y H:i') }}
                            @if ($call->extension)
                                <span class="block text-ink-400">Interno {{ $call->extension }}</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-4 py-3">
                            <span class="block text-xs font-medium text-ink-700">{{ $directions[$call->direction] ?? $call->direction }}</span>
                            <span class="zn-badge mt-0.5 {{ $statusStyles[$call->status] ?? 'bg-ink-100 text-ink-600' }}">{{ $statuses[$call->status] ?? $call->status }}</span>
                        </td>
                        <td class="px-4 py-3">
                            <a href="tel:{{ preg_replace('/[^0-9+]/', '', $call->phone) }}" class="font-mono text-xs font-semibold text-brand-700 hover:underline">{{ $call->phone }}</a>
                            @if ($call->customer)
                                <a href="{{ route('clients.show', $call->customer) }}" class="block text-xs font-medium text-ink-800 hover:underline">{{ $call->customer->name }}</a>
                            @elseif ($call->contact_name)
                                <span class="block text-xs text-ink-600">{{ $call->contact_name }}</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-ink-600">{{ $call->formattedDuration() }}</td>
                        <td class="max-w-xs px-4 py-3 text-xs text-ink-600">
                            {{ \Illuminate\Support\Str::limit($call->notes ?? '—', 90) }}
                            @if ($call->user)<span class="block text-ink-400">Operatore: {{ $call->user->name }}</span>@endif
                        </td>
                        <td class="space-x-2 whitespace-nowrap px-4 py-3 text-right text-xs">
                            @if ($call->conversation_id)
                                <a href="{{ route('communications.index', ['conversation' => $call->conversation_id]) }}" class="font-medium text-ink-600 hover:underline">Apri thread</a>
                            @endif
                            @can('communications.reply')
                                @if ($call->needsCallback())
                                    <form method="POST" action="{{ route('communications.phone.calls.update', $call) }}" class="inline">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="follow_up_done" value="1" />
                                        <button type="submit" class="font-medium text-success-700 hover:underline">Richiamato</button>
                                    </form>
                                @endif
                                @if ($canOpenTicket && $call->ticket_id === null)
                                    <form method="POST" action="{{ route('communications.phone.calls.ticket', $call) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="font-medium text-brand-600 hover:underline">Apri ticket</button>
                                    </form>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-6 text-center text-sm text-ink-400">Nessuna chiamata registrata.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $calls->links() }}</div>
</div>

@can('communications.reply')
    <x-modal name="log-call" max-width="lg">
        <form method="POST" action="{{ route('communications.phone.calls.store') }}">
            @csrf
            <div class="border-b border-ink-100 px-6 py-5">
                <h3 class="text-base font-semibold text-ink-900">Registra chiamata telefonica</h3>
            </div>
            <div class="space-y-4 px-6 py-5">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="mb-1 block text-sm font-medium text-ink-700">Direzione *</label>
                        <select name="direction" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                            @foreach ($directions as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-ink-700">Esito *</label>
                        <select name="status" required class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                            @foreach ($statuses as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="mb-1 block text-sm font-medium text-ink-700">Numero telefono *</label>
                        <input type="text" name="phone" required placeholder="+39 035 123456" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-ink-700">Durata (secondi)</label>
                        <input type="number" name="duration_seconds" min="0" value="0" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="mb-1 block text-sm font-medium text-ink-700">Cliente (opzionale)</label>
                        <select name="customer_id" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                            <option value="">Riconoscimento automatico dal numero</option>
                            @foreach ($customers as $c)
                                <option value="{{ $c->id }}">{{ $c->name }}{{ $c->phone ? " ({$c->phone})" : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-ink-700">Nome referente</label>
                        <input type="text" name="contact_name" placeholder="Se non è un cliente noto" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" />
                    </div>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-ink-700">Note chiamata</label>
                    <textarea name="notes" rows="3" placeholder="Sintesi della telefonata e azioni da fare…" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm"></textarea>
                </div>
            </div>
            <div class="flex justify-end gap-3 border-t border-ink-100 px-6 py-4">
                <button type="button" @click="$dispatch('close-modal', 'log-call')" class="rounded-xl px-4 py-2 text-sm font-medium text-ink-600 hover:bg-ink-50">Annulla</button>
                <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white hover:bg-brand-700">Salva chiamata</button>
            </div>
        </form>
    </x-modal>
@endcan
@endsection
