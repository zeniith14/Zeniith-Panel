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
        <span class="zn-badge bg-ink-100 text-ink-700">{{ \App\Models\WorkOrder::STATUS_LABELS[$workOrder->status] ?? $workOrder->status }}</span>
    </div>

    @if ($errors->any())<div class="mt-4 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first() }}</div>@endif

    <div class="mt-4 flex flex-wrap items-start gap-2">
        @can('intervention_reports.create')
            @if ($workOrder->customer_site_id)
                <a href="{{ route('intervention-reports.create', $workOrder) }}" class="{{ $button }}">{{ $workOrder->interventionReport ? 'Rapporto di intervento' : 'Compila il rapporto' }}</a>
            @endif
        @endcan
        @can('work_orders.assign')
            <details class="w-full" @if ($errors->hasAny(['title', 'scheduled_start', 'scheduled_end', 'customer_site_id'])) open @endif>
                <summary class="w-fit cursor-pointer rounded-xl border border-ink-200 bg-white px-4 py-2.5 text-sm font-semibold text-ink-700">Modifica ordine</summary>
                <form method="POST" action="{{ route('work-orders.update', $workOrder) }}" class="mt-3 grid gap-3 rounded-2xl border border-ink-200 bg-white p-5 shadow-sm sm:grid-cols-2">
                    @csrf @method('PATCH')
                    <input type="hidden" name="return_to" value="show">
                    <input type="hidden" name="technician_name" value="{{ $workOrder->technician_name }}">
                    <label class="text-sm text-ink-700 sm:col-span-2">Titolo<input name="title" required maxlength="255" value="{{ old('title', $workOrder->title) }}" class="{{ $control }} mt-1"></label>
                    <label class="text-sm text-ink-700">Cliente e sede
                        <select name="customer_site_id" required class="{{ $control }} mt-1">
                            <option value="">Seleziona una sede</option>
                            @foreach ($customerSites as $site)
                                <option value="{{ $site->id }}" @selected(old('customer_site_id', $workOrder->customer_site_id) == $site->id)>{{ $site->customer->name }} · {{ $site->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm text-ink-700">Tecnico
                        <select name="technician_id" class="{{ $control }} mt-1">
                            <option value="">Da assegnare</option>
                            @foreach ($assignableUsers as $assignee)
                                <option value="{{ $assignee->id }}" @selected(old('technician_id', $workOrder->technician_id) == $assignee->id)>{{ $assignee->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm text-ink-700">Inizio<input type="datetime-local" name="scheduled_start" required value="{{ old('scheduled_start', $workOrder->scheduled_start?->format('Y-m-d\TH:i')) }}" class="{{ $control }} mt-1"></label>
                    <label class="text-sm text-ink-700">Fine<input type="datetime-local" name="scheduled_end" required value="{{ old('scheduled_end', $workOrder->scheduled_end?->format('Y-m-d\TH:i')) }}" class="{{ $control }} mt-1"></label>
                    <label class="text-sm text-ink-700">Priorità
                        <select name="priority" required class="{{ $control }} mt-1">
                            @foreach (['low' => 'Bassa', 'medium' => 'Media', 'high' => 'Alta', 'urgent' => 'Urgente'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('priority', $workOrder->priority) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm text-ink-700 sm:col-span-2">Descrizione<textarea name="description" rows="3" maxlength="5000" class="{{ $control }} mt-1">{{ old('description', $workOrder->description) }}</textarea></label>
                    <button class="{{ $button }} w-fit">Salva modifiche</button>
                </form>
            </details>
        @endcan
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <section class="rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
            <h3 class="font-semibold text-ink-900">Tempo lavorato</h3>
            <p class="mt-2 text-3xl font-semibold text-ink-900">{{ $hours }}h {{ str_pad((string) $minutes, 2, '0', STR_PAD_LEFT) }}m</p>
            @can('work_orders.log')
                <div class="mt-4 flex gap-2">
                    @if ($runningEntry)
                        <form method="POST" action="{{ route('work-orders.timer.stop', $workOrder) }}">@csrf<button class="{{ $button }}">Ferma timer</button></form>
                        <span class="self-center text-xs text-ink-500">in corso dalle {{ $runningEntry->started_at->toDisplayTimezone()->format('H:i') }}</span>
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
                    <li>{{ $entry->user?->name }} · {{ $entry->started_at->toDisplayTimezone()->format('d/m H:i') }} · {{ $entry->ended_at ? intdiv($entry->seconds, 60).' min' : 'in corso' }} · {{ ['timer' => 'timer', 'manual' => 'inserite a mano', 'mobile' => 'da app'][$entry->source] ?? $entry->source }}</li>
                @endforeach
            </ul>
        </section>

        {{-- Presente solo se il plugin di assistenza è attivo. --}}
        @includeIf('helpdesk::work-orders.tickets')
        @includeIf('projects::work-order-tasks')

        <section class="rounded-2xl border border-ink-200 bg-white p-5 shadow-sm">
            <h3 class="font-semibold text-ink-900">Descrizione</h3>
            <p class="mt-2 whitespace-pre-line text-sm text-ink-600">{{ $workOrder->description ?: '—' }}</p>
        </section>
    </div>

    @php
        $transitions = ['scheduled' => ['in_progress' => 'Segna in corso', 'cancelled' => 'Annulla ordine'], 'in_progress' => ['scheduled' => 'Rimetti in pianificazione', 'completed' => 'Segna completato', 'cancelled' => 'Annulla ordine']][$workOrder->status] ?? [];
        $allowed = collect($transitions)->filter(fn ($label, $to) => $to === 'completed' ? $canComplete : $canMoveStatus);
    @endphp
    @unless ($workOrder->customer_site_id)
        <p class="mt-6 rounded-lg border border-warning-200 bg-warning-50 px-3 py-2 text-xs text-warning-700">Cliente da associare: modifica l'ordine dall'elenco e scegli la sede.</p>
    @endunless

    @php($canReopen = $canComplete && in_array($workOrder->status, ['completed', 'cancelled'], true))
    @if ($allowed->isNotEmpty() || $canReopen)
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
                @if ($canReopen)
                    <form method="POST" action="{{ route('work-orders.reopen', $workOrder) }}">
                        @csrf @method('PATCH')
                        <button class="rounded-lg border border-ink-200 px-3 py-2 text-sm font-medium text-ink-700">Riapri ordine</button>
                    </form>
                @endif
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
                    <p class="text-xs text-ink-500">{{ $note->user?->name ?? 'Utente rimosso' }} · {{ $note->created_at->toDisplayTimezone()->format('d/m/Y H:i') }}</p>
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
                    <p class="text-xs text-ink-400">{{ $log->user?->name ?? 'Sistema' }} · {{ $log->created_at->toDisplayTimezone()->format('d/m/Y H:i') }}</p>
                </li>
            @empty
                <li class="text-ink-500">Nessuna azione registrata.</li>
            @endforelse
        </ol>
    </section>
@endsection
