@extends('layouts.app')

@section('title', $workOrder->code.' · '.$workOrder->title)

@php
    $control = 'w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60';
    $button = 'inline-flex rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white';
    $hours = intdiv($workedSeconds, 3600);
    $minutes = intdiv($workedSeconds % 3600, 60);
@endphp

@section('content')
    <a href="{{ route('work-orders.index') }}" class="text-sm font-medium text-brand-600">← Ordini di lavoro</a>
    <div class="mt-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="font-mono text-xs font-semibold text-ink-500">{{ $workOrder->code }}</p>
            <h2 class="text-xl font-light text-ink-800">{{ $workOrder->title }}</h2>
            <p class="text-sm text-ink-500">{{ $workOrder->site?->customer?->name }} · {{ $workOrder->site?->name }} · {{ $workOrder->technicianDisplayName() ?? 'Da assegnare' }}</p>
        </div>
        <span class="zn-badge bg-ink-100 text-ink-700">{{ $workOrder->zammad_state ?? $workOrder->status }}</span>
    </div>

    @if (session('status'))<div class="mt-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-700">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="mt-4 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <section class="rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
            <h3 class="font-semibold text-ink-900">Tempo lavorato</h3>
            <p class="mt-2 text-3xl font-semibold text-ink-900">{{ $hours }}h {{ str_pad((string) $minutes, 2, '0', STR_PAD_LEFT) }}m</p>
            @can('work_orders.log')
                <div class="mt-4 flex gap-2">
                    @if ($runningEntry)
                        <form method="POST" action="{{ route('work-orders.timer.stop', $workOrder) }}">@csrf<button class="{{ $button }}">Ferma timer</button></form>
                        <span class="self-center text-xs text-ink-500">in corso dalle {{ $runningEntry->started_at->format('H:i') }}</span>
                    @else
                        <form method="POST" action="{{ route('work-orders.timer.start', $workOrder) }}">@csrf<button class="{{ $button }}">Avvia timer</button></form>
                    @endif
                </div>
                <form method="POST" action="{{ route('work-orders.time-entries.store', $workOrder) }}" class="mt-4 grid gap-2">
                    @csrf
                    <input name="minutes" type="number" min="1" max="1440" required placeholder="Minuti da consuntivare" class="{{ $control }}">
                    <input name="note" placeholder="Nota (facoltativa)" class="{{ $control }}">
                    <button class="rounded-xl border border-ink-200 px-4 py-2.5 text-sm font-semibold text-ink-700">Registra ore</button>
                </form>
            @endcan
            <ul class="mt-4 space-y-1 text-xs text-ink-500">
                @foreach ($workOrder->timeEntries->sortByDesc('started_at')->take(8) as $entry)
                    <li>{{ $entry->user?->name }} · {{ $entry->started_at->format('d/m H:i') }} · {{ $entry->ended_at ? intdiv($entry->seconds, 60).' min' : 'in corso' }} · {{ $entry->source }}</li>
                @endforeach
            </ul>
        </section>

        <section class="rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
            <h3 class="font-semibold text-ink-900">Ticket Zammad</h3>
            @if ($workOrder->zammad_ticket_id)
                <p class="mt-2 text-sm">Ticket <strong>#{{ $workOrder->zammad_ticket_number ?? $workOrder->zammad_ticket_id }}</strong></p>
                @can('work_orders.log')
                    <form method="POST" action="{{ route('work-orders.ticket.unlink', $workOrder) }}" class="mt-3">@csrf @method('DELETE')<button class="text-sm font-medium text-critical-600">Scollega</button></form>
                @endcan
            @else
                <p class="mt-2 text-sm text-ink-500">Nessun ticket collegato.</p>
                @can('work_orders.log')
                    <form method="POST" action="{{ route('work-orders.ticket.link', $workOrder) }}" class="mt-3 flex gap-2">@csrf<input name="zammad_ticket_id" type="number" min="1" required placeholder="ID ticket" class="{{ $control }}"><button class="{{ $button }}">Collega</button></form>
                @endcan
            @endif
        </section>

        <section class="rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
            <h3 class="font-semibold text-ink-900">Descrizione</h3>
            <p class="mt-2 whitespace-pre-line text-sm text-ink-600">{{ $workOrder->description ?: '—' }}</p>
        </section>
    </div>

    @php
        $transitions = ['scheduled' => ['in_progress' => 'Segna in corso', 'cancelled' => 'Annulla ordine'], 'in_progress' => ['scheduled' => 'Rimetti in pianificazione', 'completed' => 'Segna completato', 'cancelled' => 'Annulla ordine']][$workOrder->status] ?? [];
        $allowed = collect($transitions)->filter(fn ($label, $to) => $to === 'completed' ? $canComplete : $canMoveStatus);
    @endphp
    @if ($canMoveStatus || $canComplete)
        <section class="mt-6 rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
            <h3 class="font-semibold text-ink-900">Stato Zammad</h3>
            <p class="mt-1 text-xs text-ink-500">Lo stesso stato del ticket: cambiandolo qui si aggiorna anche Zammad, e viceversa.</p>
            <form method="POST" action="{{ route('work-orders.update-zammad-state', $workOrder) }}" class="mt-3 flex flex-wrap gap-2">
                @csrf @method('PATCH')
                <select name="zammad_state" class="{{ $control }} max-w-xs">
                    @foreach (\App\Support\Zammad\WorkOrderStates::ZAMMAD as $state)
                        <option value="{{ $state }}" @selected(($workOrder->zammad_state ?? \App\Support\Zammad\WorkOrderStates::zammadStateFor($workOrder->status)) === $state)>{{ $state }}</option>
                    @endforeach
                </select>
                <button class="{{ $button }}">Aggiorna stato</button>
            </form>
            @if ($workOrder->intervention_mode || $workOrder->zammad_group)
                <p class="mt-3 text-xs text-ink-500">{{ $workOrder->intervention_mode }}@if ($workOrder->intervention_mode && $workOrder->zammad_group) · @endif{{ $workOrder->zammad_group }}</p>
            @endif
            @if ($workOrder->zammad_owner_email)
                <p class="mt-3 rounded-lg border border-warning-200 bg-warning-50 px-3 py-2 text-xs text-warning-700">Su Zammad il ticket è assegnato a {{ $workOrder->zammad_owner_name }} ({{ $workOrder->zammad_owner_email }}), che non ha un utente nel gestionale: crealo per assegnargli l'ordine.</p>
            @endif
            @unless ($workOrder->customer_site_id)
                <p class="mt-3 rounded-lg border border-warning-200 bg-warning-50 px-3 py-2 text-xs text-warning-700">Cliente da associare: modifica l'ordine dall'elenco e scegli la sede.</p>
            @endunless
        </section>
    @endif

    @if ($allowed->isNotEmpty())
        <section class="mt-6 rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
            <h3 class="font-semibold text-ink-900">Stato dell'ordine</h3>
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach ($allowed as $to => $label)
                    <form method="POST" action="{{ route('work-orders.update-status', $workOrder) }}" @if ($to === 'cancelled') onsubmit="return confirm('Annullare l\'ordine?')" @endif>
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="{{ $to }}">
                        <button class="rounded-lg border px-3 py-2 text-sm font-medium {{ $to === 'completed' ? 'border-success-200 bg-success-50 text-success-700' : ($to === 'cancelled' ? 'border-critical-200 text-critical-700' : 'border-ink-200 text-ink-700') }}">{{ $label }}</button>
                    </form>
                @endforeach
            </div>
        </section>
    @endif

    @if ($documentVersions->isNotEmpty())
        <section class="mt-6 rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
            <h3 class="font-semibold text-ink-900">Documenti collegati</h3>
            <ul class="mt-3 space-y-1.5 text-sm">
                @foreach ($documentVersions as $version)
                    <li class="flex items-center justify-between rounded-xl bg-ink-50 px-4 py-2.5">
                        <span>{{ $version->document->title }} · v{{ $version->version_number }} · <span class="text-ink-500">{{ $version->status->label() }}</span></span>
                        <a href="{{ route('documents.versions.download', [$version->document, $version]) }}" class="font-medium text-brand-600 hover:underline">PDF</a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="mt-6 rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
        <h3 class="font-semibold text-ink-900">Registro note tecniche</h3>
        @can('work_orders.log')
            <form method="POST" action="{{ route('work-orders.notes.store', $workOrder) }}" enctype="multipart/form-data" class="mt-4 grid gap-3">
                @csrf
                <textarea name="body" rows="3" required placeholder="Nota tecnica" class="{{ $control }}"></textarea>
                <input type="file" name="files[]" multiple class="text-sm">
                <button class="{{ $button }} w-fit">Aggiungi nota</button>
            </form>
        @endcan
        <div class="mt-5 space-y-3">
            @forelse ($workOrder->notes as $note)
                <article class="rounded-xl bg-ink-50 px-4 py-3 text-sm">
                    <p class="text-xs text-ink-500">{{ $note->user?->name ?? 'Utente rimosso' }} · {{ $note->created_at->format('d/m/Y H:i') }}</p>
                    <p class="mt-1 whitespace-pre-line text-ink-800">{{ $note->body }}</p>
                    @foreach ($note->attachments as $attachment)
                        <a href="{{ route('work-orders.attachments.download', [$workOrder, $attachment]) }}" class="mr-3 mt-2 inline-block text-xs font-medium text-brand-600">📎 {{ $attachment->original_name }}</a>
                    @endforeach
                </article>
            @empty
                <p class="text-sm text-ink-500">Nessuna nota.</p>
            @endforelse
        </div>
    </section>

    <section class="mt-6 rounded-2xl border border-ink-200 bg-white p-5 shadow-sm" id="cronologia">
        <h3 class="font-semibold text-ink-900">Cronologia</h3>
        <ol class="mt-4 space-y-2 border-l-2 border-ink-100 pl-4 text-sm">
            @forelse ($logs as $log)
                <li>
                    <p class="text-ink-800"><span class="font-medium">{{ $log->label() }}</span> @if ($log->describe() !== '')<span class="text-ink-500">· {{ $log->describe() }}</span>@endif</p>
                    <p class="text-xs text-ink-400">{{ $log->user?->name ?? 'Sistema' }} · {{ $log->created_at->format('d/m/Y H:i') }}</p>
                </li>
            @empty
                <li class="text-ink-500">Nessuna azione registrata.</li>
            @endforelse
        </ol>
    </section>
@endsection
