import { formatMinutes, formatMoment, formatSize } from './format';
import type { Message, Ticket } from './types';
import { FOCUS, Icon } from './ui';

const CHANNEL: Record<string, string> = { panel: 'dal pannello', phone: 'per telefono', email: 'per email', voice: 'dall’assistente vocale', portal: 'dal portale' };

const STYLE = {
    reply: 'border-brand-200 bg-brand-50/50',
    note: 'border-warning-200 bg-warning-50',
    customer: 'border-ink-200 bg-white',
};

/** Dal più vecchio al più recente, come una conversazione. */
export function Conversation({ ticket }: { ticket: Ticket }) {
    const customer = ticket.contact_name ?? ticket.customer ?? 'Cliente';

    return (
        <ol aria-label="Conversazione" className="space-y-2.5">
            {ticket.description && (
                <li className="rounded-xl border border-ink-200 bg-white px-4 py-3">
                    <p className="mb-1.5 text-xs text-ink-600">
                        <strong className="font-semibold text-ink-900">Richiesta</strong> arrivata {CHANNEL[ticket.channel] ?? ''}, {formatMoment(ticket.created_at)}
                    </p>
                    <p className="whitespace-pre-wrap break-words text-sm text-ink-800">{ticket.description}</p>
                </li>
            )}
            {ticket.messages.map((message) =>
                message.kind === 'event' ? (
                    <li key={message.id} className="px-4 py-0.5 text-xs text-ink-500">
                        <span className="whitespace-pre-line">{message.body}</span>
                        <span className="ml-1.5">
                            ({message.author ? `${message.author}, ` : ''}
                            {formatMoment(message.created_at)})
                        </span>
                    </li>
                ) : (
                    <Entry key={message.id} message={message} customer={customer} />
                ),
            )}
        </ol>
    );
}

function Entry({ message, customer }: { message: Message; customer: string }) {
    const kind = message.kind as keyof typeof STYLE;

    return (
        <li className={`rounded-xl border px-4 py-3 ${STYLE[kind]}`}>
            <p className="mb-1.5 flex flex-wrap items-center gap-x-1.5 text-xs text-ink-600">
                <strong className="font-semibold text-ink-900">{kind === 'customer' ? customer : (message.author ?? 'Automatico')}</strong>
                {kind === 'note' && (
                    <span className="inline-flex items-center gap-1 font-medium text-warning-700">
                        <Icon name="lock" className="h-3 w-3" />
                        Nota interna
                    </span>
                )}
                <span>{formatMoment(message.created_at)}</span>
                {message.minutes !== null && <span>· {formatMinutes(message.minutes)} di lavoro</span>}
                {message.emailed_from && <span>· da {message.emailed_from}</span>}
                {message.emailed_to && <span>· inviata a {message.emailed_to}</span>}
            </p>
            <p className="whitespace-pre-wrap break-words text-sm text-ink-800">{message.body}</p>
            {message.attachments.length > 0 && (
                <ul className="mt-2 flex flex-wrap gap-1.5">
                    {message.attachments.map((file) => (
                        <li key={file.id}>
                            <a href={file.url} className={`inline-flex items-center gap-1.5 rounded-lg border border-ink-200 bg-white px-2 py-1 text-xs font-medium text-ink-700 hover:border-brand-400 ${FOCUS}`}>
                                <Icon name="clip" className="h-3.5 w-3.5" />
                                {file.name}
                                <span className="font-normal text-ink-500">{formatSize(file.size)}</span>
                            </a>
                        </li>
                    ))}
                </ul>
            )}
        </li>
    );
}
