import { useEffect, useState, type FormEvent } from 'react';
import { ApiError, errorText, type Api } from './api';
import { CustomerPicker } from './CustomerPicker';
import { Field } from './Field';
import type { CustomerMatch, HelpdeskConfig, Ticket } from './types';
import { Button, INPUT } from './ui';

const EMPTY = {
    title: '',
    description: '',
    customer_site_id: '',
    site_assignment_id: '',
    contact_name: '',
    contact_email: '',
    contact_phone: '',
    team_id: '',
    assignee_id: '',
    type_id: '',
    priority: 'medium',
    channel: 'phone',
};

interface Props {
    api: Api;
    config: HelpdeskConfig;
    onCreated: (ticket: Ticket) => void;
    onDirtyChange: (dirty: boolean) => void;
    onCancel: () => void;
}

export function TicketForm({ api, config, onCreated, onDirtyChange, onCancel }: Props) {
    const teams = config.teams.filter((team) => team.active);
    const [input, setInput] = useState(() => ({ ...EMPTY, team_id: String(teams[0]?.id ?? '') }));
    const [customer, setCustomer] = useState<CustomerMatch | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<ApiError | null>(null);

    const dirty = customer !== null || input.title !== '' || input.description !== '';
    useEffect(() => onDirtyChange(dirty), [dirty, onDirtyChange]);

    // Arrivando dalla scheda di un cliente il modulo parte già compilato.
    useEffect(() => {
        if (config.filterCustomer) api.customers({ id: config.filterCustomer.id }).then(([found]) => found && chooseCustomer(found), () => undefined);
    }, []);

    const chooseCustomer = (found: CustomerMatch | null) => {
        setCustomer(found);
        setInput((current) => ({
            ...current,
            customer_site_id: found?.sites.length === 1 ? String(found.sites[0].id) : '',
            site_assignment_id: '',
            contact_email: found?.email ?? '',
            contact_phone: found?.phone ?? '',
        }));
    };

    const site = customer?.sites.find((item) => String(item.id) === input.customer_site_id);

    const bind = (name: keyof typeof EMPTY) => ({
        name,
        value: input[name],
        onChange: (event: { target: { value: string } }) =>
            setInput((current) => ({ ...current, [name]: event.target.value, ...(name === 'customer_site_id' ? { site_assignment_id: '' } : {}) })),
        className: INPUT,
    });
    const errorOf = (name: string) => error?.fields[name]?.[0];

    const submit = async (event: FormEvent) => {
        event.preventDefault();
        setBusy(true);
        setError(null);
        try {
            const filled = Object.fromEntries(Object.entries(input).filter(([, value]) => value.trim() !== ''));
            onCreated(await api.create({ ...filled, customer_id: customer?.id ?? null }));
        } catch (cause) {
            setError(cause instanceof ApiError ? cause : new ApiError(errorText(cause)));
            setBusy(false);
        }
    };

    return (
        <form onSubmit={submit} className="flex min-h-0 flex-1 flex-col">
            <fieldset disabled={busy} className="grid min-h-0 flex-1 grid-cols-2 content-start gap-3 overflow-y-auto px-5 py-4">
                <Field wide label="Titolo (obbligatorio)" error={errorOf('title')}>
                    <input {...bind('title')} required maxLength={255} data-autofocus />
                </Field>
                <Field wide label="Descrizione" error={errorOf('description')}>
                    <textarea {...bind('description')} rows={4} maxLength={20000} />
                </Field>
                <div className="col-span-2">
                    <span className="mb-1 block text-xs font-medium text-ink-600">Cliente</span>
                    <CustomerPicker api={api} label="Cliente" value={customer} onChange={chooseCustomer} />
                </div>
                {customer && customer.sites.length > 0 && (
                    <Field wide={!site?.services.length} label="Sede" error={errorOf('customer_site_id')}>
                        <select {...bind('customer_site_id')}>
                            <option value="">Non indicata</option>
                            {customer.sites.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                )}
                {site && site.services.length > 0 && (
                    <Field label="Servizio" error={errorOf('site_assignment_id')}>
                        <select {...bind('site_assignment_id')}>
                            <option value="">Non indicato</option>
                            {site.services.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                )}
                <Field label="Referente" error={errorOf('contact_name')}>
                    <input {...bind('contact_name')} maxLength={255} />
                </Field>
                <Field label="Telefono" error={errorOf('contact_phone')}>
                    <input {...bind('contact_phone')} type="tel" maxLength={60} />
                </Field>
                <Field label="Email per le risposte" error={errorOf('contact_email')}>
                    <input {...bind('contact_email')} type="email" maxLength={255} />
                </Field>
                <Field label="Arrivato da">
                    <select {...bind('channel')}>
                        <option value="phone">Telefono</option>
                        <option value="email">Email</option>
                        <option value="panel">Aperto da noi</option>
                    </select>
                </Field>
                <Field label="Priorità">
                    <select {...bind('priority')}>
                        {config.priorities.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label="Tipologia">
                    <select {...bind('type_id')}>
                        <option value="">Non indicata</option>
                        {config.types.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label="Team">
                    <select {...bind('team_id')}>
                        {teams.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field label="Assegnato a">
                    <select {...bind('assignee_id')}>
                        <option value="">Secondo le regole del team</option>
                        {config.users.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </select>
                </Field>
            </fieldset>
            <div className="flex items-center justify-end gap-2 border-t border-ink-100 px-5 py-3">
                {error && (
                    <p role="alert" className="mr-auto text-xs text-critical-600">
                        {Object.keys(error.fields).length ? 'Controlla i campi segnalati.' : error.message}
                    </p>
                )}
                <Button variant="ghost" onClick={onCancel}>
                    Annulla
                </Button>
                <Button type="submit" variant="primary" disabled={busy || !input.title.trim()}>
                    {busy ? 'Apertura…' : 'Apri ticket'}
                </Button>
            </div>
        </form>
    );
}
