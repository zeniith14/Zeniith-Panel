import type { Activity as Todo } from '../../../../resources/js/shared/ActivityList';
import type { Activity, AgendaItem, Duplicate, Lead, LeadInput, Stage, StageDef } from './types';

export type TodoInput = { type: string; summary: string; due_date: string; assigned_to_id: number | null };
export type StageInput = { name: string; probability: number };
type TodoResponse = { todos: Todo[]; lead: Lead };
type StageResponse = { stages: StageDef[] };

export class ApiError extends Error {
    constructor(
        message: string,
        readonly fields: Record<string, string[]> = {},
    ) {
        super(message);
    }
}

const csrf = (): string => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

const messageFor = (status: number, body: { message?: string } | null): string => {
    if (status === 401 || status === 419) return 'La sessione è scaduta. Ricarica la pagina e accedi di nuovo.';
    if (status === 403) return 'Non hai il permesso per questa operazione.';
    if (status === 404) return 'Questo elemento non esiste più o non è più tuo. Ricarica la pagina.';
    if (status === 422 && body?.message) return body.message;

    return 'Il server non ha completato la richiesta. Riprova tra poco.';
};

export function createApi(baseUrl: string) {
    async function request<T>(method: string, path = '', data?: unknown): Promise<T> {
        let response: Response;
        try {
            response = await fetch(baseUrl + path, {
                method,
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                    ...(data === undefined ? {} : { 'Content-Type': 'application/json' }),
                },
                body: data === undefined ? undefined : JSON.stringify(data),
            });
        } catch {
            throw new ApiError('Connessione assente. Controlla la rete e riprova.');
        }

        const body = await response.json().catch(() => null);
        if (!response.ok || body === null) {
            throw new ApiError(messageFor(response.status, body), body?.errors);
        }

        return body as T;
    }

    // Un campo svuotato deve arrivare come null, non come stringa vuota.
    const clean = (input: LeadInput) => Object.fromEntries(Object.entries(input).map(([key, value]) => [key, value.trim() || null]));

    return {
        board: () => request<{ leads: Lead[]; stages: StageDef[]; lost_reasons: string[] }>('GET', '/board'),
        duplicates: (id: number) => request<{ duplicates: Duplicate[] }>('GET', `/${id}/duplicates`).then((r) => r.duplicates),
        merge: (id: number, duplicateId: number) => request<{ lead: Lead; removed: number }>('POST', `/${id}/merge`, { duplicate_id: duplicateId }),
        agenda: () => request<{ todos: AgendaItem[] }>('GET', '/agenda').then((r) => r.todos),
        todos: (id: number) => request<TodoResponse>('GET', `/${id}/todos`),
        saveTodo: (id: number, input: TodoInput, todo?: number) =>
            request<TodoResponse>(todo ? 'PATCH' : 'POST', `/${id}/todos${todo ? `/${todo}` : ''}`, input),
        completeTodo: (id: number, todo: number) => request<TodoResponse>('PATCH', `/${id}/todos/${todo}/complete`),
        removeTodo: (id: number, todo: number) => request<TodoResponse>('DELETE', `/${id}/todos/${todo}`),
        quote: (id: number) => request<{ url: string }>('POST', `/${id}/quote`),
        addStage: (input: StageInput) => request<StageResponse>('POST', '/stages', input).then((r) => r.stages),
        saveStage: (id: number, input: StageInput) => request<StageResponse>('PATCH', `/stages/${id}`, input).then((r) => r.stages),
        orderStages: (ids: number[]) => request<StageResponse>('PUT', '/stages/order', { ids }).then((r) => r.stages),
        removeStage: (id: number, moveTo: Stage) => request<StageResponse>('DELETE', `/stages/${id}`, { move_to: moveTo }).then((r) => r.stages),
        activities: (id: number) => request<{ activities: Activity[] }>('GET', `/${id}/activities`).then((r) => r.activities),
        create: (input: LeadInput) => request<{ lead: Lead; warning: string | null }>('POST', '', clean(input)),
        update: (id: number, input: LeadInput) => request<{ lead: Lead }>('PATCH', `/${id}`, clean(input)).then((r) => r.lead),
        move: (id: number, stage: Stage, lostReason?: string) =>
            request<{ lead: Lead }>('PATCH', `/${id}/stage`, { stage, lost_reason: lostReason }).then((r) => r.lead),
        addNote: (id: number, content: string) => request<{ lead: Lead }>('POST', `/${id}/activities`, { content }).then((r) => r.lead),
        convert: (id: number) => request<{ lead: Lead }>('POST', `/${id}/convert`).then((r) => r.lead),
        remove: (id: number) => request<{ deleted: true }>('DELETE', `/${id}`),
    };
}

export type Api = ReturnType<typeof createApi>;
