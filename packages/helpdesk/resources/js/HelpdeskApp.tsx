import { AnimatePresence, motion } from 'motion/react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { createApi, errorText } from './api';
import { Board, BoardSkeleton } from './Board';
import { ConfirmDialog } from './ConfirmDialog';
import { FAST } from './motion';
import { TicketForm } from './TicketForm';
import { TicketPage } from './TicketPage';
import { TicketTable, TicketTableSkeleton, type Sort } from './TicketTable';
import { Toast, type ToastMessage } from './Toast';
import type { Filters, HelpdeskConfig, ListPage, ListStatus, QuickFilter, Stage, Ticket, TicketSummary } from './types';
import { useRefresh } from './useRefresh';
import { Button, FIELD, FOCUS, Icon, Overlay, Tabs } from './ui';

type View = 'board' | 'list';

const VIEW_KEY = 'helpdesk_view';
const FILTER_KEYS: (keyof Filters)[] = ['q', 'filter', 'team_id', 'assignee_id', 'type_id', 'priority', 'customer_id'];
const QUICK: { id: QuickFilter | ''; label: string }[] = [
    { id: '', label: 'Tutti' },
    { id: 'mine', label: 'I miei' },
    { id: 'unassigned', label: 'Da assegnare' },
    { id: 'late', label: 'Fuori SLA' },
];

const filtersFromUrl = (): Filters => {
    const params = new URLSearchParams(location.search);

    return Object.fromEntries(FILTER_KEYS.map((key) => [key, params.get(key) ?? ''])) as unknown as Filters;
};

const NO_FILTERS = Object.fromEntries(FILTER_KEYS.map((key) => [key, ''])) as unknown as Filters;

export function HelpdeskApp({ config }: { config: HelpdeskConfig }) {
    const api = useMemo(() => createApi(config.baseUrl), [config.baseUrl]);
    const [ticketId, setTicketId] = useState(config.ticketId);
    const [toast, setToast] = useState<ToastMessage | null>(null);
    const notify = useCallback((text: string, error = false) => setToast({ key: Date.now(), text, error }), []);

    // Ogni ticket ha il suo indirizzo: Indietro e i link condivisi funzionano.
    const go = useCallback(
        (id: number | null) => {
            history.pushState(null, '', id === null ? config.baseUrl + (sessionStorage.getItem('helpdesk_filters') ?? '') : `${config.baseUrl}/${id}`);
            setTicketId(id);
            window.scrollTo(0, 0);
        },
        [config.baseUrl],
    );

    useEffect(() => {
        const onPop = () => setTicketId(Number(location.pathname.match(/\/tickets\/(\d+)$/)?.[1]) || null);
        addEventListener('popstate', onPop);

        return () => removeEventListener('popstate', onPop);
    }, []);

    return (
        <>
            {ticketId === null ? (
                <TicketIndex api={api} config={config} onOpen={go} notify={notify} />
            ) : (
                <TicketPage key={ticketId} api={api} id={ticketId} config={config} onBack={() => go(null)} notify={notify} />
            )}
            <Toast toast={toast} onDone={() => setToast(null)} />
        </>
    );
}

interface IndexProps {
    api: ReturnType<typeof createApi>;
    config: HelpdeskConfig;
    onOpen: (id: number) => void;
    notify: (text: string, error?: boolean) => void;
}

