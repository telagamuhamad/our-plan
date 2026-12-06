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

export function initials(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);
    const letters = parts.length > 1 ? parts[0][0] + parts[parts.length - 1][0] : (parts[0] ?? '?').slice(0, 2);

    return letters.toUpperCase();
}
