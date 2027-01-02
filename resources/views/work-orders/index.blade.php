@extends('layouts.app')

@section('title', 'Ordini di lavoro')

@section('content')
    @if (session('delete_error'))<div role="alert" class="mb-4 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ session('delete_error') }}</div>@endif
    @php
        $statusMeta = [
            'scheduled' => ['label' => 'Pianificato', 'class' => 'bg-info-50 text-info-700', 'dot' => 'bg-info-500'],
            'in_progress' => ['label' => 'In corso', 'class' => 'bg-warning-50 text-warning-700', 'dot' => 'bg-warning-500'],
            'completed' => ['label' => 'Completato', 'class' => 'bg-success-50 text-success-700', 'dot' => 'bg-success-500'],
            'cancelled' => ['label' => 'Annullato', 'class' => 'bg-ink-100 text-ink-500', 'dot' => 'bg-ink-400'],
        ];
        $priorityMeta = [
            'urgent' => ['label' => 'Urgente', 'class' => 'bg-critical-100 text-critical-700'],
            'high' => ['label' => 'Alta', 'class' => 'bg-warning-100 text-warning-700'],
            'medium' => ['label' => 'Media', 'class' => 'bg-ink-100 text-ink-500'],
            'low' => ['label' => 'Bassa', 'class' => 'bg-ink-50 text-ink-400'],
        ];

        $workOrdersById = $workOrders->getCollection()->keyBy('id')->map(fn ($wo) => [
            'code' => $wo->code,
            'id' => $wo->id,
            'customer_site_id' => $wo->customer_site_id,
            'title' => $wo->title,
            'description' => $wo->description,
            'scheduled_start' => $wo->scheduled_start->format('Y-m-d\TH:i'),
            'scheduled_end' => $wo->scheduled_end->format('Y-m-d\TH:i'),
            'priority' => $wo->priority,
            'technician_id' => $wo->technician_id,
        ]);
    @endphp

    @if ($errors->any() || request()->filled('site_id'))
        <div x-data x-init="$nextTick(() => $dispatch('open-modal', 'new-work-order'))"></div>
    @endif

    @php
        $tourSteps = [
            ['selector' => '[data-tour="workorders-list"]', 'title' => 'Elenco interventi', 'text' => 'Un ordine di lavoro per riga, con cliente/sede, servizi collegati, tecnico assegnato e stato - le azioni sulla destra dipendono da cosa puoi fare tu.'],
            ['selector' => '[data-tour="workorders-filters"]', 'title' => 'Cercare e filtrare', 'text' => 'Cerca per titolo, cliente, sede o tecnico, oppure filtra per stato.'],
            ['selector' => '[data-tour="workorders-calendar-link"]', 'title' => 'Vista calendario', 'text' => 'Stessi interventi, in vista calendario mensile/settimanale - pagina separata per non appesantire l\'elenco.'],
        ];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    <div
        x-data="workOrdersList({
            workOrdersById: @js($workOrdersById),
            canAssign: @js($canAssign),
        })"
    >
        @php
            $baseQuery = request()->except(['page', 'status', 'priority', 'overdue']);
            $kpiUrl = fn (array $params = []) => route('work-orders.index', [...$baseQuery, ...$params]);
            $isActive = fn (string $key, mixed $value = true) => ($filters[$key] ?? null) == $value && $value !== null;
            $noKpiFilter = empty($filters['status']) && empty($filters['priority']) && empty($filters['overdue']);
            $cards = [
                ['label' => 'Totali', 'value' => $kpis['total'], 'url' => $kpiUrl(), 'active' => $noKpiFilter, 'gradient' => 'border-t-violet-500', 'note' => 'nel tuo perimetro'],
                ['label' => 'Pianificati', 'value' => $kpis['scheduled'], 'url' => $kpiUrl(['status' => 'scheduled']), 'active' => $isActive('status', 'scheduled'), 'gradient' => 'border-t-brand-500', 'note' => 'non ancora avviati'],
                ['label' => 'In corso', 'value' => $kpis['in_progress'], 'url' => $kpiUrl(['status' => 'in_progress']), 'active' => $isActive('status', 'in_progress'), 'gradient' => 'border-t-success-500', 'note' => 'interventi avviati'],
                ['label' => 'In ritardo', 'value' => $kpis['overdue'], 'url' => $kpiUrl(['overdue' => 1]), 'active' => $isActive('overdue', '1'), 'gradient' => 'border-t-critical-500', 'note' => 'fine pianificata superata'],
                ['label' => 'Urgenti', 'value' => $kpis['urgent'], 'url' => $kpiUrl(['priority' => 'urgent']), 'active' => $isActive('priority', 'urgent'), 'gradient' => 'border-t-warning-400', 'note' => 'ancora aperti'],
                ['label' => 'Completati', 'value' => $kpis['completed'], 'url' => $kpiUrl(['status' => 'completed']), 'active' => $isActive('status', 'completed'), 'gradient' => 'border-t-accent-300', 'note' => 'chiusi'],
            ];
            $sortUrl = function (string $column) use ($filters) {
                $current = ($filters['sort'] ?? null) === $column;
                $next = $current && ($filters['dir'] ?? 'asc') === 'asc' ? 'desc' : 'asc';

                return request()->fullUrlWithQuery(['sort' => $column, 'dir' => $next, 'page' => null]);
            };
            $sortMark = fn (string $column) => ($filters['sort'] ?? null) === $column ? (($filters['dir'] ?? 'asc') === 'asc' ? '↑' : '↓') : '↕';
            $iconButton = 'inline-flex h-8 w-8 items-center justify-center rounded-lg text-white shadow-sm transition hover:brightness-110';
            $formatSeconds = fn (?int $seconds) => $seconds ? intdiv($seconds, 3600).'h '.str_pad((string) intdiv($seconds % 3600, 60), 2, '0', STR_PAD_LEFT).'m' : '0h 00m';
            $control = 'rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm text-ink-700 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60';
        @endphp

        <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-ink-400">Assistenza</p>
                <h1 class="mt-1 text-xl font-light text-ink-800">Ordini di lavoro</h1>
                <p class="mt-1 text-sm text-ink-500">{{ $workOrders->total() }} interventi visibili a te.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a
                    data-tour="workorders-calendar-link"
                    href="{{ route('work-orders.calendar') }}"
                    class="inline-flex items-center gap-2 rounded-xl border border-ink-200 bg-white px-3.5 py-2 text-sm font-medium text-ink-700 transition hover:bg-ink-50"
                >
                    <x-icon name="signal" class="h-4 w-4" />
                    Vedi calendario
                </a>
                @if ($canAssign)
                    <button
                        @click="$dispatch('open-modal', 'new-work-order')"
                        type="button"
                        class="inline-flex items-center justify-center gap-2 rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700"
                    >
                        <x-icon name="plus" class="h-4 w-4" />
                        Nuovo ordine
                    </button>
                @endif
            </div>
        </div>

        <div data-tour="workorders-kpi" class="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            @foreach ($cards as $card)
                <a href="{{ $card['url'] }}" @class(['border border-t-4 border-ink-200 bg-white p-4 transition hover:bg-brand-50/60', $card['gradient'], 'ring-2 ring-brand-600' => $card['active']])>
                    <p class="text-xs font-semibold uppercase tracking-wide text-ink-600">{{ $card['label'] }}</p>
                    <p class="mt-2 text-3xl font-semibold leading-none text-ink-800">{{ $card['value'] }}</p>
                    <p class="mt-1 text-xs text-ink-500">{{ $card['note'] }}</p>
                </a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('work-orders.index') }}" data-tour="workorders-filters" class="mb-4 grid gap-2 md:grid-cols-6">
            <input type="hidden" name="status" value="{{ $filters['status'] ?? '' }}">
            <input type="hidden" name="priority" value="{{ $filters['priority'] ?? '' }}">
            <input type="hidden" name="overdue" value="{{ $filters['overdue'] ?? '' }}">
            <label class="relative md:col-span-2">
                <span class="sr-only">Cerca ordine di lavoro</span>
                <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400" />
                <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Codice, titolo, cliente, sede o tecnico" class="w-full {{ $control }} pl-9">
            </label>
            <select name="technician_id" class="{{ $control }}">
                <option value="">Tutti i tecnici</option>
                @foreach ($assignableUsers as $assignable)
                    <option value="{{ $assignable->id }}" @selected((int) ($filters['technician_id'] ?? 0) === $assignable->id)>{{ $assignable->name }}</option>
                @endforeach
            </select>
            <select name="customer_id" class="{{ $control }}">
                <option value="">Tutti i clienti</option>
                @foreach ($customers as $customerOption)
                    <option value="{{ $customerOption->id }}" @selected((int) ($filters['customer_id'] ?? 0) === $customerOption->id)>{{ $customerOption->name }}</option>
                @endforeach
            </select>
            <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" title="Dal" aria-label="Dal" class="{{ $control }}">
            <div class="flex gap-2">
                <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" title="Al" aria-label="Al" class="min-w-0 flex-1 {{ $control }}">
                <button class="rounded-xl bg-ink-800 px-3 text-sm font-semibold text-white">Filtra</button>
                <a href="{{ route('work-orders.index') }}" title="Azzera i filtri" aria-label="Azzera i filtri" class="inline-flex items-center rounded-xl border border-ink-200 px-3 text-sm text-ink-600 hover:bg-ink-50">✕</a>
            </div>
        </form>
        @if ($errors->has('to') || $errors->has('from'))
            <p class="mb-3 text-sm text-critical-700">{{ $errors->first('to') ?: $errors->first('from') }}</p>
        @endif

        <div data-tour="workorders-list" class="overflow-hidden border border-ink-200 bg-white">
            <div class="@container overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                        <tr class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                            <th class="hidden @4xl:table-cell whitespace-nowrap px-4 py-3 align-middle"><a href="{{ $sortUrl('code') }}" class="hover:text-ink-800">Codice <span class="text-ink-400">{{ $sortMark('code') }}</span></a></th>
                            <th class="whitespace-nowrap px-4 py-3 align-middle"><a href="{{ $sortUrl('title') }}" class="hover:text-ink-800">Intervento <span class="text-ink-400">{{ $sortMark('title') }}</span></a></th>
                            <th class="whitespace-nowrap px-4 py-3 align-middle"><a href="{{ $sortUrl('customer') }}" class="hover:text-ink-800">Cliente / Sede <span class="text-ink-400">{{ $sortMark('customer') }}</span></a></th>
                            <th class="hidden @6xl:table-cell whitespace-nowrap px-4 py-3 align-middle"><a href="{{ $sortUrl('priority') }}" class="hover:text-ink-800">Priorità <span class="text-ink-400">{{ $sortMark('priority') }}</span></a></th>
                            <th class="whitespace-nowrap px-4 py-3 align-middle"><a href="{{ $sortUrl('status') }}" class="hover:text-ink-800">Stato <span class="text-ink-400">{{ $sortMark('status') }}</span></a></th>
                            <th class="hidden @5xl:table-cell whitespace-nowrap px-4 py-3 align-middle"><a href="{{ $sortUrl('technician') }}" class="hover:text-ink-800">Tecnico <span class="text-ink-400">{{ $sortMark('technician') }}</span></a></th>
                            <th class="whitespace-nowrap px-4 py-3 align-middle"><a href="{{ $sortUrl('scheduled_start') }}" class="hover:text-ink-800">Pianificato <span class="text-ink-400">{{ $sortMark('scheduled_start') }}</span></a></th>
                            <th class="hidden @6xl:table-cell whitespace-nowrap px-4 py-3 align-middle">Tempo</th>
                            <th class="whitespace-nowrap px-4 py-3 text-right align-middle">Azioni</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ink-100">
                        @forelse ($workOrders as $workOrder)
                            @php
                                $isOverdue = in_array($workOrder->status, ['scheduled', 'in_progress'], true) && $workOrder->scheduled_end->lessThan(\App\Support\LocalDate::wallClock());
                                $services = $workOrder->site?->assignments ?? collect();
                                $isOpen = in_array($workOrder->status, ['scheduled', 'in_progress'], true);
                                $timerRunning = in_array($workOrder->id, $runningTimerIds, true);
                            @endphp
                            <tr @class(['align-middle hover:bg-brand-50/70', 'bg-critical-50/40' => $isOverdue])>
                                <td class="hidden px-4 py-3 @4xl:table-cell"><a href="{{ route('work-orders.show', $workOrder) }}" class="font-mono text-xs font-semibold text-brand-600 hover:underline">{{ $workOrder->code }}</a></td>
                                <td class="px-4 py-3">
                                    <a href="{{ route('work-orders.show', $workOrder) }}" class="font-medium text-ink-900 hover:text-brand-600 hover:underline">{{ $workOrder->title }}</a>
                                    @if ($isOverdue)
                                        <span class="zn-badge ml-1 border border-critical-200 bg-critical-50 text-critical-700"><x-icon name="bolt" class="h-3 w-3" /> In ritardo</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <p class="text-ink-700">{{ $workOrder->site?->customer?->name ?? 'Cliente da associare' }}</p>
                                    <p class="text-xs text-ink-500">{{ $workOrder->site?->name ?? 'Sede da associare' }}</p>
                                    @if ($services->isNotEmpty())
                                        <div class="mt-1.5 flex flex-wrap gap-1">
                                            @foreach ($services->take(3) as $service)
                                                <span class="zn-badge bg-ink-100 text-ink-600">{{ $service->label ?? $service->service_type }}</span>
                                            @endforeach
                                            @if ($services->count() > 3)<span class="zn-badge bg-ink-50 text-ink-400">+{{ $services->count() - 3 }}</span>@endif
                                        </div>
                                    @endif
                                </td>
                                <td class="hidden px-4 py-3 @6xl:table-cell">
                                    @if ($workOrder->priority !== 'medium')
                                        <span class="zn-badge {{ $priorityMeta[$workOrder->priority]['class'] ?? 'bg-ink-100 text-ink-500' }}">{{ $priorityMeta[$workOrder->priority]['label'] ?? ucfirst($workOrder->priority) }}</span>
                                    @else
                                        <span class="text-xs text-ink-400">Media</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <span class="zn-badge {{ $statusMeta[$workOrder->status]['class'] ?? 'bg-ink-100 text-ink-500' }}">
                                        <span class="h-1.5 w-1.5 rounded-full {{ $statusMeta[$workOrder->status]['dot'] ?? 'bg-ink-400' }}"></span>
                                        {{ $statusMeta[$workOrder->status]['label'] ?? ucfirst($workOrder->status) }}
                                    </span>
                                </td>
                                <td class="hidden whitespace-nowrap px-4 py-3 text-ink-600 @5xl:table-cell">{{ $workOrder->technicianDisplayName() ?? 'Da assegnare' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-ink-600">{{ $workOrder->scheduled_start->translatedFormat('d M, H:i') }}</td>
                                <td class="hidden whitespace-nowrap px-4 py-3 text-xs text-ink-600 @6xl:table-cell">{{ $formatSeconds((int) $workOrder->worked_seconds) }} @if ($timerRunning)<span class="zn-badge bg-success-50 text-success-700">timer attivo</span>@endif</td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <div class="flex flex-nowrap items-center justify-end gap-1.5">
                                        <a href="{{ route('work-orders.show', $workOrder) }}" title="Dettaglio, note e cronologia" aria-label="Dettaglio, note e cronologia" class="{{ $iconButton }} bg-sky-500"><x-icon name="info" class="h-4 w-4" /></a>

                                        @if ($canMoveStatus && $isOpen)
                                            <form method="POST" action="{{ route('work-orders.update-status', $workOrder) }}">
                                                @csrf @method('PATCH')
                                                <input type="hidden" name="status" value="{{ $workOrder->status === 'scheduled' ? 'in_progress' : 'scheduled' }}">
                                                <button title="{{ $workOrder->status === 'scheduled' ? 'Segna in corso' : 'Rimetti in pianificazione' }}" aria-label="{{ $workOrder->status === 'scheduled' ? 'Segna in corso' : 'Rimetti in pianificazione' }}" class="{{ $iconButton }} bg-amber-500"><x-icon name="play" class="h-4 w-4" /></button>
                                            </form>
                                        @endif

                                        @if ($canLog && $isOpen)
                                            <form method="POST" action="{{ route($timerRunning ? 'work-orders.timer.stop' : 'work-orders.timer.start', $workOrder) }}">
                                                @csrf
                                                <button title="{{ $timerRunning ? 'Ferma timer' : 'Avvia timer' }}" aria-label="{{ $timerRunning ? 'Ferma timer' : 'Avvia timer' }}" class="{{ $iconButton }} {{ $timerRunning ? 'bg-critical-500' : 'bg-teal-500' }}"><x-icon :name="$timerRunning ? 'stop' : 'clock'" class="h-4 w-4" /></button>
                                            </form>
                                        @endif

                                        @if ($canComplete && $workOrder->status === 'in_progress')
                                            <form method="POST" action="{{ route('work-orders.update-status', $workOrder) }}">
                                                @csrf @method('PATCH')
                                                <input type="hidden" name="status" value="completed">
                                                <button title="Segna completato" aria-label="Segna completato" class="{{ $iconButton }} bg-green-600"><x-icon name="check" class="h-4 w-4" /></button>
                                            </form>
                                        @endif

                                        @can('intervention_reports.create')
                                            <a href="{{ route('intervention-reports.create', $workOrder) }}" title="{{ $workOrder->interventionReport ? 'Vedi rapporto' : 'Compila rapporto' }}" aria-label="{{ $workOrder->interventionReport ? 'Vedi rapporto' : 'Compila rapporto' }}" class="{{ $iconButton }} bg-neutral-900"><x-icon name="document" class="h-4 w-4" /></a>
                                        @endcan

                                        @if ($canDelete)
                                            <form method="POST" action="{{ route('work-orders.destroy', $workOrder) }}" onsubmit="return confirm('Eliminare definitivamente l\'ordine {{ $workOrder->code }}?')">
                                                @csrf @method('DELETE')
                                                <button title="Elimina" aria-label="Elimina" class="{{ $iconButton }} bg-critical-500"><x-icon name="trash" class="h-4 w-4" /></button>
                                            </form>
                                        @endif

                                        @if ($canAssign)
                                            <button type="button" @click="openEdit({{ $workOrder->id }})" title="Assegna / Modifica" aria-label="Assegna / Modifica" class="{{ $iconButton }} bg-blue-500"><x-icon name="edit" class="h-4 w-4" /></button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="px-4 py-10 text-center text-ink-400">Nessun ordine di lavoro visibile a te con questi filtri.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($workOrders->hasPages())
            <div class="mt-6">
                {{ $workOrders->links() }}
            </div>
        @endif

        @if ($canAssign)
            <x-modal name="new-work-order" max-width="2xl">
                <form method="POST" action="{{ route('work-orders.store') }}">
                    @csrf
                    <div class="flex items-start justify-between gap-4 border-b border-ink-100 px-6 py-5">
                        <div>
                            <h2 class="text-lg font-semibold text-ink-900">Nuovo ordine di lavoro</h2>
                            <p class="mt-1 text-sm text-ink-500">Il workorder sarà aggiunto subito all'elenco e al calendario.</p>
                        </div>
                    </div>

                    <div class="space-y-5 p-6">
                        @if ($errors->any())
                            <div class="rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">
                                <p class="font-semibold">Correggi i campi indicati:</p>
                                <ul class="mt-1 list-disc pl-5">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <div class="grid gap-5 md:grid-cols-2">
                            <div class="md:col-span-2">
                                <label for="customer_site_id" class="mb-1.5 block text-sm font-medium text-ink-700">Cliente e sede</label>
                                <select id="customer_site_id" name="customer_site_id" required class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
                                    <option value="">Seleziona una sede</option>
                                    @foreach ($customerSites as $site)
                                        <option value="{{ $site->id }}" @selected((string) old('customer_site_id', request('site_id')) === (string) $site->id)>
                                            {{ $site->customer?->name }} · {{ $site->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="md:col-span-2">
                                <label for="title" class="mb-1.5 block text-sm font-medium text-ink-700">Titolo</label>
                                <input id="title" type="text" name="title" value="{{ old('title') }}" required maxlength="255" placeholder="Es. Installazione FTTH" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
                            </div>

                            <div>
                                <label for="scheduled_start" class="mb-1.5 block text-sm font-medium text-ink-700">Inizio</label>
                                <input id="scheduled_start" type="datetime-local" name="scheduled_start" value="{{ old('scheduled_start', \App\Support\LocalDate::wallClock()->addHour()->startOfHour()->format('Y-m-d\TH:i')) }}" required class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
                            </div>

                            <div>
                                <label for="scheduled_end" class="mb-1.5 block text-sm font-medium text-ink-700">Fine</label>
                                <input id="scheduled_end" type="datetime-local" name="scheduled_end" value="{{ old('scheduled_end', \App\Support\LocalDate::wallClock()->addHours(2)->startOfHour()->format('Y-m-d\TH:i')) }}" required class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
                            </div>

                            <div>
                                <label for="technician_id" class="mb-1.5 block text-sm font-medium text-ink-700">Tecnico</label>
                                <select id="technician_id" name="technician_id" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
                                    <option value="">Da assegnare</option>
                                    @foreach ($assignableUsers as $assignable)
                                        <option value="{{ $assignable->id }}" @selected((string) old('technician_id') === (string) $assignable->id)>{{ $assignable->name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label for="priority" class="mb-1.5 block text-sm font-medium text-ink-700">Priorità</label>
                                <select id="priority" name="priority" required class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
                                    <option value="low" @selected(old('priority') === 'low')>Bassa</option>
                                    <option value="medium" @selected(old('priority', 'medium') === 'medium')>Media</option>
                                    <option value="high" @selected(old('priority') === 'high')>Alta</option>
                                    <option value="urgent" @selected(old('priority') === 'urgent')>Urgente</option>
                                </select>
                            </div>

                            <input type="hidden" name="status" value="scheduled">

                            <div class="md:col-span-2">
                                <label for="description" class="mb-1.5 block text-sm font-medium text-ink-700">Descrizione</label>
                                <textarea id="description" name="description" rows="3" maxlength="5000" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60" placeholder="Note operative per il tecnico">{{ old('description') }}</textarea>
                            </div>
                        </div>
                    </div>

                    <div class="flex justify-end gap-3 border-t border-ink-100 bg-ink-50/70 px-6 py-4">
                        <button @click="$dispatch('close-modal', 'new-work-order')" type="button" class="rounded-xl px-4 py-2.5 text-sm font-semibold text-ink-600 transition hover:bg-white">Annulla</button>
                        <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700">Crea workorder</button>
                    </div>
                </form>
            </x-modal>

            {{-- Un solo modale di modifica condiviso da tutte le righe (non uno
                 per ordine: con decine di workorder visibili sarebbe HTML
                 sprecato) - "editing" viene popolato da openEdit() leggendo
                 workOrdersById, passato una volta sola in x-data. --}}
            <x-modal name="edit-work-order" max-width="2xl">
                <form method="POST" :action="'{{ url('/work-orders') }}/' + editing.id">
                    @csrf
                    @method('PATCH')
                    <div class="flex items-start justify-between gap-4 border-b border-ink-100 px-6 py-5">
                        <div>
                            <h2 class="text-lg font-semibold text-ink-900">Assegna / Modifica ordine</h2>
                            <p class="mt-1 text-sm text-ink-500" x-text="editing.title"></p>
                        </div>
                    </div>

                    <div class="space-y-5 p-6">
                        <div class="grid gap-5 md:grid-cols-2">
                            <div class="md:col-span-2">
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Cliente e sede</label>
                                <select name="customer_site_id" required x-model="editing.customer_site_id" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
                                    @foreach ($customerSites as $site)
                                        <option value="{{ $site->id }}">{{ $site->customer?->name }} · {{ $site->name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            @if (app(\App\Support\Sequences\SequenceGenerator::class)->isEditable('work_order'))
                                <div class="md:col-span-2">
                                    <label for="edit-code" class="mb-1.5 block text-sm font-medium text-ink-700">Codice</label>
                                    <input type="text" id="edit-code" name="code" required maxlength="30" x-model="editing.code" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 font-mono text-sm text-ink-800 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
                                </div>
                            @endif

                            <div class="md:col-span-2">
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Titolo</label>
                                <input type="text" name="title" required maxlength="255" x-model="editing.title" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
                            </div>

                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Inizio</label>
                                <input type="datetime-local" name="scheduled_start" required x-model="editing.scheduled_start" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
                            </div>

                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Fine</label>
                                <input type="datetime-local" name="scheduled_end" required x-model="editing.scheduled_end" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
                            </div>

                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Tecnico</label>
                                <select name="technician_id" x-model="editing.technician_id" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
                                    <option value="">Da assegnare</option>
                                    @foreach ($assignableUsers as $assignable)
                                        <option value="{{ $assignable->id }}">{{ $assignable->name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Priorità</label>
                                <select name="priority" required x-model="editing.priority" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
                                    <option value="low">Bassa</option>
                                    <option value="medium">Media</option>
                                    <option value="high">Alta</option>
                                    <option value="urgent">Urgente</option>
                                </select>
                            </div>

                            <div class="md:col-span-2">
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Descrizione</label>
                                <textarea name="description" rows="3" maxlength="5000" x-model="editing.description" class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="flex justify-end gap-3 border-t border-ink-100 bg-ink-50/70 px-6 py-4">
                        <button @click="$dispatch('close-modal', 'edit-work-order')" type="button" class="rounded-xl px-4 py-2.5 text-sm font-semibold text-ink-600 transition hover:bg-white">Annulla</button>
                        <button type="submit" class="rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700">Salva</button>
                    </div>
                </form>
            </x-modal>
        @endif
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('workOrdersList', ({ workOrdersById, canAssign }) => ({
                search: '',
                statusFilter: '',
                workOrdersById,
                canAssign,
                editing: {},

                matches(status, searchText) {
                    const term = this.search.trim().toLocaleLowerCase('it');
                    return (this.statusFilter === '' || this.statusFilter === status)
                        && (term === '' || searchText.includes(term));
                },

                openEdit(id) {
                    this.editing = { ...this.workOrdersById[id] };
                    this.$dispatch('open-modal', 'edit-work-order');
                },
            }));
        });
    </script>
@endsection
