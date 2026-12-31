import { useState } from 'react';
import type { Api } from './api';
import { useAi } from './useAi';
import { Button, Icon } from './ui';

/** Il riassunto si legge e basta: non viene salvato nel ticket. */
export function AiSummary({ api, ticket }: { api: Api; ticket: number }) {
    const [summary, setSummary] = useState('');
    const { ask, busy, error } = useAi(api, ticket, 'summary', setSummary);

    return (
        <section aria-label="Riassunto con IA" aria-busy={busy} className="rounded-xl border border-ink-200 bg-white px-4 py-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-xs text-ink-600">{summary ? 'Riassunto scritto dall’IA: controllalo.' : 'Riassunto del ticket con l’IA.'}</p>
                <Button onClick={() => void ask()} disabled={busy}>
                    <Icon name="bolt" />
                    {busy ? 'Sto scrivendo…' : summary ? 'Rifai' : 'Riassumi'}
                </Button>
            </div>
            <div role="status">
                {summary && <p className="mt-2 whitespace-pre-wrap break-words text-sm text-ink-800">{summary}</p>}
            </div>
            {error && (
                <p role="alert" className="mt-2 text-xs text-critical-600">
                    {error}
                </p>
            )}
        </section>
    );
}
