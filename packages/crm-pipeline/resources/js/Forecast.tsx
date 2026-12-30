import { useMemo } from 'react';
import { formatEuro, sumValue, weightedValue } from './format';
import { useStages } from './stages';
import { isOpen, type Lead } from './types';

const monthName = new Intl.DateTimeFormat('it-IT', { month: 'long', year: 'numeric' });

/** "2026-12" del giorno locale: per le vinte la data è un istante, non un giorno. */
const monthOfInstant = (iso: string): string => {
    const date = new Date(iso);

    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
};

const monthLabel = (month: string): string => {
    if (!month) return 'Senza data prevista';
    const [year, number] = month.split('-').map(Number);

    return monthName.format(new Date(year, number - 1, 1));
};

interface Row {
    key: string;
    label: string;
    open: Lead[];
    won: Lead[];
}

/** Quanto si può aspettare: per mese di chiusura prevista e per persona. */
export function Forecast({ leads }: { leads: Lead[] }) {
    const { probability } = useStages();

    const { months, people } = useMemo(() => {
        const group = (key: (lead: Lead) => string, label: (key: string) => string): Row[] => {
            const rows = new Map<string, Row>();
            for (const lead of leads) {
                if (lead.stage === 'lost') continue;
                const id = key(lead);
                const row = rows.get(id) ?? { key: id, label: label(id), open: [], won: [] };
                (isOpen(lead) ? row.open : row.won).push(lead);
                rows.set(id, row);
            }

            return [...rows.values()];
        };

        return {
            months: group(
                (lead) => (isOpen(lead) ? (lead.expected_close_date?.slice(0, 7) ?? '') : monthOfInstant(lead.stage_changed_at ?? new Date().toISOString())),
                monthLabel,
            ).sort((a, b) => (a.key || '9999').localeCompare(b.key || '9999')),
            people: group(
                (lead) => lead.owner?.name ?? '',
                (name) => name || 'Senza responsabile',
            ).sort((a, b) => a.label.localeCompare(b.label, 'it')),
        };
    }, [leads]);

    const table = (title: string, first: string, rows: Row[]) => (
        <section className="overflow-x-auto rounded-xl border border-ink-200 bg-white">
            <table className="w-full min-w-[560px] text-sm">
                <caption className="border-b border-ink-200 px-3 py-2 text-left font-semibold text-ink-900">{title}</caption>
                <thead className="bg-ink-50 text-xs text-ink-600">
                    <tr>
                        <th scope="col" className="px-3 py-2 text-left font-semibold">{first}</th>
                        {['Aperti', 'Valore in trattativa', 'Previsto', 'Vinto'].map((label) => (
                            <th key={label} scope="col" className="px-3 py-2 text-right font-semibold">{label}</th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y divide-ink-100 tabular-nums">
                    {rows.map((row) => (
                        <tr key={row.key}>
                            <th scope="row" className="px-3 py-1.5 text-left font-medium capitalize text-ink-900">{row.label}</th>
                            <td className="px-3 py-1.5 text-right">{row.open.length}</td>
                            <td className="px-3 py-1.5 text-right">{formatEuro(sumValue(row.open))}</td>
                            <td className="px-3 py-1.5 text-right font-semibold">{formatEuro(weightedValue(row.open, probability))}</td>
                            <td className="px-3 py-1.5 text-right text-success-700">{formatEuro(sumValue(row.won))}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </section>
    );

    return (
        <div className="space-y-4">
            {table('Per mese', 'Mese', months)}
            {table('Per persona', 'Responsabile', people)}
            <p className="text-xs text-ink-500">Previsto: il valore di ogni lead aperto per la probabilità della sua fase.</p>
        </div>
    );
}
