import { AnimatePresence, motion } from 'motion/react';
import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { ApiError, type Api } from './api';
import { LeadForm } from './LeadForm';
import { LeadTodos } from './LeadTodos';
import { useStages } from './stages';
import { daysInStage, formatDateTime, formatDays, formatEuro } from './format';
import { FAST } from './motion';
import { isOpen, type Activity, type Duplicate, type Lead, type LeadInput, type PipelineConfig, type Stage } from './types';
import { Button, FOCUS, INPUT, Icon, Overlay, Skeleton, Tabs } from './ui';

type Tab = 'details' | 'todos' | 'activity';

interface Props {
    lead: Lead;
    config: PipelineConfig;
    api: Api;
    onClose: () => void;
    onSave: (input: LeadInput) => Promise<void>;
    onMove: (stage: Stage) => void;
    onConvert: () => void;
    onQuote: () => void;
    onDelete: () => void;
    onLeadChange: (lead: Lead) => void;
    onMerged: (lead: Lead, removed: number) => void;
    onDirtyChange: (dirty: boolean) => void;
}

export function LeadDrawer({ lead, config, api, onClose, onSave, onMove, onConvert, onQuote, onDelete, onLeadChange, onMerged, onDirtyChange }: Props) {
    const [tab, setTab] = useState<Tab>('details');
    const [formDirty, setFormDirty] = useState(false);
    const [note, setNote] = useState('');
    const [todoDirty, setTodoDirty] = useState(false);
    // Dopo un'unione il modulo riparte dai dati nuovi.
    const [merges, setMerges] = useState(0);
    const { can } = config;
    const stages = useStages();

    useEffect(() => onDirtyChange(formDirty || todoDirty || note.trim() !== ''), [formDirty, todoDirty, note, onDirtyChange]);

    return (
        <Overlay kind="drawer" label={`Lead ${lead.company_name}`} onClose={onClose}>
            <header className="border-b border-ink-200 px-5 pt-4">
                <div className="flex items-start justify-between gap-3">
                    <div className="min-w-0">
                        <h2 className="text-lg font-semibold leading-tight text-ink-900 [overflow-wrap:anywhere]">{lead.company_name}</h2>
                        <p className="mt-0.5 text-sm text-ink-600">
                            {lead.estimated_value !== null && <span className="font-semibold tabular-nums text-ink-800">{formatEuro(lead.estimated_value)} </span>}
                            {stages.label(lead.stage)} {formatDays(daysInStage(lead))}
                            {lead.owner && `, seguito da ${lead.owner.name}`}
                        </p>
                    </div>
                    <button type="button" onClick={onClose} aria-label="Chiudi" className={`-mr-1.5 rounded-lg p-1.5 text-ink-500 hover:bg-ink-100 hover:text-ink-900 ${FOCUS}`}>
                        <Icon name="x" className="h-5 w-5" />
                    </button>
                </div>

                {(lead.phone || lead.email) && (
                    <p className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                        {lead.phone && (
                            <a href={`tel:${lead.phone.replace(/[^\d+]/g, '')}`} className={`font-medium text-brand-600 hover:underline ${FOCUS}`}>
                                {lead.phone}
                            </a>
                        )}
                        {lead.email && (
                            <a href={`mailto:${lead.email}`} className={`font-medium text-brand-600 [overflow-wrap:anywhere] hover:underline ${FOCUS}`}>
                                {lead.email}
                            </a>
                        )}
                    </p>
                )}

                <StageControl lead={lead} can={can} onMove={onMove} onConvert={onConvert} onQuote={onQuote} />

                <div className="mt-2">
                    <Tabs<Tab>
                        id="lead"
                        label="Sezioni del lead"
                        value={tab}
                        onChange={setTab}
                        items={[
                            { id: 'details', label: 'Dati' },
                            { id: 'todos', label: 'Da fare' },
                            { id: 'activity', label: `Storia (${lead.activities_count})` },
                        ]}
                    />
                </div>
            </header>

            {/* Il modulo resta montato: cambiando tab non si perde ciò che si sta scrivendo. */}
            <div id="lead-panel" role="tabpanel" aria-labelledby={`lead-tab-${tab}`} className="flex min-h-0 flex-1 flex-col">
                <div className={tab === 'details' ? 'flex min-h-0 flex-1 flex-col' : 'hidden'}>
                    {can.edit && can.delete && <Duplicates key={lead.id} lead={lead} api={api} disabled={formDirty} onMerged={(merged, removed) => {
                        setMerges((count) => count + 1);
                        onMerged(merged, removed);
                    }} />}
                    <LeadForm key={merges} lead={lead} owners={config.owners} userId={config.userId} allowUnassigned={can.unassigned} readOnly={!can.edit} submitLabel="Salva modifiche" onSubmit={onSave} onDirtyChange={setFormDirty} />
                    {can.delete && !lead.converted && (
                        <div className="border-t border-ink-100 px-5 py-2.5">
                            <button type="button" onClick={onDelete} className={`text-sm font-medium text-critical-600 hover:underline ${FOCUS}`}>
                                Elimina lead
                            </button>
                        </div>
                    )}
                </div>
                {/* Montata sempre, come il modulo: un'attività a metà non si perde cambiando tab. */}
                <div className={tab === 'todos' ? 'min-h-0 flex-1 overflow-y-auto' : 'hidden'}>
                    <LeadTodos lead={lead} config={config} api={api} onLeadChange={onLeadChange} onDirtyChange={setTodoDirty} />
                </div>
                {tab === 'activity' && (
                    <motion.div initial={{ opacity: 0 }} animate={{ opacity: 1 }} transition={FAST} className="flex min-h-0 flex-1 flex-col">
                        <Activities lead={lead} canEdit={can.edit} api={api} note={note} setNote={setNote} onLeadChange={onLeadChange} />
                    </motion.div>
                )}
            </div>
        </Overlay>
    );
}

