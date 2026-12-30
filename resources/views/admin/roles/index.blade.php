@extends('layouts.app')

@section('title', 'Ruoli e permessi')

@section('content')

    @php
        $tourSteps = [
            ['selector' => '[data-tour="roles-new-button"]', 'title' => 'Creare un ruolo', 'text' => 'Un ruolo è un insieme di permessi (es. "Tecnico", "Project Manager"). Da qui scegli, modulo per modulo, cosa può vedere/creare/modificare/eliminare chi la riceve.'],
            ['selector' => '[data-tour="roles-hierarchy"]', 'title' => 'Gerarchia (stile Discord)', 'text' => 'Trascina un ruolo più in alto o più in basso per decidere chi vede il lavoro di chi: un ruolo più in alto vede anche gli ordini di lavoro assegnati a chi ha un ruolo più in basso. Root vede sempre tutto, a prescindere.'],
        ];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-xl font-light text-ink-800">Ruoli e permessi</h2>
            <p class="mt-1 text-sm text-ink-500">
                Un ruolo è un insieme di permessi (es. "Tecnico", "Project Manager") da assegnare a uno o più utenti in
                <a href="{{ route('admin.users.index') }}" class="font-medium text-brand-600 hover:underline">Gestione utenti</a>.
                L'ordine qui sotto è la gerarchia: trascina per riordinare.
            </p>
        </div>
        <a
            data-tour="roles-new-button"
            href="{{ route('admin.roles.create') }}"
            class="inline-flex items-center gap-2 rounded-xl bg-brand-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-brand-700"
        >
            <x-icon name="plus" class="h-4 w-4" />
            Nuovo ruolo
        </a>
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-xl bg-success-50 px-4 py-3 text-sm font-medium text-success-700">{{ session('status') }}</div>
    @endif

    @if ($templates->isNotEmpty())
        <section class="mb-6 rounded-2xl border border-ink-200 bg-white p-4 shadow-sm shadow-ink-900/5">
            <h3 class="text-sm font-semibold text-ink-900">Ruoli pronti</h3>
            <p class="mt-1 text-xs text-ink-500">
                Modelli per mestiere, con i permessi dei plugin accesi. Dopo averli aggiunti si modificano come gli altri.
                Nascono in fondo alla gerarchia.
            </p>
            <ul class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($templates as $item)
                    <li class="flex items-start justify-between gap-3 rounded-xl border border-ink-100 px-3 py-2.5">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-ink-900">{{ $item['template']->name }}</p>
                            <p class="text-xs text-ink-500">{{ $item['template']->description }}</p>
                        </div>
                        @if ($item['role'] !== null && $item['missing'] === [])
                            <span class="zn-badge shrink-0 bg-success-50 text-success-700">Presente</span>
                        @else
                            <form method="POST" action="{{ route('admin.roles.from-template', $item['template']->key) }}" class="shrink-0">
                                @csrf
                                <button type="submit" class="text-xs font-semibold text-brand-600 hover:underline" aria-label="{{ $item['role'] === null ? 'Aggiungi il ruolo' : 'Aggiungi i permessi mancanti al ruolo' }} {{ $item['template']->name }}">
                                    {{ $item['role'] === null ? 'Aggiungi' : 'Aggiungi '.count($item['missing']).' '.(count($item['missing']) === 1 ? 'permesso' : 'permessi') }}
                                </button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div
        data-tour="roles-hierarchy"
        x-data="rolesReorder(@js($roles->pluck('id')), @js(route('admin.roles.reorder')))"
        class="space-y-4"
    >
        <div class="flex items-center gap-2 rounded-xl border border-ink-200 bg-white px-4 py-3 text-xs text-ink-500 shadow-sm shadow-ink-900/5">
            <x-icon name="signal" class="h-4 w-4 shrink-0 text-brand-500" />
            Root vede sempre tutto, a prescindere da questo ordine. Chi ha un ruolo più in alto vede anche gli ordini di
            lavoro di chi ha un ruolo più in basso.
            <span x-show="saving" x-cloak class="ml-auto shrink-0 font-medium text-brand-600">Salvataggio…</span>
        </div>

        @if ($roles->isEmpty())
            <div class="rounded-2xl border border-dashed border-ink-200 p-10 text-center text-sm text-ink-400">
                Nessun ruolo creato finora.
            </div>
        @else
            <ul class="space-y-2">
                @foreach ($roles as $index => $role)
                    <li
                        data-id="{{ $role->id }}"
                        draggable="true"
                        @dragstart="dragStart($event, {{ $role->id }})"
                        @dragover.prevent="dragOver($event, {{ $role->id }})"
                        @dragend="dragEnd()"
                        :class="draggingId === {{ $role->id }} ? 'opacity-40' : ''"
                        class="flex items-center gap-3 rounded-2xl border border-ink-200 bg-white px-4 py-3 shadow-sm shadow-ink-900/5 transition"
                    >
                        <span class="cursor-grab text-ink-300 active:cursor-grabbing" title="Trascina per riordinare">
                            <svg viewBox="0 0 24 24" fill="none" class="h-5 w-5"><path d="M9 6h.01M9 12h.01M9 18h.01M15 6h.01M15 12h.01M15 18h.01" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>
                        </span>

                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-ink-100 text-xs font-semibold text-ink-500">
                            {{ $index + 1 }}
                        </span>

                        <div class="min-w-0 flex-1">
                            <p class="font-medium text-ink-900">{{ $role->name }}</p>
                            <p class="text-xs text-ink-500">{{ $role->permissions->count() }} permessi · {{ $role->users_count }} {{ $role->users_count === 1 ? 'utente' : 'utenti' }}</p>
                        </div>

                        <div class="flex shrink-0 items-center gap-3 text-xs font-medium">
                            <a href="{{ route('admin.roles.edit', $role) }}" class="text-brand-600 hover:underline">Modifica</a>
                            <form method="POST" action="{{ route('admin.roles.destroy', $role) }}" onsubmit="return confirm('Eliminare il ruolo «{{ $role->name }}»? Chi lo aveva lo perderà.');">
                                @csrf
                                @method('delete')
                                <button type="submit" class="text-critical-600 hover:underline">Elimina</button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('rolesReorder', (initialOrder, reorderUrl) => ({
                order: initialOrder,
                draggingId: null,
                saving: false,

                dragStart(event, id) {
                    this.draggingId = id;
                    event.dataTransfer.effectAllowed = 'move';
                },

                dragOver(event, overId) {
                    if (this.draggingId === null || this.draggingId === overId) return;

                    const from = this.order.indexOf(this.draggingId);
                    const to = this.order.indexOf(overId);
                    if (from === -1 || to === -1) return;

                    this.order.splice(from, 1);
                    this.order.splice(to, 0, this.draggingId);

                    // Riordina anche gli elementi <li> nel DOM, così l'elenco
                    // visivo segue il trascinamento in tempo reale.
                    const list = event.currentTarget.parentElement;
                    const items = this.order.map((id) => list.querySelector(`[data-id="${id}"]`));
                    items.forEach((item) => list.appendChild(item));
                },

                async dragEnd() {
                    this.draggingId = null;
                    this.saving = true;

                    try {
                        await fetch(reorderUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                Accept: 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                            },
                            body: JSON.stringify({ order: this.order }),
                        });
                        // Semplice ma corretto: i numeri "#1, #2, ..." accanto
                        // a ogni ruolo sono resi da Blade in base all'ordine
                        // al caricamento della pagina - un ricaricamento dopo
                        // il salvataggio li rimette in sincrono col nuovo
                        // ordine, invece di gestire quel conteggio anche lato
                        // JS solo per questo dettaglio.
                        window.location.reload();
                    } finally {
                        this.saving = false;
                    }
                },
            }));
        });
    </script>

@endsection
