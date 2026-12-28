import type { ActivityInput, RecordState } from './types';

export class ApiError extends Error {}

const csrf = (): string => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

const messageFor = (status: number, body: { message?: string; errors?: Record<string, string[]> } | null): string => {
    if (status === 401 || status === 419) return 'La sessione è scaduta. Ricarica la pagina e accedi di nuovo.';
    if (status === 403) return 'Non hai il permesso per questa operazione.';
    if (status === 404) return 'Questo elemento non esiste più. Ricarica la pagina.';
    if (status === 422 && body?.errors) return Object.values(body.errors)[0][0];

    return 'Il server non ha completato la richiesta. Riprova tra poco.';
};

/** Ogni chiamata risponde con lo stato completo aggiornato della scheda. */
export function createApi(baseUrl: string) {
    const request = async (method: string, path: string, limit: number, data?: unknown): Promise<RecordState> => {
        let response: Response;
        try {
            response = await fetch(`${baseUrl}${path}?limit=${limit}`, {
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
        if (!response.ok || body === null) throw new ApiError(messageFor(response.status, body));

        return body as RecordState;
    };

    return {
        load: (limit: number) => request('GET', '', limit),
        addNote: (limit: number, body: string) => request('POST', '/notes', limit, { body }),
        deleteNote: (limit: number, id: number) => request('DELETE', `/notes/${id}`, limit),
        addActivity: (limit: number, input: ActivityInput) => request('POST', '/activities', limit, input),
        updateActivity: (limit: number, id: number, input: ActivityInput) => request('PUT', `/activities/${id}`, limit, input),
        completeActivity: (limit: number, id: number, completed: boolean) => request('PATCH', `/activities/${id}/completed`, limit, { completed }),
        deleteActivity: (limit: number, id: number) => request('DELETE', `/activities/${id}`, limit),
    };
}