function Duplicates({ lead, api, disabled, onMerged }: { lead: Lead; api: Api; disabled: boolean; onMerged: (lead: Lead, removed: number) => void }) {
    const [items, setItems] = useState<Duplicate[]>([]);
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [asking, setAsking] = useState<number | null>(null);

    useEffect(() => {
        // Un errore qui non deve fermare la scheda: semplicemente non si propongono doppioni.
        api.duplicates(lead.id).then(setItems, () => setItems([]));
    }, [api, lead.id]);

    const merge = async (id: number) => {
        setBusy(true);
        setError(null);
        try {
            const result = await api.merge(lead.id, id);
            setItems((current) => current.filter((item) => item.id !== id));
            onMerged(result.lead, result.removed);
        } catch (cause) {
            setError((cause as ApiError).message);
        }
        setBusy(false);
        setAsking(null);
    };

    if (items.length === 0) return null;

    return (
        <section aria-label="Possibili doppioni" className="border-b border-warning-200 bg-warning-50 px-5 py-2.5 text-sm">
            <p className="font-medium text-ink-900">Possibili doppioni</p>
            <ul className="mt-1 space-y-1">
                {items.map((item) => (
                    <li key={item.id} className="flex flex-wrap items-center justify-between gap-2">
                        <span className="text-ink-700">{[item.company_name, item.contact_name, item.email ?? item.phone].filter(Boolean).join(' · ')}</span>
                        {item.converted ? (
                            <span className="text-xs text-ink-500">già cliente</span>
                        ) : asking === item.id ? (
                            <Button disabled={busy} onClick={() => merge(item.id)}>Conferma: assorbi ed elimina</Button>
                        ) : (
                            <button type="button" disabled={disabled} onClick={() => setAsking(item.id)} className={`font-semibold text-brand-600 hover:underline disabled:opacity-50 ${FOCUS}`}>
                                Unisci qui
                            </button>
                        )}
                    </li>
                ))}
            </ul>
            {disabled && <p className="mt-1 text-xs text-ink-500">Salva le modifiche prima di unire.</p>}
            {error && <p role="alert" className="mt-1 text-critical-600">{error}</p>}
        </section>
    );
}

