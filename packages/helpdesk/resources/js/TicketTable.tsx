import { SLA_TEXT, formatMoment, nextSla } from './format';
import { PriorityMark } from './PriorityMark';
import type { HelpdeskConfig, ListPage, SortColumn } from './types';
import { Button, FOCUS, Skeleton } from './ui';

const TABLE = 'overflow-x-auto rounded-xl border border-ink-200 bg-white';

export interface Sort {
    column: SortColumn;
    direction: 'asc' | 'desc';
}

const COLUMNS: { label: string; sort?: SortColumn }[] = [
    { label: 'Ticket' },
    { label: 'Stato' },
    { label: 'Priorità', sort: 'priority' },
    { label: 'Assegnato a' },
    { label: 'Scadenza', sort: 'resolution_due_at' },
    { label: 'Aperto', sort: 'created_at' },
    { label: 'Aggiornato', sort: 'updated_at' },
];

interface Props {
    data: ListPage;
    config: HelpdeskConfig;
    sort: Sort;
    onSort: (sort: Sort) => void;
    onPage: (page: number) => void;
    onOpen: (id: number) => void;
}

export function TicketTable({ data, config, sort, onSort, onPage, onOpen }: Props) {
    return (
        <>
            <div className={TABLE}>
                <table className="w-full min-w-[900px] text-left text-sm">
                    <thead className="border-b border-ink-200 bg-ink-50 text-xs text-ink-600">
                        <tr>
                            {COLUMNS.map(({ label, sort: column }) => {
                                const active = column !== undefined && column === sort.column;

                                return (
                                    <th key={label} scope="col" aria-sort={active ? (sort.direction === 'desc' ? 'descending' : 'ascending') : undefined} className="px-3 py-2 font-semibold">
                                        {column ? (
                                            <button
                                                type="button"
                                                onClick={() => onSort({ column, direction: active && sort.direction === 'desc' ? 'asc' : 'desc' })}
                                                className={`${active ? 'text-ink-900' : 'hover:text-ink-900'} ${FOCUS}`}
                                            >
                                                {label}
                                                <span aria-hidden="true" className={`ml-1 inline-block ${active ? '' : 'invisible'}`}>
                                                    {sort.direction === 'desc' ? '▾' : '▴'}
                                                </span>
                                            </button>
                                        ) : (
                                            label
                                        )}
                                    </th>
                                );
                            })}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-ink-100">
                        {data.tickets.map((ticket) => {
                            const sla = nextSla(ticket);
                            const priority = config.priorities.find((item) => item.id === ticket.priority)!.name;

                            return (
                                <tr key={ticket.id} onClick={() => onOpen(ticket.id)} className="cursor-pointer hover:bg-brand-50">
                                    <td className="max-w-96 px-3 py-1.5">
                                        <button
                                            type="button"
                                            data-ticket={ticket.id}
                                            onClick={(event) => {
                                                event.stopPropagation();
                                                onOpen(ticket.id);
                                            }}
                                            className={`block max-w-full truncate font-semibold text-ink-900 ${FOCUS}`}
                                        >
                                            {ticket.title}
                                        </button>
                                        <span className="block truncate text-xs text-ink-600">
                                            <span className="tabular-nums">{ticket.number}</span> · {ticket.customer ?? 'Nessun cliente'}
                                        </span>
                                    </td>
                                    <td className="whitespace-nowrap px-3 py-1.5">{config.stages.find((stage) => stage.id === ticket.stage_id)?.name}</td>
                                    <td className="whitespace-nowrap px-3 py-1.5">
                                        <span className="flex items-center gap-1.5">
                                            <PriorityMark priority={ticket.priority} name={priority} />
                                            <span aria-hidden="true">{priority}</span>
                                        </span>
                                    </td>
                                    <td className={`whitespace-nowrap px-3 py-1.5 ${ticket.assignee ? '' : 'text-ink-500'}`}>{ticket.assignee?.name ?? 'Da assegnare'}</td>
                                    <td className={`whitespace-nowrap px-3 py-1.5 ${sla ? SLA_TEXT[sla.tone] : ''}`} title={sla?.label}>
                                        {sla?.text}
                                    </td>
                                    <td className="whitespace-nowrap px-3 py-1.5 tabular-nums text-ink-600">{formatMoment(ticket.created_at)}</td>
                                    <td className="whitespace-nowrap px-3 py-1.5 tabular-nums text-ink-600">{formatMoment(ticket.updated_at)}</td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
            {data.pages > 1 && (
                <nav aria-label="Pagine" className="mt-3 flex items-center justify-end gap-2 text-sm text-ink-600">
                    <span className="mr-2 tabular-nums">
                        Pagina {data.page} di {data.pages}
                    </span>
                    <Button disabled={data.page === 1} onClick={() => onPage(data.page - 1)}>
                        Precedente
                    </Button>
                    <Button disabled={data.page === data.pages} onClick={() => onPage(data.page + 1)}>
                        Successiva
                    </Button>
                </nav>
            )}
        </>
    );
}

export function TicketTableSkeleton() {
    return (
        <div className={`${TABLE} divide-y divide-ink-100`}>
            {Array.from({ length: 9 }, (_, row) => (
                <div key={row} className="grid grid-cols-[3fr_1fr_1fr_1fr_1fr] items-center gap-6 px-3 py-3">
                    {Array.from({ length: 5 }, (_, cell) => (
                        <Skeleton key={cell} className="h-4" />
                    ))}
                </div>
            ))}
        </div>
    );
}
