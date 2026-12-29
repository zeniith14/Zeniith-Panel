export class ApiError extends Error {}

const csrf = (): string => document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';

export async function request<T>(url: string, method = 'GET', data?: unknown): Promise<T> {
    let response: Response;
    try {
        response = await fetch(url, {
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

    return body as T;
}
