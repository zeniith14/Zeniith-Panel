const time = new Intl.DateTimeFormat('it-IT', { hour: '2-digit', minute: '2-digit' });
const day = new Intl.DateTimeFormat('it-IT', { day: 'numeric', month: 'short' });
const dayYear = new Intl.DateTimeFormat('it-IT', { day: 'numeric', month: 'short', year: 'numeric' });

/** "2026-12-28" nel fuso di chi guarda: toISOString() darebbe il giorno UTC. */
export const isoDay = (date: Date): string =>
    `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;

export const addDays = (days: number): string => {
    const date = new Date();
    date.setDate(date.getDate() + days);

    return isoDay(date);
};

const short = (date: Date): string => (date.getFullYear() === new Date().getFullYear() ? day : dayYear).format(date);

/** "oggi, 11:20", "ieri, 9:05", poi solo il giorno. */
export const formatWhen = (iso: string): string => {
    const date = new Date(iso);
    const key = isoDay(date);
    if (key === addDays(0)) return `oggi, ${time.format(date)}`;
    if (key === addDays(-1)) return `ieri, ${time.format(date)}`;

    return short(date);
};

export type DueState = 'overdue' | 'today' | 'planned';

/** Le date ISO si confrontano come testo, senza passare dal fuso orario. */
export const dueState = (due: string): DueState => (due < addDays(0) ? 'overdue' : due === addDays(0) ? 'today' : 'planned');

export const formatDue = (due: string): string => {
    if (due === addDays(0)) return 'Oggi';
    if (due === addDays(1)) return 'Domani';
    const [y, m, d] = due.split('-').map(Number);

    return short(new Date(y, m - 1, d));
};
