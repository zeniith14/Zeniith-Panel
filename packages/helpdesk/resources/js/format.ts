import type { SlaTarget, TicketSummary } from './types';

const shortDate = new Intl.DateTimeFormat('it-IT', { day: 'numeric', month: 'short' });
const longDate = new Intl.DateTimeFormat('it-IT', { day: 'numeric', month: 'short', year: 'numeric' });
const time = new Intl.DateTimeFormat('it-IT', { hour: '2-digit', minute: '2-digit' });

const HOUR = 3_600_000;
const DAY = 24 * HOUR;

/** "2026-12-28" va letta come data locale: new Date() la prenderebbe in UTC. */
const parseDay = (day: string): Date => {
    const [y, m, d] = day.split('-').map(Number);

    return new Date(y, m - 1, d);
};

const near = (date: Date): string => (Math.abs(date.getTime() - Date.now()) < 300 * DAY ? shortDate : longDate).format(date);

export const formatDay = (day: string): string => near(parseDay(day));

export const isPastDay = (day: string): boolean => parseDay(day).getTime() < new Date().setHours(0, 0, 0, 0);

/** Oggi basta l'ora, negli altri giorni serve anche la data. */
export const formatMoment = (iso: string): string => {
    const date = new Date(iso);

    return date.toDateString() === new Date().toDateString() ? time.format(date) : `${near(date)}, ${time.format(date)}`;
};

export const formatElapsed = (iso: string): string => {
    const elapsed = Math.max(0, Date.now() - new Date(iso).getTime());
    if (elapsed < HOUR) return `${Math.max(1, Math.round(elapsed / 60_000))} min`;
    if (elapsed < DAY) return `${Math.floor(elapsed / HOUR)} h`;

    return `${Math.floor(elapsed / DAY)} g`;
};

export const formatMinutes = (minutes: number): string => {
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    return [hours && `${hours} h`, (rest || !hours) && `${rest} min`].filter(Boolean).join(' ');
};

export const formatSize = (bytes: number): string => (bytes < 1_048_576 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / 1_048_576).toFixed(1).replace('.', ',')} MB`);

export const initials = (name: string): string =>
    name
        .split(/\s+/)
        .slice(0, 2)
        .map((word) => word[0]?.toUpperCase() ?? '')
        .join('');

export interface SlaState {
    text: string;
    tone: 'late' | 'soon' | 'calm';
}

export const slaState = (target: SlaTarget | null): SlaState | null => {
    if (!target) return null;
    if (target.done_at) return target.late ? { text: 'Fuori tempo', tone: 'late' } : { text: 'In tempo', tone: 'calm' };
    if (target.late) return { text: `Scaduta ${formatMoment(target.due_at)}`, tone: 'late' };
    if (target.paused) return { text: 'In pausa', tone: 'calm' };

    return { text: `Entro ${formatMoment(target.due_at)}`, tone: new Date(target.due_at).getTime() - Date.now() < HOUR ? 'soon' : 'calm' };
};

/** Sulla card c'è posto per una scadenza sola: la prima ancora da rispettare. */
export const nextSla = (ticket: TicketSummary): (SlaState & { label: string }) | null => {
    const { first_response, resolution } = ticket.sla;
    const waitingReply = first_response !== null && !first_response.done_at;
    const state = slaState(waitingReply ? first_response : resolution);

    return state && { ...state, label: waitingReply ? 'Prima risposta' : 'Risoluzione' };
};

export const SLA_TEXT: Record<SlaState['tone'], string> = {
    late: 'font-medium text-critical-600',
    soon: 'font-medium text-warning-600',
    calm: 'text-ink-500',
};
