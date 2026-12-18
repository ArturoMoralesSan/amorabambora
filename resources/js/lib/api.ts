/** Error con los mensajes de validación que devuelve Laravel. */
export class ApiError extends Error {
    constructor(
        message: string,
        public status: number,
        public errors: Record<string, string[]> = {},
    ) {
        super(message);
    }

    /** Primer mensaje útil para mostrar. */
    get first(): string {
        return Object.values(this.errors)[0]?.[0] ?? this.message;
    }
}

const csrf = (): string => decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');

async function request<T>(method: string, url: string, body?: unknown): Promise<T> {
    let response: Response;

    try {
        response = await fetch(url, {
            method,
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': csrf(),
                ...(body ? { 'Content-Type': 'application/json' } : {}),
            },
            body: body ? JSON.stringify(body) : undefined,
        });
    } catch {
        throw new ApiError('Sin conexión. Revisa tu internet e intenta de nuevo.', 0);
    }

    const data = await response.json().catch(() => ({}));

    if (!response.ok) {
        const messages: Record<number, string> = {
            419: 'La sesión expiró. Recarga la página.',
            429: 'Demasiados intentos. Espera un minuto.',
        };

        throw new ApiError(messages[response.status] ?? data.message ?? 'Algo salió mal. Intenta de nuevo.', response.status, data.errors);
    }

    return data as T;
}

export const getJson = <T>(url: string): Promise<T> => request<T>('GET', url);
export const postJson = <T>(url: string, body: unknown = {}): Promise<T> => request<T>('POST', url, body);
