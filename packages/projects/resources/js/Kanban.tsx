import { motion } from 'motion/react';
import { useState } from 'react';
import { BASE } from '../../../../resources/js/shared/motion';
import { FIELD, FOCUS } from '../../../../resources/js/shared/ui';
import type { State, Task } from './types';

interface Props {
    state: State;
    onOpen: (task: Task) => void;
    onMove: (task: Task, status: string) => void;
}

export function Kanban({ state, onOpen, onMove }: Props) {
    const [dragged, setDragged] = useState<number | null>(null);

    return (
        <div className="grid gap-3 p-3 md:grid-cols-4">
            {Object.entries(state.statuses).map(([status, label]) => (
                <section
                    key={status}
                    aria-label={label}
                    onDragOver={(event) => state.canEdit && event.preventDefault()}
                    onDrop={() => {
                        const task = state.tasks.find((item) => item.id === dragged);
                        if (task && task.status !== status) onMove(task, status);
                        setDragged(null);
                    }}
                    className="min-h-24 space-y-2 rounded-xl bg-ink-100 p-2"
                >
                    <h3 className="px-1 text-xs font-semibold uppercase tracking-wide text-ink-600">
                        {label} ({state.tasks.filter((task) => task.status === status).length})
                    </h3>
                    {state.tasks
                        .filter((task) => task.status === status)
                        .map((task) => (
                            <motion.article
                                key={task.id}
                                layoutId={`card-${task.id}`}
                                transition={BASE}
                                draggable={state.canEdit}
                                onDragStart={() => setDragged(task.id)}
                                className="space-y-1 rounded-lg border border-ink-200 bg-white p-2 text-sm"
                            >
                                <button type="button" onClick={() => onOpen(task)} className={`block w-full text-left font-medium ${FOCUS}`}>
                                    {task.title}
                                </button>
                                <p className="text-xs text-ink-500">
                                    {[task.assignee, task.end_date && `entro ${task.end_date.split('-').reverse().join('/')}`, task.priority === 'high' && 'priorità alta']
                                        .filter(Boolean)
                                        .join(' · ')}
                                </p>
                                {state.canEdit && (
                                    <select
                                        aria-label={`Stato di ${task.title}`}
                                        className={`w-full ${FIELD}`}
                                        value={task.status}
                                        onChange={(event) => onMove(task, event.target.value)}
                                    >
                                        {Object.entries(state.statuses).map(([value, text]) => (
                                            <option key={value} value={value}>
                                                {text}
                                            </option>
                                        ))}
                                    </select>
                                )}
                            </motion.article>
                        ))}
                </section>
            ))}
        </div>
    );
}
