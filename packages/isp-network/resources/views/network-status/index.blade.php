@extends('layouts.app')

@section('title', 'Network Status')

@section('content')
    @php
        $statusLabels = [
            'pending' => 'In attesa',
            'validating' => 'In validazione',
            'provisioning' => 'Provisioning',
            'active' => 'Attivo',
            'suspended' => 'Sospeso',
            'released' => 'Rilasciato',
            'error' => 'Errore',
        ];
        $statusClasses = [
            'pending' => 'bg-ink-100 text-ink-600',
            'validating' => 'bg-violet-50 text-violet-700',
            'provisioning' => 'bg-warning-50 text-warning-700',
            'active' => 'bg-success-50 text-success-700',
            'suspended' => 'bg-critical-50 text-critical-700',
            'released' => 'bg-info-50 text-info-700',
            'error' => 'bg-critical-50 text-critical-700',
        ];
    @endphp

    @php
        $tourSteps = [
            ['selector' => '[data-tour="network-stats"]', 'title' => 'Colpo d\'occhio operativo', 'text' => 'Sedi attive, in provisioning, allarmi sui servizi e workorder aperti: lo stato generale della rete in 4 numeri.'],
            ['selector' => '[data-tour="network-recent"]', 'title' => 'Ultimi servizi aggiornati', 'text' => 'Le assegnazioni di rete più recenti, con lo stato del provisioning per ciascuna.'],
            ['selector' => '[data-tour="network-distribution"]', 'title' => 'Distribuzione per stato', 'text' => 'Quanti servizi sono in ogni fase del ciclo di provisioning, da qui puoi anche raggiungere le impostazioni FreeRADIUS.'],
        ];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-ink-400">Panoramica di rete</p>
            <h1 class="mt-1 text-xl font-light text-ink-800">Network Status</h1>
            <p class="mt-1 text-sm text-ink-500">Stato operativo di sedi, servizi e interventi, separato dalle configurazioni delle integrazioni.</p>
        </div>
        <div class="inline-flex w-fit items-center gap-2 rounded-full border border-success-200 bg-success-50 px-3 py-1.5 text-xs font-semibold text-success-700">
            <span class="h-2 w-2 rounded-full bg-success-500 shadow-[0_0_0_4px_rgb(16_185_129_/_0.14)]"></span>
            Monitoraggio operativo
        </div>
    </div>

    <div data-tour="network-stats" class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Sedi attive" :value="$activeSites" icon="map-pin" accent="emerald" />
        <x-stat-card label="In provisioning" :value="$provisioningSites" icon="bolt" accent="amber" />
        <x-stat-card label="Allarmi servizi" :value="$serviceAlerts" icon="signal" accent="rose" />
        <x-stat-card label="Workorder aperti" :value="$openWorkOrders" icon="document" accent="brand" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-[minmax(0,1.35fr)_minmax(300px,0.65fr)]">
        <section data-tour="network-recent" class="overflow-hidden border border-ink-200 bg-white">
            <div class="flex items-center justify-between gap-4 border-b border-ink-100 px-5 py-4">
                <div>
                    <h2 class="text-xs font-semibold uppercase tracking-wide text-ink-700">Ultimi servizi aggiornati</h2>
                    <p class="text-xs text-ink-500">Vista operativa delle assegnazioni di rete più recenti.</p>
                </div>
                <span class="zn-badge bg-ink-50 text-ink-500">{{ $recentServices->count() }} elementi</span>
            </div>

            <div class="divide-y divide-ink-100">
                @forelse ($recentServices as $service)
                    <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600">
                            <x-icon name="signal" class="h-5 w-5" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-semibold text-ink-900">{{ $service->label ?: $service->service_type }}</p>
                            <p class="truncate text-xs text-ink-500">
                                {{ $service->site?->customer?->name ?? 'Cliente non disponibile' }} · {{ $service->site?->name ?? 'Sede non disponibile' }}
                            </p>
                        </div>
                        <span class="w-fit zn-badge {{ $statusClasses[$service->status] ?? 'bg-ink-100 text-ink-600' }}">
                            {{ $statusLabels[$service->status] ?? ucfirst($service->status) }}
                        </span>
                    </div>
                @empty
                    <div class="px-5 py-14 text-center">
                        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-ink-50 text-ink-400">
                            <x-icon name="signal" class="h-6 w-6" />
                        </div>
                        <p class="mt-3 text-sm font-semibold text-ink-700">Nessun servizio disponibile</p>
                        <p class="mt-1 text-xs text-ink-400">Le assegnazioni compariranno qui appena saranno configurate.</p>
                    </div>
                @endforelse
            </div>
        </section>

        <section data-tour="network-distribution" class="rounded-2xl border border-ink-200 bg-white p-5 shadow-sm shadow-ink-900/5">
            <div>
                <h2 class="text-xs font-semibold uppercase tracking-wide text-ink-700">Distribuzione stati</h2>
                <p class="mt-1 text-xs text-ink-500">Servizi raggruppati per fase del ciclo di provisioning.</p>
            </div>

            <div class="mt-5 space-y-3">
                @foreach ($statusLabels as $status => $label)
                    @php($count = (int) ($serviceStatusCounts[$status] ?? 0))
                    <div class="flex items-center gap-3">
                            <span class="h-2.5 w-2.5 rounded-full {{ explode(' ', $statusClasses[$status])[0] ?? 'bg-ink-200' }}"></span>
                        <span class="min-w-0 flex-1 text-sm text-ink-600">{{ $label }}</span>
                        <span class="rounded-lg bg-ink-50 px-2 py-1 text-xs font-semibold text-ink-700">{{ $count }}</span>
                    </div>
                @endforeach
            </div>

            @can('freeradius_settings.view')
                <a href="{{ route('settings.freeradius') }}" class="mt-6 flex items-center justify-between rounded-xl border border-ink-100 bg-ink-50 px-4 py-3 text-sm font-semibold text-ink-700 transition hover:border-brand-200 hover:bg-brand-50 hover:text-brand-700">
                    Configura FreeRADIUS in Integrazioni
                    <span aria-hidden="true">→</span>
                </a>
            @endcan
        </section>
    </div>
@endsection
