@extends('layouts.app')

@section('title', 'Calendario tecnici')

@section('content')
    @php
        $statusLabels = [
            'scheduled' => 'Pianificato',
            'in_progress' => 'In corso',
            'completed' => 'Completato',
            'cancelled' => 'Annullato',
        ];
        $priorityLabels = [
            'urgent' => 'Priorità urgente',
            'high' => 'Priorità alta',
            'medium' => 'Priorità media',
            'low' => 'Priorità bassa',
        ];
    @endphp

    @php
        $tourSteps = [
            ['selector' => '#workOrdersCalendar', 'title' => 'Calendario tecnici', 'text' => 'Gli stessi interventi dell\'elenco, in vista calendario (mese/settimana/elenco). Clicca su un evento per vedere i dettagli e compilare il rapporto.'],
        ];
    @endphp
    <x-tour-steps :steps="$tourSteps" />

    <a href="{{ route('work-orders.index') }}" class="mb-4 inline-flex items-center gap-1.5 text-sm font-medium text-ink-500 transition hover:text-brand-600">
        <svg viewBox="0 0 24 24" fill="none" class="h-4 w-4"><path d="m15 6-6 6 6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Torna all'elenco ordini di lavoro
    </a>

    <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wide text-ink-400">Assistenza</p>
            <h1 class="mt-1 text-xl font-light text-ink-800">Calendario tecnici</h1>
            <p class="mt-1 text-sm text-ink-500">Pianificazione mensile, settimanale e a elenco.</p>
        </div>
        <div class="flex flex-wrap items-center gap-4 text-xs font-medium text-ink-600">
            <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-info-600"></span>Pianificato</span>
            <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-warning-600"></span>In corso</span>
            <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-success-600"></span>Completato</span>
            <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-ink-400"></span>Annullato</span>
        </div>
    </div>

    <section id="workOrdersCalendar" class="rounded-2xl border border-ink-200 bg-white/80 p-4 shadow-sm shadow-ink-900/5 backdrop-blur-sm sm:p-6">
        <div x-data="workOrdersCalendar(@js($events))" x-init="mount($refs.calendarEl)">
            <div x-ref="calendarEl" class="min-h-[75vh]"></div>

            <div x-show="selected" x-cloak @keydown.escape.window="selected = null" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div x-show="selected" @click="selected = null" class="fixed inset-0 bg-ink-950/60 backdrop-blur-sm"></div>
                <div
                    x-show="selected"
                    x-transition:enter="transition ease-spring duration-300"
                    x-transition:enter-start="opacity-0 scale-95 translate-y-4"
                    x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                    @click.stop
                    class="relative w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl shadow-black/30 ring-1 ring-ink-900/5"
                >
                    <template x-if="selected">
                        <div class="p-6">
                            <button @click="selected = null" type="button" class="absolute right-4 top-4 flex h-8 w-8 items-center justify-center rounded-lg text-ink-400 transition hover:bg-ink-100 hover:text-ink-700">
                                <x-icon name="x" class="h-4 w-4" />
                            </button>
                            <h3 class="pr-8 text-lg font-semibold text-ink-900" x-text="selected.title"></h3>
                            <p class="mt-1 text-sm text-ink-500" x-text="selected.customer + ' · ' + selected.site"></p>
                            <div class="mt-5 space-y-3 text-sm text-ink-600">
                                <div class="flex items-center gap-2"><x-icon name="signal" class="h-4 w-4 text-ink-400" /><span x-text="selected.range"></span></div>
                                <div class="flex items-center gap-2"><x-icon name="users" class="h-4 w-4 text-ink-400" /><span x-text="selected.technician || 'Tecnico non assegnato'"></span></div>
                            </div>
                            <div class="mt-5 flex items-center justify-between gap-3">
                                <div class="flex items-center gap-2">
                                    <span class="zn-badge" :style="`background:${selected.color}1a; color:${selected.color}`" x-text="selected.statusLabel"></span>
                                    <span x-show="selected.priorityLabel" x-cloak class="zn-badge bg-ink-100 text-ink-600" x-text="selected.priorityLabel"></span>
                                </div>
                                @can('intervention_reports.create')
                                    <a :href="`/work-orders/${selected.id}/report/create`" class="rounded-lg bg-brand-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-brand-700">Compila rapporto →</a>
                                @endcan
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </section>

    <script>
        document.addEventListener('alpine:init', () => {
            const statusLabels = @js($statusLabels);
            const priorityLabels = @js($priorityLabels);

            Alpine.data('workOrdersCalendar', (events) => ({
                selected: null,
                calendar: null,

                mount(element) {
                    const { Calendar, dayGridPlugin, timeGridPlugin, listPlugin, interactionPlugin } = window.FullCalendar;

                    this.calendar = new Calendar(element, {
                        plugins: [dayGridPlugin, timeGridPlugin, listPlugin, interactionPlugin],
                        initialView: 'dayGridMonth',
                        height: 'auto',
                        firstDay: 1,
                        locale: 'it',
                        headerToolbar: {
                            left: 'prev,next today',
                            center: 'title',
                            right: 'dayGridMonth,timeGridWeek,listWeek',
                        },
                        buttonText: { today: 'Oggi', month: 'Mese', week: 'Settimana', list: 'Elenco' },
                        events,
                        eventClick: (info) => {
                            const properties = info.event.extendedProps;
                            const start = info.event.start?.toLocaleString('it-IT', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' }) ?? '';
                            const end = info.event.end?.toLocaleString('it-IT', { hour: '2-digit', minute: '2-digit' }) ?? '';

                            this.selected = {
                                id: info.event.id,
                                title: info.event.title,
                                customer: properties.customer ?? 'Cliente non disponibile',
                                site: properties.site ?? 'Sede non disponibile',
                                technician: properties.technician,
                                color: info.event.backgroundColor,
                                statusLabel: statusLabels[properties.status] ?? properties.status,
                                priorityLabel: priorityLabels[properties.priority] ?? null,
                                range: end ? `${start} – ${end}` : start,
                            };
                        },
                    });

                    this.calendar.render();
                    // FullCalendar si ridimensiona solo con la finestra: il menu laterale
                    // può stringere la pagina anche senza che questa cambi.
                    new ResizeObserver(() => this.calendar.updateSize()).observe(element);
                },
            }));
        });
    </script>
@endsection
