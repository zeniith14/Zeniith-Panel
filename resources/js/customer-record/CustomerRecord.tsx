import { AnimatePresence, motion } from 'motion/react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { ActivityList, type Activity } from '../shared/ActivityList';
import { BASE, FAST } from '../shared/motion';
import { Button, FOCUS, Overlay, Skeleton, Tabs } from '../shared/ui';
import { createApi, type ApiError } from './api';
import { Composer, type Mode } from './Composer';
import { Timeline } from './Timeline';
import type { ActivityInput, RecordConfig, RecordState } from './types';

type Tab = 'timeline' | 'activities' | 'notes';

interface Toast {
    key: number;
    text: string;
    error?: boolean;
    undo?: () => void;
}

const PAGE = 30;

export function CustomerRecord({ config }: { config: RecordConfig }) {
    const api = useMemo(() => createApi(config.baseUrl), [config.baseUrl]);

    const [state, setState] = useState<RecordState | null>(null);
    const [loadError, setLoadError] = useState<string | null>(null);
    const [tab, setTab] = useState<Tab>('timeline');
    const [mode, setMode] = useState<Mode>('note');
    const [editing, setEditing] = useState<Activity | null>(null);
    const [deleting, setDeleting] = useState<{ what: string; run: () => Promise<RecordState> } | null>(null);
    const [toast, setToast] = useState<Toast | null>(null);
    const limit = useRef(PAGE);

    const load = useCallback(async () => {
        setLoadError(null);
        try {
            setState(await api.load(limit.current));
        } catch (cause) {
            setLoadError((cause as ApiError).message);
        }
    }, [api]);

    useEffect(() => void load(), [load]);

    // I pulsanti dell'intestazione (Blade) aprono il riquadro di scrittura.
    useEffect(() => {
        const open = (event: Event) => {
            setEditing(null);
            setMode((event as CustomEvent<Mode>).detail);
            // Alpine rende visibile la sezione al fotogramma dopo: prima il focus non funziona.
            setTimeout(() => document.getElementById('record-composer')?.focus(), 50);
        };
        window.addEventListener('customer-record:compose', open);

        return () => window.removeEventListener('customer-record:compose', open);
    }, []);

    useEffect(() => {
        if (!toast) return;
        const timer = setTimeout(() => setToast(null), toast.undo || toast.error ? 8000 : 4000);

        return () => clearTimeout(timer);
    }, [toast]);

    /** Esegue una modifica, aggiorna la scheda e dice com'è andata. */
    const apply = async (request: Promise<RecordState>, text?: string, undo?: () => void): Promise<boolean> => {
        try {
            setState(await request);
            if (text) setToast({ key: Date.now(), text, undo });

            return true;
        } catch (cause) {
            setToast({ key: Date.now(), text: (cause as ApiError).message, error: true });

            return false;
        }
    };

    const complete = (activity: Activity) => {
        if (editing?.id === activity.id) setEditing(null);
        void apply(api.completeActivity(limit.current, activity.id, true), 'Attività completata.', () => {
            setToast(null);
            void apply(api.completeActivity(limit.current, activity.id, false), 'Attività riaperta.');
        });
    };

    const saveActivity = async (input: ActivityInput): Promise<boolean> => {
        const saved = editing
            ? await apply(api.updateActivity(limit.current, editing.id, input), 'Attività aggiornata.')
            : await apply(api.addActivity(limit.current, input), 'Attività pianificata.');
        if (saved) setEditing(null);

        return saved;
    };

    if (loadError) {
        return (
            <div role="alert" className="p-5 text-sm text-critical-700">
                <p className="mb-3">{loadError}</p>
                <Button onClick={() => void load()}>Riprova</Button>
            </div>
        );
    }

    if (!state) {
        return (
            <div aria-busy="true" className="space-y-4 p-5">
                <span className="sr-only">Caricamento della cronologia</span>
                <Skeleton className="h-5 w-64" />
                <Skeleton className="h-24 w-full" />
                {[0, 1, 2].map((row) => (
                    <Skeleton key={row} className="h-8 w-full" />
                ))}
            </div>
        );
    }

    const hasMore = tab === 'notes' ? state.notes_count > state.notes.length && state.has_more : tab === 'timeline' && state.has_more;
    const activityList = (
        <ActivityList
            items={state.activities}
            types={config.activityTypes}
            canWrite={config.canWrite}
            onComplete={complete}
            onEdit={(activity) => {
                setMode('activity');
                setEditing(activity);
            }}
            onDelete={(activity) => setDeleting({ what: `l'attività «${activity.summary}»`, run: () => api.deleteActivity(limit.current, activity.id) })}
        />
    );
    const timeline = (items: typeof state.timeline) => (
        <Timeline
            items={items}
            icons={config.icons}
            canWrite={config.canWrite}
            onDeleteNote={(id) => setDeleting({ what: 'questa nota', run: () => api.deleteNote(limit.current, id) })}
        />
    );

    return (
        <>
            <div className="border-b border-ink-200 px-5 pt-1">
                <Tabs<Tab>
                    id="record"
                    label="Attività del cliente"
                    value={tab}
                    onChange={setTab}
                    items={[
                        { id: 'timeline', label: 'Cronologia' },
                        { id: 'activities', label: `Da fare (${state.activities.length})` },
                        { id: 'notes', label: `Note (${state.notes_count})` },
                    ]}
                />
            </div>

            <div id="record-panel" role="tabpanel" aria-labelledby={`record-tab-${tab}`} className="px-5 py-4">
                {config.canWrite && (
                    <Composer
                        config={config}
                        mode={mode}
                        onModeChange={setMode}
                        editing={editing}
                        onCancelEdit={() => setEditing(null)}
                        onNote={(body) => apply(api.addNote(limit.current, body), 'Nota salvata.')}
                        onActivity={saveActivity}
                    />
                )}

                <motion.div key={tab} initial={{ opacity: 0 }} animate={{ opacity: 1 }} transition={FAST}>
                    {tab === 'activities' && (state.activities.length > 0 ? activityList : <Empty>Niente da fare per questo cliente.</Empty>)}

                    {tab === 'notes' && (state.notes.length > 0 ? timeline(state.notes) : <Empty>Nessuna nota su questo cliente.</Empty>)}

                    {tab === 'timeline' && (
                        <>
                            {state.activities.length > 0 && (
                                <section aria-label="Prossime attività" className="mb-4 rounded-lg bg-ink-50 px-3.5 pb-1 pt-2.5">
                                    <h3 className="text-xs font-semibold text-ink-600">Prossime attività</h3>
                                    {activityList}
                                </section>
                            )}
                            {state.timeline.length > 0 ? timeline(state.timeline) : <Empty>Ancora nessun evento.</Empty>}
                        </>
                    )}

                    {hasMore && (
                        <div className="pt-2 text-center">
                            <Button
                                onClick={() => {
                                    limit.current += PAGE;
                                    void apply(api.load(limit.current));
                                }}
                            >
                                {tab === 'notes' ? 'Mostra note precedenti' : 'Mostra eventi precedenti'}
                            </Button>
                        </div>
                    )}
                </motion.div>
            </div>

            <AnimatePresence>
                {deleting && (
                    <Overlay key="delete" kind="modal" label="Conferma eliminazione" onClose={() => setDeleting(null)}>
                        <div className="p-5">
                            <h2 className="text-base font-semibold text-ink-900 [overflow-wrap:anywhere]">Eliminare {deleting.what}?</h2>
                            <p className="mt-1 text-sm text-ink-600">Non si può recuperare.</p>
                            <div className="mt-5 flex justify-end gap-2">
                                <Button data-autofocus onClick={() => setDeleting(null)}>
                                    Annulla
                                </Button>
                                <Button
                                    variant="danger"
                                    onClick={() => {
                                        setEditing(null);
                                        setDeleting(null);
                                        void apply(deleting.run(), 'Eliminata.');
                                    }}
                                >
                                    Elimina
                                </Button>
                            </div>
                        </div>
                    </Overlay>
                )}
            </AnimatePresence>

            <div role="status" className="pointer-events-none fixed inset-x-4 bottom-4 z-40 flex justify-center">
                <AnimatePresence mode="wait">
                    {toast && (
                        <motion.div
                            key={toast.key}
                            initial={{ opacity: 0, y: 8 }}
                            animate={{ opacity: 1, y: 0 }}
                            exit={{ opacity: 0 }}
                            transition={BASE}
                            className={`pointer-events-auto flex items-center gap-4 rounded-lg px-4 py-2.5 text-sm font-medium text-white ${toast.error ? 'bg-critical-600' : 'bg-ink-900'}`}
                        >
                            {toast.text}
                            {toast.undo && (
                                <button type="button" onClick={toast.undo} className={`font-semibold text-accent-200 hover:underline ${FOCUS}`}>
                                    Annulla
                                </button>
                            )}
                        </motion.div>
                    )}
                </AnimatePresence>
            </div>
        </>
    );
}

function Empty({ children }: { children: string }) {
    return <p className="py-6 text-center text-sm text-ink-600">{children}</p>;
}
