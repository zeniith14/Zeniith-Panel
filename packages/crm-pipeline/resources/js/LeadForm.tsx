import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { ApiError } from './api';
import type { Lead, LeadInput, Person } from './types';
import { Button, INPUT } from './ui';

const toInput = (lead: Lead | undefined, userId: number): LeadInput => ({
    priority: String(lead?.priority ?? 0),
    owner_id: String(lead ? (lead.owner?.id ?? '') : userId),
    company_name: lead?.company_name ?? '',
    contact_name: lead?.contact_name ?? '',
    email: lead?.email ?? '',
    phone: lead?.phone ?? '',
    source: lead?.source ?? '',
    estimated_value: lead?.estimated_value?.toString() ?? '',
    expected_close_date: lead?.expected_close_date ?? '',
    notes: lead?.notes ?? '',
});

interface Props {
    lead?: Lead;
    owners: Person[];
    userId: number;
    /** Chi vede solo i propri lead non può lasciarne uno senza responsabile. */
    allowUnassigned: boolean;
    readOnly?: boolean;
    submitLabel: string;
    onSubmit: (input: LeadInput) => Promise<void>;
    onDirtyChange: (dirty: boolean) => void;
    onCancel?: () => void;
}

export function LeadForm({ lead, owners, userId, allowUnassigned, readOnly = false, submitLabel, onSubmit, onDirtyChange, onCancel }: Props) {
    const [saved, setSaved] = useState(() => toInput(lead, userId));
    const [input, setInput] = useState(saved);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<ApiError | null>(null);

    const dirty = (Object.keys(input) as (keyof LeadInput)[]).some((key) => input[key] !== saved[key]);
    useEffect(() => onDirtyChange(dirty), [dirty, onDirtyChange]);

    const submit = async (event: FormEvent) => {
        event.preventDefault();
        setBusy(true);
        setError(null);
        try {
            await onSubmit(input);
            setSaved(input);
        } catch (cause) {
            setError(cause instanceof ApiError ? cause : new ApiError('Salvataggio non riuscito. Riprova.'));
        } finally {
            setBusy(false);
        }
    };

    const field = (name: keyof LeadInput, label: string, props: Record<string, unknown> = {}): ReactNode => {
        const id = `lead-${name}`;
        const message = error?.fields[name]?.[0];
        const shared = {
            id,
            name,
            value: input[name],
            'aria-invalid': message ? true : undefined,
            'aria-describedby': message ? `${id}-error` : undefined,
            onChange: (event: { target: { value: string } }) => setInput((current) => ({ ...current, [name]: event.target.value })),
            ...props,
        };

        return (
            <div className={name === 'company_name' || name === 'notes' ? 'col-span-2' : ''}>
                <label htmlFor={id} className="mb-1 block text-xs font-medium text-ink-600">
                    {label}
                </label>
                {name === 'notes' ? <textarea rows={3} {...shared} className={INPUT} /> : <input {...shared} className={INPUT} />}
                {message && (
                    <p id={`${id}-error`} className="mt-1 text-xs text-critical-600">
                        {message}
                    </p>
                )}
            </div>
        );
    };

    return (
        <form onSubmit={submit} className="flex min-h-0 flex-1 flex-col">
            <fieldset disabled={readOnly || busy} className="grid min-h-0 flex-1 grid-cols-2 content-start gap-x-3 gap-y-3 overflow-y-auto px-5 py-4">
                {field('company_name', 'Azienda o nominativo (obbligatorio)', { required: true, maxLength: 255, 'data-autofocus': lead ? undefined : true })}
                {field('contact_name', 'Referente', { maxLength: 255 })}
                {field('source', 'Fonte', { maxLength: 255, placeholder: 'Passaparola, sito, fiera' })}
                {field('email', 'Email', { type: 'email', maxLength: 255 })}
                {field('phone', 'Telefono', { type: 'tel', maxLength: 50 })}
                {field('estimated_value', 'Valore stimato in euro', { type: 'number', min: 0, max: 99999999.99, step: '0.01', inputMode: 'decimal' })}
                {field('expected_close_date', 'Chiusura prevista', { type: 'date' })}
                {owners.length > 1 && (
                    <div className="col-span-2">
                        <label htmlFor="lead-owner_id" className="mb-1 block text-xs font-medium text-ink-600">
                            Responsabile
                        </label>
                        <select id="lead-owner_id" value={input.owner_id} onChange={(event) => setInput((current) => ({ ...current, owner_id: event.target.value }))} className={INPUT}>
                            {allowUnassigned && <option value="">Nessuno</option>}
                            {owners.map((owner) => (
                                <option key={owner.id} value={owner.id}>
                                    {owner.name}
                                </option>
                            ))}
                        </select>
                        {error?.fields.owner_id && <p className="mt-1 text-xs text-critical-600">{error.fields.owner_id[0]}</p>}
                    </div>
                )}
                <div>
                    <label htmlFor="lead-priority" className="mb-1 block text-xs font-medium text-ink-600">
                        Priorità
                    </label>
                    <select id="lead-priority" value={input.priority} onChange={(event) => setInput((current) => ({ ...current, priority: event.target.value }))} className={INPUT}>
                        <option value="0">Nessuna</option>
                        <option value="1">★</option>
                        <option value="2">★★</option>
                        <option value="3">★★★</option>
                    </select>
                </div>
                {field('notes', 'Note', { maxLength: 5000 })}
            </fieldset>
            {!readOnly && (
                <div className="flex items-center justify-end gap-2 border-t border-ink-100 px-5 py-3">
                    {error && (
                        <p role="alert" className="mr-auto text-xs text-critical-600">
                            {Object.keys(error.fields).length ? 'Controlla i campi segnalati.' : error.message}
                        </p>
                    )}
                    {onCancel && (
                        <Button variant="ghost" onClick={onCancel}>
                            Annulla
                        </Button>
                    )}
                    <Button type="submit" variant="primary" disabled={busy || !dirty}>
                        {busy ? 'Salvataggio…' : submitLabel}
                    </Button>
                </div>
            )}
        </form>
    );
}
