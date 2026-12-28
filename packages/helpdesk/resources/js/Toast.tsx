import { AnimatePresence, motion } from 'motion/react';
import { useEffect, useRef } from 'react';
import { FAST } from './motion';
import { Icon } from './ui';

export interface ToastMessage {
    key: number;
    text: string;
    error: boolean;
}

export function Toast({ toast, onDone }: { toast: ToastMessage | null; onDone: () => void }) {
    const region = useRef<HTMLDivElement>(null);

    // Popover nativo: è l'unico modo di stare sopra a un <dialog> modale aperto.
    useEffect(() => {
        if (!toast) return;
        region.current?.hidePopover();
        region.current?.showPopover();
        const timer = setTimeout(onDone, toast.error ? 7000 : 3000);

        return () => clearTimeout(timer);
    }, [toast]);

    return (
        <div ref={region} popover="manual" role="status" className="pointer-events-none fixed inset-auto bottom-4 left-1/2 m-0 -translate-x-1/2 overflow-visible border-0 bg-transparent p-0">
            <AnimatePresence mode="wait">
                {toast && (
                    <motion.p
                        key={toast.key}
                        initial={{ opacity: 0, y: 8 }}
                        animate={{ opacity: 1, y: 0 }}
                        exit={{ opacity: 0 }}
                        transition={FAST}
                        className={`flex max-w-sm items-center gap-2 rounded-lg px-3.5 py-2.5 text-sm font-medium text-white ${toast.error ? 'bg-critical-700' : 'bg-ink-900'}`}
                    >
                        <Icon name={toast.error ? 'alert' : 'check'} />
                        {toast.text}
                    </motion.p>
                )}
            </AnimatePresence>
        </div>
    );
}
