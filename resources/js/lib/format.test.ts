import { describe, expect, it } from 'vitest';
import { formatDate, formatRupiah, greetingFor, hourIn, initials, todayIn } from './format';
import { detectPlatform } from './install';
import { resolveTheme } from './theme';
import { timezoneLabel, utcOffset } from './timezone';

describe('format', () => {
    it('formats rupiah without decimals', () => {
        expect(formatRupiah(1500000)).toBe('Rp 1.500.000');
        expect(formatRupiah(0)).toBe('Rp 0');
    });

    it('greets by local hour like the API', () => {
        expect([3, 4, 10, 11, 14, 15, 17, 18, 23].map(greetingFor)).toEqual(['malam', 'pagi', 'pagi', 'siang', 'siang', 'sore', 'sore', 'malam', 'malam']);
    });

    it('uses each person’s own timezone for the hour and the date', () => {
        const instant = new Date('2026-12-06T16:30:00Z');

        expect(hourIn('Asia/Jakarta', instant)).toBe(23);
        expect(hourIn('Asia/Tokyo', instant)).toBe(1);
        expect(todayIn('Asia/Jakarta', instant)).toBe('2026-12-06');
        expect(todayIn('Asia/Tokyo', instant)).toBe('2026-12-07');
    });

    it('formats a calendar date without shifting it', () => {
        expect(formatDate('2024-02-14')).toBe('14 Februari 2024');
    });

    it('builds initials', () => {
        expect(initials('Ayu Lestari Putri')).toBe('AP');
        expect(initials('bima')).toBe('BI');
    });
});

describe('timezone', () => {
    it('labels Indonesian zones by their local names', () => {
        expect(timezoneLabel('Asia/Makassar')).toMatch(/^WITA/);
        expect(timezoneLabel('America/New_York')).toBe('New York (America)');
        expect(utcOffset('Asia/Jakarta')).toBe('+07:00');
        expect(utcOffset('UTC')).toBe('+00:00');
    });
});

describe('platform & theme', () => {
    it('detects iOS Safari vs other iOS browsers vs Android', () => {
        expect(detectPlatform('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit Safari', 5)).toBe('ios');
        expect(detectPlatform('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0) CriOS/130 Safari', 5)).toBe('ios-other-browser');
        expect(detectPlatform('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15) Safari', 5)).toBe('ios');
        expect(detectPlatform('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15) Safari', 0)).toBe('desktop');
        expect(detectPlatform('Mozilla/5.0 (Linux; Android 15) Chrome/130 Mobile', 5)).toBe('android');
    });

    it('resolves the theme preference', () => {
        expect(resolveTheme('system', true)).toBe('dark');
        expect(resolveTheme('system', false)).toBe('light');
        expect(resolveTheme('dark', false)).toBe('dark');
    });
});
