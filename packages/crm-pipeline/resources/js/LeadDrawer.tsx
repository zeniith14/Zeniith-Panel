import { AnimatePresence, motion } from 'motion/react';
import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { ApiError, type Api } from './api';
import { LeadForm } from './LeadForm';
import { daysInStage, formatDateTime, formatDays, formatEuro } from './format';
import { FAST } from './motion';
import { OPEN_STAGES, STAGE_FILL, STAGE_LABEL, isOpen, type Activity, type Lead, type LeadInput, type Permissions, type Stage } from './types';
import { Button, FOCUS, INPUT, Icon, Overlay, Skeleton, Tabs } from './ui';

type Tab = 'details' | 'activity';

interface Props {
    lead: Lead;
    can: Permissions;
    api: Api;
    onClose: () => void;
    onSave: (input: LeadInput) => Promise<void>;
    onMove: (stage: Stage) => void;
    onConvert: () => void;
    onDelete: () => void;
    onLeadChange: (lead: Lead) => void;
    onDirtyChange: (dirty: boolean) => void;
}

export function LeadDrawer({ lead, can, api, onClose, onSave, onMove, onConvert, onDelete, onLeadChange, onDirtyChange }: Props) {
    const [tab, setTab] = useState<Tab>('details');
    const [formDirty, setFormDirty] = useState(false);
    const [note, setNote] = useState('');

    useEffect(() => onDirtyChange(formDirty || note.trim() !== ''), [formDirty, note, onDirtyChange]);

    return (
        <Overlay kind="drawer" label={`Lead ${lead.company_name}`} onClose={onClose}>
            <header className="border-b border-ink-200 px-5 pt-4">
                <div className="flex items-start justify-between gap-3">
                    <div className="min-w-0">
                        <h2 className="text-lg font-semibold leading-tight text-ink-900 [overflow-wrap:anywhere]">{lead.company_name}</h2>
                        <p className="mt-0.5 text-sm text-ink-600">
                            {lead.estimated_value !== null && <span className="font-semibold tabular-nums text-ink-800">{formatEuro(lead.estimated_value)} </span>}
                            {STAGE_LABEL[lead.stage]} {formatDays(daysInStage(lead))}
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

                <StageControl lead={lead} can={can} onMove={onMove} onConvert={onConvert} />

                <div className="mt-2">
                    <Tabs<Tab>
                        id="lead"
                        label="Sezioni del lead"
                        value={tab}
                        onChange={setTab}
                        items={[
                            { id: 'details', label: 'Dati' },
                            { id: 'activity', label: `Attività (${lead.activities_count})` },
                        ]}
                    />
                </div>
            </header>

            {/* Il modulo resta montato: cambiando tab non si perde ciò che si sta scrivendo. */}
            <div id="lead-panel" role="tabpanel" aria-labelledby={`lead-tab-${tab}`} className="flex min-h-0 flex-1 flex-col">
                <div className={tab === 'details' ? 'flex min-h-0 flex-1 flex-col' : 'hidden'}>
                    <LeadForm lead={lead} readOnly={!can.edit} submitLabel="Salva modifiche" onSubmit={onSave} onDirtyChange={setFormDirty} />
                    {can.delete && !lead.customer_url && (
                        <div className="border-t border-ink-100 px-5 py-2.5">
                            <button type="button" onClick={onDelete} className={`text-sm font-medium text-critical-600 hover:underline ${FOCUS}`}>
                                Elimina lead
                            </button>
                        </div>
                    )}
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

function StageControl({ lead, can, onMove, onConvert }: Pick<Props, 'lead' | 'can' | 'onMove' | 'onConvert'>) {
    if (!isOpen(lead)) {
        return (
            <div className="mt-3 text-sm">
                <p className="flex items-center gap-2">
                    <span aria-hidden="true" className={`h-2 w-2 rounded-full ${STAGE_FILL[lead.stage]}`} />
                    {lead.stage === 'won' ? 'Convertito in cliente.' : `Perso: ${lead.lost_reason ?? 'motivo non indicato'}`}
                </p>
                {lead.customer_url && (
                    <a href={lead.customer_url} className={`mt-1 inline-block font-semibold text-brand-600 hover:underline ${FOCUS}`}>
                        Apri la scheda cliente
                    </a>
                )}
            </div>
        );
    }

    if (!can.edit && !can.convert) return null;

    return (
        <div className="mt-3 flex flex-wrap items-center gap-1.5">
            {can.edit && (
                <div role="group" aria-label="Stadio" className="flex rounded-lg border border-ink-200">
                    {OPEN_STAGES.map((stage) => {
                        const active = lead.stage === stage;

                        return (
                            <button
                                key={stage}
                                type="button"
                                aria-pressed={active}
                                onClick={() => !active && onMove(stage)}
                                className={`relative px-2 py-1.5 text-sm font-medium ${active ? 'text-white' : 'text-ink-600 hover:text-ink-900'} ${FOCUS}`}
                            >
                                {active && <motion.span layoutId="lead-stage" transition={FAST} className="absolute inset-0 rounded-md bg-brand-600" />}
                                <span className="relative">{STAGE_LABEL[stage]}</span>
                            </button>
                        );
                    })}
                </div>
            )}
            {can.convert && <Button onClick={onConvert}>Converti in cliente</Button>}
            {can.edit && (
                <Button variant="ghost" className="px-2" onClick={() => onMove('lost')}>
                    Perso
                </Button>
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
                {items?.length === 0 && <p className="text-sm text-ink-600">Nessuna attività. Le note e i cambi di stadio compaiono qui.</p>}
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
