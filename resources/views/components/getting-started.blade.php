{{--
    Percorso guidato per chi prova il pannello: pochi passi, solo verso pagine
    che esistono e che l'utente può aprire. Cosa è già stato visitato e se la
    scheda è chiusa si ricordano nel browser, senza nulla nel database.
--}}
@php
    $user = auth()->user();
    $steps = collect([
        ['route' => 'clients.index', 'permission' => 'clients.view', 'title' => 'Apri un cliente', 'text' => 'Sedi, documenti, ticket e fatture in una scheda sola.'],
        ['route' => 'leads.index', 'permission' => 'leads.view', 'title' => 'Segui una trattativa', 'text' => 'Trascina un contatto da una fase all\'altra.'],
        ['route' => 'tickets.index', 'permission' => 'tickets.view', 'title' => 'Gestisci un ticket', 'text' => 'Le richieste di assistenza, con scadenze e risposte.'],
        ['route' => 'work-orders.calendar', 'permission' => 'work_orders.view', 'title' => 'Guarda il calendario', 'text' => 'Gli interventi dei tecnici, giorno per giorno.'],
        ['route' => 'billing.invoices.index', 'permission' => 'billing.view', 'title' => 'Controlla le fatture', 'text' => 'Cosa è da incassare e cosa è in ritardo.'],
        ['route' => 'admin.plugins.index', 'permission' => null, 'title' => 'Scegli le tue app', 'text' => 'Accendi solo quelle che ti servono.'],
    ])->filter(fn (array $step): bool => \Illuminate\Support\Facades\Route::has($step['route'])
        && ($step['permission'] ? $user->can($step['permission']) : $user->isRoot()))->values();
@endphp

@if ($steps->isNotEmpty())
    <section
        aria-label="Percorso guidato"
        x-data="{
            key: 'getting-started-{{ $user->id }}',
            state: { hidden: false, seen: [] },
            init() {
                try { this.state = { ...this.state, ...JSON.parse(localStorage.getItem(this.key) ?? '{}') }; } catch {}
            },
            save() { localStorage.setItem(this.key, JSON.stringify(this.state)); },
            visit(step) { if (!this.state.seen.includes(step)) { this.state.seen.push(step); this.save(); } },
            toggle() { this.state.hidden = !this.state.hidden; this.save(); },
        }"
        class="mb-4 border border-ink-200 bg-white"
    >
        <div class="flex items-center justify-between gap-4 px-4 py-3">
            <div>
                <h2 class="text-sm font-semibold text-ink-900">{{ config('demo.enabled') ? 'Prova il pannello' : 'Primi passi' }}</h2>
                <p class="text-xs text-ink-500">{{ config('demo.enabled') ? 'Dati inventati: apri e guarda con calma.' : 'Il giro delle funzioni che userai di più.' }}</p>
            </div>
            <button type="button" @click="toggle()" :aria-expanded="!state.hidden" class="shrink-0 rounded-lg px-2.5 py-1.5 text-xs font-medium text-brand-600 hover:bg-brand-50">
                <span x-text="state.hidden ? 'Mostra' : 'Nascondi'">Nascondi</span>
            </button>
        </div>

        <ol x-show="!state.hidden" class="grid border-t border-ink-100 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($steps as $index => $step)
                <li class="border-b border-r border-ink-100">
                    <a href="{{ route($step['route']) }}" @click="visit('{{ $step['route'] }}')" class="flex h-full gap-3 px-4 py-3 transition-colors duration-150 hover:bg-brand-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-500">
                        <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-semibold" :class="state.seen.includes('{{ $step['route'] }}') ? 'bg-success-50 text-success-700' : 'bg-brand-50 text-brand-700'">
                            <span x-show="!state.seen.includes('{{ $step['route'] }}')">{{ $index + 1 }}</span>
                            <span x-show="state.seen.includes('{{ $step['route'] }}')" x-cloak aria-label="già visto">✓</span>
                        </span>
                        <span class="min-w-0">
                            <span class="block text-sm font-medium text-ink-900">{{ $step['title'] }}</span>
                            <span class="block text-xs text-ink-500">{{ $step['text'] }}</span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ol>
    </section>
@endif
