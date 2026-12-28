import { AnimatePresence, motion } from 'motion/react';
import { useCallback, useDeferredValue, useEffect, useMemo, useRef, useState } from 'react';
import { ApiError, createApi } from './api';
import { Board, BoardSkeleton } from './Board';
import { ConfirmDialog } from './ConfirmDialog';
import { LeadDrawer } from './LeadDrawer';
import { LeadForm } from './LeadForm';
import { LeadList, LeadListSkeleton } from './LeadList';
import { formatEuro, isOverdue, sumValue } from './format';
import { FAST } from './motion';
import { STAGE_LABEL, isOpen, type Lead, type LeadInput, type PipelineConfig, type Stage } from './types';
import { Button, FIELD, FOCUS, Icon, Overlay, Tabs } from './ui';

type View = 'board' | 'list';

type Dialog =
    | { kind: 'lost' | 'convert' | 'delete'; id: number }
    | { kind: 'discard'; proceed: () => void };

interface Toast {
    key: number;
    text: string;
    error: boolean;
}

const VIEW_KEY = 'crm_pipeline_view';

const leadFromUrl = (): number | null => Number(new URLSearchParams(location.search).get('lead')) || null;

export function PipelineApp({ config }: { config: PipelineConfig }) {
    const { can } = config;
    const api = useMemo(() => createApi(config.baseUrl), [config.baseUrl]);

    const [leads, setLeads] = useState<Lead[] | null>(null);
    const [loadError, setLoadError] = useState<string | null>(null);
    const [view, setView] = useState<View>(() => (localStorage.getItem(VIEW_KEY) === 'list' ? 'list' : 'board'));
    const [search, setSearch] = useState('');
    const [owner, setOwner] = useState('');
    const [onlyOverdue, setOnlyOverdue] = useState(false);
    const [openId, setOpenId] = useState<number | null>(leadFromUrl);
    const [creating, setCreating] = useState(false);
    const [dialog, setDialog] = useState<Dialog | null>(null);
    const [movedId, setMovedId] = useState<number | null>(null);
    const [toast, setToast] = useState<Toast | null>(null);
    const dirty = useRef(false);
    const lastOpened = useRef<number | null>(null);

    const setDirty = useCallback((value: boolean) => {
        dirty.current = value;
    }, []);

    const load = useCallback(async () => {
        setLoadError(null);
        try {
            setLeads(await api.board());
        } catch (cause) {
            setLoadError((cause as ApiError).message);
        }
    }, [api]);

    useEffect(() => void load(), [load]);

    // Il link a un lead aperto si può copiare e condividere.
    useEffect(() => {
        if (openId) lastOpened.current = openId;
        const url = new URL(location.href);
        if (openId) url.searchParams.set('lead', String(openId));
        else url.searchParams.delete('lead');
        history.replaceState(history.state, '', url);
    }, [openId]);

    const notify = useCallback((text: string, error = false) => setToast({ key: Date.now(), text, error }), []);

    const replace = useCallback((lead: Lead) => setLeads((current) => current?.map((item) => (item.id === lead.id ? lead : item)) ?? null), []);

    const query = useDeferredValue(search.trim().toLowerCase());
    const owners = useMemo(
        () => [...new Map((leads ?? []).flatMap((lead) => (lead.owner ? [[lead.owner.id, lead.owner.name] as const] : [])))].sort((a, b) => a[1].localeCompare(b[1], 'it')),
        [leads],
    );
    const matching = useMemo(
        () =>
            (leads ?? []).filter(
                (lead) =>
                    (!owner || String(lead.owner?.id) === owner) &&
                    (!query || [lead.company_name, lead.contact_name, lead.email, lead.phone, lead.source].some((text) => text?.toLowerCase().includes(query))),
            ),
        [leads, owner, query],
    );
    const overdueCount = matching.filter(isOverdue).length;
    const overdueActive = onlyOverdue && overdueCount > 0;
    const visible = useMemo(() => (overdueActive ? matching.filter(isOverdue) : matching), [matching, overdueActive]);
    const open = matching.filter(isOpen);

    const openLead = leads?.find((lead) => lead.id === openId) ?? null;
    const dialogLead = dialog && 'id' in dialog ? leads?.find((lead) => lead.id === dialog.id) : null;

    /** Chiude subito, oppure chiede conferma se ci sono modifiche non salvate. */
    const guarded = (proceed: () => void) => {
        if (!dirty.current) return proceed();
        setDialog({
            kind: 'discard',
            proceed: () => {
                dirty.current = false;
                setDialog(null);
                proceed();
            },
        });
    };

    const move = async (id: number, stage: Stage) => {
        const lead = leads?.find((item) => item.id === id);
        if (!lead || lead.stage === stage || !isOpen(lead)) return;
        if (stage === 'lost') return setDialog({ kind: 'lost', id });
        if (stage === 'won') {
            return can.convert ? setDialog({ kind: 'convert', id }) : notify('Non hai il permesso di convertire i lead in clienti.', true);
        }

        // Aggiornamento ottimistico: la card si sposta subito e torna indietro se il server rifiuta.
        setMovedId(id);
        replace({ ...lead, stage, stage_changed_at: new Date().toISOString() });
        try {
            replace(await api.move(id, stage));
            notify(`${lead.company_name}: ${STAGE_LABEL[stage]}`);
        } catch (cause) {
            replace(lead);
            notify((cause as ApiError).message, true);
        }
    };

    const markLost = async (lead: Lead, reason: string) => {
        replace(await api.move(lead.id, 'lost', reason));
        setMovedId(lead.id);
        setDialog(null);
        notify(`${lead.company_name}: ${STAGE_LABEL.lost}`);
    };

    const convert = async (lead: Lead) => {
        replace(await api.convert(lead.id));
        setMovedId(lead.id);
        setDialog(null);
        notify(`${lead.company_name} è ora un cliente.`);
    };

    const remove = async (lead: Lead) => {
        await api.remove(lead.id);
        dirty.current = false;
        setDialog(null);
        setOpenId(null);
        setLeads((current) => current?.filter((item) => item.id !== lead.id) ?? null);
        notify(`${lead.company_name} eliminato.`);
    };

    const create = async (input: LeadInput) => {
        const lead = await api.create(input);
        setLeads((current) => [lead, ...(current ?? [])]);
        setMovedId(lead.id);
        setCreating(false);
        notify(`${lead.company_name} creato.`);
    };

    const save = async (id: number, input: LeadInput) => {
        replace(await api.update(id, input));
        notify('Modifiche salvate.');
    };

    const changeView = (next: View) => {
        setView(next);
        localStorage.setItem(VIEW_KEY, next);
    };

    /** Se il lead ha cambiato colonna, il <dialog> non trova più la card a cui ridare il focus. */
    const restoreFocus = () => {
        if (document.activeElement === document.body) {
            document.querySelector<HTMLElement>(`[data-lead="${lastOpened.current}"]`)?.focus();
        }
    };

    const filtered = query !== '' || owner !== '' || overdueActive;

    return (
        <div>
            <div className="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-ink-200">
                <Tabs<View>
                    id="pipeline"
                    label="Vista"
                    value={view}
                    onChange={changeView}
                    items={[
                        { id: 'board', label: 'Board' },
                        { id: 'list', label: 'Elenco' },
                    ]}
                />
                <div className="ml-auto flex flex-wrap items-center gap-2 pb-2">
                    <label className="relative">
                        <span className="sr-only">Cerca lead</span>
                        <Icon name="search" className="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-500" />
                        <input type="search" value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Cerca azienda o referente" className={`${FIELD} w-60 pl-8`} />
                    </label>
                    {owners.length > 1 && (
                        <select aria-label="Responsabile" value={owner} onChange={(event) => setOwner(event.target.value)} className={`${FIELD}`}>
                            <option value="">Tutti i responsabili</option>
                            {owners.map(([id, name]) => (
                                <option key={id} value={id}>
                                    {name}
                                </option>
                            ))}
                        </select>
                    )}
                    {can.create && (
                        <Button variant="primary" onClick={() => setCreating(true)}>
                            <Icon name="plus" />
                            Nuovo lead
                        </Button>
                    )}
                </div>
            </div>

            <div className="flex min-h-11 flex-wrap items-center gap-x-3 gap-y-1 py-2 text-sm text-ink-600">
                {leads && (
                    <>
                        <p>
                            <strong className="font-semibold tabular-nums text-ink-900">{formatEuro(sumValue(open))}</strong> in trattativa su{' '}
                            <strong className="font-semibold tabular-nums text-ink-900">{open.length}</strong> lead aperti
                        </p>
                        {overdueCount > 0 && (
                            <button
                                type="button"
                                aria-pressed={overdueActive}
                                onClick={() => setOnlyOverdue(!overdueActive)}
                                className={`inline-flex items-center gap-1.5 rounded-lg border px-2 py-0.5 font-medium ${overdueActive ? 'border-critical-600 bg-critical-600 text-white' : 'border-critical-200 bg-critical-50 text-critical-700 hover:border-critical-400'} ${FOCUS}`}
                            >
                                <Icon name="alert" className="h-3.5 w-3.5" />
                                {overdueCount} oltre la chiusura prevista
                            </button>
                        )}
                    </>
                )}
            </div>

            <div id="pipeline-panel" role="tabpanel" aria-labelledby={`pipeline-tab-${view}`} aria-busy={leads === null && !loadError}>
                {loadError ? (
                    <div role="alert" className="rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">
                        <p className="mb-2">{loadError}</p>
                        <Button onClick={() => void load()}>Riprova</Button>
                    </div>
                ) : leads === null ? (
                    <>
                        <span className="sr-only">Caricamento della pipeline</span>
                        {view === 'board' ? <BoardSkeleton /> : <LeadListSkeleton />}
                    </>
                ) : (
                    <motion.div key={view} initial={{ opacity: 0 }} animate={{ opacity: 1 }} transition={FAST}>
                        {leads.length === 0 ? (
                            <p className="rounded-xl border border-ink-200 bg-white px-4 py-8 text-center text-sm text-ink-600">
                                La pipeline è vuota.{can.create && ' Crea il primo lead per iniziare a seguirne la trattativa.'}
                            </p>
                        ) : visible.length === 0 && filtered ? (
                            <div className="rounded-xl border border-ink-200 bg-white px-4 py-8 text-center text-sm text-ink-600">
                                <p className="mb-3">Nessun lead corrisponde alla ricerca.</p>
                                <Button
                                    onClick={() => {
                                        setSearch('');
                                        setOwner('');
                                        setOnlyOverdue(false);
                                    }}
                                >
                                    Azzera i filtri
                                </Button>
                            </div>
                        ) : view === 'board' ? (
                            <Board leads={visible} canEdit={can.edit} movedId={movedId} onOpen={setOpenId} onDrop={(id, stage) => void move(id, stage)} />
                        ) : (
                            <LeadList leads={visible} onOpen={setOpenId} />
                        )}
                    </motion.div>
                )}
            </div>

            <AnimatePresence onExitComplete={restoreFocus}>
                {openLead && (
                    <LeadDrawer
                        key={openLead.id}
                        lead={openLead}
                        can={can}
                        api={api}
                        onClose={() => guarded(() => setOpenId(null))}
                        onSave={(input) => save(openLead.id, input)}
                        onMove={(stage) => void move(openLead.id, stage)}
                        onConvert={() => setDialog({ kind: 'convert', id: openLead.id })}
                        onDelete={() => setDialog({ kind: 'delete', id: openLead.id })}
                        onLeadChange={replace}
                        onDirtyChange={setDirty}
                    />
                )}
                {creating && (
                    <Overlay key="create" kind="modal" label="Nuovo lead" onClose={() => guarded(() => setCreating(false))}>
                        <h2 className="border-b border-ink-100 px-5 py-3 text-base font-semibold text-ink-900">Nuovo lead</h2>
                        <LeadForm submitLabel="Crea lead" onSubmit={create} onDirtyChange={setDirty} onCancel={() => guarded(() => setCreating(false))} />
                    </Overlay>
                )}
            </AnimatePresence>

            {/* Separato, così una conferma può stare sopra al drawer aperto. */}
            <AnimatePresence>
                {dialog?.kind === 'lost' && dialogLead && (
                    <ConfirmDialog
                        key="lost"
                        title={`Segnare ${dialogLead.company_name} come perso?`}
                        text="Un lead perso è chiuso: non potrai rimetterlo in trattativa."
                        reasonLabel="Motivo (obbligatorio)"
                        confirmLabel="Segna perso"
                        danger
                        onConfirm={(reason) => markLost(dialogLead, reason)}
                        onClose={() => setDialog(null)}
                    />
                )}
                {dialog?.kind === 'convert' && dialogLead && (
                    <ConfirmDialog
                        key="convert"
                        title={`Convertire ${dialogLead.company_name} in cliente?`}
                        text="Viene creata una scheda cliente con nome, email e telefono. Il lead passa a Vinto e resta collegato."
                        confirmLabel="Converti in cliente"
                        onConfirm={() => convert(dialogLead)}
                        onClose={() => setDialog(null)}
                    />
                )}
                {dialog?.kind === 'delete' && dialogLead && (
                    <ConfirmDialog
                        key="delete"
                        title={`Eliminare ${dialogLead.company_name}?`}
                        text="Il lead e tutte le sue attività vengono eliminati in modo definitivo."
                        confirmLabel="Elimina lead"
                        danger
                        onConfirm={() => remove(dialogLead)}
                        onClose={() => setDialog(null)}
                    />
                )}
                {dialog?.kind === 'discard' && (
                    <ConfirmDialog
                        key="discard"
                        title="Scartare le modifiche?"
                        text="Quello che hai scritto non è stato salvato."
                        confirmLabel="Scarta modifiche"
                        danger
                        onConfirm={dialog.proceed}
                        onClose={() => setDialog(null)}
                    />
                )}
            </AnimatePresence>

            <Toasts toast={toast} onDone={() => setToast(null)} />
        </div>
    );
}

