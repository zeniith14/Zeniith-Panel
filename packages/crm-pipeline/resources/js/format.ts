import { dueState } from '../../../../resources/js/shared/dates';
import type { Lead } from './types';
import { isOpen } from './types';

/** Giorni nello stesso stadio dopo i quali un lead aperto viene segnalato. */
const STALE_AFTER_DAYS = 14;

// useGrouping "always": di suo l'italiano scriverebbe "4800 €" ma "12.000 €".
const euro = new Intl.NumberFormat('it-IT', {
    style: 'currency',
    currency: 'EUR',
    maximumFractionDigits: 0,
    useGrouping: 'always',
} as unknown as Intl.NumberFormatOptions);
const shortDate = new Intl.DateTimeFormat('it-IT', { day: 'numeric', month: 'short' });
const longDate = new Intl.DateTimeFormat('it-IT', { day: 'numeric', month: 'short', year: 'numeric' });
const dateTime = new Intl.DateTimeFormat('it-IT', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });

export const formatEuro = (value: number): string => euro.format(value);
export const formatDateTime = (iso: string): string => dateTime.format(new Date(iso));

/** "2026-12-28" va letta come data locale: new Date() la prenderebbe in UTC. */
const parseDay = (day: string): Date => {
    const [y, m, d] = day.split('-').map(Number);

    return new Date(y, m - 1, d);
};

export const formatDay = (day: string): string => {
    const date = parseDay(day);

    // L'anno serve solo se la data è lontana: a dicembre "9 gen" è già chiaro.
    return (Math.abs(date.getTime() - Date.now()) < 300 * 86_400_000 ? shortDate : longDate).format(date);
};

export const isOverdue = (lead: Lead): boolean => {
    if (!lead.expected_close_date || !isOpen(lead)) {
        return false;
    }
    const today = new Date();
    today.setHours(0, 0, 0, 0);

    return parseDay(lead.expected_close_date) < today;
};

export const daysInStage = (lead: Lead): number =>
    lead.stage_changed_at ? Math.max(0, Math.floor((Date.now() - new Date(lead.stage_changed_at).getTime()) / 86_400_000)) : 0;

export const isStale = (lead: Lead): boolean => isOpen(lead) && daysInStage(lead) >= STALE_AFTER_DAYS;

export const formatDays = (days: number): string => (days === 0 ? 'da oggi' : days === 1 ? 'da 1 giorno' : `da ${days} giorni`);

export const initials = (name: string): string =>
    name
        .split(/\s+/)
        .slice(0, 2)
        .map((word) => word[0]?.toUpperCase() ?? '')
        .join('');

/** Valore per probabilità della fase: quanto ci si può aspettare. */
export const weightedValue = (leads: Lead[], probability: (stage: string) => number): number =>
    leads.reduce((sum, lead) => sum + ((lead.estimated_value ?? 0) * probability(lead.stage)) / 100, 0);

/** Da chiamare o seguire: la prossima attività è oggi o è già passata. */
export const isDue = (lead: Lead): boolean => isOpen(lead) && lead.next_todo !== null && dueState(lead.next_todo.due_date) !== 'planned';

export const sumValue = (leads: Lead[]): number => leads.reduce((sum, lead) => sum + (lead.estimated_value ?? 0), 0);
