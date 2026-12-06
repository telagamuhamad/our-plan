import { describe, expect, it, vi } from 'vitest';
import { ApiError, api, apiData } from './api';

function respond(status: number, body?: unknown) {
    return new Response(body === undefined ? null : JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
}

describe('api client', () => {
    it('fetches the CSRF cookie before a write and sends it back as X-XSRF-TOKEN', async () => {
        const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
            if (String(input) === '/sanctum/csrf-cookie') {
                document.cookie = 'XSRF-TOKEN=abc%3D%3D; path=/';
                return respond(204);
            }
            return respond(200, { data: { ok: true } });
        });

        await expect(apiData('/couple/invite', { method: 'POST' })).resolves.toEqual({ ok: true });

        expect(fetchMock.mock.calls[0][0]).toBe('/sanctum/csrf-cookie');
        const [url, init] = fetchMock.mock.calls[1];
        expect(url).toBe('/api/v1/couple/invite');
        expect(init?.credentials).toBe('same-origin');
        expect((init?.headers as Record<string, string>)['X-XSRF-TOKEN']).toBe('abc==');
    });

    it('does not request a CSRF cookie for GET', async () => {
        const fetchMock = vi.spyOn(globalThis, 'fetch').mockResolvedValue(respond(200, { data: [] }));

        await api('/me');

        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('turns validation errors into an ApiError with field messages', async () => {
        document.cookie = 'XSRF-TOKEN=t; path=/';
        vi.spyOn(globalThis, 'fetch').mockResolvedValue(respond(422, { message: 'Validasi gagal.', errors: { login: ['Salah.'] } }));

        const error = await api('/auth/login', { method: 'POST', body: {} }).catch((e: unknown) => e);

        expect(error).toBeInstanceOf(ApiError);
        expect((error as ApiError).status).toBe(422);
        expect((error as ApiError).field('login')).toBe('Salah.');
    });

    it('refreshes an expired CSRF token once (419) and retries', async () => {
        document.cookie = 'XSRF-TOKEN=old; path=/';
        const fetchMock = vi
            .spyOn(globalThis, 'fetch')
            .mockResolvedValueOnce(respond(419, { message: 'expired' }))
            .mockResolvedValueOnce(respond(204))
            .mockResolvedValueOnce(respond(200, { data: 1 }));

        await expect(apiData('/couple/confirm', { method: 'POST' })).resolves.toBe(1);
        expect(fetchMock.mock.calls.map((call) => String(call[0]))).toEqual(['/api/v1/couple/confirm', '/sanctum/csrf-cookie', '/api/v1/couple/confirm']);
    });

    it('returns undefined for 204 and reports network failures as offline', async () => {
        document.cookie = 'XSRF-TOKEN=t; path=/';
        vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(respond(204)).mockRejectedValueOnce(new TypeError('Failed to fetch'));

        await expect(apiData('/auth/logout', { method: 'POST' })).resolves.toBeUndefined();

        const error = (await api('/me').catch((e: unknown) => e)) as ApiError;
        expect(error.status).toBe(0);
        expect(error.message).toMatch(/koneksi/);
    });
});