function Toasts({ toast, onDone }: { toast: Toast | null; onDone: () => void }) {
    const region = useRef<HTMLDivElement>(null);

    // Popover nativo: è l'unico modo di stare sopra a un <dialog> modale aperto.
    useEffect(() => {
        if (!toast) return;
        region.current?.hidePopover();
        region.current?.showPopover();
        const timer = setTimeout(onDone, toast.error ? 7000 : 3000);

        return () => clearTimeout(timer);
    }, [toast]);

    return (
        <div ref={region} popover="manual" role="status" className="pointer-events-none fixed inset-auto bottom-4 left-1/2 m-0 -translate-x-1/2 overflow-visible border-0 bg-transparent p-0">
            <AnimatePresence mode="wait">
                {toast && (
                    <motion.p
                        key={toast.key}
                        initial={{ opacity: 0, y: 8 }}
                        animate={{ opacity: 1, y: 0 }}
                        exit={{ opacity: 0 }}
                        transition={FAST}
                        className={`flex max-w-sm items-center gap-2 rounded-lg px-3.5 py-2.5 text-sm font-medium text-white ${toast.error ? 'bg-critical-700' : 'bg-ink-900'}`}
                    >
                        <Icon name={toast.error ? 'alert' : 'check'} />
                        {toast.text}
                    </motion.p>
                )}
            </AnimatePresence>
        </div>
    );
}
