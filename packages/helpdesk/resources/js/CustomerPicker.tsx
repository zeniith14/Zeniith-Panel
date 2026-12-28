import { useEffect, useId, useRef, useState, type KeyboardEvent } from 'react';
import type { Api } from './api';
import type { CustomerMatch, Option } from './types';
import { FOCUS, INPUT, Icon } from './ui';

interface Props {
    api: Api;
    value: Option | null;
    label: string;
    onChange: (customer: CustomerMatch | null) => void;
    autoFocus?: boolean;
}

/** Ricerca di un cliente per nome: frecce per scorrere, Invio per scegliere, Esc per chiudere. */
export function CustomerPicker({ api, value, label, onChange, autoFocus }: Props) {
    const [text, setText] = useState('');
    const [matches, setMatches] = useState<CustomerMatch[] | null>(null);
    const [failed, setFailed] = useState(false);
    const [active, setActive] = useState(0);
    const id = useId();
    const input = useRef<HTMLInputElement>(null);

    useEffect(() => {
        const q = text.trim();
        setMatches(null);
        setFailed(false);
        if (q.length < 2) return;
        let current = true;
        const timer = setTimeout(() => {
            api.customers({ q }).then(
                (found) => {
                    if (!current) return;
                    setMatches(found);
                    setActive(0);
                },
                () => current && setFailed(true),
            );
        }, 200);

        return () => {
            current = false;
            clearTimeout(timer);
        };
    }, [api, text]);

    const choose = (customer: CustomerMatch) => {
        setText('');
        onChange(customer);
    };

    const onKeyDown = (event: KeyboardEvent) => {
        if (event.key === 'Escape' && text) {
            // Chiude i risultati, non la finestra che contiene il campo.
            event.preventDefault();
            event.stopPropagation();
            setText('');
        }
        if (!matches?.length) {
            if (event.key === 'Enter') event.preventDefault();

            return;
        }
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            setActive((active + (event.key === 'ArrowDown' ? 1 : -1) + matches.length) % matches.length);
        }
        if (event.key === 'Enter') {
            event.preventDefault();
            choose(matches[active]);
        }
    };

    if (value) {
        return (
            <div className={`${INPUT} flex items-center justify-between gap-2`}>
                <span className="truncate">{value.name}</span>
                <button type="button" aria-label={`Togli ${value.name}`} onClick={() => onChange(null)} className={`rounded text-ink-500 hover:text-ink-800 ${FOCUS}`}>
                    <Icon name="x" className="h-3.5 w-3.5" />
                </button>
            </div>
        );
    }

    const open = matches !== null || failed;

    return (
        <div className="relative" onBlur={(event) => !event.currentTarget.contains(event.relatedTarget) && setText('')}>
            <input
                ref={input}
                role="combobox"
                aria-label={label}
                aria-expanded={open}
                aria-controls={`${id}-list`}
                aria-activedescendant={matches?.length ? `${id}-${active}` : undefined}
                aria-autocomplete="list"
                autoComplete="off"
                data-autofocus={autoFocus || undefined}
                value={text}
                onChange={(event) => setText(event.target.value)}
                onKeyDown={onKeyDown}
                placeholder="Cerca per nome"
                className={INPUT}
            />
            {open && (
                <ul id={`${id}-list`} role="listbox" aria-label={label} className="absolute inset-x-0 top-full z-20 mt-1 max-h-60 overflow-y-auto rounded-lg border border-ink-200 bg-white py-1 shadow-lg">
                    {matches?.map((customer, index) => (
                        <li
                            key={customer.id}
                            id={`${id}-${index}`}
                            role="option"
                            aria-selected={index === active}
                            // mousedown: il click arriverebbe dopo il blur che chiude l'elenco.
                            onMouseDown={(event) => {
                                event.preventDefault();
                                choose(customer);
                            }}
                            className={`cursor-pointer truncate px-2.5 py-1.5 text-sm ${index === active ? 'bg-brand-50 text-brand-700' : 'hover:bg-ink-50'}`}
                        >
                            {customer.name}
                        </li>
                    ))}
                    {(failed || matches?.length === 0) && <li className="px-2.5 py-1.5 text-sm text-ink-600">{failed ? 'Ricerca non riuscita. Riprova.' : 'Nessun cliente trovato.'}</li>}
                </ul>
            )}
        </div>
    );
}
