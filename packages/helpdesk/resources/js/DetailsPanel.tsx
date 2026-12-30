import { useEffect, useState, type ReactNode } from 'react';
import type { Api } from './api';
import { CustomerPicker } from './CustomerPicker';
import { Field, SavedInput } from './Field';
import { SLA_TEXT, formatMinutes, slaState } from './format';
import type { CustomerMatch, HelpdeskConfig, Option, SlaTarget, Ticket } from './types';
import { FOCUS, INPUT } from './ui';

export const PANEL_BOX = 'rounded-xl border border-ink-200 bg-white px-4 py-3';

interface Props {
    api: Api;
    ticket: Ticket;
    config: HelpdeskConfig;
    onChange: (changes: object) => void;
}

/** Ogni campo si salva da solo appena cambia. */
export function DetailsPanel({ api, ticket, config, onChange }: Props) {
    const [customer, setCustomer] = useState<CustomerMatch | null>(null);
    const readOnly = !config.can.update;

    // Sedi e servizi tra cui scegliere arrivano con il cliente.
    useEffect(() => {
        if (readOnly || ticket.customer_id === null) return setCustomer(null);
        let current = true;
        api.customers({ id: ticket.customer_id }).then(([found]) => current && setCustomer(found ?? null), () => undefined);

        return () => {
            current = false;
        };
    }, [api, readOnly, ticket.customer_id]);

    const select = (label: string, name: string, value: string | number | null, options: Option<string | number>[], empty?: string): ReactNode => (
        <Field label={label}>
            <select
                value={value ?? ''}
                disabled={readOnly}
                onChange={(event) => {
                    const chosen = options.find((option) => String(option.id) === event.target.value);
                    onChange({ [name]: chosen?.id ?? null });
                }}
                className={INPUT}
            >
                {empty !== undefined && <option value="">{empty}</option>}
                {options.map((option) => (
                    <option key={option.id} value={option.id}>
                        {option.name}
                    </option>
                ))}
            </select>
        </Field>
    );

    const team = config.teams.find((item) => item.id === ticket.team_id);
    const teams = config.teams.filter((item) => item.active || item.id === ticket.team_id);
    // I colleghi del team stanno in cima, gli altri restano raggiungibili.
    const users = [...config.users].sort((a, b) => Number(team?.members.includes(b.id) ?? false) - Number(team?.members.includes(a.id) ?? false));

    // Finché l'elenco non è arrivato si mostra almeno il valore attuale.
    const sites: Option[] = customer?.sites ?? (ticket.customer_site_id ? [{ id: ticket.customer_site_id, name: ticket.site ?? '' }] : []);
    const services: Option[] =
        customer?.sites.find((site) => site.id === ticket.customer_site_id)?.services ?? (ticket.site_assignment_id ? [{ id: ticket.site_assignment_id, name: ticket.service ?? '' }] : []);

    return (
        <>
            <section aria-label="Lavorazione" className={PANEL_BOX}>
                <dl className="mb-3 space-y-1 border-b border-ink-100 pb-3 text-sm">
                    <SlaRow label="Prima risposta" target={ticket.sla.first_response} />
                    <SlaRow label="Risoluzione" target={ticket.sla.resolution} />
                    {ticket.logged_minutes > 0 && (
                        <div className="flex justify-between gap-2">
                            <dt className="text-ink-600">Tempo lavorato</dt>
                            <dd className="tabular-nums">{formatMinutes(ticket.logged_minutes)}</dd>
                        </div>
                    )}
                </dl>
                <div className="grid grid-cols-2 gap-2.5">
                    {select('Stato', 'stage_id', ticket.stage_id, config.stages)}
                    {select('Priorità', 'priority', ticket.priority, config.priorities)}
                    {select('Team', 'team_id', ticket.team_id, teams, ticket.team_id === null ? 'Nessuno' : undefined)}
                    <div>
                        {select('Assegnato a', 'assignee_id', ticket.assignee?.id ?? null, users, 'Da assegnare')}
                        {!readOnly && ticket.assignee?.id !== config.userId && (
                            <button type="button" onClick={() => onChange({ assignee_id: config.userId })} className={`mt-1 text-xs font-medium text-brand-600 hover:underline ${FOCUS}`}>
                                Assegna a me
                            </button>
                        )}
                    </div>
                    {select('Tipologia', 'type_id', ticket.type_id, config.types, 'Non indicata')}
                    {select('Intervento', 'intervention_mode', ticket.intervention_mode, config.interventionModes, 'Da decidere')}
                </div>
            </section>

            <section aria-label="Cliente" className={PANEL_BOX}>
                <div className="mb-1 flex items-baseline justify-between text-xs">
                    <span className="font-medium text-ink-600">Cliente</span>
                    {ticket.customer_url && (
                        <a href={ticket.customer_url} className={`font-medium text-brand-600 hover:underline ${FOCUS}`}>
                            Apri scheda
                        </a>
                    )}
                </div>
                {readOnly ? (
                    <p className="text-sm">{ticket.customer ?? 'Nessun cliente'}</p>
                ) : (
                    <CustomerPicker
                        api={api}
                        label="Cliente"
                        value={ticket.customer_id === null ? null : { id: ticket.customer_id, name: ticket.customer ?? '' }}
                        onChange={(found) =>
                            onChange({
                                customer_id: found?.id ?? null,
                                ...(found && !ticket.contact_email ? { contact_email: found.email } : {}),
                                ...(found && !ticket.contact_phone ? { contact_phone: found.phone } : {}),
                            })
                        }
                    />
                )}
                <div className="mt-2.5 space-y-2.5">
                    {ticket.portal_url && (
                        <a href={ticket.portal_url} target="_blank" rel="noreferrer" className={`block text-xs font-medium text-brand-600 hover:underline ${FOCUS}`}>
                            Pagina che vede il cliente
                        </a>
                    )}
                    {ticket.customer_id !== null && select('Sede', 'customer_site_id', ticket.customer_site_id, sites, 'Non indicata')}
                    {ticket.customer_site_id !== null && select('Servizio', 'site_assignment_id', ticket.site_assignment_id, services, 'Non indicato')}
                    {ticket.contracts.length > 0 && (
                        <div className="text-xs">
                            <p className="mb-1 font-medium text-ink-600">Contratti</p>
                            <ul className="space-y-0.5">
                                {ticket.contracts.map((contract) => (
                                    <li key={contract.url}>
                                        <a href={contract.url} className={`text-sm text-brand-600 hover:underline ${FOCUS}`}>
                                            {contract.title}
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                    {ticket.related.length > 0 && (
                        <div className="text-xs">
                            <p className="mb-1 font-medium text-ink-600">Collegati</p>
                            <ul className="space-y-0.5">
                                {ticket.related.map((item) => (
                                    <li key={item.title}>
                                        <a href={item.url} className={`text-sm text-brand-600 hover:underline ${FOCUS}`}>
                                            {item.title}
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                    {(
                        [
                            ['Referente', 'contact_name', 'text'],
                            ['Email', 'contact_email', 'email'],
                            ['Telefono', 'contact_phone', 'tel'],
                        ] as const
                    ).map(([label, name, type]) => (
                        <Field key={name} label={label}>
                            <SavedInput type={type} disabled={readOnly} value={ticket[name] ?? ''} onSave={(value) => onChange({ [name]: value || null })} />
                        </Field>
                    ))}
                </div>
            </section>
        </>
    );
}

function SlaRow({ label, target }: { label: string; target: SlaTarget | null }) {
    const state = slaState(target);
    if (!state) return null;

    return (
        <div className="flex justify-between gap-2">
            <dt className="text-ink-600">{label}</dt>
            <dd className={SLA_TEXT[state.tone]}>{state.text}</dd>
        </div>
    );
}
