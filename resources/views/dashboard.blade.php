@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')

    @php
        $tourSteps = [
            ['selector' => '[data-tour="sidebar-nav"]', 'title' => 'Il menu laterale', 'text' => 'Da qui raggiungi tutte le sezioni del gestionale: Clienti, Ordini di lavoro, Network Status e, se sei root, Impostazioni e gestione utenti. Le voci che vedi dipendono dai permessi del tuo account.'],
            ['selector' => '[data-tour="dashboard-stats"]', 'title' => 'Statistiche a colpo d’occhio', 'text' => 'Un riepilogo generale, sempre aggiornato: clienti attivi, sedi in provisioning, sedi attive, ordini di lavoro aperti.'],
            ['selector' => '[data-tour="dashboard-provisioning"]', 'title' => 'Ultimi siti provisionati', 'text' => 'Lo stato più recente della state machine di provisioning delle sedi. Il bottone "Aggiorna" ricarica i dati.'],
            ['selector' => '[data-tour="topbar-tutorial"]', 'title' => 'Puoi rifarlo quando vuoi', 'text' => 'Ogni pagina ha il suo tour: clicca di nuovo su "Tutorial" in qualsiasi momento per rivedere le spiegazioni di quella pagina.'],
        ];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    <x-getting-started />

    {{-- Stat cards: numeri reali, non un esempio - vedi DashboardController --}}
    <div data-tour="dashboard-stats" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-stat-card label="Clienti attivi" :value="number_format($activeCustomersCount, 0, ',', '.')" icon="users" accent="brand" />
        <x-stat-card label="Sedi in provisioning" :value="number_format($provisioningSitesCount, 0, ',', '.')" icon="bolt" accent="amber" />
        <x-stat-card label="Sedi attive" :value="number_format($activeSitesCount, 0, ',', '.')" icon="signal" accent="emerald" />
        <x-stat-card
            label="Ordini di lavoro aperti"
            :value="number_format($openWorkOrdersCount, 0, ',', '.')"
            :trend="$overdueWorkOrdersCount > 0 ? '-'.$overdueWorkOrdersCount.' in ritardo' : null"
            icon="document"
            accent="rose"
        />
    </div>

    <div
        data-tour="dashboard-provisioning"
        class="mt-4 overflow-hidden border border-ink-200 bg-white"
    >
        <div class="flex items-center justify-between gap-4 border-b border-ink-200 px-4 py-3">
            <div>
                <h2 class="text-xs font-semibold uppercase tracking-wide text-ink-700">Sedi in provisioning</h2>
                <p class="text-xs text-ink-500">Le ultime 5 sedi con stato "in provisioning", aggiornate più di recente</p>
            </div>
            @can('clients.create')
                <a
                    href="{{ route('clients.create') }}"
                    class="inline-flex items-center gap-1.5 rounded bg-brand-600 px-3 py-1.5 text-xs font-medium text-white transition hover:bg-brand-700"
                >
                    <x-icon name="plus" class="h-4 w-4" />
                    Nuovo cliente
                </a>
            @endcan
        </div>

        <div class="divide-y divide-ink-100">
            @forelse ($recentProvisioningSites as $site)
                <a
                    href="{{ route('clients.show', $site->customer_id) }}"
                    class="flex items-center gap-4 px-5 py-4 transition hover:bg-brand-50/70"
                >
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600">
                        <x-icon name="map-pin" class="h-5 w-5" />
                    </div>

                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-ink-900">{{ $site->customer?->name ?? 'Cliente non disponibile' }}</p>
                        <p class="truncate text-xs text-ink-500">{{ $site->name }}{{ $site->city ? " · {$site->city}" : '' }}</p>
                    </div>

                    @if ($site->bandwidth_down_mbps || $site->bandwidth_up_mbps)
                        <span class="hidden shrink-0 text-xs text-ink-500 sm:block">
                            {{ $site->bandwidth_down_mbps ?? '?' }}/{{ $site->bandwidth_up_mbps ?? '?' }} Mbps
                        </span>
                    @endif

                    <span class="zn-badge shrink-0 bg-warning-50 text-warning-700">
                        Provisioning
                    </span>
                </a>
            @empty
                <p class="px-5 py-10 text-center text-sm text-ink-400">Nessuna sede in provisioning al momento.</p>
            @endforelse
        </div>
    </div>

@endsection

@section('aside')
    <div class="px-5 py-5">
        <h2 class="text-xl font-light text-ink-800">Storico delle attività</h2>

        <ul class="mt-4 divide-y divide-ink-100">
            @forelse ($recentActivity as $log)
                <li class="flex gap-3 py-3">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-500 text-xs font-semibold text-white">
                        {{ strtoupper(mb_substr($log->user?->name ?? '?', 0, 2)) }}
                    </span>
                    <div class="min-w-0 text-sm text-ink-700">
                        <p>
                            <span class="font-semibold text-ink-800">{{ $log->user?->name ?? 'Sistema' }}</span>
                            {{ mb_strtolower($log->label()) }}
                            @if ($log->workOrder)
                                <a href="{{ route('work-orders.show', $log->workOrder) }}" class="font-semibold text-brand-600 hover:underline">{{ $log->workOrder->title }}</a>
                            @endif
                        </p>
                        @if (filled($log->describe()))
                            <p class="truncate text-xs text-ink-500">{{ $log->describe() }}</p>
                        @endif
                        <p class="mt-0.5 text-xs text-ink-400">{{ $log->created_at->toDisplayTimezone()->format('d/m/Y H:i') }}</p>
                    </div>
                </li>
            @empty
                <li class="py-6 text-center text-sm text-ink-400">Nessuna attività recente.</li>
            @endforelse
        </ul>
    </div>
@endsection
