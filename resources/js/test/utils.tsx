import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render } from '@testing-library/react';
import { RouterProvider, createMemoryRouter } from 'react-router';
import { vi } from 'vitest';
import { routes } from '@/app/router';

type Handler = (init: { method: string; body: unknown }) => { status?: number; body?: unknown };

/**
 * Stub fetch per "METHOD /path" (path tanpa /api/v1). Request yang tidak
 * terdaftar gagal dengan jelas supaya test tidak diam-diam lolos.
 */
export function mockApi(handlers: Record<string, Handler | { status?: number; body?: unknown }>) {
    const calls: { method: string; path: string; body: unknown; headers: Record<string, string> }[] = [];

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input, init = {}) => {
        const url = new URL(String(input), 'http://localhost');
        const method = (init.method ?? 'GET').toUpperCase();

        if (url.pathname === '/sanctum/csrf-cookie') {
            document.cookie = 'XSRF-TOKEN=test-token; path=/';
            return new Response(null, { status: 204 });
        }

        const path = url.pathname.replace(/^\/api\/v1/, '');
        const body = typeof init.body === 'string' ? JSON.parse(init.body) : init.body;
        calls.push({ method, path, body, headers: (init.headers ?? {}) as Record<string, string> });

        const handler = handlers[`${method} ${path}`];
        if (!handler) {
            throw new Error(`Request tidak di-mock: ${method} ${path}`);
        }

        const result = typeof handler === 'function' ? handler({ method, body }) : handler;
        const status = result.status ?? 200;

        return new Response(status === 204 ? null : JSON.stringify(result.body ?? {}), {
            status,
            headers: { 'Content-Type': 'application/json' },
        });
    });

    return { calls, fetchMock };
}

export function renderApp(path: string) {
    const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } });
    const router = createMemoryRouter(routes, { initialEntries: [path] });

    const result = render(
        <QueryClientProvider client={queryClient}>
            <RouterProvider router={router} />
        </QueryClientProvider>,
    );

    return { ...result, router, queryClient };
}
