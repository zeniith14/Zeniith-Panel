import type { Priority } from './types';

const LEVEL: Record<Priority, number> = { low: 1, medium: 2, high: 3, urgent: 4 };
const COLOR: Record<Priority, string> = { low: 'text-ink-400', medium: 'text-ink-600', high: 'text-warning-600', urgent: 'text-critical-600' };

/** Barre crescenti: la priorità si legge anche senza distinguere i colori. */
export function PriorityMark({ priority, name }: { priority: Priority; name: string }) {
    return (
        <span title={`Priorità ${name.toLowerCase()}`} className={`inline-flex shrink-0 items-center ${COLOR[priority]}`}>
            <svg viewBox="0 0 16 12" aria-hidden="true" className="h-3 w-4">
                {[1, 2, 3, 4].map((bar) => (
                    <rect key={bar} x={(bar - 1) * 4} y={12 - bar * 3} width="3" height={bar * 3} rx="0.5" fill="currentColor" opacity={bar <= LEVEL[priority] ? 1 : 0.2} />
                ))}
            </svg>
            <span className="sr-only">Priorità {name.toLowerCase()}</span>
        </span>
    );
}
