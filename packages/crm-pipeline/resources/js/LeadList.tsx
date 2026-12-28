import { useMemo, useState } from 'react';
import { daysInStage, formatDay, formatDays, formatEuro, isOverdue, isStale } from './format';
import { STAGES, STAGE_FILL, STAGE_LABEL, isOpen, type Lead } from './types';
import { FOCUS, Skeleton } from './ui';

const COLUMNS = {
    company_name: { label: 'Azienda', value: (lead: Lead) => lead.company_name.toLowerCase() },
    stage: { label: 'Stadio', value: (lead: Lead) => STAGES.indexOf(lead.stage) },
    estimated_value: { label: 'Valore', value: (lead: Lead) => lead.estimated_value },
    expected_close_date: { label: 'Chiusura prevista', value: (lead: Lead) => lead.expected_close_date },
    age: { label: 'Nello stadio', value: (lead: Lead) => daysInStage(lead) },
    owner: { label: 'Responsabile', value: (lead: Lead) => lead.owner?.name.toLowerCase() ?? null },
};

type Column = keyof typeof COLUMNS;

const TABLE = 'overflow-x-auto rounded-xl border border-ink-200 bg-white';

export function LeadList({ leads, onOpen }: { leads: Lead[]; onOpen: (id: number) => void }) {
    const [sort, setSort] = useState<{ column: Column; descending: boolean }>({ column: 'stage', descending: false });

    const rows = useMemo(() => {
        const { value } = COLUMNS[sort.column];

        return [...leads].sort((a, b) => {
            const left = value(a);
            const right = value(b);
            // I valori mancanti stanno sempre in fondo, in entrambi i versi.
            if (left === null || right === null) return Number(left === null) - Number(right === null);
            const order = typeof left === 'string' ? left.localeCompare(right as string, 'it') : left - (right as number);

            return sort.descending ? -order : order;
        });
    }, [leads, sort]);

    return (
        <div className={TABLE}>
            <table className="w-full min-w-[820px] text-left text-sm">
                <thead className="border-b border-ink-200 bg-ink-50 text-xs text-ink-600">
                    <tr>
                        {(Object.keys(COLUMNS) as Column[]).map((column) => {
                            const active = sort.column === column;

                            return (
                                <th
                                    key={column}
                                    scope="col"
                                    aria-sort={active ? (sort.descending ? 'descending' : 'ascending') : undefined}
                                    className={`px-3 py-2 font-semibold ${column === 'estimated_value' ? 'text-right' : ''}`}
                                >
                                    <button
                                        type="button"
                                        onClick={() => setSort({ column, descending: active && !sort.descending })}
                                        className={`${active ? 'text-ink-900' : 'hover:text-ink-900'} ${FOCUS}`}
                                    >
                                        {COLUMNS[column].label}
                                        <span aria-hidden="true" className={`ml-1 inline-block ${active ? '' : 'invisible'}`}>
                                            {sort.descending ? '▾' : '▴'}
                                        </span>
                                    </button>
                                </th>
                            );
                        })}
                    </tr>
                </thead>
                <tbody className="divide-y divide-ink-100">
                    {rows.map((lead) => (
                        <tr key={lead.id} onClick={() => onOpen(lead.id)} className="cursor-pointer hover:bg-brand-50">
                            <td className="max-w-72 px-3 py-1.5">
                                <button
                                    type="button"
                                    data-lead={lead.id}
                                    onClick={(event) => {
                                        event.stopPropagation();
                                        onOpen(lead.id);
                                    }}
                                    className={`block max-w-full truncate font-semibold text-ink-900 ${FOCUS}`}
                                >
                                    {lead.company_name}
                                </button>
                                <span className="block truncate text-xs text-ink-600">{lead.contact_name ?? lead.phone ?? lead.email}</span>
                            </td>
                            <td className="whitespace-nowrap px-3 py-1.5">
                                <span aria-hidden="true" className={`mr-2 inline-block h-2 w-2 rounded-full ${STAGE_FILL[lead.stage]}`} />
                                {STAGE_LABEL[lead.stage]}
                            </td>
                            <td className="px-3 py-1.5 text-right tabular-nums">
                                {lead.estimated_value !== null && formatEuro(lead.estimated_value)}
                            </td>
                            <td className={`whitespace-nowrap px-3 py-1.5 ${isOverdue(lead) ? 'font-medium text-critical-600' : ''}`}>
                                {lead.expected_close_date && formatDay(lead.expected_close_date)}
                                {isOverdue(lead) && ', scaduta'}
                            </td>
                            <td className={`whitespace-nowrap px-3 py-1.5 ${isStale(lead) ? 'font-medium text-warning-600' : 'text-ink-600'}`}>
                                {isOpen(lead) && formatDays(daysInStage(lead))}
                            </td>
                            <td className="whitespace-nowrap px-3 py-1.5 text-ink-600">{lead.owner?.name}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export function LeadListSkeleton() {
    return (
        <div className={`${TABLE} divide-y divide-ink-100`}>
            {Array.from({ length: 9 }, (_, row) => (
                <div key={row} className="grid grid-cols-[2fr_1fr_1fr_1fr_1fr] items-center gap-6 px-3 py-3">
                    <Skeleton className="h-4 w-3/4" />
                    <Skeleton className="h-3.5" />
                    <Skeleton className="h-3.5" />
                    <Skeleton className="h-3.5" />
                    <Skeleton className="h-3.5" />
                </div>
            ))}
        </div>
    );
}
