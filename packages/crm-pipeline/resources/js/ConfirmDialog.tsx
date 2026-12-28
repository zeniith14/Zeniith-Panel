import { useState, type FormEvent } from 'react';
import { ApiError } from './api';
import { Button, INPUT, Overlay } from './ui';

interface Props {
    title: string;
    text: string;
    confirmLabel: string;
    danger?: boolean;
    /** Se presente, chiede un testo obbligatorio e lo passa a onConfirm. */
    reasonLabel?: string;
    onConfirm: (reason: string) => Promise<void> | void;
    onClose: () => void;
}

export function ConfirmDialog({ title, text, confirmLabel, danger = false, reasonLabel, onConfirm, onClose }: Props) {
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const submit = async (event: FormEvent) => {
        event.preventDefault();
        setBusy(true);
        setError(null);
        try {
            await onConfirm(reason.trim());
        } catch (cause) {
            setError(cause instanceof ApiError ? cause.message : 'Operazione non riuscita. Riprova.');
            setBusy(false);
        }
    };

    return (
        <Overlay kind="modal" label={title} onClose={onClose}>
            <form onSubmit={submit}>
                <div className="px-5 py-4">
                    <h2 className="text-base font-semibold text-ink-900">{title}</h2>
                    <p className="mt-1 text-sm text-ink-600">{text}</p>
                    {reasonLabel && (
                        <label className="mt-3 block">
                            <span className="mb-1 block text-xs font-medium text-ink-600">{reasonLabel}</span>
                            <textarea data-autofocus rows={3} required maxLength={2000} value={reason} onChange={(event) => setReason(event.target.value)} className={INPUT} />
                        </label>
                    )}
                    {error && (
                        <p role="alert" className="mt-3 text-sm text-critical-600">
                            {error}
                        </p>
                    )}
                </div>
                <div className="flex justify-end gap-2 border-t border-ink-100 px-5 py-3">
                    <Button variant="ghost" onClick={onClose} data-autofocus={reasonLabel ? undefined : true}>
                        Annulla
                    </Button>
                    <Button type="submit" variant={danger ? 'danger' : 'primary'} disabled={busy || (!!reasonLabel && !reason.trim())}>
                        {confirmLabel}
                    </Button>
                </div>
            </form>
        </Overlay>
    );
}
