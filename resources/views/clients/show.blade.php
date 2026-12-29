@extends('layouts.app')

@section('title', $customer->name)

@php
    // Stili condivisi per la state machine di provisioning (sedi e servizi) -
    // stesso vocabolario di 4 colori di stato usato in tutta l'app (vedi
    // resources/css/app.css), non più un colore diverso per ogni stato:
    // "sospeso" ed "errore" sono entrambi critical (si distinguono per
    // etichetta, non serviva un quinto colore solo per loro).
    $statusMeta = [
        'pending' => ['label' => 'In attesa', 'class' => 'bg-ink-100 text-ink-600'],
        'validating' => ['label' => 'Validazione', 'class' => 'bg-info-50 text-info-700'],
        'provisioning' => ['label' => 'Provisioning', 'class' => 'bg-warning-50 text-warning-700'],
        'active' => ['label' => 'Attivo', 'class' => 'bg-success-50 text-success-700'],
        'suspended' => ['label' => 'Sospeso', 'class' => 'bg-critical-50 text-critical-700'],
        'released' => ['label' => 'Rilasciato', 'class' => 'bg-ink-100 text-ink-500'],
        'error' => ['label' => 'Errore', 'class' => 'bg-critical-50 text-critical-700'],
    ];

    $customerStatusMeta = [
        'active' => ['label' => 'Attivo', 'class' => 'bg-success-50 text-success-700'],
        'suspended' => ['label' => 'Sospeso', 'class' => 'bg-warning-50 text-warning-700'],
        'archived' => ['label' => 'Archiviato', 'class' => 'bg-ink-100 text-ink-600'],
    ];

    $workOrderMeta = [
        'scheduled' => ['label' => 'Pianificato', 'class' => 'bg-info-50 text-info-700'],
        'in_progress' => ['label' => 'In corso', 'class' => 'bg-warning-50 text-warning-700'],
        'completed' => ['label' => 'Completato', 'class' => 'bg-success-50 text-success-700'],
        'cancelled' => ['label' => 'Annullato', 'class' => 'bg-ink-100 text-ink-500'],
    ];

    $allWorkOrders = $customer->sites->flatMap->workOrders->sortByDesc('scheduled_start');
    $hasIpAssignmentsRelation = $customer->sites->first() && $customer->sites->first()->isRelation('ipAssignments');
    $allIpAssignments = $hasIpAssignmentsRelation ? $customer->sites->flatMap->ipAssignments : collect();
    $allAssetAssignments = $customer->sites->flatMap->activeAssetAssignments;

    $connectionTypeLabels = [
        'static_ip' => 'IP Statico',
        'pppoe' => 'PPPoE',
        'dhcp' => 'DHCP',
    ];

    $categoryLabels = [
        'router' => 'Router',
        'ont' => 'ONT',
        'antenna' => 'Antenna',
        'switch' => 'Switch',
        'access_point' => 'Access Point',
        'modem' => 'Modem',
    ];
@endphp