function TicketIndex({ api, config, onOpen, notify }: IndexProps) {
    const [view, setView] = useState<View>(() => (localStorage.getItem(VIEW_KEY) === 'list' ? 'list' : 'board'));
    const [filters, setFilters] = useState(filtersFromUrl);
    const [search, setSearch] = useState(filters.q);
    const [status, setStatus] = useState<ListStatus>('active');
    const [sort, setSort] = useState<Sort>({ column: 'updated_at', direction: 'desc' });
    const [page, setPage] = useState(1);
    const [board, setBoard] = useState<{ tickets: TicketSummary[]; total: number } | null>(null);
    const [list, setList] = useState<ListPage | null>(null);
    const [error, setError] = useState<string | null>(null);
    // "Nuovo ticket" dalla scheda cliente arriva con ?nuovo=1.
    const [creating, setCreating] = useState(() => config.can.create && new URLSearchParams(location.search).has('nuovo'));
    const [discarding, setDiscarding] = useState(false);
    const [movedId, setMovedId] = useState<number | null>(null);
    const dirty = useRef(false);
    const latest = useRef(0);

    const setDirty = useCallback((value: boolean) => {
        dirty.current = value;
    }, []);

    const change = (changes: Partial<Filters>) => {
        setFilters((current) => ({ ...current, ...changes }));
        setPage(1);
    };

    useEffect(() => {
        if (search.trim() === filters.q) return;
        const timer = setTimeout(() => change({ q: search.trim() }), 250);

        return () => clearTimeout(timer);
    }, [search, filters.q]);

    useEffect(() => {
        const params = new URLSearchParams(Object.entries(filters).filter(([, value]) => value));
        const query = params.size ? `?${params}` : '';
        history.replaceState(history.state, '', config.baseUrl + query);
        sessionStorage.setItem('helpdesk_filters', query);
    }, [filters, config.baseUrl]);

    const load = useCallback(async () => {
        const request = ++latest.current;
        try {
            // Se nel frattempo i filtri cambiano, vale solo l'ultima risposta.
            if (view === 'board') {
                const data = await api.board(filters);
                if (request === latest.current) setBoard(data);
            } else {
                const data = await api.list(filters, { status, sort: sort.column, direction: sort.direction, page });
                if (request === latest.current) setList(data);
            }
            if (request === latest.current) setError(null);
        } catch (cause) {
            if (request === latest.current) setError(errorText(cause));
        }
    }, [api, view, filters, status, sort, page]);

    useEffect(() => void load(), [load]);
    useRefresh(load);

    const move = async (id: number, stage: Stage) => {
        const ticket = board?.tickets.find((item) => item.id === id);
        if (!ticket || ticket.stage_id === stage.id) return;
        const replace = (next: TicketSummary) => setBoard((current) => current && { ...current, tickets: current.tickets.map((item) => (item.id === id ? next : item)) });

        // La card si sposta subito e torna indietro se il server rifiuta.
        latest.current++;
        setMovedId(id);
        replace({ ...ticket, stage_id: stage.id });
        try {
            replace(await api.update(id, { stage_id: stage.id }));
            notify(`${ticket.number}: ${stage.name}`);
        } catch (cause) {
            replace(ticket);
            notify(errorText(cause), true);
        }
    };

    const closeForm = () => (dirty.current ? setDiscarding(true) : setCreating(false));

    const created = (ticket: Ticket) => {
        dirty.current = false;
        notify(`${ticket.number} aperto.`);
        onOpen(ticket.id);
    };

    const data = view === 'board' ? board : list;
    const filtered = Object.values(filters).some(Boolean);
    const reset = () => {
        setSearch('');
        setFilters(NO_FILTERS);
        setPage(1);
    };

    const picker = (name: 'team_id' | 'assignee_id' | 'priority' | 'type_id', label: string, options: { id: string | number; name: string }[]) =>
        options.length > 1 && (
            <select aria-label={label} value={filters[name]} onChange={(event) => change({ [name]: event.target.value })} className={`${FIELD} max-w-44`}>
                <option value="">{label}</option>
                {options.map((option) => (
                    <option key={option.id} value={option.id}>
                        {option.name}
                    </option>
                ))}
            </select>
        );

    return (
        <div>
            <div className="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-ink-200">
                <Tabs<View>
                    id="helpdesk"
                    label="Vista"
                    value={view}
                    onChange={(next) => {
                        setView(next);
                        localStorage.setItem(VIEW_KEY, next);
                    }}
                    items={[
                        { id: 'board', label: 'Kanban' },
                        { id: 'list', label: 'Elenco' },
                    ]}
                />
                <div className="ml-auto flex flex-wrap items-center gap-2 pb-2">
                    <label className="relative">
                        <span className="sr-only">Cerca ticket</span>
                        <Icon name="search" className="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-500" />
                        <input type="search" value={search} onChange={(event) => setSearch(event.target.value)} maxLength={100} placeholder="Cerca numero, titolo o cliente" className={`${FIELD} w-64 pl-8`} />
                    </label>
                    {config.can.create && (
                        <Button variant="primary" onClick={() => setCreating(true)}>
                            <Icon name="plus" />
                            Nuovo ticket
                        </Button>
                    )}
                </div>
            </div>

            <div className="flex flex-wrap items-center gap-2 py-2.5">
                <div role="group" aria-label="Filtri rapidi" className="flex flex-wrap gap-1">
                    {QUICK.map(({ id, label }) => (
                        <button
                            key={id}
                            type="button"
                            aria-pressed={filters.filter === id}
                            onClick={() => change({ filter: id })}
                            className={`rounded-lg px-2.5 py-1 text-sm font-medium ${filters.filter === id ? 'bg-brand-100 text-brand-700' : 'text-ink-600 hover:bg-ink-100'} ${FOCUS}`}
                        >
                            {label}
                        </button>
                    ))}
                </div>
                {filters.customer_id && (
                    <span className="inline-flex items-center gap-1.5 rounded-lg bg-brand-100 px-2.5 py-1 text-sm font-medium text-brand-700">
                        {String(config.filterCustomer?.id) === filters.customer_id ? config.filterCustomer!.name : 'Un solo cliente'}
                        <button type="button" aria-label="Togli il filtro sul cliente" onClick={() => change({ customer_id: '' })} className={`rounded ${FOCUS}`}>
                            <Icon name="x" className="h-3.5 w-3.5" />
                        </button>
                    </span>
                )}
                <div className="ml-auto flex flex-wrap items-center gap-2">
                    {view === 'list' && (
                        <select
                            aria-label="Ticket da mostrare"
                            value={status}
                            onChange={(event) => {
                                setStatus(event.target.value as ListStatus);
                                setPage(1);
                            }}
                            className={FIELD}
                        >
                            <option value="active">Aperti</option>
                            <option value="closed">Chiusi</option>
                            <option value="all">Aperti e chiusi</option>
                        </select>
                    )}
                    {picker('team_id', 'Team', config.teams)}
                    {picker('assignee_id', 'Assegnatario', config.users)}
                    {picker('type_id', 'Tipologia', config.types)}
                    {picker('priority', 'Priorità', config.priorities)}
                </div>
            </div>

            <div id="helpdesk-panel" role="tabpanel" aria-labelledby={`helpdesk-tab-${view}`} aria-busy={data === null && !error}>
                {error && (
                    <div role="alert" className="mb-3 flex items-center justify-between gap-3 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">
                        {error}
                        <Button onClick={() => void load()}>Riprova</Button>
                    </div>
                )}
                {data === null ? (
                    !error && (
                        <>
                            <span className="sr-only">Caricamento dei ticket</span>
                            {view === 'board' ? <BoardSkeleton columns={config.stages.length} /> : <TicketTableSkeleton />}
                        </>
                    )
                ) : (
                    <motion.div key={view} initial={{ opacity: 0 }} animate={{ opacity: 1 }} transition={FAST}>
                        {data.tickets.length === 0 ? (
                            <div className="rounded-xl border border-ink-200 bg-white px-4 py-8 text-center text-sm text-ink-600">
                                {filtered ? (
                                    <>
                                        <p className="mb-3">Nessun ticket corrisponde ai filtri.</p>
                                        <Button onClick={reset}>Azzera i filtri</Button>
                                    </>
                                ) : (
                                    <p>{view === 'list' && status === 'closed' ? 'Nessun ticket chiuso.' : 'Nessun ticket aperto.'}</p>
                                )}
                            </div>
                        ) : view === 'board' ? (
                            <>
                                <Board tickets={board!.tickets} config={config} movedId={movedId} onOpen={onOpen} onDrop={(id, stage) => void move(id, stage)} />
                                {board!.total > board!.tickets.length && (
                                    <p className="mt-2 text-sm text-ink-600">
                                        Qui ci sono i {board!.tickets.length} ticket più urgenti su {board!.total}. Usa i filtri o l’elenco per vedere gli altri.
                                    </p>
                                )}
                            </>
                        ) : (
                            <TicketTable
                                data={list!}
                                config={config}
                                sort={sort}
                                onSort={(next) => {
                                    setSort(next);
                                    setPage(1);
                                }}
                                onPage={setPage}
                                onOpen={onOpen}
                            />
                        )}
                    </motion.div>
                )}
            </div>

            <AnimatePresence>
                {creating && (
                    <Overlay key="create" kind="modal" label="Nuovo ticket" onClose={closeForm}>
                        <h2 className="border-b border-ink-100 px-5 py-3 text-base font-semibold text-ink-900">Nuovo ticket</h2>
                        <TicketForm api={api} config={config} onCreated={created} onDirtyChange={setDirty} onCancel={closeForm} />
                    </Overlay>
                )}
            </AnimatePresence>
            <AnimatePresence>
                {discarding && (
                    <ConfirmDialog
                        key="discard"
                        title="Scartare il ticket?"
                        text="Quello che hai scritto non è stato salvato."
                        confirmLabel="Scarta"
                        danger
                        onConfirm={() => {
                            dirty.current = false;
                            setDiscarding(false);
                            setCreating(false);
                        }}
                        onClose={() => setDiscarding(false)}
                    />
                )}
            </AnimatePresence>
        </div>
    );
}
