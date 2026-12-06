import { useEffect } from 'react';
import { useRegisterSW } from 'virtual:pwa-register/react';
import { toast } from '@/components/ui';

/** Mendaftarkan service worker (hanya build produksi) dan menawarkan muat ulang saat ada versi baru. */
export function UpdatePrompt() {
    const {
        needRefresh: [needRefresh, setNeedRefresh],
        updateServiceWorker,
    } = useRegisterSW({
        immediate: true,
        onRegisteredSW(_url, registration) {
            // Cek pembaruan tiap jam selama app terbuka lama (PWA jarang di-reload).
            if (registration) {
                setInterval(() => void registration.update(), 60 * 60 * 1000);
            }
        },
    });

    useEffect(() => {
        if (!needRefresh) {
            return;
        }

        const id = toast.info('Versi baru tersedia.', {
            duration: 0,
            action: { label: 'Muat ulang', onClick: () => void updateServiceWorker(true) },
        });

        return () => {
            toast.dismiss(id);
            setNeedRefresh(false);
        };
    }, [needRefresh, setNeedRefresh, updateServiceWorker]);

    return null;
}
