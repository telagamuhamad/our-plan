import type { Assignee, Frequency, GoalCategory, GoalStatus, JournalMood, Task } from './types';

/** Label UI untuk nilai dari API (sama dengan app/Models & controller v1). */

export const GOAL_CATEGORIES: Record<GoalCategory, { emoji: string; label: string }> = {
    travel: { emoji: '✈️', label: 'Travel' },
    financial: { emoji: '💰', label: 'Keuangan' },
    relationship: { emoji: '💕', label: 'Hubungan' },
    personal: { emoji: '👤', label: 'Pribadi' },
    health: { emoji: '💪', label: 'Kesehatan' },
    career: { emoji: '💼', label: 'Karier' },
    other: { emoji: '📌', label: 'Lainnya' },
};

export const GOAL_STATUSES: Record<GoalStatus, string> = {
    pending: 'Belum mulai',
    in_progress: 'Berjalan',
    completed: 'Selesai',
    cancelled: 'Dibatalkan',
};

export const ASSIGNEES: Record<Assignee, string> = { me: 'Aku', partner: 'Dia', both: 'Berdua' };

export const PRIORITIES: Record<Task['priority'], string> = { low: 'Santai', medium: 'Biasa', high: 'Penting' };

export const JOURNAL_MOODS: Record<JournalMood, { emoji: string; label: string }> = {
    happy: { emoji: '😊', label: 'Senang' },
    excited: { emoji: '🤩', label: 'Semangat' },
    love: { emoji: '🥰', label: 'Sayang' },
    relaxed: { emoji: '😌', label: 'Santai' },
    adventurous: { emoji: '🤠', label: 'Petualang' },
    surprised: { emoji: '😲', label: 'Kaget' },
    tired: { emoji: '😫', label: 'Capek' },
    sad: { emoji: '😢', label: 'Sedih' },
};

export const FREQUENCIES: Record<Frequency, string> = {
    daily: 'Tiap hari',
    weekly: 'Tiap minggu',
    biweekly: 'Tiap 2 minggu',
    monthly: 'Tiap bulan',
};

/** "2026-07" → "Jul 2026" / "Juli 2026". */
export function monthLabel(month: string, style: 'short' | 'long' = 'short'): string {
    const [year, mon] = month.split('-').map(Number);

    return new Intl.DateTimeFormat('id-ID', { month: style, year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(year, mon - 1, 1)));
}

/** Rentang tanggal ringkas: "17–20 Des 2026", "30 Des 2026 – 2 Jan 2027". */
export function dateRange(start: string | null, end: string | null): string {
    if (!start) return 'Tanggal belum ditentukan';

    const parse = (iso: string) => {
        const [y, m, d] = iso.split('-').map(Number);
        return new Date(Date.UTC(y, m - 1, d));
    };
    const fmt = (date: Date, opts: Intl.DateTimeFormatOptions) => new Intl.DateTimeFormat('id-ID', { ...opts, timeZone: 'UTC' }).format(date);
    const a = parse(start);
    const b = parse(end ?? start);

    if (start === (end ?? start)) return fmt(a, { day: 'numeric', month: 'short', year: 'numeric' });
    if (a.getUTCFullYear() === b.getUTCFullYear() && a.getUTCMonth() === b.getUTCMonth()) {
        return `${a.getUTCDate()}–${fmt(b, { day: 'numeric', month: 'short', year: 'numeric' })}`;
    }
    if (a.getUTCFullYear() === b.getUTCFullYear()) {
        return `${fmt(a, { day: 'numeric', month: 'short' })} – ${fmt(b, { day: 'numeric', month: 'short', year: 'numeric' })}`;
    }

    return `${fmt(a, { day: 'numeric', month: 'short', year: 'numeric' })} – ${fmt(b, { day: 'numeric', month: 'short', year: 'numeric' })}`;
}

/** Rupiah ringkas untuk sumbu grafik: 1,5 jt / 250 rb. */
export function shortRupiah(amount: number): string {
    if (amount >= 1_000_000_000) return `${trim(amount / 1_000_000_000)} M`;
    if (amount >= 1_000_000) return `${trim(amount / 1_000_000)} jt`;
    if (amount >= 1_000) return `${trim(amount / 1_000)} rb`;

    return String(amount);
}

function trim(value: number): string {
    return value.toLocaleString('id-ID', { maximumFractionDigits: 1 });
}
