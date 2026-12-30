import { useState, type FormEvent } from 'react';
import { Button, INPUT, Overlay } from '../../../../resources/js/shared/ui';
import { Comments } from './Comments';
import type { State, Task } from './types';

interface Props {
    state: State;
    task: Task | null;
    onComment: (body: string) => Promise<boolean>;
    onSave: (data: Record<string, unknown>) => Promise<boolean>;
    onDelete: () => void;
    onClose: () => void;
}

export function TaskDrawer({ state, task, onComment, onSave, onDelete, onClose }: Props) {
    const [form, setForm] = useState({
        title: task?.title ?? '',
        description: task?.description ?? '',
        status: task?.status ?? 'todo',
        priority: task?.priority ?? 'normal',
        parent_id: String(task?.parent_id ?? ''),
        milestone_id: String(task?.milestone_id ?? ''),
        assignee_id: String(task?.assignee_id ?? ''),
        start_date: task?.start_date ?? '',
        end_date: task?.end_date ?? '',
        estimated_hours: String(task?.estimated_hours ?? ''),
        progress: String(task?.progress ?? 0),
        linked_type: task?.linked_type ?? '',
        linked_code: '',
        repeat_unit: task?.repeat_unit ?? '',
        repeat_interval: String(task?.repeat_interval ?? 1),
        repeat_until: task?.repeat_until ?? '',
    });
    const [dependsOn, setDependsOn] = useState<number[]>(task?.depends_on ?? []);
    const [saving, setSaving] = useState(false);
    const others = state.tasks.filter((item) => item.id !== task?.id);

    const field = (name: keyof typeof form) => ({
        value: form[name],
        onChange: (event: { target: { value: string } }) => setForm((current) => ({ ...current, [name]: event.target.value })),
    });

    const submit = async (event: FormEvent) => {
        event.preventDefault();
        setSaving(true);
        const data = Object.fromEntries(Object.entries(form).map(([key, value]) => [key, value === '' ? null : value]));
        const saved = await onSave({ ...data, progress: Number(form.progress), depends_on: dependsOn });
        setSaving(false);
        if (saved) onClose();
    };

    const select = (label: string, name: keyof typeof form, options: [string | number, string][], empty?: string) => (
        <label className="block text-sm">
            {label}
            <select className={INPUT} {...field(name)}>
                {empty !== undefined && <option value="">{empty}</option>}
                {options.map(([value, text]) => (
                    <option key={value} value={value}>
                        {text}
                    </option>
                ))}
            </select>
        </label>
    );

    return (
        <Overlay kind="drawer" label={task ? 'Modifica attività' : 'Nuova attività'} onClose={onClose}>
            <div className="space-y-4 overflow-y-auto p-5">
            <form onSubmit={submit}>
                <fieldset disabled={!state.canEdit} className="space-y-3">
                <h2 className="text-base font-semibold text-ink-900">{task ? 'Modifica attività' : 'Nuova attività'}</h2>
                <label className="block text-sm">
                    Titolo
                    <input data-autofocus required maxLength={200} className={INPUT} {...field('title')} />
                </label>
                <label className="block text-sm">
                    Descrizione
                    <textarea rows={3} maxLength={5000} className={INPUT} {...field('description')} />
                </label>
                <div className="grid grid-cols-2 gap-3">
                    {select('Stato', 'status', Object.entries(state.statuses))}
                    {select('Priorità', 'priority', Object.entries(state.priorities))}
                    {select('Assegnata a', 'assignee_id', state.users.map((user) => [user.id, user.name]), 'Nessuno')}
                    {select('Fase', 'milestone_id', state.milestones.map((item) => [item.id, item.name]), 'Nessuna')}
                    <label className="block text-sm">
                        Inizio
                        <input type="date" className={INPUT} {...field('start_date')} />
                    </label>
                    <label className="block text-sm">
                        Fine
                        <input type="date" className={INPUT} {...field('end_date')} />
                    </label>
                    <label className="block text-sm">
                        Ore stimate
                        <input type="number" step="0.25" min="0" className={INPUT} {...field('estimated_hours')} />
                        {task && task.logged_hours > 0 && <span className="mt-1 block text-xs text-ink-500">{task.logged_hours.toLocaleString('it-IT')} ore registrate</span>}
                    </label>
                    <label className="block text-sm">
                        Avanzamento %
                        <input type="number" min="0" max="100" className={INPUT} {...field('progress')} />
                    </label>
                </div>
                <div className="grid grid-cols-3 gap-3">
                    {select('Si ripete', 'repeat_unit', Object.entries(state.repeatUnits), 'Mai')}
                    {form.repeat_unit && (
                        <>
                            <label className="block text-sm">
                                Ogni
                                <input type="number" min="1" max="365" className={INPUT} {...field('repeat_interval')} />
                            </label>
                            <label className="block text-sm">
                                Fino al
                                <input type="date" className={INPUT} {...field('repeat_until')} />
                            </label>
                        </>
                    )}
                </div>
                {select('Sotto-attività di', 'parent_id', others.map((item) => [item.id, item.title]), 'Nessuna')}
                {others.length > 0 && (
                    <fieldset className="text-sm">
                        <legend>Comincia dopo</legend>
                        <div className="mt-1 max-h-32 space-y-1 overflow-y-auto rounded-lg border border-ink-200 p-2">
                            {others.map((item) => (
                                <label key={item.id} className="flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        checked={dependsOn.includes(item.id)}
                                        onChange={(event) =>
                                            setDependsOn((current) => (event.target.checked ? [...current, item.id] : current.filter((id) => id !== item.id)))
                                        }
                                    />
                                    {item.title}
                                </label>
                            ))}
                        </div>
                    </fieldset>
                )}
                {Object.keys(state.linkTypes).length > 0 && (
                    <div className="grid grid-cols-2 gap-3">
                        {select('Collegata a', 'linked_type', Object.entries(state.linkTypes), 'Niente')}
                        {form.linked_type && (
                            <label className="block text-sm">
                                Codice
                                <input className={INPUT} placeholder={task?.link?.title ?? 'WO-..., TK-...'} {...field('linked_code')} />
                            </label>
                        )}
                    </div>
                )}
                <div className="flex items-center justify-between pt-2">
                    <div className="flex gap-2">
                        <Button type="submit" variant="primary" disabled={saving}>
                            Salva
                        </Button>
                        <Button onClick={onClose}>Annulla</Button>
                    </div>
                    {task && (
                        <Button variant="ghost" onClick={onDelete}>
                            Elimina
                        </Button>
                    )}
                </div>
                </fieldset>
            </form>
            {task && <Comments task={task} onComment={onComment} />}
            </div>
        </Overlay>
    );
}
