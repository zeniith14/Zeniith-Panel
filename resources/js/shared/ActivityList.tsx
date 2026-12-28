import { AnimatePresence, motion } from 'motion/react';
import { dueState, formatDue, type DueState } from './dates';
import { FAST } from './motion';
import { FOCUS, Icon } from './ui';

export interface Activity {
    id: number;
    type: string;
    summary: string;
    due_date: string;
    assigned_to: { id: number; name: string } | null;
}

const DUE_STYLE: Record<DueState, string> = {
    overdue: 'bg-critical-50 text-critical-600',
    today: 'bg-warning-50 text-warning-700',
    planned: 'bg-success-50 text-success-700',
};

/** Attività aperte di un record, dalla scadenza più vicina. Usata da cliente e ticket. */
export function ActivityList({
    items,
    types,
    canWrite,
    onComplete,
    onEdit,
    onDelete,
}: {
    items: Activity[];
    types: Record<string, string>;
    canWrite: boolean;
    onComplete: (activity: Activity) => void;
    onEdit: (activity: Activity) => void;
    onDelete: (activity: Activity) => void;
}) {
    return (
        <ul className="divide-y divide-ink-200">
            <AnimatePresence initial={false}>
                {items.map((item) => {
                    const state = dueState(item.due_date);
                    const label = `${types[item.type] ?? item.type}: ${item.summary}`;

                    return (
                        <motion.li key={item.id} exit={{ opacity: 0 }} transition={FAST} className="flex items-center gap-3 py-2">
                            {canWrite && (
                                <button
                                    type="button"
                                    onClick={() => onComplete(item)}
                                    aria-label={`Segna come fatta: ${label}`}
                                    title="Segna come fatta"
                                    className={`grid h-6 w-6 shrink-0 place-items-center rounded-full border-[1.5px] border-ink-400 bg-white text-transparent transition-colors duration-150 hover:border-success-600 hover:text-success-600 focus-visible:text-success-600 ${FOCUS}`}
                                >
                                    <Icon name="check" className="h-3.5 w-3.5" />
                                </button>
                            )}
                            <div className="min-w-0 flex-1">
                                <p className="text-sm font-semibold text-ink-900 [overflow-wrap:anywhere]">{label}</p>
                                <p className="text-xs text-ink-600">{item.assigned_to?.name ?? 'Non assegnata'}</p>
                            </div>
                            <span className={`zn-badge shrink-0 ${DUE_STYLE[state]}`}>
                                {state === 'overdue' ? `Scaduta ${formatDue(item.due_date)}` : formatDue(item.due_date)}
                            </span>
                            {canWrite && (
                                <span className="flex shrink-0">
                                    <RowButton icon="edit" label={`Modifica: ${label}`} onClick={() => onEdit(item)} />
                                    <RowButton icon="trash" label={`Elimina: ${label}`} onClick={() => onDelete(item)} />
                                </span>
                            )}
                        </motion.li>
                    );
                })}
            </AnimatePresence>
        </ul>
    );
}

export function RowButton({ icon, label, onClick }: { icon: 'edit' | 'trash'; label: string; onClick: () => void }) {
    return (
        <button type="button" onClick={onClick} aria-label={label} title={label.split(':')[0]} className={`rounded-md p-1.5 text-ink-500 hover:bg-ink-100 hover:text-ink-900 ${FOCUS}`}>
            <Icon name={icon} />
        </button>
    );
}
