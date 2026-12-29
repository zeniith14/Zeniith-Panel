import { motion } from 'motion/react';
import { FAST } from '../../../../resources/js/shared/motion';
import { FOCUS } from '../../../../resources/js/shared/ui';
import { isEarly, tree, type State, type Task } from './types';

const DAY = 24;
const ROW = 36;
const MS = 86_400_000;

const time = (date: string) => new Date(`${date}T00:00:00Z`).getTime();
const day = (value: number) => new Intl.DateTimeFormat('it-IT', { day: 'numeric', month: 'short', timeZone: 'UTC' }).format(value);

export function Gantt({ state, onOpen }: { state: State; onOpen: (task: Task) => void }) {
    // Una data sola vale per inizio e fine.
    const rows = tree(state.tasks).filter(({ task }) => task.start_date || task.end_date);

    if (rows.length === 0) {
        return <p className="p-5 text-sm text-ink-500">Dai una data di inizio e di fine alle attività per vederle qui.</p>;
    }

    const from = (task: Task) => time(task.start_date ?? task.end_date!);
    const to = (task: Task) => time(task.end_date ?? task.start_date!);
    const first = Math.min(...rows.map(({ task }) => from(task)));
    const days = Math.min(730, Math.round((Math.max(...rows.map(({ task }) => to(task))) - first) / MS) + 1);
    const left = (value: number) => Math.round((value - first) / MS) * DAY;
    const index = new Map(rows.map(({ task }, row) => [task.id, row]));

    return (
        <div className="flex overflow-hidden">
            <ul className="w-40 shrink-0 border-r border-ink-200 pt-7 text-sm sm:w-56">
                {rows.map(({ task, depth }) => (
                    <li key={task.id} style={{ height: ROW, paddingLeft: 12 + depth * 14 }} className="flex items-center pr-2">
                        <button type="button" onClick={() => onOpen(task)} className={`truncate text-left ${FOCUS}`}>
                            {task.title}
                        </button>
                    </li>
                ))}
            </ul>
            <div className="overflow-x-auto" tabIndex={0} aria-label="Diagramma di Gantt">
                <div style={{ width: days * DAY }} className="relative">
                    <div className="flex h-7 text-xs text-ink-500">
                        {Array.from({ length: Math.ceil(days / 7) }, (_, week) => (
                            <span key={week} style={{ width: 7 * DAY }} className="shrink-0 border-l border-ink-200 pl-1">
                                {day(first + week * 7 * MS)}
                            </span>
                        ))}
                    </div>
                    <div className="relative" style={{ height: rows.length * ROW }}>
                        <svg aria-hidden="true" className="pointer-events-none absolute inset-0" width={days * DAY} height={rows.length * ROW}>
                            {rows.flatMap(({ task }, row) =>
                                task.depends_on
                                    .filter((id) => index.has(id))
                                    .map((id) => {
                                        const before = rows[index.get(id)!].task;
                                        const x1 = left(to(before)) + DAY;
                                        const y1 = index.get(id)! * ROW + ROW / 2;
                                        const x2 = left(from(task));
                                        const y2 = row * ROW + ROW / 2;

                                        return <path key={`${id}-${task.id}`} d={`M${x1} ${y1} H${x1 + 8} V${y2} H${x2}`} fill="none" className="stroke-ink-400" />;
                                    }),
                            )}
                        </svg>
                        {rows.map(({ task }, row) => {
                            const early = isEarly(task, state.tasks);
                            const label = `${task.title}: dal ${day(from(task))} al ${day(to(task))}, ${task.progress}%${early ? ', comincia prima che finisca ciò da cui dipende' : ''}`;

                            return (
                                <motion.button
                                    key={task.id}
                                    type="button"
                                    initial={{ opacity: 0 }}
                                    animate={{ opacity: 1 }}
                                    transition={FAST}
                                    onClick={() => onOpen(task)}
                                    aria-label={label}
                                    title={label}
                                    style={{ top: row * ROW + 8, left: left(from(task)), width: left(to(task)) - left(from(task)) + DAY, height: ROW - 16 }}
                                    className={`absolute overflow-hidden rounded ${early ? 'bg-critical-200' : 'bg-brand-200'} ${FOCUS}`}
                                >
                                    <span className={`block h-full ${early ? 'bg-critical-600' : 'bg-brand-600'}`} style={{ width: `${task.progress}%` }} />
                                </motion.button>
                            );
                        })}
                    </div>
                </div>
            </div>
        </div>
    );
}
