import { useState, type FormEvent } from 'react';
import { errorText, type Api } from './api';
import { PANEL_BOX } from './DetailsPanel';
import { Field } from './Field';
import { formatDay, isPastDay } from './format';
import type { HelpdeskConfig, Ticket } from './types';
import { Button, FOCUS, Icon, INPUT } from './ui';

interface Props {
    api: Api;
    ticket: Ticket;
    config: HelpdeskConfig;
    /** Esegue una scrittura, aggiorna il ticket e segnala gli errori. */
    run: (action: Promise<Ticket>) => Promise<void>;
    onSaved: (ticket: Ticket) => void;
}

/** Domani, in ora locale. */
const tomorrow = (): string => {
    const date = new Date();
    date.setDate(date.getDate() + 1);

    return [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
};

export function ActivityPanel({ api, ticket, config, run, onSaved }: Props) {
    const [adding, setAdding] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const open = ticket.activities.filter((activity) => !activity.completed_at);

    const submit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data = Object.fromEntries([...new FormData(event.currentTarget)].filter(([, value]) => value !== ''));
        setBusy(true);
        setError(null);
        try {
            onSaved(await api.addActivity(ticket.id, data));
            setAdding(false);
        } catch (cause) {
            setError(errorText(cause));
        } finally {
            setBusy(false);
        }
    };

    return (
        <section aria-label="Attività" className={PANEL_BOX}>
            <div className="flex items-center justify-between">
                <h2 className="text-sm font-semibold text-ink-900">Attività</h2>
                {config.can.update && !adding && (
                    <button type="button" onClick={() => setAdding(true)} className={`text-xs font-medium text-brand-600 hover:underline ${FOCUS}`}>
                        Pianifica
                    </button>
                )}
            </div>
            {open.length === 0 && !adding && <p className="mt-1 text-xs text-ink-600">Niente di pianificato.</p>}
            <ul className="mt-1 divide-y divide-ink-100">
                {open.map((activity) => (
                    <li key={activity.id} className="flex items-start gap-2 py-2 text-sm">
                        {config.can.update && (
                            <button
                                type="button"
                                aria-label={`Segna come fatta: ${activity.summary}`}
                                onClick={() => void run(api.completeActivity(ticket.id, activity.id))}
                                className={`mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded border border-ink-400 text-transparent hover:border-success-600 hover:text-success-600 ${FOCUS}`}
                            >
                                <Icon name="check" className="h-3 w-3" />
                            </button>
                        )}
                        <div className="min-w-0 flex-1">
                            <p className="break-words text-ink-900">{activity.summary}</p>
                            <p className="text-xs text-ink-600">
                                {config.activityTypes.find((type) => type.id === activity.type)?.name},{' '}
                                <span className={isPastDay(activity.due_date) ? 'font-medium text-critical-600' : ''}>{formatDay(activity.due_date)}</span>
                                {activity.assigned_to && `, ${activity.assigned_to}`}
                            </p>
                        </div>
                        {config.can.update && (
                            <button
                                type="button"
                                aria-label={`Elimina: ${activity.summary}`}
                                onClick={() => void run(api.removeActivity(ticket.id, activity.id))}
                                className={`rounded text-ink-400 hover:text-critical-600 ${FOCUS}`}
                            >
                                <Icon name="x" className="h-3.5 w-3.5" />
                            </button>
                        )}
                    </li>
                ))}
            </ul>
            {adding && (
                <form onSubmit={submit} className="mt-2 grid grid-cols-2 gap-2.5">
                    <Field wide label="Cosa fare">
                        <input name="summary" required maxLength={255} autoFocus className={INPUT} />
                    </Field>
                    <Field label="Tipo">
                        <select name="type" className={INPUT}>
                            {config.activityTypes.map((type) => (
                                <option key={type.id} value={type.id}>
                                    {type.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label="Entro">
                        <input name="due_date" type="date" required defaultValue={tomorrow()} className={INPUT} />
                    </Field>
                    <Field wide label="Chi se ne occupa">
                        <select name="assigned_to_id" defaultValue={ticket.assignee?.id ?? config.userId} className={INPUT}>
                            {config.users.map((user) => (
                                <option key={user.id} value={user.id}>
                                    {user.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <div className="col-span-2 flex items-center justify-end gap-2">
                        {error && (
                            <p role="alert" className="mr-auto text-xs text-critical-600">
                                {error}
                            </p>
                        )}
                        <Button variant="ghost" onClick={() => setAdding(false)}>
                            Annulla
                        </Button>
                        <Button type="submit" variant="primary" disabled={busy}>
                            Pianifica
                        </Button>
                    </div>
                </form>
            )}
        </section>
    );
}
