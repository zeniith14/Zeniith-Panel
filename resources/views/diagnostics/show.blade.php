@extends('layouts.app')

@section('title', 'Diagnostica Rete')

@php
    $nothingConfiguredAnywhere = $panels->every(
        fn ($panel) => ! $panel['zabbix']['is_configured'] && ! $panel['radius']['is_configured']
    );
@endphp

@section('content')

    @php
        $tourSteps = [
            ['selector' => '[data-tour="diagnostics-panels"]', 'title' => 'Dati in tempo reale', 'text' => 'Zabbix (stato dell\'apparato: uptime, CPU, traffico) e FreeRadius (sessione PPPoE: IP assegnato, traffico consumato), aggiornati per ogni sede configurata.'],
        ];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    <a href="{{ route('clients.show', $customer) }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-500 transition hover:text-brand-600">
        <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4"><path d="m15 6-6 6 6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Torna al dettaglio cliente
    </a>

    <div class="mb-6 flex items-center gap-4">
        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-brand-500 text-base font-semibold text-white">
            {{ strtoupper(substr($customer->name, 0, 2)) }}
        </span>
        <div>
            <h2 class="text-xl font-light text-ink-800">Diagnostica di rete</h2>
            <p class="mt-0.5 text-sm text-ink-500">
                {{ $customer->name }}
                @if ($panels->count() > 1)
                    · {{ $panels->count() }} sedi
                @endif
            </p>
        </div>
    </div>

    @if ($nothingConfiguredAnywhere)
        {{-- Empty state elegante: nessun grafico vuoto o rotto --}}
        <div
            x-data="{ show: false }"
            x-init="$nextTick(() => show = true)"
            x-show="show"
            x-transition:enter="transition ease-spring duration-300"
            x-transition:enter-start="opacity-0 translate-y-3"
            x-transition:enter-end="opacity-100 translate-y-0"
            class="flex flex-col items-center justify-center rounded-2xl border border-dashed border-ink-200 bg-white px-6 py-16 text-center shadow-sm shadow-ink-900/5"
        >
            {{-- Icona router "sbarrato" --}}
            <div class="mb-5 flex h-16 w-16 items-center justify-center rounded-2xl bg-ink-100">
                <svg viewBox="0 0 24 24" fill="none" class="h-8 w-8 text-ink-400">
                    <rect x="3" y="10" width="18" height="8" rx="2" stroke="currentColor" stroke-width="1.6"/>
                    <path d="M7 10V8a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v2" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
                    <circle cx="8" cy="14" r="0.9" fill="currentColor"/>
                    <circle cx="11" cy="14" r="0.9" fill="currentColor"/>
                    <path d="M3 3l18 18" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
                </svg>
            </div>
            <h3 class="text-base font-semibold text-ink-800">Nessun servizio di diagnostica configurato per questo cliente</h3>
            <p class="mt-1.5 max-w-md text-sm text-ink-500">
                @if ($panels->isEmpty())
                    Questo cliente non ha ancora nessuna sede registrata. Aggiungine una dalla scheda cliente per poter configurare la diagnostica di rete.
                @else
                    Nessuna delle sue sedi ha parametri di rete configurati. Apri la scheda cliente, tab "Sedi e servizi", e configura Zabbix e/o RADIUS per la sede che vuoi monitorare.
                @endif
            </p>
            <a
                href="{{ route('clients.show', $customer) }}"
                class="mt-6 inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-700"
            >
                <x-icon name="cog" class="h-4 w-4" />
                Configura parametri di rete
            </a>
        </div>
    @else
        <div data-tour="diagnostics-panels" class="space-y-8">
            @foreach ($panels as $panel)
                @php
                    $site = $panel['site'];
                    $zabbix = $panel['zabbix'];
                    $radius = $panel['radius'];
                    $siteConfigured = $zabbix['is_configured'] || $radius['is_configured'];
                @endphp

                @if ($siteConfigured)
                    <div>
                        @if ($panels->count() > 1)
                            <div class="mb-3 flex items-center gap-2">
                                <x-icon name="map-pin" class="h-4 w-4 text-brand-500" />
                                <h3 class="text-sm font-semibold text-ink-900">{{ $site->name ?: 'Sede' }}</h3>
                                <span class="text-xs text-ink-400">{{ $site->fullAddress() }}</span>
                            </div>
                        @endif

                        <div class="space-y-4">
                            {{-- Pannello Zabbix --}}
                            @if ($zabbix['is_configured'])
                                <div
                                    x-data="{ show: false }"
                                    x-init="$nextTick(() => show = true)"
                                    x-show="show"
                                    x-transition:enter="transition ease-spring duration-300"
                                    x-transition:enter-start="opacity-0 translate-y-3"
                                    x-transition:enter-end="opacity-100 translate-y-0"
                                    class="overflow-hidden rounded-2xl border border-white/10 bg-gradient-to-br from-ink-950 via-ink-900 to-brand-950 p-6 text-ink-100 shadow-2xl shadow-black/30"
                                >
                                    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                                        <div class="flex items-center gap-2.5">
                                            <x-icon name="signal" class="h-5 w-5 text-brand-300" />
                                            <h3 class="text-sm font-semibold uppercase tracking-wide text-white">Zabbix: Monitoraggio apparato</h3>
                                        </div>
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-success-500/15 px-3 py-1 text-xs font-medium text-success-300">
                                            <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-success-400"></span>
                                            {{ $zabbix['status'] === 'online' ? 'Online' : ucfirst($zabbix['status']) }}
                                        </span>
                                    </div>

                                    <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                                        <div class="rounded-xl bg-white/5 p-4">
                                            <p class="text-xs text-ink-300">Uptime</p>
                                            <p class="mt-1 text-xl font-semibold text-white">{{ $zabbix['uptime_percent'] }}%</p>
                                        </div>
                                        <div class="rounded-xl bg-white/5 p-4">
                                            <p class="text-xs text-ink-300">CPU Load</p>
                                            <p class="mt-1 text-xl font-semibold text-white">{{ $zabbix['cpu_load'] }}%</p>
                                        </div>
                                        <div class="rounded-xl bg-white/5 p-4">
                                            <p class="text-xs text-ink-300">Traffico In</p>
                                            <p class="mt-1 text-xl font-semibold text-white">{{ $zabbix['traffic_in_mbps'] }} <span class="text-xs font-normal text-ink-400">Mbps</span></p>
                                        </div>
                                        <div class="rounded-xl bg-white/5 p-4">
                                            <p class="text-xs text-ink-300">Traffico Out</p>
                                            <p class="mt-1 text-xl font-semibold text-white">{{ $zabbix['traffic_out_mbps'] }} <span class="text-xs font-normal text-ink-400">Mbps</span></p>
                                        </div>
                                    </div>

                                    <p class="mt-3 text-xs text-ink-400">Ultimo controllo: {{ \Carbon\Carbon::parse($zabbix['last_check'])->toDisplayTimezone()->translatedFormat('d/m/Y H:i') }}</p>
                                </div>
                            @endif

                            {{-- Pannello FreeRadius --}}
                            @if ($radius['is_configured'])
                                <div
                                    x-data="{ show: false }"
                                    x-init="$nextTick(() => show = true)"
                                    x-show="show"
                                    x-transition:enter="transition ease-spring duration-300"
                                    x-transition:enter-start="opacity-0 translate-y-3"
                                    x-transition:enter-end="opacity-100 translate-y-0"
                                    class="rounded-2xl border border-ink-200 bg-white p-6 shadow-sm shadow-ink-900/5"
                                >
                                    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
                                        <div class="flex items-center gap-2.5">
                                            <x-icon name="bolt" class="h-5 w-5 text-brand-500" />
                                            <h3 class="text-sm font-semibold text-ink-900">FreeRadius: Sessione attiva</h3>
                                        </div>
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-success-50 px-3 py-1 text-xs font-medium text-success-700">
                                            <span class="h-1.5 w-1.5 rounded-full bg-success-500"></span>
                                            {{ $radius['session_status'] === 'active' ? 'Sessione attiva' : ucfirst($radius['session_status']) }}
                                        </span>
                                    </div>

                                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                        <div class="rounded-xl bg-ink-50 p-4">
                                            <p class="text-xs text-ink-500">IP assegnato</p>
                                            <p class="mt-1 font-mono text-base font-semibold text-ink-900">{{ $radius['ip_assigned'] }}</p>
                                        </div>
                                        <div class="rounded-xl bg-ink-50 p-4">
                                            <p class="text-xs text-ink-500">Uptime sessione</p>
                                            <p class="mt-1 text-base font-semibold text-ink-900">{{ $radius['session_uptime'] }}</p>
                                        </div>
                                        <div class="rounded-xl bg-ink-50 p-4">
                                            <p class="text-xs text-ink-500">Traffico consumato</p>
                                            <p class="mt-1 text-base font-semibold text-ink-900">{{ $radius['data_usage_gb'] }} GB</p>
                                        </div>
                                    </div>

                                    <p class="mt-3 text-xs text-ink-400">Ultimo controllo: {{ \Carbon\Carbon::parse($radius['last_check'])->toDisplayTimezone()->translatedFormat('d/m/Y H:i') }}</p>
                                </div>
                            @endif
                        </div>
                    </div>
                @endif
            @endforeach
        </div>
    @endif

@endsection
