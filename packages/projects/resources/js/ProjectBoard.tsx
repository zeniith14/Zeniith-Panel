import { useCallback, useEffect, useMemo, useState, type FormEvent } from 'react';
import { Button, FIELD, FOCUS, Skeleton, Tabs } from '../../../../resources/js/shared/ui';
import { ApiError, createApi } from './api';
import { Gantt } from './Gantt';
import { Kanban } from './Kanban';
import { TaskDrawer } from './TaskDrawer';
import { isEarly, tree, type State, type Task } from './types';

type View = 'list' | 'kanban' | 'gantt';

export function ProjectBoard({ url }: { url: string }) {
    const api = useMemo(() => createApi(url), [url]);
    const [state, setState] = useState<State | null>(null);
    const [error, setError] = useState('');
    const [view, setView] = useState<View>('list');
    const [editing, setEditing] = useState<Task | 'new' | null>(null);

    const run = useCallback(
        async (method: string, path: string, data?: unknown) => {
            try {
                setState(await api(method, path, data));
                setError('');

                return true;
            } catch (failure) {
                setError(failure instanceof ApiError ? failure.message : 'Qualcosa è andato storto.');

                return false;
            }
        },
        [api],
    );

    useEffect(() => {
        void run('GET', '/tasks');
    }, [run]);

    if (!state) {
        return error ? (
            <p role="alert" className="text-sm text-critical-700">
                {error}
            </p>
        ) : (
            <Skeleton className="h-48" />
        );
    }

    const addMilestone = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const form = event.currentTarget;
        const data = new FormData(form);
        if (await run('POST', '/milestones', { name: data.get('name'), due_date: data.get('due_date') || null })) form.reset();
    };

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <Tabs<View>
                    id="project"
                    label="Vista delle attività"
                    value={view}
                    onChange={setView}
                    items={[
                        { id: 'list', label: 'Lista' },
                        { id: 'kanban', label: 'Kanban' },
                        { id: 'gantt', label: 'Gantt' },
                    ]}
                />
                {state.canEdit && (
                    <Button variant="primary" onClick={() => setEditing('new')}>
                        Nuova attività
                    </Button>
                )}
            </div>
            {error && (
                <p role="alert" className="rounded-lg bg-critical-50 px-3 py-2 text-sm text-critical-700">
                    {error}
                </p>
            )}

            <div id="project-panel" role="tabpanel" className="rounded-2xl border border-ink-200 bg-white">
                {view === 'list' && (
                    <ul className="divide-y divide-ink-100 text-sm">
                        {state.tasks.length === 0 && <li className="p-5 text-ink-500">Nessuna attività.</li>}
                        {tree(state.tasks).map(({ task, depth }) => (
                            <li key={task.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2" style={{ paddingLeft: 16 + depth * 20 }}>
                                <button type="button" onClick={() => setEditing(task)} className={`text-left font-medium ${FOCUS}`}>
                                    {task.title}
                                </button>
                                <span className="text-xs text-ink-500">
                                    {[
                                        state.statuses[task.status],
                                        `${task.progress}%`,
                                        task.assignee,
                                        state.milestones.find((item) => item.id === task.milestone_id)?.name,
                                        task.end_date?.split('-').reverse().join('/'),
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                    {isEarly(task, state.tasks) && <strong className="text-critical-700"> · date in conflitto</strong>}
                                    {task.link && (
                                        <>
                                            {' · '}
                                            {task.link.url ? (
                                                <a href={task.link.url} className="text-brand-600">
                                                    {task.link.title}
                                                </a>
                                            ) : (
                                                task.link.title
                                            )}
                                        </>
                                    )}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
                {view === 'kanban' && (
                    <Kanban state={state} onOpen={(task) => state.canEdit && setEditing(task)} onMove={(task, status) => void run('PATCH', `/tasks/${task.id}`, { status })} />
                )}
                {view === 'gantt' && <Gantt state={state} onOpen={(task) => state.canEdit && setEditing(task)} />}
            </div>

            <section className="rounded-2xl border border-ink-200 bg-white p-5 text-sm">
                <h2 className="font-semibold text-ink-900">Fasi</h2>
                <ul className="mt-2 divide-y divide-ink-100">
                    {state.milestones.length === 0 && <li className="py-2 text-ink-500">Nessuna fase.</li>}
                    {state.milestones.map((item) => (
                        <li key={item.id} className="flex justify-between gap-2 py-2">
                            <span>
                                {item.name}
                                {item.due_date && ` · entro ${item.due_date.split('-').reverse().join('/')}`}
                            </span>
                            {state.canEdit && (
                                <Button variant="ghost" onClick={() => void run('DELETE', `/milestones/${item.id}`)}>
                                    Togli
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
                {state.canEdit && (
                    <form onSubmit={addMilestone} className="mt-2 flex flex-wrap gap-2">
                        <input name="name" required maxLength={150} placeholder="Nuova fase" aria-label="Nome della fase" className={FIELD} />
                        <input name="due_date" type="date" aria-label="Scadenza della fase" className={FIELD} />
                        <Button type="submit">Aggiungi</Button>
                    </form>
                )}
            </section>

            {editing && (
                <TaskDrawer
                    state={state}
                    task={editing === 'new' ? null : (state.tasks.find((item) => item.id === editing.id) ?? editing)}
                    onComment={(body) => (editing === 'new' ? Promise.resolve(false) : run('POST', `/tasks/${editing.id}/comments`, { body }))}
                    onClose={() => setEditing(null)}
                    onSave={(data) => (editing === 'new' ? run('POST', '/tasks', data) : run('PATCH', `/tasks/${editing.id}`, data))}
                    onDelete={async () => {
                        if (editing !== 'new' && window.confirm('Eliminare l’attività e le sue sotto-attività?') && (await run('DELETE', `/tasks/${editing.id}`))) setEditing(null);
                    }}
                />
            )}
        </div>
    );
}
