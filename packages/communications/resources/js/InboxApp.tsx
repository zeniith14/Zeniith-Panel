import { motion } from 'motion/react';
import { useCallback, useEffect, useRef, useState, type FormEvent } from 'react';
import { FAST } from '../../../../resources/js/shared/motion';
import { Button, FIELD, FOCUS, INPUT, Skeleton } from '../../../../resources/js/shared/ui';
import { ApiError, request } from './api';
import type { CannedResponse, Config, Conversation, Summary } from './types';

const POLL_MS = 15000;

const when = (date: string | null) => (date ? new Intl.DateTimeFormat('it-IT', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(date)) : '');

export function InboxApp({ config }: { config: Config }) {
    const [list, setList] = useState<Summary[] | null>(null);
    const [filters, setFilters] = useState({ channel: '', status: 'open', q: '', unread: '' });
    const [openId, setOpenId] = useState<number | null>(config.open);
    const [current, setCurrent] = useState<Conversation | null>(null);
    const [writing, setWriting] = useState(false);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const wanted = useRef(openId);
    wanted.current = openId;

    const fail = (failure: unknown) => setError(failure instanceof ApiError ? failure.message : 'Qualcosa è andato storto.');

    const load = useCallback(async () => {
        try {
            const query = new URLSearchParams(Object.entries(filters).filter(([, value]) => value));
            setList((await request<{ conversations: Summary[] }>(`${config.url}/conversations?${query}`)).conversations);
            if (wanted.current) {
                const { conversation } = await request<{ conversation: Conversation }>(`${config.url}/conversations/${wanted.current}`);
                if (conversation.id === wanted.current) setCurrent(conversation);
            }
            setError('');
        } catch (failure) {
            fail(failure);
        }
    }, [config.url, filters]);

    useEffect(() => {
        void load();
        const tick = () => document.visibilityState === 'visible' && void load();
        const timer = window.setInterval(tick, POLL_MS);
        document.addEventListener('visibilitychange', tick);

        return () => {
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', tick);
        };
    }, [load, openId]);

    const act = async (path: string, method: string, data?: unknown) => {
        setBusy(true);
        try {
            const { conversation } = await request<{ conversation: Conversation }>(`${config.url}${path}`, method, data);
            setCurrent(conversation);
            setOpenId(conversation.id);
            wanted.current = conversation.id;
            await load();

            return true;
        } catch (failure) {
            fail(failure);

            return false;
        } finally {
            setBusy(false);
        }
    };

    const open = (id: number) => {
        setWriting(false);
        setCurrent(null);
        setOpenId(id);
    };

    return (
        <div className="space-y-3">
            <div className="flex flex-wrap items-center gap-2">
                <select aria-label="Canale" className={FIELD} value={filters.channel} onChange={(event) => setFilters({ ...filters, channel: event.target.value })}>
                    <option value="">Tutti i canali</option>
                    {Object.entries(config.channels).map(([value, label]) => (
                        <option key={value} value={value}>
                            {label}
                        </option>
                    ))}
                </select>
                <select aria-label="Stato" className={FIELD} value={filters.status} onChange={(event) => setFilters({ ...filters, status: event.target.value })}>
                    <option value="">Tutti gli stati</option>
                    {Object.entries(config.statuses).map(([value, label]) => (
                        <option key={value} value={value}>
                            {label}
                        </option>
                    ))}
                </select>
                <input
                    type="search"
                    aria-label="Cerca conversazioni"
                    placeholder="Cerca oggetto, cliente, testo…"
                    value={filters.q}
                    onChange={(event) => setFilters({ ...filters, q: event.target.value })}
                    className={`${FIELD} min-w-52`}
                />
                <label className="inline-flex items-center gap-1.5 rounded-xl border border-ink-200 bg-white px-3 py-1.5 text-xs text-ink-700">
                    <input
                        type="checkbox"
                        checked={filters.unread === '1'}
                        onChange={(event) => setFilters({ ...filters, unread: event.target.checked ? '1' : '' })}
                    />
                    Solo non lette
                </label>
                {config.canReply && (
                    <Button
                        variant="primary"
                        onClick={() => {
                            setOpenId(null);
                            setCurrent(null);
                            setWriting(true);
                        }}
                    >
                        Nuova nota
                    </Button>
                )}
            </div>
            {error && (
                <p role="alert" className="rounded-lg bg-critical-50 px-3 py-2 text-sm text-critical-700">
                    {error}
                </p>
            )}

            <div className="grid gap-3 lg:grid-cols-[22rem_minmax(0,1fr)]">
                <nav aria-label="Conversazioni" className="max-h-[70vh] overflow-y-auto rounded-2xl border border-ink-200 bg-white">
                    {list === null ? (
                        <div className="p-3">
                            <Skeleton className="h-32" />
                        </div>
                    ) : list.length === 0 ? (
                        <p className="p-4 text-sm text-ink-500">Nessuna conversazione.</p>
                    ) : (
                        <ul className="divide-y divide-ink-100">
                            {list.map((item) => (
                                <li key={item.id}>
                                    <button
                                        type="button"
                                        onClick={() => open(item.id)}
                                        aria-current={item.id === openId}
                                        className={`block w-full px-3 py-2 text-left text-sm hover:bg-ink-50 ${item.id === openId ? 'bg-ink-100' : ''} ${FOCUS}`}
                                    >
                                        <span className="flex justify-between gap-2">
                                            <span className={`truncate ${item.unread ? 'font-bold' : 'font-medium'}`}>
                                                {item.unread && <span className="sr-only">Da leggere: </span>}
                                                {item.subject}
                                            </span>
                                            <span className="shrink-0 text-xs text-ink-500">{config.channels[item.channel] ?? item.channel}</span>
                                        </span>
                                        <span className="block truncate text-xs text-ink-500">{[item.customer ?? item.contact, item.assignee, when(item.at)].filter(Boolean).join(' · ')}</span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </nav>

                <section aria-live="polite" className="rounded-2xl border border-ink-200 bg-white p-4">
                    {writing ? (
                        <NewNote busy={busy} onSave={async (data) => (await act('/conversations', 'POST', data)) && setWriting(false)} />
                    ) : openId === null ? (
                        <p className="text-sm text-ink-500">Scegli una conversazione.</p>
                    ) : current === null ? (
                        <Skeleton className="h-48" />
                    ) : (
                        <motion.div key={current.id} initial={{ opacity: 0 }} animate={{ opacity: 1 }} transition={FAST} className="space-y-3">
                            <header className="space-y-2">
                                <h2 className="text-base font-semibold text-ink-900">{current.subject}</h2>
                                <p className="text-xs text-ink-500">
                                    {current.contact} {current.address && current.address !== current.contact ? `· ${current.address}` : ''}
                                    {current.customer && (
                                        <>
                                            {' · '}
                                            {current.customer_url ? (
                                                <a href={current.customer_url} className="text-brand-600">
                                                    {current.customer}
                                                </a>
                                            ) : (
                                                current.customer
                                            )}
                                        </>
                                    )}
                                    {current.ticket && ' · ticket aperto'}
                                </p>
                                {config.canReply && (
                                    <div className="flex flex-wrap items-center gap-2">
                                        <select aria-label="Stato della conversazione" className={FIELD} value={current.status} onChange={(event) => void act(`/conversations/${current.id}`, 'PATCH', { status: event.target.value })}>
                                            {Object.entries(config.statuses).map(([value, label]) => (
                                                <option key={value} value={value}>
                                                    {label}
                                                </option>
                                            ))}
                                        </select>
                                        <select aria-label="Assegnata a" className={FIELD} value={current.assignee_id ?? ''} onChange={(event) => void act(`/conversations/${current.id}`, 'PATCH', { assignee_id: event.target.value || null })}>
                                            <option value="">Non assegnata</option>
                                            {config.users.map((user) => (
                                                <option key={user.id} value={user.id}>
                                                    {user.name}
                                                </option>
                                            ))}
                                        </select>
                                        {!current.customer && (
                                            <form
                                                onSubmit={(event) => {
                                                    event.preventDefault();
                                                    void act(`/conversations/${current.id}`, 'PATCH', { customer_code: new FormData(event.currentTarget).get('code') });
                                                }}
                                                className="flex gap-1"
                                            >
                                                <input name="code" required aria-label="Codice cliente" placeholder="Codice cliente" className={`w-36 ${FIELD}`} />
                                                <Button type="submit">Collega</Button>
                                            </form>
                                        )}
                                        {current.can_open_ticket && (
                                            <Button disabled={busy} onClick={() => void act(`/conversations/${current.id}/ticket`, 'POST')}>
                                                Apri ticket
                                            </Button>
                                        )}
                                    </div>
                                )}
                            </header>
                            <ol className="max-h-[45vh] space-y-2 overflow-y-auto">
                                {current.messages.map((message) => (
                                    <li
                                        key={message.id}
                                        className={`max-w-[85%] rounded-xl px-3 py-2 text-sm ${message.direction === 'inbound' ? 'bg-ink-100' : message.direction === 'internal' ? 'ml-auto border border-ink-200 bg-warning-50' : 'ml-auto bg-brand-50'}`}
                                    >
                                        <p className="whitespace-pre-wrap break-words">{message.body}</p>
                                        <p className="mt-1 text-xs text-ink-500">
                                            {[message.direction === 'internal' ? 'Nota interna' : null, message.author, when(message.at)].filter(Boolean).join(' · ')}
                                            {message.delivery === 'queued' && ' · in invio'}
                                            {message.delivery === 'failed' && <strong className="text-critical-700"> · non inviato: {message.error}</strong>}
                                        </p>
                                    </li>
                                ))}
                            </ol>
                            {config.canReply && (
                                <Reply
                                    key={current.id}
                                    canAnswer={current.can_answer}
                                    busy={busy}
                                    customerName={current.customer ?? current.contact ?? 'Cliente'}
                                    operatorName={config.currentUser ?? ''}
                                    cannedResponses={config.cannedResponses ?? []}
                                    onSend={(body, note) => act(`/conversations/${current.id}/messages`, 'POST', { body, note })}
                                />
                            )}
                        </motion.div>
                    )}
                </section>
            </div>
        </div>
    );
}

function Reply({
    canAnswer,
    busy,
    customerName,
    operatorName,
    cannedResponses,
    onSend,
}: {
    canAnswer: boolean;
    busy: boolean;
    customerName: string;
    operatorName: string;
    cannedResponses: CannedResponse[];
    onSend: (body: string, note: boolean) => Promise<boolean>;
}) {
    const [body, setBody] = useState('');
    const [note, setNote] = useState(!canAnswer);

    const insertCanned = (id: string) => {
        const found = cannedResponses.find((item) => String(item.id) === id);
        if (!found) return;
        const expanded = found.body.split('{cliente}').join(customerName).split('{operatore}').join(operatorName);
        setBody((prev) => (prev ? `${prev}\n${expanded}` : expanded));
    };

    return (
        <form
            onSubmit={async (event) => {
                event.preventDefault();
                if (await onSend(body, note)) setBody('');
            }}
            className="space-y-2"
        >
            {cannedResponses.length > 0 && (
                <div className="flex items-center gap-2">
                    <select
                        aria-label="Inserisci risposta rapida"
                        className={FIELD}
                        value=""
                        onChange={(event) => {
                            insertCanned(event.target.value);
                            event.target.value = '';
                        }}
                    >
                        <option value="">Inserisci risposta rapida…</option>
                        {cannedResponses.map((cr) => (
                            <option key={cr.id} value={cr.id}>
                                /{cr.shortcut} — {cr.title}
                            </option>
                        ))}
                    </select>
                </div>
            )}
            <textarea aria-label={note ? 'Nota interna' : 'Risposta'} required maxLength={20000} rows={3} value={body} onChange={(event) => setBody(event.target.value)} className={INPUT} />
            <div className="flex flex-wrap items-center justify-between gap-2">
                <label className="flex items-center gap-2 text-sm">
                    <input type="checkbox" checked={note} disabled={!canAnswer} onChange={(event) => setNote(event.target.checked)} />
                    Nota interna, il cliente non la vede
                </label>
                <Button type="submit" variant="primary" disabled={busy}>
                    {note ? 'Aggiungi nota' : 'Invia'}
                </Button>
            </div>
        </form>
    );
}

function NewNote({ busy, onSave }: { busy: boolean; onSave: (data: Record<string, unknown>) => void }) {
    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        onSave(Object.fromEntries(new FormData(event.currentTarget)));
    };

    return (
        <form onSubmit={submit} className="space-y-2">
            <h2 className="text-base font-semibold text-ink-900">Nuova nota</h2>
            <input name="subject" required maxLength={250} placeholder="Oggetto" aria-label="Oggetto" className={INPUT} />
            <input name="customer_code" maxLength={100} placeholder="Codice cliente (facoltativo)" aria-label="Codice cliente" className={INPUT} />
            <textarea name="body" required maxLength={20000} rows={5} aria-label="Testo" className={INPUT} />
            <Button type="submit" variant="primary" disabled={busy}>
                Salva
            </Button>
        </form>
    );
}
