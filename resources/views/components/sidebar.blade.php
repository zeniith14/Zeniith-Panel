@php
    // Un solo livello nella barra: le voci con 'children' non portano a una
    // pagina, aprono accanto alla barra un secondo pannello con le sottovoci
    // Le voci senza 'children' sono link diretti.
    $counts = app(\App\Services\NavigationCounts::class)->for(auth()->user());

    // Alcune voci puntano a route registrate da plugin opzionali
    // (isp-network). Se il plugin è spento la route non esiste:
    // l'indirizzo resta null e la voce non viene mostrata (vedi $canSeeItem).
    $safeRoute = fn (string $name, array $params = []): ?string => \Illuminate\Support\Facades\Route::has($name) ? route($name, $params) : null;

    // Voci dichiarate dai plugin attivi nel loro plugin.json. Con "group"
    // finiscono tra le sottovoci di quel gruppo, altrimenti nella barra.
    $pluginNavItems = app(\App\Support\Plugins\PluginRepository::class)->enabled()
        ->flatMap(fn (\App\Support\Plugins\Plugin $plugin): array => array_map(fn (array $item): array => [
            'key' => $item['route'],
            'group' => $item['group'] ?? null,
            'area' => $plugin->area,
            'label' => $item['label'],
            'icon' => $item['icon'] ?? $plugin->icon,
            'href' => $safeRoute($item['route']),
            'active' => request()->routeIs($item['active'] ?? $item['route']),
            'permission' => $item['permission'] ?? null,
            'rootOnly' => $item['rootOnly'] ?? false,
        ], $plugin->menu));

    $onWorkOrderList = request()->routeIs('work-orders.index');
    $workOrderFilter = fn (string $key): ?string => $onWorkOrderList && filled(request($key)) ? (string) request($key) : null;
    $workOrderUnfiltered = ! $workOrderFilter('status') && ! $workOrderFilter('priority') && ! $workOrderFilter('overdue');
    $workOrderOverview = fn (string $label, array $query, ?int $count, bool $active): array => [
        'label' => $label,
        'href' => route('work-orders.index', $query),
        'active' => $active,
        'count' => $count,
        'permission' => 'work_orders.view',
    ];

    // Il gruppo Ticket esiste solo se il plugin di assistenza è attivo.
    $ticketView = request()->routeIs('tickets.index') ? (string) request('filter') : null;
    $ticketChildren = [];
    if (\Illuminate\Support\Facades\Route::has('tickets.index')) {
        foreach (['' => ['Ticket aperti', 'open'], 'mine' => ['I miei ticket', 'mine'], 'unassigned' => ['Da assegnare', 'unassigned'], 'late' => ['Fuori SLA', 'late']] as $filter => [$label, $countKey]) {
            $ticketChildren[] = [
                'label' => $label,
                'href' => route('tickets.index', array_filter(['filter' => $filter])),
                'active' => $ticketView === $filter || ($filter === '' && request()->routeIs('tickets.show')),
                'count' => $counts['tickets'][$countKey] ?? null,
                'permission' => 'tickets.view',
            ];
        }
        $ticketChildren[] = [
            'label' => 'Configurazione',
            'href' => route('settings.helpdesk.index'),
            'active' => request()->routeIs('settings.helpdesk.*'),
            'permission' => 'tickets.configure',
        ];
    }

    // Le voci sono raccolte per area di lavoro: nella barra c'è una riga per
    // area, le pagine stanno nel pannello accanto, divise da titoletti.
    $under = fn (string $heading, array $items): array => array_map(fn (array $item): array => [...$item, 'heading' => $heading], $items);
    $link = fn (string $label, string $route, ?string $permission, ?string $active = null): array => [
        'label' => $label,
        'href' => $safeRoute($route),
        'active' => request()->routeIs($active ?? $route),
        'permission' => $permission,
    ];

    $areaItems = [
        'clienti' => [
            ['label' => 'Elenco', 'href' => route('clients.index'), 'active' => request()->routeIs('clients.*'), 'count' => $counts['clients'], 'permission' => 'clients.view'],
            $link('Mappa', 'map', 'map.view'),
            $link('Pipeline', 'leads.index', 'leads.view', 'leads.*'),
        ],
        'vendite' => [
            $link('Catalogo', 'catalog.index', 'catalog.view', 'catalog.*'),
        ],
        'amministrazione' => [
            $link('Fatturazione', 'billing.invoices.index', 'billing.view', 'billing.*'),
        ],
        'assistenza' => [
            ...$under('Ticket', $ticketChildren),
            ...$under('Ordini di lavoro', [
                $workOrderOverview('Tutti gli ordini', [], $counts['workOrders']['total'], request()->routeIs('work-orders.show', 'intervention-reports.*') || ($onWorkOrderList && $workOrderUnfiltered)),
                $workOrderOverview('Pianificati', ['status' => 'scheduled'], $counts['workOrders']['scheduled'], $workOrderFilter('status') === 'scheduled'),
                $workOrderOverview('In corso', ['status' => 'in_progress'], $counts['workOrders']['in_progress'], $workOrderFilter('status') === 'in_progress'),
                $workOrderOverview('In ritardo', ['overdue' => 1], $counts['workOrders']['overdue'], $workOrderFilter('overdue') === '1'),
                $workOrderOverview('Urgenti', ['priority' => 'urgent'], $counts['workOrders']['urgent'], $workOrderFilter('priority') === 'urgent'),
                $workOrderOverview('Completati', ['status' => 'completed'], $counts['workOrders']['completed'], $workOrderFilter('status') === 'completed'),
                $link('Calendario interventi', 'work-orders.calendar', 'work_orders.view'),
            ]),
        ],
        'rete' => [
            $link('Network Status', 'network-status.index', 'network_status.view', 'network-status.*'),
            ['label' => 'Nodi infrastruttura', 'href' => $safeRoute('infrastructure.nodes.index'), 'active' => request()->routeIs('infrastructure.nodes.*'), 'count' => $counts['infra']['nodes'] ?? null, 'permission' => 'network.view'],
            ['label' => 'POP', 'href' => $safeRoute('infrastructure.pops.index'), 'active' => request()->routeIs('infrastructure.pops.*'), 'count' => $counts['infra']['pops'] ?? null, 'permission' => 'network.view'],
            ['label' => 'Rack', 'href' => $safeRoute('infrastructure.racks.index'), 'active' => request()->routeIs('infrastructure.racks.*'), 'count' => $counts['infra']['racks'] ?? null, 'permission' => 'network.view'],
            ['label' => 'Uplink', 'href' => $safeRoute('infrastructure.uplinks.index'), 'active' => request()->routeIs('infrastructure.uplinks.*'), 'count' => $counts['infra']['uplinks'] ?? null, 'permission' => 'network.view'],
            ['label' => 'Link topologia', 'href' => $safeRoute('infrastructure.links.index'), 'active' => request()->routeIs('infrastructure.links.*'), 'count' => $counts['infra']['links'] ?? null, 'permission' => 'network.view'],
            ['label' => 'BRAS / NAS', 'href' => $safeRoute('infrastructure.bras.index'), 'active' => request()->routeIs('infrastructure.bras.*', 'infrastructure.kits.*', 'infrastructure.management-ips.*'), 'count' => $counts['infra']['bras'] ?? null, 'permission' => 'network.view'],
            ['label' => 'IP pubblici / subnet', 'href' => $safeRoute('ip-inventory.index'), 'active' => request()->routeIs('ip-inventory.*'), 'count' => $counts['infra']['ip_blocks'] ?? null, 'permission' => 'ip_inventory.view'],
            ['label' => 'Catalogo Zeniith', 'href' => url('/settings/assignable-items?scope=internal'), 'disabled' => true],
        ],
    ];

    $pluginsByArea = $pluginNavItems->whereNull('group')->groupBy(fn (array $item): string => $item['area'] ?? 'altro');
    $area = fn (string $key, string $label, string $icon): array => [
        'key' => $key,
        'label' => $label,
        'icon' => $icon,
        // Se l'area ha già dei titoletti, le voci dei plugin ne prendono uno
        // loro: altrimenti sembrerebbero parte dell'ultimo gruppo.
        'children' => [
            ...($areaItems[$key] ?? []),
            ...collect($pluginsByArea[$key] ?? [])
                ->map(fn (array $item): array => isset($areaItems[$key][0]['heading']) ? [...$item, 'heading' => 'Altro'] : $item)
                ->all(),
        ],
    ];

    $navGroups = [
        [
            'key' => 'dashboard',
            'label' => 'Dashboard',
            'icon' => 'home',
            'href' => route('dashboard'),
            'active' => request()->routeIs('dashboard'),
        ],
        $area('clienti', 'Clienti', 'users'),
        $area('vendite', 'Vendite', 'trending-up'),
        $area('amministrazione', 'Amministrazione', 'credit-card'),
        $area('assistenza', 'Assistenza', 'help-circle'),
        $area('magazzino', 'Magazzino e acquisti', 'box'),
        $area('progetti', 'Progetti e attività', 'list'),
        $area('personale', 'Personale', 'users'),
        $area('comunicazioni', 'Comunicazioni', 'bell'),
        $area('marketing', 'Marketing e sito', 'building'),
        [
            'key' => 'documenti',
            'label' => 'Documenti',
            'icon' => 'folder',
            'children' => [
                ['label' => 'Elenco documenti', 'href' => route('documents.index'), 'active' => request()->routeIs('documents.*') && ! request()->routeIs('documents.unassigned', 'documents.upload*'), 'permission' => 'documents.view'],
                ['label' => 'Documenti non associati', 'href' => route('documents.unassigned'), 'active' => request()->routeIs('documents.unassigned', 'documents.upload*'), 'permission' => 'documents.create'],
                ['label' => 'Template documenti', 'href' => route('document-templates.index'), 'active' => request()->routeIs('document-templates.*'), 'permission' => 'documents.templates_manage'],
                ['label' => 'Placeholder e campi documento', 'href' => route('settings.document-placeholders.index'), 'active' => request()->routeIs('settings.document-placeholders.*'), 'permission' => 'documents.templates_manage'],
                ['label' => 'Sezioni di Contratto', 'href' => route('settings.contract-sections.index'), 'active' => request()->routeIs('settings.contract-sections.*'), 'permission' => 'documents.templates_manage'],
            ],
        ],
        $area('rete', 'Rete', 'signal'),
        [
            'key' => 'business-analytics',
            'label' => 'Analisi',
            'icon' => 'bar-chart',
            'href' => $safeRoute('analytics.index'),
            'active' => request()->routeIs('analytics.*'),
            'permission' => 'analytics.view',
        ],
        // Plugin senza area dichiarata (per esempio di terze parti).
        $area('altro', 'Altro', 'box'),
        [
            'key' => 'impostazioni',
            'label' => 'Impostazioni',
            'icon' => 'cog',
            'children' => [
                ['label' => 'Posizioni sedi', 'href' => route('settings.customer-site-positions.index'), 'active' => request()->routeIs('settings.customer-site-positions.*'), 'permission' => 'site_positions.view'],
                ['label' => 'Aliquote IVA', 'href' => route('settings.tax-rates.index'), 'active' => request()->routeIs('settings.tax-rates.*'), 'permission' => 'tax_rates.edit'],
                ['label' => 'Numerazioni', 'href' => route('settings.sequences.index'), 'active' => request()->routeIs('settings.sequences.*'), 'permission' => 'sequences.edit'],
                ['label' => 'Magazzino apparati', 'href' => route('assets.index'), 'active' => request()->routeIs('assets.*'), 'permission' => 'assets.view'],
                ['label' => 'FreeRADIUS', 'href' => $safeRoute('settings.freeradius'), 'active' => request()->routeIs('settings.freeradius'), 'permission' => 'freeradius_settings.view'],
                ['label' => 'Gestione utenti', 'href' => route('admin.users.index'), 'active' => request()->routeIs('admin.users.*'), 'rootOnly' => true],
                ['label' => 'Squadre', 'href' => route('admin.teams.index'), 'active' => request()->routeIs('admin.teams.*'), 'rootOnly' => true],
                ['label' => 'Plugin', 'href' => route('admin.plugins.index'), 'active' => request()->routeIs('admin.plugins.*'), 'rootOnly' => true],
                ['label' => 'Ruoli e permessi', 'href' => route('admin.roles.index'), 'active' => request()->routeIs('admin.roles.*'), 'rootOnly' => true],
                ['label' => 'Log', 'href' => route('system.logs.index'), 'active' => request()->routeIs('system.logs.*'), 'rootOnly' => true],
            ],
        ],
    ];

    // Un item è visibile se: non ha un permesso richiesto (sempre visibile),
    // oppure l'utente ha quel permesso, oppure è root-only e l'utente è root
    // (il root passerebbe comunque qualunque can(), ma rootOnly evita di
    // dover creare un permesso "fittizio" solo per voci sensibili che nessuna
    // azione personalizzata deve mai poter sbloccare).
    //
    // Le voci "disabled" (segnaposto per pagine non ancora costruite) seguono
    // la stessa regola del rootOnly: utili come promemoria per chi sviluppa
    // (root), solo rumore per un Tecnico/PM.
    $canSeeItem = function (array $item): bool {
        if (! isset($item['href'])) {
            return false;
        }

        if (($item['rootOnly'] ?? false) || ($item['disabled'] ?? false)) {
            return auth()->user()?->isRoot() ?? false;
        }

        if ($item['permission'] ?? null) {
            return auth()->user()?->can($item['permission']) ?? false;
        }

        return true;
    };

    $navGroups = collect($navGroups)
        ->map(function (array $group) use ($canSeeItem, $pluginNavItems): ?array {
            if (array_key_exists('children', $group)) {
                $keys = $group['key'] === 'impostazioni' ? ['impostazioni', 'sistema'] : [$group['key']];
                $children = collect($group['children'])->concat($pluginNavItems->whereIn('group', $keys))->filter($canSeeItem)->values()->all();

                // Un gruppo senza sottovoci visibili, o con solo segnaposto,
                // non serve a nessuno.
                if (collect($children)->every(fn (array $child): bool => $child['disabled'] ?? false)) {
                    return null;
                }

                return [
                    ...$group,
                    'children' => $children,
                    'active' => collect($children)->contains(fn (array $child): bool => $child['active'] ?? false),
                ];
            }

            return $canSeeItem($group) ? $group : null;
        })
        ->filter()
        ->values()
        ->all();

    $activeGroupKey = collect($navGroups)->first(fn (array $group): bool => ! empty($group['children']) && $group['active'])['key'] ?? '';