function StageControl({ lead, can, onMove, onConvert, onQuote }: Pick<Props, 'lead' | 'onMove' | 'onConvert' | 'onQuote'> & { can: PipelineConfig['can'] }) {
    const stages = useStages();
    const quote = can.quote && lead.stage !== 'lost' && <Button onClick={onQuote}>Prepara preventivo</Button>;

    if (!isOpen(lead)) {
        return (
            <div className="mt-3 text-sm">
                <p className="flex items-center gap-2">
                    <span aria-hidden="true" className={`h-2 w-2 rounded-full ${stages.fill(lead.stage)}`} />
                    {lead.stage === 'won' ? 'Convertito in cliente.' : `Perso: ${lead.lost_reason ?? 'motivo non indicato'}`}
                </p>
                <div className="mt-1 flex flex-wrap items-center gap-3">
                    {lead.customer_url && (
                        <a href={lead.customer_url} className={`font-semibold text-brand-600 hover:underline ${FOCUS}`}>
                            Apri la scheda cliente
                        </a>
                    )}
                    {quote}
                </div>
            </div>
        );
    }

    if (!can.edit && !can.convert) return null;

    return (
        <div className="mt-3 flex flex-wrap items-center gap-1.5">
            {can.edit && (
                <div role="group" aria-label="Fase" className="flex flex-wrap rounded-lg border border-ink-200">
                    {stages.open.map(({ key, name }) => {
                        const active = lead.stage === key;

                        return (
                            <button
                                key={key}
                                type="button"
                                aria-pressed={active}
                                onClick={() => !active && onMove(key)}
                                className={`relative px-2 py-1.5 text-sm font-medium ${active ? 'text-white' : 'text-ink-600 hover:text-ink-900'} ${FOCUS}`}
                            >
                                {active && <motion.span layoutId="lead-stage" transition={FAST} className="absolute inset-0 rounded-md bg-brand-600" />}
                                <span className="relative">{name}</span>
                            </button>
                        );
                    })}
                </div>
            )}
            {can.convert && <Button onClick={onConvert}>Converti in cliente</Button>}
            {quote}
            {can.edit && (
                <Button variant="ghost" className="px-2" onClick={() => onMove('lost')}>
                    Perso
                </Button>
            )}
            {lead.customer_url && (
                <a href={lead.customer_url} className={`text-sm font-semibold text-brand-600 hover:underline ${FOCUS}`}>
                    Scheda cliente
                </a>
            )}
        </div>
    );
}

function Activities({
    lead,
    canEdit,
    api,
    note,
    setNote,
    onLeadChange,
}: {
    lead: Lead;
    canEdit: boolean;
    api: Api;
    note: string;
    setNote: (note: string) => void;
    onLeadChange: (lead: Lead) => void;
}) {
    const [items, setItems] = useState<Activity[] | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const load = useCallback(async () => {
        setError(null);
        try {
            setItems(await api.activities(lead.id));
        } catch (cause) {
            setError((cause as ApiError).message);
        }
    }, [api, lead.id]);

    // Ricarica anche quando il conteggio cambia (per esempio dopo un cambio di stadio).
    useEffect(() => void load(), [load, lead.activities_count]);

    const submit = async (event: FormEvent) => {
        event.preventDefault();
        if (!note.trim()) return;
        setBusy(true);
        setError(null);
        try {
            onLeadChange(await api.addNote(lead.id, note.trim()));
            setNote('');
        } catch (cause) {
            setError((cause as ApiError).message);
        } finally {
            setBusy(false);
        }
    };

    return (
        <>
            {canEdit && (
                <form onSubmit={submit} className="flex items-end gap-2 border-b border-ink-100 px-5 py-3">
                    <label className="min-w-0 flex-1">
                        <span className="mb-1 block text-xs font-medium text-ink-600">Nuova nota</span>
                        <textarea rows={2} maxLength={5000} value={note} onChange={(event) => setNote(event.target.value)} className={INPUT} />
                    </label>
                    <Button type="submit" variant="primary" disabled={busy || !note.trim()}>
                        Aggiungi nota
                    </Button>
                </form>
            )}
            {error && (
                <div role="alert" className="flex items-center justify-between gap-3 px-5 py-3 text-sm text-critical-600">
                    {error}
                    {items === null && <Button onClick={() => void load()}>Riprova</Button>}
                </div>
            )}
            <div aria-busy={items === null && !error} className="min-h-0 flex-1 overflow-y-auto px-5 py-3">
                {items === null && !error && (
                    <div className="space-y-4">
                        <span className="sr-only">Caricamento delle attività</span>
                        {[0, 1, 2].map((row) => (
                            <div key={row} className="space-y-2">
                                <Skeleton className="h-3 w-32" />
                                <Skeleton className="h-4 w-full" />
                            </div>
                        ))}
                    </div>
                )}
                {items?.length === 0 && <p className="text-sm text-ink-600">Nessuna attività. Note, cambi di fase e cose fatte compaiono qui.</p>}
                {items && items.length > 0 && (
                    <ol className="space-y-3">
                        <AnimatePresence initial={false}>
                            {items.map((item) => (
                                <motion.li key={item.id} initial={{ opacity: 0, y: -4 }} animate={{ opacity: 1, y: 0 }} transition={FAST}>
                                    <p className="text-xs text-ink-500">
                                        <time dateTime={item.created_at}>{formatDateTime(item.created_at)}</time>
                                        {item.author && `, ${item.author}`}
                                    </p>
                                    <p className={`mt-0.5 whitespace-pre-line text-sm [overflow-wrap:anywhere] ${item.type === 'note' ? 'text-ink-900' : 'text-ink-600'}`}>
                                        {item.content}
                                    </p>
                                </motion.li>
                            ))}
                        </AnimatePresence>
                    </ol>
                )}
            </div>
        </>
    );
}
