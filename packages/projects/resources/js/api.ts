import type { State } from './types';

export class ApiError extends Error {}

const csrf = (): string => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

/** Ogni chiamata risponde con lo stato completo aggiornato del progetto. */
export function createApi(base: string) {
    return async (method: string, path: string, data?: unknown): Promise<State> => {
        let response: Response;
        try {
            response = await fetch(base + path, {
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
            if (response.status === 419 || response.status === 401) throw new ApiError('La sessione è scaduta. Ricarica la pagina.');
            if (response.status === 422 && body?.errors) throw new ApiError((Object.values(body.errors) as string[][])[0][0]);
            throw new ApiError('Il server non ha completato la richiesta. Riprova tra poco.');
        }

        return body as State;
    };
}
