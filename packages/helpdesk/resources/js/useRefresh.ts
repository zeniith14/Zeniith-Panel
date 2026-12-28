import { useEffect } from 'react';

const EVERY = 60_000;

/** Ricarica ogni minuto, e quando si torna sulla scheda del browser dopo un po'. */
export function useRefresh(load: () => void): void {
    useEffect(() => {
        let last = Date.now();
        const tick = () => {
            if (document.hidden || Date.now() - last < EVERY - 1000) return;
            last = Date.now();
            load();
        };
        const timer = setInterval(tick, EVERY);
        document.addEventListener('visibilitychange', tick);

        return () => {
            clearInterval(timer);
            document.removeEventListener('visibilitychange', tick);
        };
    }, [load]);
}
