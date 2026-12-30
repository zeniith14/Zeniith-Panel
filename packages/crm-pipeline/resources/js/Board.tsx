import { motion } from 'motion/react';
import { memo, useState } from 'react';
import { dueState, formatDue } from '../../../../resources/js/shared/dates';
import { daysInStage, formatDay, formatDays, formatEuro, initials, isOverdue, isStale, sumValue } from './format';
import { FAST } from './motion';
import { useStages } from './stages';
import { isOpen, type Lead, type Stage } from './types';
import { FOCUS, Skeleton } from './ui';

const GRID = 'grid auto-cols-[minmax(200px,1fr)] grid-flow-col gap-2 overflow-x-auto pb-2';
const COLUMN = 'flex min-w-0 flex-col rounded-xl border bg-ink-100/50';

const emptyText = (stage: Stage, first: boolean): string => {
    if (stage === 'won') return 'Qui restano i lead convertiti in clienti.';
    if (stage === 'lost') return 'Qui restano i lead chiusi senza accordo.';

    return first ? 'I lead appena creati arrivano qui.' : 'Trascina qui i lead arrivati a questa fase.';
};

const TODO_STYLE = { overdue: 'text-critical-600', today: 'text-warning-600', planned: 'text-ink-500' };

const Card = memo(function Card({ lead, draggable, onOpen }: { lead: Lead; draggable: boolean; onOpen: (id: number) => void }) {
    const overdue = isOverdue(lead);
    const stale = isStale(lead);
    const days = daysInStage(lead);

    return (
        <button
            type="button"
            data-lead={lead.id}
            draggable={draggable}
            onDragStart={(event) => {
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', String(lead.id));
            }}
            onClick={() => onOpen(lead.id)}
            className={`block w-full rounded-lg border border-ink-200 bg-white px-2.5 py-2 text-left hover:border-brand-400 ${draggable ? 'cursor-grab active:cursor-grabbing' : ''} ${FOCUS}`}
        >
            <span className="flex items-baseline justify-between gap-2">
                <span className="truncate text-sm font-semibold text-ink-900">{lead.company_name}</span>
                {lead.priority > 0 && (
                    <span className="shrink-0 text-xs text-warning-600" aria-label={`Priorità ${lead.priority} su 3`}>
                        {'★'.repeat(lead.priority)}
                    </span>
                )}
                {lead.owner && (
                    <span title={`Responsabile: ${lead.owner.name}`} className="shrink-0 text-xs font-medium text-ink-500">
                        <span aria-hidden="true">{initials(lead.owner.name)}</span>
                        <span className="sr-only">Responsabile: {lead.owner.name}</span>
                    </span>
                )}
            </span>
            <span className="mt-0.5 flex items-baseline justify-between gap-2 text-xs text-ink-600">
                <span className="truncate">{lead.contact_name ?? lead.phone ?? lead.email ?? 'Nessun referente'}</span>
                {lead.estimated_value !== null && (
                    <span className="shrink-0 text-sm font-medium tabular-nums text-ink-900">{formatEuro(lead.estimated_value)}</span>
                )}
            </span>
            {isOpen(lead) && (
                <span className="mt-1.5 flex items-center justify-between gap-2 whitespace-nowrap text-xs text-ink-500">
                    <span title={`In questa fase ${formatDays(days)}`} className={stale ? 'font-medium text-warning-600' : ''}>
                        {days === 0 ? 'Arrivato oggi' : `${stale ? 'Fermo' : 'Qui'} da ${days} g`}
                    </span>
                    {lead.expected_close_date && (
                        <span className={overdue ? 'font-medium text-critical-600' : ''}>
                            {overdue ? 'Scaduto ' : 'Entro '}
                            {formatDay(lead.expected_close_date)}
                        </span>
                    )}
                </span>
            )}
            {isOpen(lead) && lead.next_todo && (
                <span className={`mt-1 block truncate text-xs font-medium ${TODO_STYLE[dueState(lead.next_todo.due_date)]}`}>
                    {formatDue(lead.next_todo.due_date)}: {lead.next_todo.summary}
                </span>
            )}
        </button>
    );
});

