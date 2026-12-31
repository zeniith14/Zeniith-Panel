import { motion } from 'motion/react';
import { useLayoutEffect, useRef, type ButtonHTMLAttributes, type KeyboardEvent, type ReactNode } from 'react';
import { BASE, FAST, PANEL, PRESS } from './motion';

export const FOCUS = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-500';

export const FIELD =
    'rounded-lg border border-ink-200 bg-white px-2.5 py-1.5 text-sm text-ink-800 placeholder:text-ink-500 focus:border-brand-500 focus:outline-2 focus:outline-brand-200 disabled:bg-ink-50 disabled:text-ink-600';
export const INPUT = `w-full ${FIELD}`;

const VARIANT = {
    primary: 'bg-brand-600 text-white hover:bg-brand-700',
    secondary: 'border border-ink-200 bg-white text-ink-700 hover:bg-ink-50',
    danger: 'bg-critical-600 text-white hover:bg-critical-700',
    ghost: 'text-ink-600 hover:bg-ink-100',
};

export function Button({
    variant = 'secondary',
    className = '',
    ...props
}: ButtonHTMLAttributes<HTMLButtonElement> & { variant?: keyof typeof VARIANT }) {
    return (
        <button
            type="button"
            {...props}
            className={`inline-flex items-center justify-center gap-1.5 whitespace-nowrap rounded-lg px-3 py-1.5 text-sm font-semibold disabled:pointer-events-none disabled:opacity-50 ${VARIANT[variant]} ${FOCUS} ${PRESS} ${className}`}
        />
    );
}

// Stessi tracciati di resources/views/components/icon.blade.php.
const ICONS = {
    bolt: 'M13 3 4 14h7l-1 7 9-11h-7l1-7Z',
    plus: 'M12 5v14M5 12h14',
    x: 'M18 6 6 18M6 6l12 12',
    search: 'M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm10 2-4.3-4.3',
    check: 'm5 12.5 4.5 4.5L19 7.5',
    alert: 'M12 4 2.5 20h19L12 4Zm0 6.5v4M12 17.5h.01',
    back: 'M19 12H5m6-6-6 6 6 6',
    clip: 'm20 11.5-8.2 8.2a5 5 0 0 1-7.1-7.1l8.5-8.5a3.3 3.3 0 0 1 4.7 4.7l-8.4 8.4a1.7 1.7 0 0 1-2.4-2.4l7.7-7.6',
    lock: 'M6 11h12v9H6zM8.5 11V8a3.5 3.5 0 0 1 7 0v3',
    clock: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm0-14v5l3.5 2',
    trash: 'M4 7h16M10 11v6m4-6v6M6 7l1 13h10l1-13M9 7V4h6v3',
    edit: 'M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16v4Zm9.5-13.5 4 4',
};

export function Icon({ name, className = 'h-4 w-4' }: { name: keyof typeof ICONS; className?: string }) {
    return (
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true" className={`shrink-0 ${className}`}>
            <path d={ICONS[name]} stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" />
        </svg>
    );
}

export function Skeleton({ className }: { className: string }) {
    return <div aria-hidden="true" className={`skeleton-shimmer rounded-md bg-ink-200 motion-reduce:after:hidden ${className}`} />;
}

/**
 * Drawer e modali. Un <dialog> nativo dà gratis focus trap, Esc, sfondo
 * inerte e ritorno del focus; AnimatePresence lo tiene montato per l'uscita.
 */
