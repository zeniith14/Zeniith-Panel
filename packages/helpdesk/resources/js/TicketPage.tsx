import { useCallback, useEffect, useRef, useState } from 'react';
import { ActivityPanel } from './ActivityPanel';
import { AiSummary } from './AiSummary';
import { errorText, type Api } from './api';
import { Composer } from './Composer';
import { Conversation } from './Conversation';
import { DetailsPanel } from './DetailsPanel';
import { SavedInput } from './Field';
import { PriorityMark } from './PriorityMark';
import type { HelpdeskConfig, Ticket } from './types';
import { useRefresh } from './useRefresh';
import { Button, FOCUS, Icon, Skeleton } from './ui';
import { WorkOrderPanel } from './WorkOrderPanel';

interface Props {
    api: Api;
    id: number;
    config: HelpdeskConfig;
    onBack: () => void;
    notify: (text: string, error?: boolean) => void;
}

/** Conversazione a sinistra, dati del ticket a destra. */
export function TicketPage({ api, id, config, onBack, notify }: Props) {
    const [ticket, setTicket] = useState<Ticket | null>(null);
    const [error, setError] = useState<string | null>(null);
    const heading = useRef<HTMLDivElement>(null);
    // Scarta la risposta di un aggiornamento periodico partito prima di un salvataggio.
    const revision = useRef(0);

    const save = useCallback((updated: Ticket) => {
        revision.current++;
        setTicket(updated);
    }, []);

    const load = useCallback(async () => {
        const started = revision.current;
        try {
            const loaded = await api.ticket(id);
            if (started !== revision.current) return;
            setTicket(loaded);
            setError(null);
        } catch (cause) {
            setError(errorText(cause));
        }
    }, [api, id]);

    useEffect(() => void load(), [load]);
    useRefresh(load);

    const loaded = ticket !== null;
    useEffect(() => {
        if (loaded) heading.current?.focus({ preventScroll: true });
    }, [loaded]);

    const run = useCallback(
        async (action: Promise<Ticket>) => {
            revision.current++;
            try {
                save(await action);
            } catch (cause) {
                notify(errorText(cause), true);
                void load();
            }
        },
        [load, notify, save],
    );

    const back = (
        <a
            href={config.baseUrl}
            onClick={(event) => {
                if (event.ctrlKey || event.metaKey || event.shiftKey) return;
                event.preventDefault();
                onBack();
            }}
            className={`inline-flex items-center gap-1.5 text-sm font-medium text-ink-600 hover:text-ink-900 ${FOCUS}`}
        >
            <Icon name="back" />
            Tutti i ticket
        </a>
    );

    if (ticket === null) {
        return (
            <div aria-busy={!error}>
                {back}
                {error ? (
                    <div role="alert" className="mt-3 rounded-xl border border-critical-200 bg-critical-50 px-4 py-3 text-sm text-critical-700">
                        <p className="mb-2">{error}</p>
                        <Button onClick={() => void load()}>Riprova</Button>
                    </div>
                ) : (
                    <TicketSkeleton />
                )}
            </div>
        );
    }

    const priority = config.priorities.find((item) => item.id === ticket.priority)!.name;

    return (
        <div>
            {back}
            <div ref={heading} tabIndex={-1} aria-label={`Ticket ${ticket.number}`} className="mb-4 mt-2 outline-none">
                <p className="flex items-center gap-2 text-xs text-ink-600">
                    <PriorityMark priority={ticket.priority} name={priority} />
                    {config.can.update ? (
                        <SavedInput
                            aria-label="Numero del ticket"
                            title="Clicca per correggere il numero"
                            required
                            maxLength={30}
                            size={Math.max(ticket.number.length, 12)}
                            value={ticket.number}
                            onSave={(number) => void run(api.update(id, { number }))}
                            className={`-mx-1 rounded-md border-0 bg-transparent px-1 py-0.5 text-xs tabular-nums text-ink-600 hover:bg-ink-100 focus:bg-white ${FOCUS}`}
                        />
                    ) : (
                        <span className="tabular-nums">{ticket.number}</span>
                    )}
                    <span>{config.stages.find((stage) => stage.id === ticket.stage_id)?.name}</span>
                </p>
                {config.can.update ? (
                    <SavedInput
                        aria-label="Titolo"
                        required
                        maxLength={255}
                        value={ticket.title}
                        onSave={(title) => title && void run(api.update(id, { title }))}
                        className={`-mx-1.5 mt-0.5 w-full rounded-lg border-0 bg-transparent px-1.5 py-0.5 text-xl font-semibold text-ink-900 hover:bg-ink-100 focus:bg-white ${FOCUS}`}
                    />
                ) : (
                    <h1 className="mt-0.5 text-xl font-semibold text-ink-900">{ticket.title}</h1>
                )}
            </div>
            <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_340px]">
                <div className="space-y-4">
                    {config.can.ai && <AiSummary key={`ai-${ticket.id}`} api={api} ticket={ticket.id} />}
                    <Conversation ticket={ticket} />
                    {config.can.reply && <Composer key={ticket.id} api={api} ticket={ticket} config={config} onSent={save} />}
                </div>
                <aside aria-label="Dati del ticket" className="space-y-3">
                    <DetailsPanel api={api} ticket={ticket} config={config} onChange={(changes) => void run(api.update(id, changes))} />
                    <ActivityPanel api={api} ticket={ticket} config={config} run={run} onSaved={save} />
                    <WorkOrderPanel api={api} ticket={ticket} config={config} run={run} onSaved={save} />
                </aside>
            </div>
        </div>
    );
}

function TicketSkeleton() {
    return (
        <div className="mt-3">
            <span className="sr-only">Caricamento del ticket</span>
            <Skeleton className="h-3.5 w-40" />
            <Skeleton className="mb-5 mt-2 h-7 w-1/2" />
            <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_340px]">
                <div className="space-y-3">
                    <Skeleton className="h-24" />
                    <Skeleton className="h-16" />
                    <Skeleton className="h-40" />
                </div>
                <Skeleton className="h-96" />
            </div>
        </div>
    );
}
