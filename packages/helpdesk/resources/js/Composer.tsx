import { useEffect, useRef, useState, type FormEvent } from 'react';
import { errorText, type Api } from './api';
import { formatSize } from './format';
import type { HelpdeskConfig, MessageKind, Ticket } from './types';
import { useAi } from './useAi';
import { Button, FIELD, FOCUS, Icon, Tabs } from './ui';

type Kind = Exclude<MessageKind, 'event'>;

const LABEL: Record<Kind, { tab: string; placeholder: string; submit: string }> = {
    reply: { tab: 'Risposta', placeholder: 'Scrivi al cliente', submit: 'Rispondi' },
    note: { tab: 'Nota interna', placeholder: 'La vedono solo gli operatori', submit: 'Aggiungi nota' },
    customer: { tab: 'Dal cliente', placeholder: 'Riporta quello che ha detto o scritto il cliente', submit: 'Registra messaggio' },
};

interface Props {
    api: Api;
    ticket: Ticket;
    config: HelpdeskConfig;
    onSent: (ticket: Ticket) => void;
}

export function Composer({ api, ticket, config, onSent }: Props) {
    const draftKey = `helpdesk_draft_${ticket.id}`;
    const [kind, setKind] = useState<Kind>('reply');
    const [body, setBody] = useState(() => sessionStorage.getItem(draftKey) ?? '');
    const [files, setFiles] = useState<File[]>([]);
    const [minutes, setMinutes] = useState('');
    const [stageId, setStageId] = useState('');
    const [sendEmail, setSendEmail] = useState(true);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const fileInput = useRef<HTMLInputElement>(null);

    // La bozza sopravvive se si passa a un altro ticket o si ricarica la pagina.
    useEffect(() => {
        if (body) sessionStorage.setItem(draftKey, body);
        else sessionStorage.removeItem(draftKey);
    }, [body, draftKey]);

    // La bozza si aggiunge a ciò che è già scritto e non parte da sola.
    const draft = useAi(api, ticket.id, 'reply', (text) => {
        setKind('reply');
        setBody((current) => (current.trim() ? `${current.trimEnd()}\n\n${text}` : text));
    });

    const emailing = kind === 'reply' && sendEmail && ticket.contact_email !== null;

    const submit = async (event?: FormEvent) => {
        event?.preventDefault();
        if (busy || !body.trim()) return;
        setBusy(true);
        setError(null);

        const data = new FormData();
        data.set('kind', kind);
        data.set('body', body.trim());
        if (minutes && kind !== 'customer') data.set('minutes', minutes);
        if (stageId) data.set('stage_id', stageId);
        if (emailing) data.set('send_email', '1');
        files.forEach((file) => data.append('files[]', file));

        try {
            const updated = await api.addMessage(ticket.id, data);
            setBody('');
            setFiles([]);
            setMinutes('');
            setStageId('');
            onSent(updated);
        } catch (cause) {
            setError(errorText(cause));
        } finally {
            setBusy(false);
        }
    };

    return (
        <form onSubmit={submit} className={`rounded-xl border bg-white ${kind === 'note' ? 'border-warning-300' : 'border-ink-200'}`}>
            <div className="border-b border-ink-100 px-3 pt-2">
                <Tabs<Kind> id="composer" label="Tipo di messaggio" value={kind} onChange={setKind} items={(Object.keys(LABEL) as Kind[]).map((id) => ({ id, label: LABEL[id].tab }))} />
            </div>
            <div id="composer-panel" role="tabpanel" aria-labelledby={`composer-tab-${kind}`}>
                <textarea
                    aria-label={LABEL[kind].tab}
                    value={body}
                    onChange={(event) => setBody(event.target.value)}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) void submit();
                    }}
                    rows={4}
                    maxLength={20000}
                    placeholder={LABEL[kind].placeholder}
                    className={`block w-full resize-y border-0 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-500 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-brand-200 ${kind === 'note' ? 'bg-warning-50' : 'bg-white'}`}
                />
                {files.length > 0 && (
                    <ul className="flex flex-wrap gap-1.5 px-3 pt-2">
                        {files.map((file, index) => (
                            <li key={`${file.name}-${index}`} className="flex items-center gap-1.5 rounded-lg bg-ink-100 px-2 py-1 text-xs text-ink-700">
                                <span className="max-w-48 truncate">{file.name}</span>
                                <span className="text-ink-500">{formatSize(file.size)}</span>
                                <button type="button" aria-label={`Togli ${file.name}`} onClick={() => setFiles(files.filter((_, other) => other !== index))} className={`rounded ${FOCUS}`}>
                                    <Icon name="x" className="h-3 w-3" />
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
                {kind === 'reply' && (
                    <div className="px-3 pt-2 text-xs text-ink-600">
                        {ticket.contact_email ? (
                            <label className="inline-flex items-center gap-1.5">
                                <input type="checkbox" checked={sendEmail} onChange={(event) => setSendEmail(event.target.checked)} />
                                Invia per email a {ticket.contact_email}
                            </label>
                        ) : (
                            'La risposta resta nel ticket: manca l’email del referente per inviarla.'
                        )}
                    </div>
                )}
                {(error ?? draft.error) && (
                    <p role="alert" className="px-3 pt-2 text-xs text-critical-600">
                        {error ?? draft.error}
                    </p>
                )}
                <div className="flex flex-wrap items-center gap-2 px-3 py-2.5">
                    <input
                        ref={fileInput}
                        type="file"
                        multiple
                        hidden
                        onChange={(event) => {
                            // La lista del campo si svuota subito sotto: va copiata prima.
                            const added = [...(event.target.files ?? [])];
                            setFiles((current) => [...current, ...added].slice(0, 10));
                            event.target.value = '';
                        }}
                    />
                    <Button variant="ghost" onClick={() => fileInput.current?.click()} disabled={files.length >= 10}>
                        <Icon name="clip" />
                        Allega
                    </Button>
                    {kind === 'reply' && config.can.ai && (
                        <Button variant="ghost" onClick={() => void draft.ask()} disabled={draft.busy} title="Prepara una risposta da rileggere">
                            <Icon name="bolt" />
                            {draft.busy ? 'Sto scrivendo…' : 'Bozza con IA'}
                        </Button>
                    )}
                    {kind !== 'customer' && (
                        <label className="flex items-center gap-1.5 text-xs text-ink-600">
                            Minuti lavorati
                            <input type="number" min={1} max={1440} value={minutes} onChange={(event) => setMinutes(event.target.value)} className={`${FIELD} w-16 py-1`} />
                        </label>
                    )}
                    <div className="ml-auto flex items-center gap-2">
                        {config.can.update && (
                            <select aria-label="Stato dopo l’invio" value={stageId} onChange={(event) => setStageId(event.target.value)} className={`${FIELD} max-w-52`}>
                                <option value="">Lascia lo stato</option>
                                {config.stages
                                    .filter((stage) => stage.id !== ticket.stage_id)
                                    .map((stage) => (
                                        <option key={stage.id} value={stage.id}>
                                            Passa a {stage.name}
                                        </option>
                                    ))}
                            </select>
                        )}
                        <Button type="submit" variant="primary" title="Ctrl + Invio" disabled={busy || !body.trim()}>
                            {busy ? 'Invio…' : emailing ? 'Invia risposta' : LABEL[kind].submit}
                        </Button>
                    </div>
                </div>
            </div>
        </form>
    );
}
