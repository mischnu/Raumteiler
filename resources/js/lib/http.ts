/**
 * Kleiner fetch-Wrapper für JSON-Endpunkte (mit CSRF-Schutz).
 */
function xsrfToken(): string | null {
    const match = document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='));
    return match ? decodeURIComponent(match.split('=')[1]) : null;
}

export class HttpError extends Error {
    constructor(
        public status: number,
        public errors: Record<string, string[]> = {},
        message = 'Anfrage fehlgeschlagen',
    ) {
        super(message);
    }
}

export async function http<T>(url: string, options: { method?: string; body?: unknown } = {}): Promise<T> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };
    const token = xsrfToken();
    if (token) headers['X-XSRF-TOKEN'] = token;
    if (options.body !== undefined) headers['Content-Type'] = 'application/json';

    const res = await fetch(url, {
        method: options.method ?? (options.body !== undefined ? 'POST' : 'GET'),
        headers,
        credentials: 'same-origin',
        body: options.body !== undefined ? JSON.stringify(options.body) : undefined,
    });

    if (!res.ok) {
        let data: { message?: string; errors?: Record<string, string[]> } = {};
        try {
            data = await res.json();
        } catch {
            /* ignore */
        }
        throw new HttpError(res.status, data.errors ?? {}, data.message);
    }

    return res.json() as Promise<T>;
}
