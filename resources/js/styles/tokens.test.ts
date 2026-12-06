// @vitest-environment node
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

/**
 * Kontras warna token (WCAG 2.x). Dibaca langsung dari app.css supaya
 * perubahan warna yang menurunkan keterbacaan langsung ketahuan.
 */
const css = readFileSync(fileURLToPath(new URL('./app.css', import.meta.url)), 'utf8');

function tokens(selector: string): Record<string, string> {
    const start = css.indexOf(`${selector} {`);
    const block = css.slice(start, css.indexOf('}', start));

    return Object.fromEntries([...block.matchAll(/--([\w-]+):\s*(#[0-9a-f]{6})/gi)].map((m) => [m[1], m[2]]));
}

function luminance(hex: string): number {
    const [r, g, b] = [1, 3, 5].map((i) => {
        const c = parseInt(hex.slice(i, i + 2), 16) / 255;
        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });

    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

function contrast(a: string, b: string): number {
    const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);

    return (hi + 0.05) / (lo + 0.05);
}

// [teks, latar, minimal]. 4.5 = teks biasa (AA), 3 = teks besar / ikon / elemen UI.
const PAIRS: [string, string, number][] = [
    ['text', 'bg', 4.5],
    ['text', 'surface', 4.5],
    ['text', 'surface-2', 4.5],
    ['text-muted', 'bg', 4.5],
    ['text-muted', 'surface', 4.5],
    ['text-muted', 'surface-2', 4.5],
    ['on-primary', 'primary-strong', 4.5],
    ['on-primary-soft', 'primary-soft', 4.5],
    ['danger', 'surface', 4.5],
    ['danger', 'bg', 4.5],
    // Teks berwarna primary (link, label nav aktif) memakai --primary-strong.
    ['primary-strong', 'bg', 4.5],
    ['primary-strong', 'surface', 4.5],
    ['primary-strong', 'surface-2', 4.5],
    // --primary hanya untuk ikon, aksen, dan teks besar.
    ['primary', 'surface', 3],
    ['primary', 'bg', 3],
    ['primary', 'surface-2', 3],
    ['primary', 'primary-soft', 3],
];

describe.each([
    ['light', ':root'],
    ['dark', "[data-theme='dark']"],
])('%s theme', (_name, selector) => {
    const theme = tokens(selector);

    it.each(PAIRS)('%s on %s ≥ %s:1', (fg, bg, minimum) => {
        expect(theme[fg], `token --${fg}`).toBeDefined();
        expect(theme[bg], `token --${bg}`).toBeDefined();
        expect(contrast(theme[fg], theme[bg])).toBeGreaterThanOrEqual(minimum);
    });
});
