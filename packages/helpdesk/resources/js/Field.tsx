import { useEffect, useState, type InputHTMLAttributes, type ReactNode } from 'react';
import { INPUT } from './ui';

export function Field({ label, error, wide = false, children }: { label: string; error?: string; wide?: boolean; children: ReactNode }) {
    return (
        <label className={`block ${wide ? 'col-span-2' : ''}`}>
            <span className="mb-1 block text-xs font-medium text-ink-600">{label}</span>
            {children}
            {error && (
                <span role="alert" className="mt-1 block text-xs text-critical-600">
                    {error}
                </span>
            )}
        </label>
    );
}

/** Campo di testo che salva quando si esce o si preme Invio, come nelle schede Frappe. */
export function SavedInput({ value, onSave, ...props }: { value: string; onSave: (value: string) => void } & Omit<InputHTMLAttributes<HTMLInputElement>, 'value' | 'onChange'>) {
    const [text, setText] = useState(value);
    useEffect(() => setText(value), [value]);

    return (
        <input
            {...props}
            value={text}
            onChange={(event) => setText(event.target.value)}
            onKeyDown={(event) => {
                if (event.key === 'Enter') event.currentTarget.blur();
                if (event.key === 'Escape') setText(value);
            }}
            onBlur={() => {
                if (text.trim() !== value) onSave(text.trim());
            }}
            className={props.className ?? INPUT}
        />
    );
}
