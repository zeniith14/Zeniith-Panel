{{-- Card del tour interattivo - un'unica istanza globale (vedi
     layouts/app.blade.php), pilotata dallo store Alpine "tour" (vedi
     resources/js/app.js). Ogni pagina registra i propri passi con
     <x-tour-steps :steps="[...]"/>; il bottone "Tutorial" in topbar la
     avvia con $store.tour.start(). --}}
<div
    x-data
    x-show="$store.tour.active"
    x-cloak
    @keydown.escape.window="$store.tour.stop()"
    class="fixed z-[70]"
    x-bind:style="$store.tour.tooltipStyle"
>
    {{-- Tour non ancora scritto per questa pagina --}}
    <template x-if="$store.tour.notAvailable">
        <div
            x-show="$store.tour.active"
            x-transition:enter="transition ease-spring duration-250"
            x-transition:enter-start="opacity-0 scale-95"
            x-transition:enter-end="opacity-100 scale-100"
            class="w-80 rounded-2xl border border-ink-200 bg-white p-5 shadow-2xl shadow-ink-900/20"
        >
            <div class="mb-3 flex h-10 w-10 items-center justify-center rounded-xl bg-brand-50 text-brand-600">
                <x-icon name="signal" class="h-5 w-5" />
            </div>
            <h3 class="text-sm font-semibold text-ink-900">Tour non ancora disponibile qui</h3>
            <p class="mt-1.5 text-sm text-ink-500">Questa pagina non ha ancora una guida interattiva: arriverà presto.</p>
            <button
                @click="$store.tour.stop()"
                type="button"
                class="mt-4 w-full rounded-xl bg-brand-600 px-3 py-2 text-sm font-semibold text-white transition hover:bg-brand-700"
            >
                Ho capito
            </button>
        </div>
    </template>

    {{-- Passo corrente del tour --}}
    <template x-if="!$store.tour.notAvailable && $store.tour.current">
        <div
            x-show="$store.tour.active"
            x-transition:enter="transition ease-spring duration-250"
            x-transition:enter-start="opacity-0 scale-95"
            x-transition:enter-end="opacity-100 scale-100"
            class="w-80 rounded-2xl border border-ink-200 bg-white p-5 shadow-2xl shadow-ink-900/20"
        >
            <div class="mb-3 flex items-center justify-between gap-3">
                <span class="zn-badge bg-brand-50 text-brand-700" x-text="($store.tour.index + 1) + ' / ' + $store.tour.steps.length"></span>
                <button
                    @click="$store.tour.stop()"
                    type="button"
                    class="flex h-6 w-6 items-center justify-center rounded-lg text-ink-400 transition hover:bg-ink-100 hover:text-ink-700"
                    aria-label="Chiudi il tour"
                >
                    <x-icon name="x" class="h-3.5 w-3.5" />
                </button>
            </div>

            <h3 class="text-sm font-semibold text-ink-900" x-text="$store.tour.current?.title"></h3>
            <p class="mt-1.5 text-sm leading-relaxed text-ink-500" x-text="$store.tour.current?.text"></p>

            <div class="mt-4 flex items-center justify-between gap-2">
                <button
                    @click="$store.tour.prev()"
                    x-show="!$store.tour.isFirst"
                    type="button"
                    class="rounded-xl px-3 py-2 text-sm font-medium text-ink-600 transition hover:bg-ink-50"
                >
                    ← Indietro
                </button>
                <span x-show="$store.tour.isFirst"></span>

                <button
                    @click="$store.tour.next()"
                    type="button"
                    class="ml-auto rounded-xl bg-brand-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-700"
                    x-text="$store.tour.isLast ? 'Fine' : 'Avanti →'"
                ></button>
            </div>
        </div>
    </template>
</div>
