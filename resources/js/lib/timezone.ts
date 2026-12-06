/** Pilihan zona waktu. Indonesia ditaruh paling atas dengan nama yang akrab. */

export const INDONESIA_ZONES: { value: string; label: string }[] = [
    { value: 'Asia/Jakarta', label: 'WIB · Jakarta, Sumatra, Jawa, Kalbar, Kalteng' },
    { value: 'Asia/Makassar', label: 'WITA · Bali, NTB, NTT, Sulawesi, Kalsel, Kaltim' },
    { value: 'Asia/Jayapura', label: 'WIT · Maluku, Papua' },
];

const FALLBACK_ZONES = [
    'Asia/Singapore',
    'Asia/Kuala_Lumpur',
    'Asia/Tokyo',
    'Asia/Seoul',
    'Asia/Hong_Kong',
    'Asia/Taipei',
    'Asia/Shanghai',
    'Asia/Bangkok',
    'Asia/Dubai',
    'Australia/Perth',
    'Australia/Sydney',
    'Europe/London',
    'Europe/Amsterdam',
    'Europe/Berlin',
    'America/New_York',
    'America/Los_Angeles',
    'UTC',
];

export function detectTimezone(): string {
    try {
        return Intl.DateTimeFormat().resolvedOptions().timeZone || 'Asia/Jakarta';
    } catch {
        return 'Asia/Jakarta';
    }
}

/** Semua zona selain Indonesia, urut abjad. */
export function otherZones(): string[] {
    const indonesia = new Set(INDONESIA_ZONES.map((zone) => zone.value));
    let zones: string[];

    try {
        zones = Intl.supportedValuesOf('timeZone');
    } catch {
        zones = FALLBACK_ZONES;
    }

    return zones.filter((zone) => !indonesia.has(zone)).sort();
}

/** "Asia/Makassar" → "WITA · Bali, ..." ; zona lain → "Tokyo (Asia)". */
export function timezoneLabel(zone: string): string {
    const indonesian = INDONESIA_ZONES.find((item) => item.value === zone);
    if (indonesian) {
        return indonesian.label;
    }

    const [region, ...rest] = zone.split('/');

    return rest.length ? `${rest.join(' / ').replace(/_/g, ' ')} (${region})` : zone;
}

/** Selisih jam (UTC+7 → "+07:00") untuk ditampilkan. */
export function utcOffset(zone: string, date: Date = new Date()): string {
    try {
        const part = new Intl.DateTimeFormat('en-US', { timeZone: zone, timeZoneName: 'longOffset' })
            .formatToParts(date)
            .find((p) => p.type === 'timeZoneName')?.value;

        return !part || part === 'GMT' ? '+00:00' : part.replace('GMT', '');
    } catch {
        return '';
    }
}
