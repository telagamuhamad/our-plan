import '@testing-library/jest-dom/vitest';
import { cleanup } from '@testing-library/react';
import { afterEach } from 'vitest';

// Beberapa test berjalan di environment node (mis. tokens.test.ts): tanpa DOM.
const hasDom = typeof window !== 'undefined';

afterEach(() => {
    if (!hasDom) {
        return;
    }

    cleanup();
    localStorage.clear();
    document.cookie.split('; ').forEach((cookie) => {
        const name = cookie.split('=')[0];
        if (name) document.cookie = `${name}=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/`;
    });
});

// jsdom tidak mengimplementasikan scrollTo (dipakai ScrollRestoration).
if (hasDom) {
    window.scrollTo = () => undefined;
}

// jsdom tidak punya matchMedia.
if (hasDom && typeof window.matchMedia !== 'function') {
    window.matchMedia = (query: string) =>
        ({
            matches: false,
            media: query,
            onchange: null,
            addEventListener: () => undefined,
            removeEventListener: () => undefined,
            addListener: () => undefined,
            removeListener: () => undefined,
            dispatchEvent: () => false,
        }) as MediaQueryList;
}
