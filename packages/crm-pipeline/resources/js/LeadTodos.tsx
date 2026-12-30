import { useCallback, useEffect, useState, type FormEvent } from 'react';
import { ActivityList, type Activity as Todo } from '../../../../resources/js/shared/ActivityList';
import { addDays } from '../../../../resources/js/shared/dates';
import { ApiError, type Api } from './api';
import type { Lead, PipelineConfig } from './types';
import { Button, INPUT, Skeleton } from './ui';

interface Props {
    lead: Lead;
    config: PipelineConfig;
    api: Api;
    onLeadChange: (lead: Lead) => void;
    onDirtyChange: (dirty: boolean) => void;
}

/** Cose da fare sul lead, con scadenza: chi richiamare e quando. */
export function LeadTodos({ lead, config, api, onLeadChange, onDirtyChange }: Props) {
    const canWrite = config.can.edit;
    const empty = () => ({ type: 'call', summary: '', due_date: addDays(1), assigned_to_id: String(lead.owner?.id ?? config.userId) });
    const [items, setItems] = useState<Todo[] | null>(null);
    const [form, setForm] = useState(empty);
    const [editing, setEditing] = useState<number | undefined>();
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => onDirtyChange(form.summary.trim() !== ''), [form.summary, onDirtyChange]);

    const run = useCallback(
        async (request: () => ReturnType<Api['todos']>): Promise<boolean> => {
            setBusy(true);
            setError(null);
            try {
                const response = await request();
                setItems(response.todos);
                onLeadChange(response.lead);

                return true;
            } catch (cause) {
                setError((cause as ApiError).message);

                return false;
            } finally {
                setBusy(false);
            }
        },
        [onLeadChange],
    );

    useEffect(() => void run(() => api.todos(lead.id)), [api, lead.id, run]);

    const reset = () => {
        setEditing(undefined);
        setForm(empty());
    };

    const submit = async (event: FormEvent) => {
        event.preventDefault();
        const input = { ...form, summary: form.summary.trim(), assigned_to_id: Number(form.assigned_to_id) || null };
        if (await run(() => api.saveTodo(lead.id, input, editing))) reset();
    };

    const field = (name: keyof ReturnType<typeof empty>) => ({
        value: form[name],
        onChange: (event: { target: { value: string } }) => setForm((current) => ({ ...current, [name]: event.target.value })),
        className: INPUT,
    });

    return (
        <div className="px-5 py-3">
            {canWrite && (
                <form onSubmit={submit} className="mb-3 grid grid-cols-2 gap-2 border-b border-ink-100 pb-3">
                    <label className="col-span-2 text-xs font-medium text-ink-600">
                        Cosa c'è da fare
                        <input type="text" required maxLength={255} {...field('summary')} />
                    </label>
                    <label className="text-xs font-medium text-ink-600">
                        Tipo
                        <select {...field('type')}>
                            {Object.entries(config.activityTypes).map(([key, label]) => (
                                <option key={key} value={key}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="text-xs font-medium text-ink-600">
                        Entro il
                        <input type="date" required {...field('due_date')} />
                    </label>
                    {config.owners.length > 1 && (
                        <label className="col-span-2 text-xs font-medium text-ink-600">
                            Chi la fa
                            <select {...field('assigned_to_id')}>
                                {config.owners.map((owner) => (
                                    <option key={owner.id} value={owner.id}>
                                        {owner.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                    <div className="col-span-2 flex justify-end gap-2">
                        {editing !== undefined && (
                            <Button variant="ghost" onClick={reset}>
                                Annulla
                            </Button>
                        )}
                        <Button type="submit" variant="primary" disabled={busy || !form.summary.trim()}>
                            {editing === undefined ? 'Aggiungi' : 'Salva'}
                        </Button>
                    </div>
                </form>
            )}
            {error && (
                <p role="alert" className="mb-2 text-sm text-critical-600">
                    {error}
                </p>
            )}
            {items === null ? (
                !error && <Skeleton className="h-10 w-full" />
            ) : items.length === 0 ? (
                <p className="text-sm text-ink-600">Niente in programma. Segna qui la prossima chiamata o il prossimo appuntamento.</p>
            ) : (
                <ActivityList
                    items={items}
                    types={config.activityTypes}
                    canWrite={canWrite}
                    onComplete={(todo) => void run(() => api.completeTodo(lead.id, todo.id))}
                    onEdit={(todo) => {
                        setEditing(todo.id);
                        setForm({ type: todo.type, summary: todo.summary, due_date: todo.due_date, assigned_to_id: String(todo.assigned_to?.id ?? '') });
                    }}
                    onDelete={(todo) => void run(() => api.removeTodo(lead.id, todo.id))}
                />
            )}
        </div>
    );
}