@endphp

<div
    x-show="$store.ui.sidebarOpen"
    x-cloak
    @click="$store.ui.sidebarOpen = false"
    class="fixed inset-0 z-40 bg-ink-950/60 backdrop-blur-sm lg:hidden"
></div>

<div
    x-data="{ sub: @js($activeGroupKey) }"
    :class="$store.ui.sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
    class="fixed inset-y-0 left-0 z-50 flex shrink-0 transition-transform duration-300 ease-spring lg:static lg:translate-x-0"
>
    <aside
        :class="$store.ui.sidebarCollapsed ? 'lg:w-16' : 'lg:w-64'"
        class="flex w-64 shrink-0 flex-col bg-nav-800 text-white transition-all duration-300 ease-spring"
    >
        {{-- Testata: ricerca + logo --}}
        <div class="flex h-12 shrink-0 items-center gap-2 bg-nav-900 px-3">
            @can('clients.view')
                <form x-show="!$store.ui.sidebarCollapsed" x-cloak method="GET" action="{{ route('clients.index') }}" role="search" class="relative min-w-0 flex-1">
                    <x-icon name="search" class="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-nav-300" />
                    <input
                        type="search"
                        name="q"
                        value="{{ request()->routeIs('clients.index') ? request('q') : '' }}"
                        maxlength="100"
                        placeholder="Cerca cliente o sede…"
                        aria-label="Cerca cliente o sede"
                        class="w-full rounded-full border-0 bg-nav-700/60 py-1.5 pl-8 pr-3 text-sm text-white placeholder:text-nav-300
                            transition focus:bg-nav-700 focus:outline-none focus:ring-2 focus:ring-accent-300"
                    />
                </form>
            @endcan
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded bg-white">
                <img src="{{ asset('images/zeniith-logo.png') }}" alt="Zeniith" class="h-6 w-6 object-contain">
            </span>
        </div>

        <nav data-tour="sidebar-nav" aria-label="Navigazione principale" class="scrollbar-thin flex-1 overflow-y-auto py-1">
            @foreach ($navGroups as $group)
                @php($hasChildren = ! empty($group['children']))
                <a
                    href="{{ $hasChildren ? '#' : $group['href'] }}"
                    aria-label="{{ $group['label'] }}"
                    title="{{ $group['label'] }}"
                    @if (($group['active'] ?? false) === true && ! $hasChildren) aria-current="page" @endif
                    @if ($hasChildren)
                        @click.prevent="sub = (sub === '{{ $group['key'] }}') ? '' : '{{ $group['key'] }}'"
                        :aria-expanded="sub === '{{ $group['key'] }}'"
                    @endif
                    @if ($hasChildren)
                        :class="sub === '{{ $group['key'] }}' ? 'bg-brand-600 font-medium text-white' : 'text-white/85 hover:bg-nav-700/70 hover:text-white'"
                    @endif
                    class="group flex h-11 items-center gap-3.5 px-4 text-sm transition-colors
                        @if (! $hasChildren) {{ ($group['active'] ?? false) ? 'bg-brand-600 font-medium text-white' : 'text-white/85 hover:bg-nav-700/70 hover:text-white' }} @endif"
                >
                    <x-icon :name="$group['icon']" class="h-5 w-5 shrink-0 text-nav-300 group-hover:text-white" />
                    <span x-show="!$store.ui.sidebarCollapsed" x-cloak class="truncate">{{ $group['label'] }}</span>
                </a>
            @endforeach
        </nav>

        {{-- Barra inferiore: utente, tutorial, comprimi --}}
        <div class="flex h-14 shrink-0 items-center gap-1 bg-nav-950 px-3" :class="{ 'lg:h-auto lg:flex-col lg:gap-2 lg:py-3': $store.ui.sidebarCollapsed }">
            <div x-data="{ open: false }" class="relative">
                <button
                    @click="open = !open"
                    type="button"
                    aria-label="Apri menu utente"
                    :aria-expanded="open"
                    class="flex h-9 w-9 items-center justify-center rounded-full bg-brand-500 text-xs font-semibold text-white ring-2 ring-white/20 transition hover:ring-white/50"
                >
                    {{ strtoupper(substr(auth()->user()->name ?? '?', 0, 2)) }}
                </button>

                <div
                    x-show="open"
                    x-cloak
                    @click.outside="open = false"
                    x-transition:enter="transition ease-spring duration-200"
                    x-transition:enter-start="opacity-0 scale-95 translate-y-1"
                    x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                    x-transition:leave="transition ease-in duration-100"
                    x-transition:leave-start="opacity-100 scale-100"
                    x-transition:leave-end="opacity-0 scale-95"
                    class="absolute bottom-full left-0 z-50 mb-2 w-56 origin-bottom-left rounded border border-ink-200 bg-white py-1 text-ink-700 shadow-xl shadow-ink-900/15"
                >
                    <p class="truncate border-b border-ink-100 px-3 py-2 text-sm font-semibold text-ink-900">{{ auth()->user()->name ?? 'Ospite' }}</p>
                    <a href="{{ route('profile.edit') }}" class="block px-3 py-2 text-sm transition hover:bg-ink-50 hover:text-ink-900">Il mio profilo</a>
                    <hr class="my-1 border-ink-100" />
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="block w-full px-3 py-2 text-left text-sm text-critical-600 transition hover:bg-critical-50">Esci</button>
                    </form>
                </div>
            </div>

            <button
                data-tour="topbar-tutorial"
                @click="$store.tour.start()"
                type="button"
                aria-label="Apri il tutorial di questa pagina"
                title="Tutorial di questa pagina"
                class="flex h-9 w-9 items-center justify-center rounded text-nav-300 transition hover:bg-nav-700 hover:text-white"
            >
                <x-icon name="help-circle" class="h-5 w-5" />
            </button>

            <button
                @click="$store.ui.toggleCollapsed()"
                type="button"
                class="ml-auto hidden h-9 w-9 items-center justify-center rounded text-nav-300 transition hover:bg-nav-700 hover:text-white lg:flex"
                :class="{ 'ml-0': $store.ui.sidebarCollapsed }"
                aria-label="Comprimi o espandi il menu"
            >
                <svg :class="{ 'rotate-180': $store.ui.sidebarCollapsed }" class="h-5 w-5 transition-transform duration-300 ease-spring" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M15 6l-6 6 6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
            </button>
        </div>
    </aside>

    {{-- Secondo pannello: sottovoci del gruppo scelto --}}
    @foreach ($navGroups as $group)
        @continue(empty($group['children']))
        <div
            x-show="sub === '{{ $group['key'] }}'"
            x-cloak
            role="navigation"
            aria-label="{{ $group['label'] }}"
            class="scrollbar-thin w-60 shrink-0 overflow-y-auto border-r border-ink-200 bg-white"
        >
            <ul>
                @php($lastHeading = null)
                @foreach ($group['children'] as $child)
                    @if (isset($child['heading']) && $child['heading'] !== $lastHeading)
                        @php($lastHeading = $child['heading'])
                        <li role="presentation" class="border-b border-ink-100 bg-ink-50 px-3.5 pb-1 pt-3 text-xs font-semibold uppercase tracking-wide text-ink-500">{{ $lastHeading }}</li>
                    @endif
                    <li class="border-b border-ink-100">
                        <a
                            href="{{ ($child['disabled'] ?? false) ? '#' : $child['href'] }}"
                            aria-label="{{ $child['label'] }}"
                            @if (($child['active'] ?? false) === true) aria-current="page" @endif
                            title="{{ ($child['disabled'] ?? false) ? 'Funzionalità non disponibile' : $child['label'] }}"
                            @if ($child['disabled'] ?? false)
                                aria-disabled="true"
                                @click.prevent
                            @endif
                            class="group flex items-center justify-between gap-3 px-3.5 py-2.5 text-sm transition
                                {{ ($child['active'] ?? false) ? 'bg-ink-800 font-medium text-white' : 'text-brand-700 hover:bg-brand-600 hover:font-medium hover:text-white' }}
                                {{ ($child['disabled'] ?? false) ? 'cursor-not-allowed opacity-40' : '' }}"
                        >
                            <span class="truncate">{{ $child['label'] }}</span>
                            @if (isset($child['count']))
                                <span class="shrink-0 text-sm tabular-nums {{ ($child['active'] ?? false) ? 'text-white/80' : 'text-ink-400 group-hover:text-white/80' }}">{{ number_format($child['count'], 0, ',', '.') }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</div>
