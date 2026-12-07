import { useEffect, useState } from 'react';

/**
 * Waktu sekarang yang diperbarui tepat saat menit berganti (untuk jam di beranda),
 * dan langsung saat app dibuka lagi dari background.
 */
export function useNow(): Date {
    const [now, setNow] = useState(() => new Date());

    useEffect(() => {
        let timer: ReturnType<typeof setTimeout>;

        const schedule = () => {
            const current = new Date();
            setNow(current);
            timer = setTimeout(schedule, 60_000 - (current.getSeconds() * 1000 + current.getMilliseconds()) + 50);
        };

        const onVisible = () => {
            if (document.visibilityState === 'visible') {
                clearTimeout(timer);
                schedule();
            }
        };

        schedule();
        document.addEventListener('visibilitychange', onVisible);

        return () => {
            clearTimeout(timer);
            document.removeEventListener('visibilitychange', onVisible);
        };
    }, []);

    return now;
}