interface BoardProps {
    leads: Lead[];
    canEdit: boolean;
    movedId: number | null;
    onOpen: (id: number) => void;
    onDrop: (id: number, stage: Stage) => void;
}

export function Board({ leads, canEdit, movedId, onOpen, onDrop }: BoardProps) {
    const [over, setOver] = useState<Stage | null>(null);
    const openValue = sumValue(leads.filter(isOpen));
    const stages = useStages();

    return (
        <div className={GRID}>
            {stages.all.map(({ key: stage, kind, name }, index) => {
                const column = leads.filter((lead) => lead.stage === stage).sort((a, b) => b.priority - a.priority);
                const value = sumValue(column);
                const share = kind === 'open' && openValue > 0 ? value / openValue : 0;

                return (
                    <section
                        key={stage}
                        aria-label={`${name}, ${column.length} lead`}
                        onDragOver={(event) => {
                            if (!canEdit) return;
                            event.preventDefault();
                            setOver(stage);
                        }}
                        onDragLeave={(event) => {
                            if (!event.currentTarget.contains(event.relatedTarget as Node | null)) setOver(null);
                        }}
                        onDrop={(event) => {
                            event.preventDefault();
                            setOver(null);
                            const id = Number(event.dataTransfer.getData('text/plain'));
                            if (id) onDrop(id, stage);
                        }}
                        className={`${COLUMN} ${over === stage ? 'border-brand-500 bg-brand-50' : 'border-ink-200'}`}
                    >
                        <header className="px-3 pt-2.5">
                            <div className="flex items-baseline justify-between gap-2">
                                <h2 className="text-sm font-semibold text-ink-900">
                                    {name} <span className="font-normal tabular-nums text-ink-500">{column.length}</span>
                                </h2>
                                <span className="text-sm font-semibold tabular-nums text-ink-800">{formatEuro(value)}</span>
                            </div>
                            {/* Quota dello stadio sul valore ancora in trattativa. */}
                            <div
                                className="mt-2 h-1 overflow-hidden bg-ink-200"
                                title={share ? `${Math.round(share * 100)}% del valore in trattativa` : undefined}
                            >
                                <div
                                    className={`h-full origin-left transition-transform duration-200 motion-reduce:transition-none ${stages.fill(stage)}`}
                                    style={{ transform: `scaleX(${kind === 'open' ? share : column.length ? 1 : 0})` }}
                                />
                            </div>
                        </header>
                        <ul className="flex max-h-[calc(100dvh-15rem)] min-h-28 flex-1 flex-col gap-1.5 overflow-y-auto p-2">
                            {column.map((lead) => {
                                const card = <Card lead={lead} draggable={canEdit && isOpen(lead)} onOpen={onOpen} />;

                                // Solo il lead appena spostato si anima: la board resta ferma.
                                return lead.id === movedId ? (
                                    <motion.li key={lead.id} initial={{ opacity: 0, y: -6 }} animate={{ opacity: 1, y: 0 }} transition={FAST}>
                                        {card}
                                    </motion.li>
                                ) : (
                                    <li key={lead.id}>{card}</li>
                                );
                            })}
                            {column.length === 0 && <li className="px-1 py-2 text-xs text-ink-600">{emptyText(stage, index === 0)}</li>}
                        </ul>
                    </section>
                );
            })}
        </div>
    );
}

export function BoardSkeleton() {
    return (
        <div className={GRID}>
            {[4, 3, 2, 3, 1].map((cards, index) => (
                <div key={index} className={`${COLUMN} border-ink-200`}>
                    <div className="px-3 pt-3">
                        <div className="flex justify-between">
                            <Skeleton className="h-4 w-20" />
                            <Skeleton className="h-4 w-14" />
                        </div>
                        <Skeleton className="mt-2 h-1" />
                    </div>
                    <div className="flex flex-col gap-1.5 p-2">
                        {Array.from({ length: cards }, (_, card) => (
                            <div key={card} className="space-y-2 rounded-lg border border-ink-200 bg-white px-2.5 py-2.5">
                                <Skeleton className="h-3.5 w-3/4" />
                                <Skeleton className="h-3 w-1/2" />
                                <Skeleton className="h-3 w-full" />
                            </div>
                        ))}
                    </div>
                </div>
            ))}
        </div>
    );
}
