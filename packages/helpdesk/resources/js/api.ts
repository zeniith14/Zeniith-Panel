import type { AiAnswer, CustomerMatch, Filters, ListPage, ListStatus, SortColumn, Ticket, TicketSummary } from './types';

export class ApiError extends Error {
    constructor(
        message: string,
        readonly fields: Record<string, string[]> = {},
    ) {
        super(message);
    }
}

export const errorText = (cause: unknown): string => (cause instanceof ApiError ? cause.message : 'Operazione non riuscita. Riprova.');

const csrf = (): string => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

const messageFor = (status: number, body: { message?: string } | null): string => {
    if (status === 401 || status === 419) return 'La sessione è scaduta. Ricarica la pagina e accedi di nuovo.';
    if (status === 403) return 'Non hai il permesso per questa operazione.';
    if (status === 404) return 'Questo elemento non esiste più. Ricarica la pagina.';
    if (status === 413) return 'I file sono troppo pesanti per il server.';
    if (status === 422 && body?.message) return body.message;

    return 'Il server non ha completato la richiesta. Riprova tra poco.';
};

const queryString = (values: object): string => {
    const params = new URLSearchParams();
    Object.entries(values).forEach(([key, value]) => {
        if (value !== '' && value !== null && value !== undefined) params.set(key, String(value));
    });

    return params.size ? `?${params}` : '';
};

export function createApi(baseUrl: string) {
    async function request<T>(method: string, path = '', data?: object): Promise<T> {
        const form = data instanceof FormData;
        let response: Response;
        try {
            response = await fetch(baseUrl + path, {
                method,
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                    ...(data && !form ? { 'Content-Type': 'application/json' } : {}),
                },
                body: form ? data : data && JSON.stringify(data),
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

    const ticket = (method: string, path: string, data?: object) => request<{ ticket: Ticket }>(method, path, data).then((r) => r.ticket);

    return {
        board: (filters: Filters) => request<{ tickets: TicketSummary[]; total: number }>('GET', `/board${queryString(filters)}`),
        list: (filters: Filters, options: { status: ListStatus; sort: SortColumn; direction: 'asc' | 'desc'; page: number }) =>
            request<ListPage>('GET', `/list${queryString({ ...filters, ...options })}`),
        customers: (query: { q?: string; id?: number }) => request<{ customers: CustomerMatch[] }>('GET', `/customers${queryString(query)}`).then((r) => r.customers),
        ticket: (id: number) => ticket('GET', `/${id}/detail`),
        create: (data: object) => ticket('POST', '', data),
        update: (id: number, data: object) => ticket('PATCH', `/${id}`, data),
        /** Il testo arriva dopo: un modello locale può impiegare minuti. */
        askAi: (id: number, task: 'summary' | 'reply') => request<{ answer: string }>('POST', `/${id}/ai/${task}`).then((r) => r.answer),
        aiAnswer: (id: number, answer: string) => request<AiAnswer>('GET', `/${id}/ai-answers/${answer}`),
        addMessage: (id: number, data: FormData) => ticket('POST', `/${id}/messages`, data),
        addActivity: (id: number, data: object) => ticket('POST', `/${id}/activities`, data),
        completeActivity: (id: number, activity: number) => ticket('PATCH', `/${id}/activities/${activity}/complete`),
        removeActivity: (id: number, activity: number) => ticket('DELETE', `/${id}/activities/${activity}`),
        createWorkOrder: (id: number, data: object) => ticket('POST', `/${id}/work-orders`, data),
        linkWorkOrder: (id: number, code: string) => ticket('POST', `/${id}/work-orders/link`, { code }),
        unlinkWorkOrder: (id: number, order: number) => ticket('DELETE', `/${id}/work-orders/${order}`),
    };
}

export type Api = ReturnType<typeof createApi>;
