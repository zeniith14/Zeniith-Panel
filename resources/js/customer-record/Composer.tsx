import { useEffect, useRef, useState, type FormEvent } from 'react';
import type { Activity } from '../shared/ActivityList';
import { addDays } from '../shared/dates';
import { Button, FIELD, FOCUS } from '../shared/ui';
import type { ActivityInput, RecordConfig } from './types';

export type Mode = 'note' | 'activity';

interface Props {
    config: RecordConfig;
    mode: Mode;
    onModeChange: (mode: Mode) => void;
    editing: Activity | null;
    onCancelEdit: () => void;
    onNote: (body: string) => Promise<boolean>;
    onActivity: (input: ActivityInput) => Promise<boolean>;
}

/** Un solo riquadro per scrivere una nota o pianificare (e modificare) un'attività. */
export function Composer({ config, mode, onModeChange, editing, onCancelEdit, onNote, onActivity }: Props) {
    const blank = (): ActivityInput => ({ type: Object.keys(config.activityTypes)[0], summary: '', due_date: addDays(1), assigned_to_id: config.userId });

    const [note, setNote] = useState('');
    const [activity, setActivity] = useState<ActivityInput>(blank);
    const [busy, setBusy] = useState(false);
    const text = useRef<HTMLTextAreaElement>(null);

    useEffect(() => {
        if (!editing) return setActivity(blank());
        setActivity({ type: editing.type, summary: editing.summary, due_date: editing.due_date, assigned_to_id: editing.assigned_to?.id ?? null });
        text.current?.focus();
    }, [editing]);

    // Avviso del browser se si lascia la pagina con un testo non salvato.
    const dirty = note.trim() !== '' || (activity.summary.trim() !== '' && activity.summary !== editing?.summary);
    useEffect(() => {
        if (!dirty) return;
        const warn = (event: BeforeUnloadEvent) => event.preventDefault();
        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [dirty]);

    const isNote = mode === 'note';
    const value = isNote ? note : activity.summary;
    const patch = (change: Partial<ActivityInput>) => setActivity((current) => ({ ...current, ...change }));

    const submit = async (event?: FormEvent) => {
        event?.preventDefault();
        if (busy || !value.trim()) return;
        setBusy(true);
        if (isNote) {
            if (await onNote(note.trim())) setNote('');
        } else if (await onActivity({ ...activity, summary: activity.summary.trim() })) {
            setActivity(blank());
        }
        setBusy(false);
    };

    return (
        <form onSubmit={submit} className="mb-5 rounded-lg border border-ink-200 focus-within:border-brand-400">
            <div role="group" aria-label="Cosa vuoi aggiungere" className="flex gap-1 px-1.5 pt-1.5">
                {(['note', 'activity'] as const).map((id) => (
                    <button
                        key={id}
                        type="button"
                        aria-pressed={mode === id}
                        disabled={editing !== null && id === 'note'}
                        onClick={() => {
                            onModeChange(id);
                            text.current?.focus();
                        }}
                        className={`rounded-md px-2.5 py-1 text-sm font-medium disabled:opacity-50 ${mode === id ? 'bg-brand-50 text-brand-700' : 'text-ink-600 hover:bg-ink-50'} ${FOCUS}`}
                    >
                        {id === 'note' ? 'Nota' : editing ? "Modifica l'attività" : 'Attività da fare'}
                    </button>
                ))}
            </div>
            <textarea
                ref={text}
                id="record-composer"
                rows={2}
                maxLength={isNote ? 5000 : 255}
                value={value}
                onChange={(event) => (isNote ? setNote(event.target.value) : patch({ summary: event.target.value }))}
                onKeyDown={(event) => {
                    if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) void submit();
                    if (event.key === 'Escape' && editing) onCancelEdit();
                }}
                aria-label={isNote ? 'Testo della nota' : "Cosa c'è da fare"}
                placeholder={isNote ? 'Scrivi una nota interna…' : "Cosa c'è da fare?"}
                className="block w-full resize-y border-0 bg-transparent px-3 py-2 text-sm text-ink-900 placeholder:text-ink-500 focus:outline-none focus:ring-0"
            />
            <div className="flex flex-wrap items-center gap-2 border-t border-ink-100 px-2.5 py-2">
                {isNote ? (
                    <p className="text-xs text-ink-600">La vedono solo i colleghi</p>
                ) : (
                    <>
                        <select aria-label="Tipo" value={activity.type} onChange={(event) => patch({ type: event.target.value })} className={FIELD}>
                            {Object.entries(config.activityTypes).map(([id, label]) => (
                                <option key={id} value={id}>
                                    {label}
                                </option>
                            ))}
                        </select>
                        <input type="date" required aria-label="Scadenza" value={activity.due_date} onChange={(event) => patch({ due_date: event.target.value })} className={FIELD} />
                        <select
                            aria-label="Assegnata a"
                            value={activity.assigned_to_id ?? ''}
                            onChange={(event) => patch({ assigned_to_id: Number(event.target.value) || null })}
                            className={`${FIELD} max-w-44`}
                        >
                            <option value="">Non assegnata</option>
                            {config.users.map((user) => (
                                <option key={user.id} value={user.id}>
                                    {user.name}
                                </option>
                            ))}
                        </select>
                    </>
                )}
                <span className="ml-auto flex gap-2">
                    {editing && <Button onClick={onCancelEdit}>Annulla</Button>}
                    <Button type="submit" variant="primary" disabled={busy || !value.trim()}>
                        {isNote ? 'Salva nota' : editing ? 'Salva' : 'Pianifica'}
                    </Button>
                </span>
            </div>
        </form>
    );
}
