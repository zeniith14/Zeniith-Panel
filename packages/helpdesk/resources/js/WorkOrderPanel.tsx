import { useState, type FormEvent } from 'react';
import { ApiError, errorText, type Api } from './api';
import { PANEL_BOX } from './DetailsPanel';
import { Field } from './Field';
import { formatMoment } from './format';
import type { HelpdeskConfig, Ticket } from './types';
import { Button, FOCUS, Icon, INPUT } from './ui';

const STATUS: Record<string, string> = { scheduled: 'Pianificato', in_progress: 'In corso', completed: 'Completato', cancelled: 'Annullato' };

interface Props {
    api: Api;
    ticket: Ticket;
    config: HelpdeskConfig;
    run: (action: Promise<Ticket>) => Promise<void>;
    onSaved: (ticket: Ticket) => void;
}

export function WorkOrderPanel({ api, ticket, config, run, onSaved }: Props) {
    const [mode, setMode] = useState<'create' | 'link' | null>(null);
    const [error, setError] = useState<ApiError | null>(null);
    const [busy, setBusy] = useState(false);

    const submit = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data = Object.fromEntries([...new FormData(event.currentTarget)].filter(([, value]) => value !== '')) as Record<string, string>;
        setBusy(true);
        setError(null);
        try {
            onSaved(mode === 'link' ? await api.linkWorkOrder(ticket.id, data.code) : await api.createWorkOrder(ticket.id, data));
            setMode(null);
        } catch (cause) {
            setError(cause instanceof ApiError ? cause : new ApiError(errorText(cause)));
        } finally {
            setBusy(false);
        }
    };

    const open = (next: typeof mode) => {
        setError(null);
        setMode(next);
    };
    const errorOf = (name: string) => error?.fields[name]?.[0];

    return (
        <section aria-label="Ordini di lavoro" className={PANEL_BOX}>
            <div className="flex items-center justify-between gap-3">
                <h2 className="text-sm font-semibold text-ink-900">Ordini di lavoro</h2>
                {mode === null && config.can.update && (
                    <span className="flex gap-3 text-xs font-medium text-brand-600">
                        <button type="button" onClick={() => open('link')} className={`hover:underline ${FOCUS}`}>
                            Collega
                        </button>
                        {config.can.workOrders && (
                            <button type="button" onClick={() => open('create')} className={`hover:underline ${FOCUS}`}>
                                Crea
                            </button>
                        )}
                    </span>
                )}
            </div>
            {ticket.work_orders.length === 0 && mode === null && <p className="mt-1 text-xs text-ink-600">Nessun intervento collegato.</p>}
            <ul className="mt-1 divide-y divide-ink-100">
                {ticket.work_orders.map((order) => (
                    <li key={order.id} className="flex items-start gap-2 py-2 text-sm">
                        <div className="min-w-0 flex-1">
                            {order.url ? (
                                <a href={order.url} className={`block truncate font-medium text-brand-600 hover:underline ${FOCUS}`}>
                                    {order.title}
                                </a>
                            ) : (
                                <span className="block truncate font-medium text-ink-900">{order.title}</span>
                            )}
                            <p className="text-xs text-ink-600">
                                {order.code}, {STATUS[order.status] ?? order.status}, {formatMoment(order.scheduled_start)}
                                {order.technician && `, ${order.technician}`}
                            </p>
                        </div>
                        {config.can.update && (
                            <button
                                type="button"
                                aria-label={`Scollega ${order.code}`}
                                onClick={() => void run(api.unlinkWorkOrder(ticket.id, order.id))}
                                className={`rounded text-ink-400 hover:text-critical-600 ${FOCUS}`}
                            >
                                <Icon name="x" className="h-3.5 w-3.5" />
                            </button>
                        )}
                    </li>
                ))}
            </ul>
            {mode && (
                <form onSubmit={submit} className="mt-2 grid grid-cols-2 gap-2.5">
                    {mode === 'link' ? (
                        <Field wide label="Codice dell’ordine" error={errorOf('code')}>
                            <input name="code" required maxLength={30} autoFocus className={INPUT} />
                        </Field>
                    ) : (
                        <>
                            <Field wide label="Titolo" error={errorOf('title')}>
                                <input name="title" required maxLength={255} autoFocus defaultValue={ticket.title} className={INPUT} />
                            </Field>
                            <Field wide label="Inizio" error={errorOf('scheduled_start')}>
                                <input name="scheduled_start" type="datetime-local" required className={INPUT} />
                            </Field>
                            <Field wide label="Fine" error={errorOf('scheduled_end')}>
                                <input name="scheduled_end" type="datetime-local" required className={INPUT} />
                            </Field>
                            <Field wide label="Tecnico">
                                <select name="technician_id" defaultValue="" className={INPUT}>
                                    <option value="">Da assegnare</option>
                                    {config.users.map((user) => (
                                        <option key={user.id} value={user.id}>
                                            {user.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                        </>
                    )}
                    <div className="col-span-2 flex items-center justify-end gap-2">
                        {error && (!Object.keys(error.fields).length || errorOf('customer_site_id')) && (
                            <p role="alert" className="mr-auto text-xs text-critical-600">
                                {errorOf('customer_site_id') ?? error.message}
                            </p>
                        )}
                        <Button variant="ghost" onClick={() => open(null)}>
                            Annulla
                        </Button>
                        <Button type="submit" variant="primary" disabled={busy}>
                            {mode === 'link' ? 'Collega' : 'Crea ordine'}
                        </Button>
                    </div>
                </form>
            )}
        </section>
    );
}