@section('content')

    @php
        $tourSteps = [
            ['selector' => '[data-tour="client-header"]', 'title' => 'Scheda cliente', 'text' => 'Nome e stato del cliente. Da qui scrivi una nota, pianifichi un\'attività e apri cartelle, report e modifica dei dati, se hai i permessi.'],
            ['selector' => '[data-tour="client-tabs"]', 'title' => 'Le sezioni del cliente', 'text' => 'Panoramica con cronologia, note e attività da fare; poi Sedi e connettività, e Assistenza e apparati.'],
            ['selector' => '[data-tour="client-sites"]', 'title' => 'Sedi e servizi', 'text' => 'Ogni sede del cliente, con i servizi attivi e il loro stato. Da qui, se hai i permessi, configuri anche Zabbix/RADIUS per ogni sede.'],
        ];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    {{-- Breadcrumb / back --}}
    <a href="{{ route('clients.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-500 transition hover:text-brand-600">
        <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4"><path d="m15 6-6 6 6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Torna all'elenco clienti
    </a>

    @if (session('agent_token'))
        <div class="mb-6 rounded-2xl border border-warning-600/20 bg-warning-50 p-5 text-sm text-warning-700">
            <p class="font-semibold">Token agente per {{ session('agent_machine_id') }}</p>
            <p class="mt-1 text-xs">Copialo ora: per sicurezza non sarà più mostrato.</p>
            <code class="mt-3 block select-all break-all rounded-xl bg-white px-4 py-3 font-mono text-xs text-ink-800">{{ session('agent_token') }}</code>
        </div>
    @endif

    {{-- Header cliente --}}
    <div data-tour="client-header" class="mb-5 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-ink-200 bg-white px-6 py-5 shadow-sm shadow-ink-900/5">
        <div class="flex items-center gap-4">
            <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-brand-500 text-lg font-semibold text-white">
                {{ strtoupper(substr($customer->name, 0, 2)) }}
            </span>
            <div>
                <h2 class="text-xl font-semibold text-ink-900">{{ $customer->name }}</h2>
                <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-ink-600">
                    <span class="zn-badge {{ $customerStatusMeta[$customer->status]['class'] ?? 'bg-ink-100 text-ink-600' }}">{{ $customerStatusMeta[$customer->status]['label'] ?? $customer->status }}</span>
                    @if ($customer->created_at) Cliente dal {{ $customer->created_at->translatedFormat('j F Y') }} @endif
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-1.5">
            @can('view', $folderRoot)
                <a
                    href="{{ route('customer-folders.index', $customer) }}"
                    class="inline-flex items-center gap-2 rounded-xl border border-ink-200 px-3 py-2 text-sm font-medium text-ink-600 transition hover:bg-ink-50"
                >
                    <x-icon name="folder" class="h-4 w-4" />
                    Cartelle
                </a>
            @endcan
            @can('services.control')
                @if (\Illuminate\Support\Facades\Route::has('clients.control.index'))
                    <a
                        href="{{ route('clients.control.index', $customer) }}"
                        class="inline-flex items-center gap-2 rounded-xl border border-ink-200 px-3 py-2 text-sm font-medium text-ink-600 transition hover:bg-ink-50"
                    >
                        <x-icon name="bolt" class="h-4 w-4" />
                        Controllo servizi
                    </a>
                @endif
            @endcan
            @can('monitoring_reports.view')
                <a
                    href="{{ route('monitoring-reports.index', $customer) }}"
                    class="inline-flex items-center gap-2 rounded-xl border border-ink-200 px-3 py-2 text-sm font-medium text-ink-600 transition hover:bg-ink-50"
                >
                    <x-icon name="receipt" class="h-4 w-4" />
                    Report Zabbix
                </a>
            @endcan
            @can('clients.edit')
                <a
                    href="{{ route('clients.edit', $customer) }}"
                    class="inline-flex items-center gap-2 rounded-xl border border-ink-200 px-3 py-2 text-sm font-medium text-ink-600 transition hover:bg-ink-50"
                >
                    <x-icon name="cog" class="h-4 w-4" />
                    Modifica
                </a>
            @endcan
            @can('clients.notes')
                <button
                    type="button"
                    @click="$dispatch('customer-tab', 'overview'); $dispatch('customer-record:compose', 'activity')"
                    class="inline-flex items-center gap-2 rounded-xl border border-ink-200 px-3 py-2 text-sm font-medium text-ink-600 transition hover:bg-ink-50"
                >
                    <x-icon name="clock" class="h-4 w-4" />
                    Pianifica attività
                </button>
                <button
                    type="button"
                    @click="$dispatch('customer-tab', 'overview'); $dispatch('customer-record:compose', 'note')"
                    class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-3 py-2 text-sm font-semibold text-white transition hover:bg-brand-700"
                >
                    <x-icon name="edit" class="h-4 w-4" />
                    Scrivi nota
                </button>
            @endcan
        </div>
    </div>

    {{-- Record collegati: i contatori arrivano dal core e dai plugin attivi
         (App\Support\CustomerRecord), solo per i moduli che l'utente può aprire. --}}
    @if ($counters->isNotEmpty())
        <nav aria-label="Record collegati" class="mb-5 flex flex-wrap gap-px overflow-hidden rounded-xl border border-ink-200 bg-ink-200">
            @foreach ($counters as $counter)
                <a href="{{ $counter->url }}" class="block min-w-0 grow basis-32 bg-white px-4 py-2.5 transition-colors duration-150 hover:bg-brand-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-500">
                    <span class="flex items-center gap-1.5 text-xs text-ink-600">
                        <x-icon :name="$counter->icon" class="h-4 w-4 shrink-0 text-brand-500" />
                        <span class="truncate">{{ $counter->label }}</span>
                    </span>
                    <span class="mt-0.5 flex flex-wrap items-baseline gap-x-1.5">
                        <span class="text-lg font-semibold tabular-nums text-ink-900">{{ $counter->count }}</span>
                        @if ($counter->detail)
                            <span class="text-xs {{ $counter->alert ? 'font-semibold text-critical-600' : 'text-ink-600' }}">{{ $counter->detail }}</span>
                        @endif
                    </span>
                </a>
            @endforeach
        </nav>
    @endif

    {{-- Aree della scheda. L'ultima aperta si ricorda per questo cliente: dopo
         aver salvato una sede si torna alle sedi, non alla panoramica. --}}
    @php
        $pluginTabs = app(\App\Support\CustomerExtensions\CustomerExtensionRegistry::class)->tabs($customer);
    @endphp
    <div
        x-data="{
            tab: 'overview',
            key: 'customer-tab-{{ $customer->id }}',
            init() {
                const wanted = location.hash === '#sedi' ? 'profile' : sessionStorage.getItem(this.key);
                if (@js(['overview', 'profile', 'assistance', ...$pluginTabs->pluck('key')]).includes(wanted)) this.tab = wanted;
                this.$watch('tab', (value) => sessionStorage.setItem(this.key, value));
            },
        }"
        @customer-tab.window="tab = $event.detail"
    >
        <div data-tour="client-tabs" class="mb-5 flex gap-1 overflow-x-auto rounded-xl bg-ink-100/70 p-1 sm:inline-flex">
            @foreach (['overview' => ['Panoramica', null], 'profile' => ['Sedi e connettività', $customer->sites->count()], 'assistance' => ['Assistenza e apparati', $allWorkOrders->count() + $allAssetAssignments->count()], ...$pluginTabs->mapWithKeys(fn (array $tab): array => [$tab['key'] => [$tab['label'], $tab['count']]])] as $tabKey => [$tabLabel, $tabCount])
                <button
                    @click="tab = '{{ $tabKey }}'"
                    type="button"
                    :aria-pressed="tab === '{{ $tabKey }}'"
                    class="relative whitespace-nowrap rounded-lg px-4 py-2 text-sm font-medium transition-colors duration-200"
                    :class="tab === '{{ $tabKey }}' ? 'text-ink-900' : 'text-ink-600 hover:text-ink-800'"
                >
                    <span x-show="tab === '{{ $tabKey }}'" x-transition.opacity.duration.150ms class="absolute inset-0 rounded-lg bg-white shadow-sm shadow-ink-900/10"></span>
                    <span class="relative">{{ $tabLabel }}
                        @if ($tabCount)
                            <span class="ml-1 rounded-full bg-brand-100 px-1.5 py-0.5 text-xs font-semibold text-brand-700">{{ $tabCount }}</span>
                        @endif
                    </span>
                </button>
            @endforeach
        </div>

        {{-- Panoramica: cronologia, note e attività (isola React) con i dati a lato --}}
        <div x-show="tab === 'overview'" class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_20rem]">
            <section aria-label="Attività del cliente" class="min-w-0 rounded-xl border border-ink-200 bg-white">
                <div id="customer-record" x-ignore data-config="{{ json_encode($recordConfig) }}">
                    <noscript><p class="p-5 text-sm">Per vedere la cronologia serve JavaScript attivo nel browser.</p></noscript>
                </div>
            </section>

            <aside aria-label="Dati del cliente" class="min-w-0 divide-y divide-ink-100 rounded-xl border border-ink-200 bg-white text-sm">
                <section class="px-4 py-3.5">
                    <h3 class="mb-2 font-semibold text-ink-900">Dati principali</h3>
                    <dl class="grid grid-cols-[6rem_minmax(0,1fr)] gap-x-2 gap-y-1.5 [overflow-wrap:anywhere]">
                        <dt class="text-ink-600">Codice</dt>
                        <dd class="tabular-nums">{{ $customer->code }}</dd>
                        <dt class="text-ink-600">Email</dt>
                        <dd>@if ($customer->email)<a href="mailto:{{ $customer->email }}" class="text-brand-600 hover:underline">{{ $customer->email }}</a>@else - @endif</dd>
                        <dt class="text-ink-600">Telefono</dt>
                        <dd>@if ($customer->phone)<a href="tel:{{ preg_replace('/[^\d+]/', '', $customer->phone) }}" class="text-brand-600 hover:underline">{{ $customer->phone }}</a>@else - @endif</dd>
                        <dt class="text-ink-600">Partita IVA</dt>
                        <dd>{{ $customer->vat_number ?? '-' }}</dd>
                        @foreach (['Codice fiscale' => $customer->fiscal_code, 'PEC' => $customer->pec, 'Codice SDI' => $customer->sdi_code] as $label => $value)
                            @if ($value)
                                <dt class="text-ink-600">{{ $label }}</dt>
                                <dd>{{ $value }}</dd>
                            @endif
                        @endforeach
                        @foreach ($extraDetails as $label => $value)
                            <dt class="text-ink-600">{{ $label }}</dt>
                            <dd>{{ $value }}</dd>
                        @endforeach
                    </dl>
                </section>
                <section class="px-4 py-3.5">
                    <div class="mb-1 flex items-center justify-between gap-2">
                        <h3 class="font-semibold text-ink-900">Sedi e servizi</h3>
                        <button type="button" @click="tab = 'profile'" class="text-xs font-medium text-brand-600 hover:underline">Gestisci</button>
                    </div>
                    <ul class="divide-y divide-ink-100">
                        @forelse ($customer->sites as $site)
                            <li class="py-2">
                                <p class="flex items-center justify-between gap-2">
                                    <span class="min-w-0 truncate font-medium text-ink-900">{{ $site->name }}</span>
                                    <span class="zn-badge shrink-0 {{ $statusMeta[$site->status]['class'] ?? 'bg-ink-100 text-ink-600' }}">{{ $statusMeta[$site->status]['label'] ?? ucfirst($site->status) }}</span>
                                </p>
                                @if ($siteAddress = collect([$site->address, $site->city])->filter()->implode(', '))
                                    <p class="mt-0.5 text-xs text-ink-600">{{ $siteAddress }}</p>
                                @endif
                                @if ($site->assignments->isNotEmpty())
                                    <p class="mt-0.5 text-xs text-ink-600">{{ $site->assignments->map(fn ($assignment) => $assignment->label ?? $assignment->service_type)->implode(', ') }}</p>
                                @endif
                            </li>
                        @empty
                            <li class="py-2 text-ink-600">Nessuna sede registrata.</li>
                        @endforelse
                    </ul>
                </section>
            </aside>
        </div>

        {{-- Tab "Anagrafica & sedi", sotto-sezione 1: Sedi e servizi --}}
        <div
            id="sedi" data-tour="client-sites"
            x-show="tab === 'profile'"
            x-cloak
            x-transition:enter="transition ease-spring duration-250"
            x-transition:enter-start="opacity-0 translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            class="space-y-4"
        >
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-semibold text-ink-900">Sedi e servizi</h3>
                @can('clients.edit')
                    <button type="button" @click="$dispatch('open-modal', 'new-site')" class="inline-flex items-center gap-1.5 rounded-lg bg-brand-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-700">
                        <x-icon name="plus" class="h-3.5 w-3.5" />
                        Aggiungi sede
                    </button>
                @endcan
            </div>
            @if ($errors->has('site'))<div class="rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">{{ $errors->first('site') }}</div>@endif
            @forelse ($customer->sites as $site)
                <div class="overflow-hidden border border-ink-200 bg-white">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-ink-100 bg-ink-50/50 px-5 py-3.5">
                        <div class="flex items-center gap-2.5">
                            <x-icon name="map-pin" class="h-4.5 w-4.5 text-brand-500" />
                            <span class="font-medium text-ink-900">{{ $site->name }}</span>
                            <span class="text-[11px] font-semibold uppercase tracking-wide text-ink-400">
                                {{ $site->site_type === 'legal' ? 'Sede legale' : 'Sede operativa' }}
                            </span>
                            <span class="text-xs text-ink-500">
                                {{ collect([$site->address, $site->city, $site->province])->filter()->implode(', ') ?: '-' }}
                            </span>
                            @if ($site->isManual())
                                <span class="zn-badge bg-violet-50 text-violet-700">Manuale</span>
                                @can('clients.edit')
                                    <button type="button" @click="$dispatch('open-modal', 'edit-site-{{ $site->id }}')" class="text-xs font-medium text-brand-600 hover:underline">Modifica</button>
                                    <form method="POST" action="{{ route('clients.sites.destroy', [$customer, $site]) }}" onsubmit="return confirm('Eliminare la sede?')" class="inline">@csrf @method('DELETE')<button class="text-xs font-medium text-critical-600 hover:underline">Elimina</button></form>
                                @endcan
                            @endif
                        </div>
                        <div class="flex items-center gap-3">
                            @can('services.view')
                                @if (\Illuminate\Support\Facades\Route::has('customer-services.index'))
                                    <a href="{{ route('customer-services.index', [$customer, $site]) }}" class="inline-flex items-center gap-1.5 rounded-lg border border-ink-200 px-2.5 py-1 text-xs font-medium text-ink-600 transition hover:bg-ink-50">Servizi</a>
                                @endif
                            @endcan
                            @can('clients.edit')
                                {{-- Info secondaria (non uno stato): testo discreto, non una
                                     pillola colorata - la pillola resta riservata allo stato
                                     vero della sede, subito a destra. --}}
                                <span class="hidden items-center gap-1.5 text-xs text-ink-400 sm:inline-flex">
                                    <span class="h-1.5 w-1.5 rounded-full {{ $site->hasNetworkDiagnostics() ? 'bg-success-600' : 'bg-ink-300' }}"></span>
                                    {{ $site->hasNetworkDiagnostics() ? 'Diagnostica attiva' : 'Diagnostica non configurata' }}
                                </span>
                                <button
                                    type="button"
                                    @click="$dispatch('open-modal', 'site-diagnostics-{{ $site->id }}')"
                                    class="inline-flex items-center gap-1.5 rounded-lg border border-ink-200 px-2.5 py-1 text-xs font-medium text-ink-600 transition hover:bg-ink-50"
                                >
                                    <x-icon name="signal" class="h-3.5 w-3.5" />
                                    Zabbix/RADIUS
                                </button>
                                @if (\Illuminate\Support\Facades\Route::has('clients.sites.ucm.update'))
                                    <button
                                        type="button"
                                        @click="$dispatch('open-modal', 'site-ucm-{{ $site->id }}')"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-ink-200 px-2.5 py-1 text-xs font-medium text-ink-600 transition hover:bg-ink-50"
                                    >
                                        <x-icon name="phone" class="h-3.5 w-3.5" />
                                        Centralino UCM
                                    </button>
                                @endif
                                @if ($site->hasUcmIntegration() && \Illuminate\Support\Facades\Route::has('clients.sites.ucm-extensions'))
                                    <a
                                        href="{{ route('clients.sites.ucm-extensions', [$customer, $site]) }}"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-ink-200 px-2.5 py-1 text-xs font-medium text-ink-600 transition hover:bg-ink-50"
                                    >
                                        <x-icon name="link" class="h-3.5 w-3.5" />
                                        Interni → PC
                                    </a>
                                @endif
                            @endcan
                            <span class="zn-badge {{ $statusMeta[$site->status]['class'] ?? 'bg-ink-100 text-ink-500' }}">
                                {{ $statusMeta[$site->status]['label'] ?? ucfirst($site->status) }}
                            </span>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2.5 px-5 py-4">
                        @forelse ($site->assignments as $assignment)
                            <div class="group inline-flex items-center gap-2 rounded-xl border border-ink-100 bg-ink-50/40 px-3 py-2 transition hover:border-ink-200 hover:bg-white hover:shadow-sm">
                                <span class="text-sm font-medium text-ink-800">{{ $assignment->label ?? $assignment->service_type }}</span>
                                <span class="zn-badge {{ $statusMeta[$assignment->status]['class'] ?? 'bg-ink-100 text-ink-500' }}">
                                    {{ $statusMeta[$assignment->status]['label'] ?? ucfirst($assignment->status) }}
                                </span>
                            </div>
                        @empty
                            <p class="text-sm text-ink-400">Nessun servizio assegnato a questa sede.</p>
                        @endforelse
                    </div>
                </div>
            @empty
                <div class="rounded-2xl border border-dashed border-ink-200 p-10 text-center text-sm text-ink-400">
                    Nessuna sede registrata per questo cliente.
                </div>
            @endforelse
        </div>

        @can('clients.edit')
            <x-modal name="new-site" max-width="lg">
                @include('clients._site_form', ['action' => route('clients.sites.store', $customer), 'site' => null])
            </x-modal>
            @foreach ($customer->sites->filter->isManual() as $manualSite)
                <x-modal name="edit-site-{{ $manualSite->id }}" max-width="lg">
                    @include('clients._site_form', ['action' => route('clients.sites.update', [$customer, $manualSite]), 'site' => $manualSite])
                </x-modal>
            @endforeach
            @foreach ($customer->sites as $site)
                <x-modal name="site-diagnostics-{{ $site->id }}" max-width="lg">
                    <form method="POST" action="{{ route('clients.sites.diagnostics.update', [$customer, $site]) }}">
                        @csrf
                        @method('patch')

                        <div class="border-b border-ink-100 px-6 py-5">
                            <h3 class="text-base font-semibold text-ink-900">Diagnostica di rete: {{ $site->name }}</h3>
                            <p class="mt-1 text-xs text-ink-500">
                                Parametri Zabbix e RADIUS di questa sede, usati sia da "Diagnostica Rete" qui nel
                                gestionale sia dal bot Audit Centralizzato. Tutti facoltativi.
                            </p>
                        </div>

                        <div class="space-y-4 px-6 py-5">
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">URL server Zabbix</label>
                                <input
                                    type="text" name="zabbix_url"
                                    value="{{ old('zabbix_url', $site->zabbix_url) }}"
                                    placeholder="https://zabbix.esempio.it/api_jsonrpc.php"
                                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                                />
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Gruppo host Zabbix</label>
                                <input
                                    type="text" name="zabbix_host_group"
                                    value="{{ old('zabbix_host_group', $site->zabbix_host_group) }}"
                                    placeholder="Es. rossi-sede-legale"
                                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                                />
                                <p class="mt-1 text-xs text-ink-400">Il gruppo Zabbix con tutti i PC monitorati in questa sede.</p>
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Token API Zabbix</label>
                                <input
                                    type="password" name="zabbix_auth_token"
                                    {{-- Nessun old() qui di proposito: un campo sensibile come un
                                         token non va mai ripresentato in chiaro nell'HTML, nemmeno
                                         dopo un errore di validazione su un altro campo del form. --}}
                                    placeholder="{{ $site->zabbix_auth_token ? '••••••••••• (invariato se lasci vuoto)' : '' }}"
                                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                                />
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Username RADIUS</label>
                                <input
                                    type="text" name="radius_username"
                                    value="{{ old('radius_username', $site->radius_username) }}"
                                    placeholder="Es. cliente123-sede1@zeniith"
                                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                                />
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-3 border-t border-ink-100 px-6 py-4">
                            <button
                                type="button"
                                @click="$dispatch('close-modal', 'site-diagnostics-{{ $site->id }}')"
                                class="rounded-xl px-4 py-2 text-sm font-medium text-ink-600 transition hover:bg-ink-50"
                            >
                                Annulla
                            </button>
                            <button
                                type="submit"
                                class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-700"
                            >
                                Salva
                            </button>
                        </div>
                    </form>
                </x-modal>

                @if (\Illuminate\Support\Facades\Route::has('clients.sites.ucm.update'))
                <x-modal name="site-ucm-{{ $site->id }}" max-width="lg">
                    <form method="POST" action="{{ route('clients.sites.ucm.update', [$customer, $site]) }}">
                        @csrf
                        @method('patch')

                        <div class="border-b border-ink-100 px-6 py-5">
                            <h3 class="text-base font-semibold text-ink-900">Centralino UCM: {{ $site->name }}</h3>
                            <p class="mt-1 text-xs text-ink-500">
                                Centralino telefonico Grandstream UCM di questa sede: chiamate in entrata/uscita/perse
                                per interno nel report mensile. Tutti facoltativi - senza questi valori la sezione
                                "Telefonia" del report non compare.
                            </p>
                        </div>

                        <div class="space-y-4 px-6 py-5">
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Indirizzo del centralino</label>
                                <input
                                    type="text" name="ucm_url"
                                    value="{{ old('ucm_url', $site->ucm_url) }}"
                                    placeholder="Es. 192.0.2.23 (solo IP/host, senza https:// né porta)"
                                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                                />
                            </div>
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="mb-1.5 block text-sm font-medium text-ink-700">Porta CDR API</label>
                                    <input
                                        type="number" name="ucm_port"
                                        value="{{ old('ucm_port', $site->ucm_port) }}"
                                        placeholder="8443"
                                        class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                                    />
                                    <p class="mt-1 text-xs text-ink-400">Per le statistiche chiamate.</p>
                                </div>
                                <div>
                                    <label class="mb-1.5 block text-sm font-medium text-ink-700">Porta API generale</label>
                                    <input
                                        type="number" name="ucm_api_port"
                                        value="{{ old('ucm_api_port', $site->ucm_api_port) }}"
                                        placeholder="8089"
                                        class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                                    />
                                    <p class="mt-1 text-xs text-ink-400">Per l'elenco interni (porta diversa dalla CDR).</p>
                                </div>
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Utente API</label>
                                <input
                                    type="text" name="ucm_username"
                                    value="{{ old('ucm_username', $site->ucm_username) }}"
                                    placeholder="Da Value-added Features → API Configuration sul centralino"
                                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                                />
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-ink-700">Password API</label>
                                <input
                                    type="password" name="ucm_password"
                                    placeholder="{{ $site->ucm_password ? '••••••••••• (invariata se lasci vuoto)' : '' }}"
                                    class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
                                />
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-3 border-t border-ink-100 px-6 py-4">
                            <button
                                type="button"
                                @click="$dispatch('close-modal', 'site-ucm-{{ $site->id }}')"
                                class="rounded-xl px-4 py-2 text-sm font-medium text-ink-600 transition hover:bg-ink-50"
                            >
                                Annulla
                            </button>
                            <button
                                type="submit"
                                class="rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-700"
                            >
                                Salva
                            </button>
                        </div>
                    </form>
                </x-modal>
                @endif
            @endforeach
        @endcan

        @foreach ($pluginTabs as $pluginTab)
            <div x-show="tab === '{{ $pluginTab['key'] }}'" x-cloak>
                @include($pluginTab['view'], $pluginTab['data'])
            </div>
        @endforeach

        {{-- Presente solo se il plugin di assistenza è attivo. --}}
        @includeIf('helpdesk::clients.tickets')

        {{-- Tab "Assistenza", sotto-sezione 1: Ordini di lavoro --}}
        <div
            x-show="tab === 'assistance'"
            x-cloak
            x-transition:enter="transition ease-spring duration-250"
            x-transition:enter-start="opacity-0 translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            class="overflow-hidden border border-ink-200 bg-white"
        >
            <div class="flex items-center justify-between border-b border-ink-100 px-5 py-4">
                <div>
                    <h3 class="text-sm font-semibold text-ink-900">Interventi tecnici</h3>
                    <p class="text-xs text-ink-500">Storico e pianificazione per tutte le sedi del cliente</p>
                </div>
                <a href="{{ route('work-orders.index') }}" class="text-xs font-medium text-brand-600 hover:underline">Vai al calendario tecnici →</a>
            </div>

            <ul class="divide-y divide-ink-100">
                @forelse ($allWorkOrders as $wo)
                    <li class="flex flex-wrap items-center gap-4 px-5 py-4">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600">
                            <x-icon name="bolt" class="h-5 w-5" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-ink-900">{{ $wo->title }}</p>
                            <p class="truncate text-xs text-ink-500">{{ $wo->site->name }} · {{ $wo->technician_name ?? 'Non assegnato' }}</p>
                        </div>
                        <span class="shrink-0 text-xs text-ink-500">
                            {{ $wo->scheduled_start->translatedFormat('d M, H:i') }}
                        </span>
                        <span class="shrink-0 zn-badge {{ $workOrderMeta[$wo->status]['class'] ?? 'bg-ink-100 text-ink-500' }}">
                            {{ $workOrderMeta[$wo->status]['label'] ?? ucfirst($wo->status) }}
                        </span>
                        <a href="{{ route('intervention-reports.create', $wo) }}" class="shrink-0 text-xs font-medium text-brand-600 hover:underline">
                            {{ $wo->interventionReport ? 'Vedi rapporto' : 'Compila rapporto' }}
                        </a>
                    </li>
                @empty
                    <li class="px-5 py-10 text-center text-sm text-ink-400">Nessun ordine di lavoro per questo cliente.</li>
                @endforelse
            </ul>
        </div>

        {{-- Tab "Anagrafica & sedi", sotto-sezione 2: Credenziali PPPoE/IP -
             dati sensibili: non renderizzata nemmeno lato server per chi
             non ha il permesso clients_credentials.view (non basta
             nasconderla via CSS/Alpine, il markup non deve proprio
             arrivare al browser). --}}
        @can('clients_credentials.view')
        <div
            x-show="tab === 'profile'"
            x-cloak
            x-transition:enter="transition ease-spring duration-250"
            x-transition:enter-start="opacity-0 translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            class="mt-4 overflow-hidden border border-ink-200 bg-white"
        >
            <div class="border-b border-ink-100 px-5 py-4">
                <h3 class="text-sm font-semibold text-ink-900">Connettività IP</h3>
                <p class="text-xs text-ink-500">Credenziali PPPoE e indirizzi IP statici assegnati alle sedi</p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                        <tr class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                            <th class="px-5 py-3">Sede</th>
                            <th class="px-5 py-3">Tipo</th>
                            <th class="px-5 py-3">Indirizzo IP</th>
                            <th class="px-5 py-3">Utente PPPoE</th>
                            <th class="px-5 py-3">Password</th>
                            <th class="px-5 py-3">Stato</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ink-100">
                        @forelse ($allIpAssignments as $ip)
                            <tr x-data="{ reveal: false }" class="hover:bg-brand-50/70">
                                <td class="px-5 py-3.5 font-medium text-ink-800">{{ $ip->site->name }}</td>
                                <td class="px-5 py-3.5">
                                    <span class="zn-badge bg-ink-100 text-ink-600">
                                        {{ $connectionTypeLabels[$ip->connection_type] ?? $ip->connection_type }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 font-mono text-xs text-ink-700">
                                    {{ $ip->ipAddress->address ?? '-' }}
                                </td>
                                <td class="px-5 py-3.5 font-mono text-xs text-ink-700">
                                    {{ $ip->pppoe_username ?? '-' }}
                                </td>
                                <td class="px-5 py-3.5">
                                    @if ($ip->pppoe_password)
                                        <div class="flex items-center gap-2 font-mono text-xs text-ink-700">
                                            <span x-show="!reveal">••••••••••</span>
                                            <span x-show="reveal" x-cloak>{{ $ip->pppoe_password }}</span>
                                            <button
                                                @click="reveal = !reveal"
                                                type="button"
                                                class="flex h-6 w-6 items-center justify-center rounded-lg text-ink-400 transition hover:bg-ink-100 hover:text-ink-700"
                                                title="Mostra/nascondi password"
                                            >
                                                <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4">
                                                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                                                    <circle cx="12" cy="12" r="2.5" stroke="currentColor" stroke-width="1.6"/>
                                                </svg>
                                            </button>
                                        </div>
                                    @else
                                        <span class="text-ink-400">-</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3.5">
                                    <span class="zn-badge {{ $statusMeta[$ip->status]['class'] ?? 'bg-ink-100 text-ink-500' }}">
                                        <span class="h-1.5 w-1.5 rounded-full {{ $statusMeta[$ip->status]['dot'] ?? 'bg-ink-400' }}"></span>
                                        {{ $statusMeta[$ip->status]['label'] ?? ucfirst($ip->status) }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-10 text-center text-sm text-ink-400">Nessuna connessione IP/PPPoE registrata per questo cliente.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @endcan

        {{-- Tab "Assistenza", sotto-sezione 3: Apparati installati --}}
        <div
            x-show="tab === 'assistance'"
            x-cloak
            x-transition:enter="transition ease-spring duration-250"
            x-transition:enter-start="opacity-0 translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            class="mt-4 overflow-hidden border border-ink-200 bg-white"
        >
            <div class="border-b border-ink-100 px-5 py-4">
                <h3 class="text-sm font-semibold text-ink-900">Apparati installati</h3>
                <p class="text-xs text-ink-500">Inventario fisico attualmente in campo presso le sedi del cliente</p>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                        <tr class="border-b border-ink-200 bg-ink-100 text-xs font-semibold uppercase tracking-wide text-ink-600">
                            <th class="px-5 py-3">Sede</th>
                            <th class="px-5 py-3">Apparato</th>
                            <th class="px-5 py-3">Categoria</th>
                            <th class="px-5 py-3">Seriale</th>
                            <th class="px-5 py-3">MAC</th>
                            <th class="px-5 py-3">Installato il</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-ink-100">
                        @forelse ($allAssetAssignments as $aa)
                            <tr class="hover:bg-brand-50/70">
                                <td class="px-5 py-3.5 font-medium text-ink-800">{{ $aa->site->name }}</td>
                                <td class="px-5 py-3.5 text-ink-700">{{ $aa->asset->profile->label }}</td>
                                <td class="px-5 py-3.5">
                                    <span class="zn-badge bg-brand-50 text-brand-700">
                                        {{ $categoryLabels[$aa->asset->profile->category] ?? $aa->asset->profile->category }}
                                    </span>
                                </td>
                                <td class="px-5 py-3.5 font-mono text-xs text-ink-600">{{ $aa->asset->serial_number }}</td>
                                <td class="px-5 py-3.5 font-mono text-xs text-ink-500">{{ $aa->asset->mac_address ?? '-' }}</td>
                                <td class="px-5 py-3.5 text-xs text-ink-500">{{ $aa->assigned_at?->translatedFormat('d M Y') ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-10 text-center text-sm text-ink-400">Nessun apparato installato per questo cliente.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

@endsection

@push('scripts')
    @vite('resources/js/customer-record/main.tsx')
@endpush
