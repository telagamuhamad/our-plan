import { create } from 'zustand';

/**
 * Status instalasi PWA.
 * - Android/Chrome: event `beforeinstallprompt` disimpan supaya tombol "Pasang" bisa memicunya.
 * - iOS: tidak ada prompt; user diarahkan lewat panduan Share → Tambah ke Layar Utama (hanya di Safari).
 */

interface BeforeInstallPromptEvent extends Event {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

export type Platform = 'ios' | 'ios-other-browser' | 'android' | 'desktop';

export function isStandalone(): boolean {
    if (typeof window === 'undefined') {
        return false;
    }

    const iosStandalone = (navigator as Navigator & { standalone?: boolean }).standalone === true;

    return iosStandalone || (typeof matchMedia === 'function' && matchMedia('(display-mode: standalone)').matches);
}

export function detectPlatform(userAgent: string, maxTouchPoints: number): Platform {
    // iPadOS 13+ mengaku "Macintosh"; bedakan lewat layar sentuh.
    const ios = /iPhone|iPad|iPod/.test(userAgent) || (/Macintosh/.test(userAgent) && maxTouchPoints > 1);

    if (ios) {
        // Di iOS hanya Safari yang bisa "Tambah ke Layar Utama" untuk PWA dengan andal.
        return /CriOS|FxiOS|EdgiOS|OPiOS|GSA\//.test(userAgent) ? 'ios-other-browser' : 'ios';
    }

    return /Android/.test(userAgent) ? 'android' : 'desktop';
}

interface InstallState {
    promptEvent: BeforeInstallPromptEvent | null;
    installed: boolean;
    install: () => Promise<boolean>;
}

export const useInstall = create<InstallState>((set, get) => ({
    promptEvent: null,
    installed: isStandalone(),
    install: async () => {
        const event = get().promptEvent;
        if (!event) {
            return false;
        }

        await event.prompt();
        const { outcome } = await event.userChoice;
        set({ promptEvent: null, installed: outcome === 'accepted' });

        return outcome === 'accepted';
    },
}));

/** Dipanggil sekali saat start, sebelum React dirender. */
export function listenForInstallPrompt(): void {
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        useInstall.setState({ promptEvent: event as BeforeInstallPromptEvent });
    });

    window.addEventListener('appinstalled', () => {
        useInstall.setState({ promptEvent: null, installed: true });
    });
}
