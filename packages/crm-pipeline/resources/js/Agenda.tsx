import { useEffect, useState } from 'react';
import { ApiError, type Api } from './api';
import { dueState, formatDue } from '../../../../resources/js/shared/dates';
import type { AgendaItem, Lead } from './types';
import { Button, FOCUS } from './ui';

const STYLE = { overdue: 'text-critical-600', today: 'text-warning-600', planned: 'text-ink-600' };

interface Props {
    api: Api;
    /** I lead che passano i filtri della pagina. */
    leads: Lead[];
    userId: number;
    types: Record<string, string>;
    onOpen: (id: number) => void;
}

/** Chi richiamare: tutte le cose da fare aperte, dalla più urgente. */
export function Agenda({ api, leads, userId, types, onOpen }: Props) {
    const [items, setItems] = useState<AgendaItem[] | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [onlyMine, setOnlyMine] = useState(true);

    const load = () => {
        setError(null);
        api.agenda()
            .then(setItems)
            .catch((cause: ApiError) => setError(cause.message));
    };
    // Si ricarica quando cambia un lead (per esempio dopo aver chiuso un'attività).
    useEffect(load, [api, leads]);

    if (error) {
        return (
            <div role="alert" className="rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">
                <p className="mb-2">{error}</p>
                <Button onClick={load}>Riprova</Button>
            </div>
        );
    }
    if (items === null) return <div className="h-40 animate-pulse rounded-xl bg-ink-100 motion-reduce:animate-none" aria-busy="true" />;

    const visibleIds = new Set(leads.map((lead) => lead.id));
    const shown = items.filter((item) => visibleIds.has(item.lead.id) && (!onlyMine || item.assigned_to?.id === userId));

    return (
        <div>
            <label className="mb-2 flex items-center gap-1.5 text-sm text-ink-700">
                <input type="checkbox" checked={onlyMine} onChange={(event) => setOnlyMine(event.target.checked)} /> Solo le mie
            </label>
            {shown.length === 0 ? (
                <p className="rounded-xl border border-ink-200 bg-white px-4 py-8 text-center text-sm text-ink-600">Niente da fare.</p>
            ) : (
                <ul className="divide-y divide-ink-100 rounded-xl border border-ink-200 bg-white px-4 text-sm">
                    {shown.map((item) => (
                        <li key={item.id} className="flex flex-wrap items-center gap-x-4 gap-y-1 py-2">
                            <span className={`w-28 shrink-0 font-medium ${STYLE[dueState(item.due_date)]}`}>{formatDue(item.due_date)}</span>
                            <button type="button" onClick={() => onOpen(item.lead.id)} className={`font-semibold text-brand-600 hover:underline ${FOCUS}`}>
                                {item.lead.company_name}
                            </button>
                            <span className="min-w-0 flex-1 text-ink-700">
                                {types[item.type] ?? item.type}: {item.summary}
                            </span>
                            {item.assigned_to && <span className="text-ink-500">{item.assigned_to.name}</span>}
                            {item.lead.phone && (
                                <a href={`tel:${item.lead.phone}`} className={`text-brand-600 hover:underline ${FOCUS}`}>
                                    {item.lead.phone}
                                </a>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
