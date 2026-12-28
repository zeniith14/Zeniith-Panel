import { motion } from 'motion/react';
import { memo, useState } from 'react';
import { SLA_TEXT, formatDay, formatElapsed, initials, isPastDay, nextSla } from './format';
import { FAST } from './motion';
import { PriorityMark } from './PriorityMark';
import { isActive, type HelpdeskConfig, type Stage, type StageCategory, type TicketSummary } from './types';
import { FOCUS, Skeleton } from './ui';

const GRID = 'grid auto-cols-[minmax(230px,1fr)] grid-flow-col gap-2 overflow-x-auto pb-2';
const COLUMN = 'flex min-w-0 flex-col rounded-xl border bg-ink-100/50';

const STAGE_LINE: Record<StageCategory, string> = { open: 'bg-brand-500', waiting: 'bg-warning-500', done: 'bg-success-500', cancelled: 'bg-ink-300' };

interface CardProps {
    ticket: TicketSummary;
    priority: string;
    draggable: boolean;
    onOpen: (id: number) => void;
}

const Card = memo(function Card({ ticket, priority, draggable, onOpen }: CardProps) {
    const sla = nextSla(ticket);
    const activity = ticket.next_activity;

    return (
        <button
            type="button"
            data-ticket={ticket.id}
            draggable={draggable}
            onDragStart={(event) => {
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', String(ticket.id));
            }}
            onClick={() => onOpen(ticket.id)}
            className={`block w-full rounded-lg border border-ink-200 bg-white px-2.5 py-2 text-left hover:border-brand-400 ${draggable ? 'cursor-grab active:cursor-grabbing' : ''} ${FOCUS}`}
        >
            <span className="flex items-center justify-between gap-2 text-xs text-ink-500">
                <span className="flex min-w-0 items-center gap-1.5">
                    <PriorityMark priority={ticket.priority} name={priority} />
                    <span className="truncate tabular-nums">{ticket.number}</span>
                </span>
                <span title="Tempo dall’apertura" className="shrink-0 tabular-nums">
                    {formatElapsed(ticket.created_at)}
                </span>
            </span>
            <span className="mt-1 line-clamp-2 text-sm font-semibold text-ink-900">{ticket.title}</span>
            <span className="mt-0.5 block truncate text-xs text-ink-600">{ticket.customer ?? 'Nessun cliente'}</span>
            <span className="mt-1.5 flex items-center justify-between gap-2 text-xs">
                {sla ? (
                    <span title={sla.label} className={`truncate ${SLA_TEXT[sla.tone]}`}>
                        {sla.text}
                    </span>
                ) : (
                    <span className="truncate text-ink-500">{ticket.type}</span>
                )}
                {ticket.assignee ? (
                    <span title={`Assegnato a ${ticket.assignee.name}`} className="shrink-0 font-medium text-ink-600">
                        <span aria-hidden="true">{initials(ticket.assignee.name)}</span>
                        <span className="sr-only">Assegnato a {ticket.assignee.name}</span>
                    </span>
                ) : (
                    <span className="shrink-0 text-ink-500">Da assegnare</span>
                )}
            </span>
            {activity && (
                <span className={`mt-1 block truncate border-t border-ink-100 pt-1 text-xs ${isPastDay(activity.due_date) ? 'text-critical-600' : 'text-ink-600'}`}>
                    {formatDay(activity.due_date)}: {activity.summary}
                </span>
            )}
        </button>
    );
});

interface BoardProps {
    tickets: TicketSummary[];
    config: HelpdeskConfig;
    movedId: number | null;
    onOpen: (id: number) => void;
    onDrop: (id: number, stage: Stage) => void;
}

export function Board({ tickets, config, movedId, onOpen, onDrop }: BoardProps) {
    const [over, setOver] = useState<number | null>(null);
    const canEdit = config.can.update;

    return (
        <div className={GRID}>
            {config.stages.map((stage) => {
                const column = tickets.filter((ticket) => ticket.stage_id === stage.id);

                return (
                    <section
                        key={stage.id}
                        aria-label={`${stage.name}, ${column.length} ticket`}
                        onDragOver={(event) => {
                            if (!canEdit) return;
                            event.preventDefault();
                            setOver(stage.id);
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
                        className={`${COLUMN} ${over === stage.id ? 'border-brand-500 bg-brand-50' : 'border-ink-200'}`}
                    >
                        <header className="px-3 pt-2.5">
                            <h2 className="truncate text-sm font-semibold text-ink-900">
                                {stage.name} <span className="font-normal tabular-nums text-ink-500">{column.length}</span>
                            </h2>
                            <div className={`mt-2 h-1 ${STAGE_LINE[stage.category]}`} />
                        </header>
                        <ul className="flex max-h-[calc(100dvh-15rem)] min-h-28 flex-1 flex-col gap-1.5 overflow-y-auto p-2">
                            {column.map((ticket) => {
                                const card = (
                                    <Card ticket={ticket} priority={config.priorities.find((item) => item.id === ticket.priority)!.name} draggable={canEdit} onOpen={onOpen} />
                                );

                                // Solo il ticket appena spostato si anima: la board resta ferma.
                                return ticket.id === movedId ? (
                                    <motion.li key={ticket.id} initial={{ opacity: 0, y: -6 }} animate={{ opacity: 1, y: 0 }} transition={FAST}>
                                        {card}
                                    </motion.li>
                                ) : (
                                    <li key={ticket.id}>{card}</li>
                                );
                            })}
                            {column.length === 0 && (
                                <li className="px-1 py-2 text-xs text-ink-600">{isActive(stage) ? 'Nessun ticket.' : 'Qui restano i ticket chiusi negli ultimi 14 giorni.'}</li>
                            )}
                        </ul>
                    </section>
                );
            })}
        </div>
    );
}

export function BoardSkeleton({ columns }: { columns: number }) {
    return (
        <div className={GRID}>
            {Array.from({ length: columns }, (_, index) => (
                <div key={index} className={`${COLUMN} border-ink-200`}>
                    <div className="px-3 pt-3">
                        <Skeleton className="h-4 w-24" />
                        <Skeleton className="mt-2 h-1" />
                    </div>
                    <div className="flex flex-col gap-1.5 p-2">
                        {Array.from({ length: [3, 4, 2, 2, 1][index % 5] }, (_, card) => (
                            <div key={card} className="space-y-2 rounded-lg border border-ink-200 bg-white px-2.5 py-2.5">
                                <Skeleton className="h-3 w-1/2" />
                                <Skeleton className="h-3.5 w-5/6" />
                                <Skeleton className="h-3 w-2/3" />
                            </div>
                        ))}
                    </div>
                </div>
            ))}
        </div>
    );
}
