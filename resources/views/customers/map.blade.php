@extends('layouts.app')

@section('title', 'Mappa clienti')

@php
    $stateLabels = ['alarm' => 'In allarme', 'workorder' => 'Intervento in corso', 'active' => 'Servizio attivo', 'inactive' => 'Nessun servizio attivo'];
    // POP e BRAS esistono solo se un modulo di rete è acceso.
    $hasNetwork = app()->bound(\App\Contracts\NetworkOverview::class);
    $layerDefinitions = [
        ['key' => 'customers', 'label' => 'Clienti', 'color' => 'conic-gradient(#ef4444, #eab308, #22c55e, #3b82f6, #a855f7, #ef4444)'],
        ['key' => 'alarms', 'label' => 'Allarmi', 'color' => '#dc2626'],
        ['key' => 'workorders', 'label' => 'Ordini in corso', 'color' => '#eab308'],
        ...($hasNetwork ? [
            ['key' => 'pops', 'label' => 'POP / Nodi', 'color' => '#7c3aed'],
            ['key' => 'bras', 'label' => 'BRAS / NAS', 'color' => '#2563eb'],
        ] : []),
    ];
@endphp

@push('head')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css" crossorigin="">
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css" crossorigin="">
    <style>
        .customer-map-pin { position: relative; width: 26px; height: 26px; transform: rotate(45deg); border: 3px solid #fff; border-radius: 50% 50% 50% 0; box-shadow: 0 3px 10px rgb(15 23 42 / 35%); }
        .customer-map-pin::after { position: absolute; inset: 6px; content: ''; border-radius: 9999px; background: #fff; }
        .customer-map-square { width: 24px; height: 24px; border: 3px solid #fff; border-radius: 6px; box-shadow: 0 3px 10px rgb(15 23 42 / 35%); }
        .customer-map-diamond { width: 22px; height: 22px; transform: rotate(45deg); border: 3px solid #fff; border-radius: 4px; box-shadow: 0 3px 10px rgb(15 23 42 / 35%); }
        .popupTitle { font-weight: 800; color: #0f172a; }
        .popupSubtitle { font-weight: 700; color: #334155; margin-top: 2px; }
        .popupMeta { font-size: 12px; color: #64748b; margin-top: 6px; }
        .popupSource { display: inline-flex; padding: 3px 8px; border-radius: 999px; font-size: 11px; font-weight: 800; margin-top: 8px; }
        .popupSourceManual { background: #dcfce7; color: #166534; }
        .popupSourceAutomatic { background: #e0f2fe; color: #075985; }
        .popupActions { display: grid; gap: 8px; grid-template-columns: repeat(2, minmax(0, 1fr)); margin-top: 10px; }
        .popupBtn { display: inline-flex; align-items: center; justify-content: center; padding: 7px 10px; border-radius: 10px; border: 1px solid #dbe3ee; background: #fff; color: #0369a1; font-size: 12px; font-weight: 700; text-decoration: none; cursor: pointer; }
        .popupBtn:hover { background: #f8fafc; }
        .popupBtnPrimary { background: #0ea5e9; border-color: #0ea5e9; color: #fff; }
        .popupBtnPrimary:hover { background: #0284c7; }
        .customer-map-alarm { animation: map-pulse 1.6s ease-out infinite; }
        @keyframes map-pulse { 0% { box-shadow: 0 0 0 0 rgb(220 38 38 / 55%); } 100% { box-shadow: 0 0 0 14px rgb(220 38 38 / 0%); } }
        .customer-map-cluster { display: grid; width: 42px; height: 42px; place-items: center; border: 4px solid rgb(255 255 255 / 78%); border-radius: 9999px; background: rgb(101 181 47 / 86%); color: #12370a; font-size: 13px; font-weight: 800; box-shadow: 0 3px 12px rgb(15 23 42 / 25%); backdrop-filter: blur(2px); }
        .leaflet-popup-content-wrapper { border-radius: 14px; }
        .leaflet-popup-content { margin: 15px 16px; }
        .leaflet-control-attribution { font-size: 9px; }
    </style>
@endpush

@section('content')
    @php
        $tourSteps = [
            ['selector' => '#customerSitesMap', 'title' => 'Tutte le sedi sulla mappa', 'text' => 'Ogni marker è un punto sulla mappa: verde cliente attivo, rosso allarme, giallo intervento in corso'.($hasNetwork ? ', viola POP/nodo, blu BRAS' : '').'. Clicca un marker per i dettagli e le azioni rapide.'],
            ['selector' => '[data-tour="map-search"]', 'title' => 'Cercare e filtrare', 'text' => 'Cerca per nome cliente, codice, sede o indirizzo e usa il pannello livelli per mostrare o nascondere clienti, allarmi e il resto.'],
        ];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    <div class="flex h-[calc(100dvh-6rem)] min-h-[34rem] flex-col gap-3 lg:h-[calc(100dvh-8rem)]">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-ink-400">Copertura clienti</p>
                <h1 class="mt-1 text-xl font-light text-ink-800">Mappa sedi</h1>
                <p class="mt-1 text-sm text-ink-500">
                    {{ $mappedCustomerCount }} clienti · {{ $mappedCount }} sedi visibili
                </p>
            </div>

            <div class="flex flex-wrap gap-2">
                @if ($unmappedCount > 0)
                    <button id="toggleUnmapped" type="button" class="inline-flex items-center gap-2 rounded-xl border border-warning-200 bg-warning-50 px-3 py-2 text-sm font-semibold text-warning-800 transition hover:bg-warning-100">
                        <x-icon name="map-pin" class="h-4 w-4" />
                        {{ $unmappedCount }} senza posizione
                    </button>
                @endif

                @if ($canManage)
                    <a href="{{ route('settings.customer-site-positions.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm font-semibold text-ink-700 transition hover:bg-ink-50">
                        <x-icon name="cog" class="h-4 w-4" />
                        Gestisci posizioni
                    </a>
                @endif

                <a href="{{ route('clients.index') }}" class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-3 py-2 text-sm font-semibold text-white transition hover:bg-brand-700">
                    <x-icon name="users" class="h-4 w-4" />
                    Elenco clienti
                </a>
            </div>
        </div>

        <div class="relative min-h-0 flex-1 overflow-hidden rounded-2xl border border-ink-200 bg-white shadow-sm shadow-ink-900/5">
            <div id="customerSitesMap" class="h-full min-h-[28rem] w-full bg-ink-50"></div>

            <div data-tour="map-search" class="absolute left-3 right-3 top-3 z-[500] flex flex-col gap-2 sm:right-auto sm:w-[23rem] sm:flex-row">
                <label class="relative min-w-0 flex-1 rounded-xl bg-white shadow-lg shadow-ink-900/10">
                    <span class="sr-only">Cerca cliente, codice, sede o indirizzo</span>
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400" />
                    <input id="mapSearch" type="search" value="{{ request('q') }}" placeholder="Cerca cliente, codice, sede o indirizzo" class="w-full rounded-xl border-0 bg-transparent py-2.5 pl-9 pr-3 text-sm text-ink-800 outline-none ring-1 ring-ink-200 placeholder:text-ink-400 focus:ring-2 focus:ring-brand-400">
                </label>

                <label class="rounded-xl bg-white shadow-lg shadow-ink-900/10">
                    <span class="sr-only">Filtra per stato</span>
                    <select id="mapStatus" class="w-full rounded-xl border-0 bg-transparent px-3 py-2.5 text-sm font-medium text-ink-700 outline-none ring-1 ring-ink-200 focus:ring-2 focus:ring-brand-400 sm:w-40">
                        <option value="">Tutti gli stati</option>
                        @foreach ($stateLabels as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>

            <div id="layerPanel" class="absolute right-3 top-3 z-[500] w-52 rounded-xl bg-white p-3 text-sm shadow-lg shadow-ink-900/10 ring-1 ring-ink-200">
                <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-ink-500">Livelli</p>
                @foreach ($layerDefinitions as $layer)
                    <label class="flex cursor-pointer items-center gap-2 py-1">
                        <input type="checkbox" data-layer-toggle="{{ $layer['key'] }}" checked class="rounded border-ink-300">
                        <span class="h-3 w-3 rounded-full" style="background: {{ $layer['color'] }}"></span>
                        <span class="flex-1 text-ink-700">{{ $layer['label'] }}</span>
                        <span class="text-xs text-ink-400">{{ count($layers[$layer['key']] ?? []) }}</span>
                    </label>
                @endforeach
            </div>

            <div class="absolute bottom-7 left-3 z-[500] flex gap-2">
                <button id="fitAllMarkers" type="button" class="inline-flex items-center gap-2 rounded-xl bg-white px-3 py-2 text-xs font-semibold text-ink-700 shadow-lg shadow-ink-900/10 ring-1 ring-ink-200 transition hover:bg-ink-50">
                    <x-icon name="map-pin" class="h-4 w-4" />
                    Mostra tutti
                </button>
                <span id="visibleMarkerCount" class="inline-flex items-center rounded-xl bg-ink-900/85 px-3 py-2 text-xs font-semibold text-white shadow-lg backdrop-blur"></span>
            </div>

            @if ($unmappedCount > 0)
                <aside id="unmappedPanel" class="absolute inset-y-0 right-0 z-[520] hidden w-full max-w-sm translate-x-full border-l border-ink-200 bg-white/95 p-4 shadow-2xl backdrop-blur transition-transform duration-300">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-sm font-semibold text-ink-900">Sedi senza posizione</p>
                            <p class="mt-1 text-xs text-ink-500">Completa le coordinate per mostrarle sulla mappa.</p>
                        </div>
                        <button id="closeUnmapped" type="button" class="rounded-lg p-2 text-ink-500 transition hover:bg-ink-100 hover:text-ink-800" aria-label="Chiudi pannello">
                            <x-icon name="x" class="h-4 w-4" />
                        </button>
                    </div>

                    <div class="mt-4 h-[calc(100%-4.5rem)] space-y-2 overflow-y-auto pr-1">
                        @foreach ($sites->filter(fn ($site) => $site->lat === null || $site->lng === null) as $site)
                            <a href="{{ route('clients.show', $site->customer) }}" class="block rounded-xl border border-warning-100 bg-warning-50/70 px-3 py-2.5 transition hover:border-warning-200 hover:bg-warning-50">
                                <span class="block text-sm font-semibold text-ink-800">{{ $site->customer?->name }} · {{ $site->name }}</span>
                                <span class="mt-1 block text-xs leading-5 text-ink-500">{{ $site->fullAddress() ?? 'Indirizzo non disponibile' }}</span>
                            </a>
                        @endforeach
                    </div>
                </aside>
            @endif

            <div id="mapLoadingState" class="pointer-events-none absolute inset-0 z-[600] flex items-center justify-center bg-ink-50/90 p-6 text-center backdrop-blur-sm">
                <div>
                    <div class="mx-auto h-8 w-8 animate-spin rounded-full border-2 border-brand-200 border-t-brand-600"></div>
                    <p class="mt-3 text-sm font-semibold text-ink-700">Caricamento mappa…</p>
                </div>
            </div>

            <div id="mapErrorState" class="absolute inset-0 z-[610] hidden items-center justify-center bg-ink-50 p-6 text-center">
                <div class="max-w-sm">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-critical-50 text-critical-600">
                        <x-icon name="map-pin" class="h-6 w-6" />
                    </div>
                    <p class="mt-3 text-sm font-semibold text-ink-800">Impossibile caricare la cartografia</p>
                    <p class="mt-1 text-xs text-ink-500">Controlla la connessione Internet e ricarica la pagina.</p>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
    <script src="https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js" crossorigin=""></script>
    <script>
        (() => {
            const layers = @json($layers);
            const stateLabels = @json($stateLabels);
            const loadingState = document.getElementById('mapLoadingState');
            const errorState = document.getElementById('mapErrorState');
            const visibleCount = document.getElementById('visibleMarkerCount');
            const searchInput = document.getElementById('mapSearch');
            const statusSelect = document.getElementById('mapStatus');

            if (!window.L) {
                loadingState?.classList.add('hidden');
                errorState?.classList.remove('hidden');
                errorState?.classList.add('flex');
                return;
            }

            const map = L.map('customerSitesMap', { center: [@json($centerLat), @json($centerLng)], zoom: 9, zoomControl: false, scrollWheelZoom: true });
            L.control.zoom({ position: 'bottomright' }).addTo(map);

            const standardLayer = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
            const satelliteLayer = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', { maxZoom: 19, attribution: 'Tiles &copy; Esri' });
            L.control.layers({ 'Mappa': standardLayer, 'Satellite': satelliteLayer }, {}, { position: 'bottomright' }).addTo(map);

            const makeGroup = (color) => (typeof L.markerClusterGroup === 'function'
                ? L.markerClusterGroup({
                    showCoverageOnHover: false, maxClusterRadius: 48, spiderfyOnMaxZoom: true,
                    iconCreateFunction: (cluster) => L.divIcon({
                        html: `<div class="customer-map-cluster" style="background:${color}">${cluster.getChildCount()}</div>`,
                        className: '', iconSize: [42, 42],
                    }),
                })
                : L.layerGroup());

            // Come nel vecchio pannello: un colore stabile per cliente (angolo aureo), non per stato.
            const customerColor = (customerId) => `hsl(${Math.abs((Number(customerId || 0) * 137.508) % 360)}, 70%, 46%)`;
            const LAYER_COLORS = { customers: '#16a34a', alarms: '#dc2626', workorders: '#eab308', pops: '#7c3aed', bras: '#2563eb' };

            const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c]);
            const link = (url, label, primary = false) => url
                ? `<a href="${escapeHtml(url)}" class="rounded-lg px-2.5 py-1 text-xs font-semibold ${primary ? 'bg-brand-600 text-white' : 'border border-slate-200 text-slate-700'}">${label}</a>`
                : '';
            const row = (label, value) => value ? `<p class="text-xs text-slate-500"><span class="font-semibold text-slate-600">${label}:</span> ${escapeHtml(value)}</p>` : '';
            const navUrl = (p) => `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(`${p.lat},${p.lng}`)}`;

            const icons = {
                pin: (color, extra = '') => L.divIcon({ html: `<div class="customer-map-pin ${extra}" style="background:${color}"></div>`, className: '', iconSize: [26, 34], iconAnchor: [13, 32], popupAnchor: [0, -30] }),
                square: (color) => L.divIcon({ html: `<div class="customer-map-square" style="background:${color}"></div>`, className: '', iconSize: [24, 24], iconAnchor: [12, 12], popupAnchor: [0, -14] }),
                diamond: (color) => L.divIcon({ html: `<div class="customer-map-diamond" style="background:${color}"></div>`, className: '', iconSize: [22, 22], iconAnchor: [11, 11], popupAnchor: [0, -14] }),
            };

            const popups = {
                customers: (p) => {
                    const coords = `${p.lat}, ${p.lng}`;
                    const automatic = p.position_source === 'automatic';
                    const btn = (url, label, primary = false) => url ? `<a href="${escapeHtml(url)}" class="popupBtn ${primary ? 'popupBtnPrimary' : ''}">${label}</a>` : '';
                    return `<div style="min-width:250px;">
                        <div class="popupTitle">${escapeHtml(p.customer_name)}</div>
                        <div class="popupSubtitle">${escapeHtml(p.site_name)}</div>
                        <div class="popupMeta">${escapeHtml(p.address)}</div>
                        <div class="popupMeta">Lat/Lng: ${escapeHtml(coords)}</div>
                        <div class="popupMeta">${[p.customer_code ? 'Cod. ' + p.customer_code : '', p.plan, p.ip, stateLabels[p.state]].filter(Boolean).map(escapeHtml).join(' · ')}</div>
                        <div class="popupSource ${automatic ? 'popupSourceAutomatic' : 'popupSourceManual'}">${automatic ? 'Posizione automatica da indirizzo' : 'Posizione manuale'}</div>
                        <div class="popupActions">
                            <a href="${escapeHtml(navUrl(p))}" target="_blank" rel="noopener" class="popupBtn">Naviga</a>
                            <button type="button" class="popupBtn" data-copy-coords="${escapeHtml(coords)}">Copia coordinate</button>
                            ${btn(p.client_url, 'Cliente')}${btn(p.work_orders_url, 'WO Attivi')}${btn(p.assets_url, 'Asset')}${btn(p.services_url, 'Servizi')}
                            ${btn(p.create_work_order_url, 'Crea ordine')}${btn(p.diagnostics_url, 'Check', true)}
                        </div></div>`;
                },
                alarms: (p) => `<div class="min-w-56"><p class="font-semibold text-red-700">Allarme ${escapeHtml(p.severity)}${p.count > 1 ? ` (+${p.count - 1})` : ''}</p>
                    <p class="text-sm text-slate-800">${escapeHtml(p.title)}</p><p class="mt-1 text-xs text-slate-500">${escapeHtml(p.customer_name)} · ${escapeHtml(p.site_name)}</p>
                    <div class="mt-3 flex flex-wrap gap-2">${link(p.client_url, 'Apri scheda', true)}${link(p.create_work_order_url, 'Crea ordine')}</div></div>`,
                workorders: (p) => `<div class="min-w-56"><p class="font-mono text-xs font-semibold text-amber-700">${escapeHtml(p.code)}</p><p class="font-semibold text-slate-900">${escapeHtml(p.title)}</p>
                    <p class="mt-1 text-xs text-slate-500">${escapeHtml(p.customer_name)} · ${escapeHtml(p.site_name)}</p>${row('Tecnico', p.technician)}
                    <div class="mt-3 flex flex-wrap gap-2">${link(p.work_order_url, 'Apri workorder', true)}${link(p.client_url, 'Apri scheda')}</div></div>`,
                pops: (p) => `<div class="min-w-52"><p class="font-semibold text-violet-800">${escapeHtml(p.name)}</p><p class="text-xs text-slate-500">${escapeHtml(p.address)}</p>${row('Stato', p.status)}${row('Apparati', p.pops)}</div>`,
                bras: (p) => `<div class="min-w-52"><p class="font-semibold text-blue-800">${escapeHtml(p.name)}</p>${row('POP', p.pop)}${row('Stato', p.status)}${row('IP gestione', p.management_ip)}</div>`,
            };

            const iconFor = {
                customers: (p) => icons.pin(customerColor(p.customer_id)),
                alarms: () => icons.pin(LAYER_COLORS.alarms, 'customer-map-alarm'),
                workorders: () => icons.diamond(LAYER_COLORS.workorders),
                pops: () => icons.square(LAYER_COLORS.pops),
                bras: () => icons.square(LAYER_COLORS.bras),
            };

            document.addEventListener('click', async (event) => {
                const button = event.target.closest('[data-copy-coords]');
                if (!button) return;
                try {
                    await navigator.clipboard.writeText(button.dataset.copyCoords);
                    button.textContent = 'Copiate';
                    window.setTimeout(() => { button.textContent = 'Copia coordinate'; }, 1400);
                } catch (e) {
                    window.prompt('Copia coordinate', button.dataset.copyCoords);
                }
            });

            const searchable = (p) => [p.customer_name, p.customer_code, p.site_name, p.address, p.code, p.name, p.title].filter(Boolean).join(' ').toLocaleLowerCase('it');
            const records = [];
            const groups = {};

            Object.keys(LAYER_COLORS).forEach((key) => {
                groups[key] = makeGroup(LAYER_COLORS[key]);
                (layers[key] ?? []).forEach((point) => {
                    const marker = L.marker([point.lat, point.lng], { icon: iconFor[key](point), title: point.customer_name ?? point.name ?? point.code });
                    marker.bindPopup(popups[key](point));
                    records.push({ key, point, marker, text: searchable(point) });
                });
                groups[key].addTo(map);
            });

            const enabled = () => new Set([...document.querySelectorAll('[data-layer-toggle]')].filter((box) => box.checked).map((box) => box.dataset.layerToggle));

            const matches = (record, on) => {
                if (!on.has(record.key)) return false;
                const search = searchInput?.value.trim().toLocaleLowerCase('it') ?? '';
                const state = statusSelect?.value ?? '';
                if (search !== '' && !record.text.includes(search)) return false;
                if (state !== '' && record.key === 'customers' && record.point.state !== state) return false;
                if (state !== '' && record.key !== 'customers') return false;
                return true;
            };

            const fit = (markers) => {
                if (markers.length === 0) { map.setView([@json($centerLat), @json($centerLng)], 9); return; }
                if (markers.length === 1) { map.setView(markers[0].getLatLng(), 15); return; }
                map.fitBounds(L.featureGroup(markers).getBounds(), { paddingTopLeft: [40, 100], paddingBottomRight: [40, 40], maxZoom: 14 });
            };

            const refresh = (refit = true) => {
                const on = enabled();
                Object.values(groups).forEach((group) => group.clearLayers());
                const visible = records.filter((record) => matches(record, on));
                visible.forEach((record) => groups[record.key].addLayer(record.marker));
                visibleCount.textContent = `${visible.length} punti`;
                if (refit) fit(visible.map((record) => record.marker));
            };

            let timer;
            searchInput?.addEventListener('input', () => { window.clearTimeout(timer); timer = window.setTimeout(refresh, 180); });
            statusSelect?.addEventListener('change', () => refresh());
            document.querySelectorAll('[data-layer-toggle]').forEach((box) => box.addEventListener('change', () => refresh(false)));
            document.getElementById('fitAllMarkers')?.addEventListener('click', () => fit(records.filter((record) => matches(record, enabled())).map((record) => record.marker)));

            const unmappedPanel = document.getElementById('unmappedPanel');
            const showUnmapped = (show) => {
                if (!unmappedPanel) return;
                if (show) { unmappedPanel.classList.remove('hidden'); window.requestAnimationFrame(() => unmappedPanel.classList.remove('translate-x-full')); return; }
                unmappedPanel.classList.add('translate-x-full');
                window.setTimeout(() => unmappedPanel.classList.add('hidden'), 300);
            };
            document.getElementById('toggleUnmapped')?.addEventListener('click', () => showUnmapped(true));
            document.getElementById('closeUnmapped')?.addEventListener('click', () => showUnmapped(false));

            map.whenReady(() => {
                refresh();
                loadingState?.classList.add('hidden');
                window.setTimeout(() => map.invalidateSize(), 0);
            });
        })();
    </script>
@endpush
