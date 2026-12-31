import { useEffect, useRef, useState } from 'react';
import { ApiError, errorText, type Api } from './api';

const wait = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

/** Chiede un testo al modello e torna a controllare finché non è pronto. */
export function useAi(api: Api, ticket: number, task: 'summary' | 'reply', onText: (text: string) => void) {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const mounted = useRef(true);

    useEffect(() => {
        mounted.current = true;

        return () => {
            mounted.current = false;
        };
    }, []);

    const ask = async () => {
        setBusy(true);
        setError(null);
        try {
            const id = await api.askAi(ticket, task);
            while (mounted.current) {
                await wait(1500);
                const answer = await api.aiAnswer(ticket, id);
                if (!mounted.current || answer.status === 'working') continue;
                if (answer.status === 'failed') throw new ApiError(answer.message ?? 'Non è stato possibile preparare il testo.');
                onText(answer.text ?? '');
                break;
            }
        } catch (cause) {
            if (mounted.current) setError(errorText(cause));
        } finally {
            if (mounted.current) setBusy(false);
        }
    };

    return { ask, busy, error };
}