export function Overlay({ label, kind, onClose, children }: { label: string; kind: 'drawer' | 'modal'; onClose: () => void; children: ReactNode }) {
    const ref = useRef<HTMLDialogElement>(null);

    useLayoutEffect(() => {
        const dialog = ref.current!;
        dialog.showModal();
        dialog.querySelector<HTMLElement>('[data-autofocus]')?.focus({ preventScroll: true });

        return () => dialog.close();
    }, []);

    const drawer = kind === 'drawer';

    return (
        <dialog
            ref={ref}
            aria-label={label}
            onKeyDown={(event) => {
                if (event.key !== 'Escape') return;
                event.preventDefault();
                onClose();
            }}
            onCancel={(event) => {
                event.preventDefault();
                onClose();
            }}
            // Il browser può chiudere il dialog senza passare da "cancel" (gesto
            // Indietro su Android): lo riapriamo e lasciamo decidere a onClose,
            // che potrebbe dover chiedere conferma.
            onClose={() => {
                if (!ref.current?.isConnected || ref.current.open) return;
                ref.current.showModal();
                onClose();
            }}
            className={`fixed inset-0 m-0 h-dvh max-h-none w-screen max-w-none overflow-hidden bg-transparent p-0 text-ink-800 backdrop:bg-transparent ${drawer ? '' : 'open:grid open:place-items-center'}`}
        >
            <motion.div
                aria-hidden="true"
                className="absolute inset-0 bg-ink-950/40"
                initial={{ opacity: 0 }}
                animate={{ opacity: 1 }}
                exit={{ opacity: 0, transition: FAST }}
                transition={BASE}
                onMouseDown={onClose}
            />
            <motion.div
                tabIndex={-1}
                data-autofocus={drawer || undefined}
                className={
                    drawer
                        ? 'absolute inset-y-0 right-0 flex w-full max-w-[500px] flex-col border-l border-ink-200 bg-white outline-none'
                        : 'relative flex max-h-[calc(100dvh-2rem)] w-[calc(100vw-2rem)] max-w-lg flex-col rounded-xl border border-ink-200 bg-white outline-none'
                }
                initial={drawer ? { x: '100%' } : { opacity: 0, y: 8, scale: 0.98 }}
                animate={drawer ? { x: 0, opacity: 1 } : { opacity: 1, y: 0, scale: 1 }}
                exit={drawer ? { x: '100%', opacity: 0, transition: BASE } : { opacity: 0, scale: 0.98, transition: FAST }}
                transition={drawer ? PANEL : BASE}
            >
                {children}
            </motion.div>
        </dialog>
    );
}

export interface TabItem<T extends string> {
    id: T;
    label: string;
}

/** Tab con indicatore condiviso (layoutId). Frecce, Inizio e Fine da tastiera. */
export function Tabs<T extends string>({
    id,
    label,
    items,
    value,
    onChange,
}: {
    id: string;
    label: string;
    items: TabItem<T>[];
    value: T;
    onChange: (value: T) => void;
}) {
    const list = useRef<HTMLDivElement>(null);

    const onKeyDown = (event: KeyboardEvent) => {
        const index = items.findIndex((item) => item.id === value);
        const moves: Record<string, number> = { ArrowRight: index + 1, ArrowLeft: index - 1, Home: 0, End: items.length - 1 };
        const next = moves[event.key];
        if (next === undefined) return;
        event.preventDefault();
        const target = (next + items.length) % items.length;
        onChange(items[target].id);
        list.current?.querySelectorAll<HTMLElement>('[role=tab]')[target]?.focus();
    };

    return (
        <div ref={list} role="tablist" aria-label={label} onKeyDown={onKeyDown} className="flex gap-4">
            {items.map((item) => {
                const active = item.id === value;

                return (
                    <button
                        key={item.id}
                        type="button"
                        role="tab"
                        id={`${id}-tab-${item.id}`}
                        aria-controls={`${id}-panel`}
                        aria-selected={active}
                        tabIndex={active ? 0 : -1}
                        onClick={() => onChange(item.id)}
                        className={`relative py-2 text-sm font-semibold ${active ? 'text-ink-900' : 'text-ink-500 hover:text-ink-800'} ${FOCUS}`}
                    >
                        {item.label}
                        {active && (
                            <motion.span layoutId={`${id}-indicator`} transition={BASE} className="absolute inset-x-0 -bottom-px h-0.5 bg-brand-600" />
                        )}
                    </button>
                );
            })}
        </div>
    );
}
