/** Konversi waktu "dinding" di zona tertentu ⇄ UTC, untuk jadwal call lintas zona. */

function offsetMs(date: Date, timeZone: string): number {
    const parts = Object.fromEntries(
        new Intl.DateTimeFormat('en-US', { timeZone, hourCycle: 'h23', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit' })
            .formatToParts(date)
            .map((part) => [part.type, part.value]),
    );

    return Date.UTC(+parts.year, +parts.month - 1, +parts.day, +parts.hour, +parts.minute, +parts.second) - (date.getTime() - date.getMilliseconds());
}

/** "2026-12-07T20:00" di Asia/Jakarta → "2026-12-07T13:00:00.000Z". */
export function zonedToUtc(local: string, timeZone: string): string {
    const [d, t] = local.split('T');
    const [y, m, day] = d.split('-').map(Number);
    const [h, min] = t.split(':').map(Number);
    const guess = Date.UTC(y, m - 1, day, h, min);
    const first = guess - offsetMs(new Date(guess), timeZone);

    return new Date(guess - offsetMs(new Date(first), timeZone)).toISOString();
}

/** ISO UTC → nilai input datetime-local di zona tertentu. */
export function utcToZonedInput(iso: string, timeZone: string): string {
    const date = new Date(iso);

    return new Date(date.getTime() + offsetMs(date, timeZone)).toISOString().slice(0, 16);
}

/** "Sen, 7 Des · 20.00" di zona tertentu. */
export function formatInZone(iso: string, timeZone: string, withDate = true): string {
    return new Intl.DateTimeFormat('id-ID', {
        timeZone,
        ...(withDate ? { weekday: 'short', day: 'numeric', month: 'short' } : {}),
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(iso));
}
