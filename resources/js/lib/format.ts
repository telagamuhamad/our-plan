/** Format angka dan waktu untuk tampilan (locale id-ID). */

const rupiah = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 });

/** 1500000 → "Rp 1.500.000" (spasi biasa, bukan non-breaking, supaya konsisten). */
export function formatRupiah(amount: number): string {
    return rupiah.format(amount).replace(/ /g, ' ');
}

export type Greeting = 'pagi' | 'siang' | 'sore' | 'malam';

/** Sapaan berdasarkan jam lokal (sama dengan GET /v1/home). */
export function greetingFor(hour: number): Greeting {
    if (hour >= 4 && hour < 11) return 'pagi';
    if (hour >= 11 && hour < 15) return 'siang';
    if (hour >= 15 && hour < 18) return 'sore';

    return 'malam';
}

export function hourIn(timeZone: string, date: Date = new Date()): number {
    const hour = new Intl.DateTimeFormat('en-GB', { hour: 'numeric', hourCycle: 'h23', timeZone }).format(date);

    return Number(hour);
}

/** "2024-02-14" → "14 Februari 2024" (tanpa geser zona waktu). */
export function formatDate(isoDate: string): string {
    const [y, m, d] = isoDate.split('-').map(Number);

    return new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' }).format(
        new Date(Date.UTC(y, m - 1, d)),
    );
}

/** Tanggal hari ini (YYYY-MM-DD) di zona waktu tertentu. */
export function todayIn(timeZone: string, date: Date = new Date()): string {
    return new Intl.DateTimeFormat('en-CA', { year: 'numeric', month: '2-digit', day: '2-digit', timeZone }).format(date);
}

/** Jam:menit di zona waktu tertentu, format 24 jam ("07:12"). */
export function formatTime(timeZone: string, date: Date = new Date()): string {
    return new Intl.DateTimeFormat('id-ID', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone }).format(date).replace('.', ':');
}

/** Nama hari singkat di zona waktu tertentu ("Sen"), untuk penanda beda hari. */
export function weekdayIn(timeZone: string, date: Date = new Date()): string {
    return new Intl.DateTimeFormat('id-ID', { weekday: 'short', timeZone }).format(date);
}

const relative = new Intl.RelativeTimeFormat('id-ID', { numeric: 'auto' });

/** "baru saja", "5 menit yang lalu", "kemarin", lalu tanggal pendek ("3 Des"). */
export function timeAgo(iso: string | null, now: Date = new Date()): string {
    if (!iso) {
        return '';
    }

    const then = new Date(iso);
    const seconds = Math.round((now.getTime() - then.getTime()) / 1000);

    if (seconds < 60) return 'baru saja';
    if (seconds < 3600) return relative.format(-Math.floor(seconds / 60), 'minute');
    if (seconds < 86400) return relative.format(-Math.floor(seconds / 3600), 'hour');
    if (seconds < 2 * 86400) return 'kemarin';
    if (seconds < 7 * 86400) return relative.format(-Math.floor(seconds / 86400), 'day');

    return new Intl.DateTimeFormat('id-ID', {
        day: 'numeric',
        month: 'short',
        year: then.getFullYear() === now.getFullYear() ? undefined : 'numeric',
    }).format(then);
}

/** Selisih jam antara dua zona waktu pada saat ini, mis. +2 (Tokyo terhadap Jakarta). */
export function hourDifference(fromZone: string, toZone: string, date: Date = new Date()): number {
    const offset = (zone: string) => {
        const parts = new Intl.DateTimeFormat('en-US', { timeZone: zone, timeZoneName: 'longOffset' }).formatToParts(date);
        const name = parts.find((part) => part.type === 'timeZoneName')?.value ?? 'GMT';
        const match = name.match(/GMT([+-])(\d{2}):(\d{2})/);

        return match ? (match[1] === '-' ? -1 : 1) * (Number(match[2]) * 60 + Number(match[3])) : 0;
    };

    return (offset(toZone) - offset(fromZone)) / 60;
}

export function initials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);
    const letters = parts.length > 1 ? parts[0][0] + parts[parts.length - 1][0] : (parts[0] ?? '?').slice(0, 2);

    return letters.toUpperCase();
}
