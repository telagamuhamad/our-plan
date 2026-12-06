/**
 * Klien API v1. PWA memakai cookie sesi Sanctum (bukan token):
 * sebelum request yang mengubah data, cookie XSRF-TOKEN diambil dari
 * /sanctum/csrf-cookie lalu dikirim balik di header X-XSRF-TOKEN.
 */

export type ValidationErrors = Record<string, string[]>;

export class ApiError extends Error {
    readonly status: number;
    readonly errors: ValidationErrors;

    constructor(message: string, status: number, errors: ValidationErrors = {}) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.errors = errors;
    }

    /** Pesan pertama untuk sebuah field, bila ada. */
    field(name: string): string | undefined {
        return this.errors[name]?.[0];
    }
}

type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

export interface RequestOptions {
    method?: Method;
    body?: unknown;
    signal?: AbortSignal;
}

const BASE = '/api/v1';
const OFFLINE_MESSAGE = 'Tidak ada koneksi. Coba lagi saat sinyal kembali.';

export function readXsrfToken(): string | undefined {
    const match = document.cookie.split('; ').find((part) => part.startsWith('XSRF-TOKEN='));

    return match ? decodeURIComponent(match.slice('XSRF-TOKEN='.length)) : undefined;
}

export async function ensureCsrfCookie(force = false): Promise<void> {
    if (!force && readXsrfToken()) {
        return;
    }

    await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
}

async function send(path: string, { method = 'GET', body, signal }: RequestOptions): Promise<Response> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    const token = readXsrfToken();
    if (token) {
        headers['X-XSRF-TOKEN'] = token;
    }

    let payload: BodyInit | undefined;
    if (body instanceof FormData) {
        payload = body;
    } else if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
        payload = JSON.stringify(body);
    }

    return fetch(BASE + path, { method, headers, body: payload, signal, credentials: 'same-origin' });
}

export async function api<T = unknown>(path: string, options: RequestOptions = {}): Promise<T> {
    const method = options.method ?? 'GET';

    let response: Response;
    try {
        if (method !== 'GET') {
            await ensureCsrfCookie();
        }

        response = await send(path, options);

        // 419 = token CSRF kedaluwarsa (mis. sesi lama): ambil ulang sekali lalu coba lagi.
        if (response.status === 419) {
            await ensureCsrfCookie(true);
            response = await send(path, options);
        }
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            throw error;
        }

        throw new ApiError(OFFLINE_MESSAGE, 0);
    }

    if (response.status === 204) {
        return undefined as T;
    }

    const json = (await response.json().catch(() => null)) as { message?: string; errors?: ValidationErrors } | null;

    if (!response.ok) {
        throw new ApiError(json?.message ?? 'Terjadi kesalahan. Coba lagi.', response.status, json?.errors ?? {});
    }

    return json as T;
}

/** Bentuk respons sukses API v1: { data: ... }. */
export async function apiData<T>(path: string, options: RequestOptions = {}): Promise<T> {
    // 204 No Content → undefined.
    const json = await api<{ data: T } | undefined>(path, options);

    return json?.data as T;
}
