@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')

    @php
        $workOrderMeta = [
            'scheduled' => ['label' => 'Pianificato', 'class' => 'bg-info-50 text-info-700'],
            'in_progress' => ['label' => 'In corso', 'class' => 'bg-warning-50 text-warning-700'],
        ];
        // Solo gli step di sezioni davvero presenti in pagina: uno step del
        // tour che punta a un selettore mai renderizzato (perché l'utente
        // non ha il permesso corrispondente) resterebbe comunque nel JSON
        // incorporato nella pagina, anche a sezione nascosta.
        $tourSteps = [];
        if ($canSeeWorkOrders) {
            $tourSteps[] = ['selector' => '[data-tour="my-work-orders"]', 'title' => 'I tuoi interventi', 'text' => 'Gli ordini di lavoro assegnati a te, ancora aperti - i più urgenti/scaduti in cima. Clicca "Compila rapporto" per chiuderli.'];
        }
        $tourSteps[] = ['selector' => '[data-tour="quick-links"]', 'title' => 'Accesso rapido', 'text' => 'Le sezioni che usi più spesso, un click dalla home invece di passare dal menu laterale.'];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    <x-getting-started />

    <div class="mb-6">
        <h1 class="text-xl font-light text-ink-800">Ciao, {{ auth()->user()->name }}</h1>
        <p class="mt-1 text-sm text-ink-500">{{ now()->toDisplayTimezone()->translatedFormat('l d F Y') }}</p>
    </div>

    @if ($canSeeWorkOrders)
        <div data-tour="my-work-orders" class="overflow-hidden border border-ink-200 bg-white">
            <div class="flex items-center justify-between gap-4 border-b border-ink-100 px-5 py-4">
                <div>
                    <h2 class="text-xs font-semibold uppercase tracking-wide text-ink-700">I tuoi interventi</h2>
                    <p class="text-xs text-ink-500">
                        {{ $myWorkOrdersCount }} {{ $myWorkOrdersCount === 1 ? 'aperto' : 'aperti' }}
                        @if ($myOverdueCount > 0)
                            · <span class="font-medium text-critical-600">{{ $myOverdueCount }} in ritardo</span>
                        @endif
                    </p>
                </div>
                <a href="{{ route('work-orders.index') }}" class="text-xs font-medium text-brand-600 hover:underline">Vai alla board →</a>
            </div>

            <ul class="divide-y divide-ink-100">
                @forelse ($myWorkOrders as $wo)
                    @php $isOverdue = $wo->scheduled_end->lessThan(\App\Support\LocalDate::wallClock()); @endphp
                    <li class="flex flex-wrap items-center gap-4 px-5 py-4 {{ $isOverdue ? 'bg-critical-50/40' : '' }}">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl {{ $isOverdue ? 'bg-critical-50 text-critical-600' : 'bg-brand-50 text-brand-600' }}">
                            <x-icon name="bolt" class="h-5 w-5" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-ink-900">{{ $wo->title }}</p>
                            <p class="truncate text-xs text-ink-500">
                                {{ $wo->site?->customer?->name ?? 'Cliente da associare' }} · {{ $wo->site?->name }}
                            </p>
                        </div>
                        <span class="shrink-0 text-xs {{ $isOverdue ? 'font-semibold text-critical-600' : 'text-ink-500' }}">
                            @if ($isOverdue)
                                <x-icon name="bolt" class="mr-0.5 inline h-3 w-3" />
                            @endif
                            {{ $wo->scheduled_start->translatedFormat('d M, H:i') }}
                        </span>
                        <span class="shrink-0 zn-badge {{ $workOrderMeta[$wo->status]['class'] ?? 'bg-ink-100 text-ink-500' }}">
                            {{ $workOrderMeta[$wo->status]['label'] ?? ucfirst($wo->status) }}
                        </span>
                        @can('intervention_reports.create')
                            <a href="{{ route('intervention-reports.create', $wo) }}" class="shrink-0 text-xs font-medium text-brand-600 hover:underline">
                                {{ $wo->interventionReport ? 'Vedi rapporto' : 'Compila rapporto' }}
                            </a>
                        @endcan
                    </li>
                @empty
                    <li class="px-5 py-10 text-center text-sm text-ink-400">
                        Nessun intervento aperto assegnato a te al momento.
                        @if ($otherOpenCount > 0)
                            <br class="mb-1" />
                            <span class="text-xs">
                                Ci sono {{ $otherOpenCount }} altri ordini di lavoro aperti in azienda: se dovresti vederne qui uno,
                                controlla che il campo "Tecnico" coincida esattamente col tuo nome ({{ auth()->user()->name }}).
                            </span>
                        @endif
                    </li>
                @endforelse
            </ul>
        </div>
    @endif

    @can('alerts.view')
        <x-system-alert-list :alerts="$openAlerts" />
    @endcan

    {{-- Accesso rapido: solo le voci per cui l'utente ha davvero il permesso --}}
    @php
        $quickLinks = collect([
            ['permission' => 'clients.view', 'label' => 'Clienti', 'icon' => 'users', 'route' => 'clients.index'],
            ['permission' => 'work_orders.view', 'label' => 'Ordini di lavoro', 'icon' => 'document', 'route' => 'work-orders.index'],
            ['permission' => 'network_status.view', 'label' => 'Network Status', 'icon' => 'signal', 'route' => 'network-status.index'],
        ])->filter(fn (array $link) => auth()->user()->can($link['permission']));
    @endphp

    @if ($quickLinks->isNotEmpty())
        <div data-tour="quick-links" class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($quickLinks as $link)
                <a
                    href="{{ route($link['route']) }}"
                    class="flex items-center gap-3 rounded-2xl border border-ink-200 bg-white p-4 shadow-sm shadow-ink-900/5 transition hover:border-brand-200 hover:shadow-md"
                >
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600">
                        <x-icon :name="$link['icon']" class="h-5 w-5" />
                    </span>
                    <span class="text-sm font-medium text-ink-900">{{ $link['label'] }}</span>
                </a>
            @endforeach
        </div>
    @endif

@endsection
