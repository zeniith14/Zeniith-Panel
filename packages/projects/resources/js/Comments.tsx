import { useState, type FormEvent } from 'react';
import { Button, INPUT } from '../../../../resources/js/shared/ui';
import type { Task } from './types';

export function Comments({ task, onComment }: { task: Task; onComment: (body: string) => Promise<boolean> }) {
    const [body, setBody] = useState('');
    const [sending, setSending] = useState(false);

    const submit = async (event: FormEvent) => {
        event.preventDefault();
        setSending(true);
        if (await onComment(body)) setBody('');
        setSending(false);
    };

    return (
        <section className="space-y-2 border-t border-ink-100 pt-3 text-sm">
            <h3 className="font-semibold text-ink-900">Commenti</h3>
            <ul className="space-y-2">
                {task.comments.map((comment) => (
                    <li key={comment.id} className="rounded-lg bg-ink-50 px-3 py-2">
                        <p className="text-xs text-ink-500">
                            {comment.author ?? 'Utente rimosso'} · {comment.at}
                        </p>
                        <p className="whitespace-pre-wrap text-ink-800">{comment.body}</p>
                    </li>
                ))}
            </ul>
            <form onSubmit={submit} className="space-y-2">
                <textarea required maxLength={2000} rows={2} aria-label="Nuovo commento" placeholder="Scrivi un commento" value={body} onChange={(event) => setBody(event.target.value)} className={INPUT} />
                <Button type="submit" disabled={sending}>
                    Commenta
                </Button>
            </form>
        </section>
    );
}
