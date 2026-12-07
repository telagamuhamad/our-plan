import { create } from 'zustand';
import { apiData } from './api';
import { isStandalone, detectPlatform } from './install';

/**
 * Web Push di browser. Izin hanya diminta setelah user menekan tombol
 * (wajib di iOS), dan di iOS hanya bisa dari PWA yang sudah dipasang.
 */
export type PushState =
    | 'unsupported' // browser tidak punya Push API
    | 'needs-install' // iOS: pasang ke layar utama dulu
    | 'server-off' // VAPID belum diisi di server
    | 'denied' // izin ditolak (ubah dari pengaturan browser/HP)
    | 'off' // belum aktif di HP ini
    | 'on';

const APP_SCOPE = '/app/';

function hasPushApi(): boolean {
    return typeof window !== 'undefined' && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
}

async function registration(): Promise<ServiceWorkerRegistration | undefined> {
    if (!hasPushApi()) return undefined;

    return (await navigator.serviceWorker.getRegistration(APP_SCOPE)) ?? undefined;
}

export async function currentSubscription(): Promise<PushSubscription | null> {
    const reg = await registration();

    return (await reg?.pushManager.getSubscription()) ?? null;
}

/** Kunci VAPID base64url → Uint8Array untuk pushManager.subscribe(). */
export function urlBase64ToUint8Array(base64: string): Uint8Array<ArrayBuffer> {
    const padded = (base64 + '='.repeat((4 - (base64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
    const raw = atob(padded);
    const bytes = new Uint8Array(new ArrayBuffer(raw.length));

    for (let i = 0; i < raw.length; i++) {
        bytes[i] = raw.charCodeAt(i);
    }

    return bytes;
}

let serverConfig: Promise<{ enabled: boolean; public_key: string | null }> | null = null;

function pushConfig() {
    serverConfig ??= apiData<{ enabled: boolean; public_key: string | null }>('/push/config').catch((error) => {
        serverConfig = null;
        throw error;
    });

    return serverConfig;
}

export async function detectPushState(): Promise<PushState> {
    if (!hasPushApi()) {
        const platform = detectPlatform(navigator.userAgent, navigator.maxTouchPoints ?? 0);

        return platform === 'ios' && !isStandalone() ? 'needs-install' : 'unsupported';
    }

    if (Notification.permission === 'denied') return 'denied';

    const config = await pushConfig();
    if (!config.enabled) return 'server-off';

    return (await currentSubscription()) && Notification.permission === 'granted' ? 'on' : 'off';
}

/**
 * Minta izin lalu daftarkan HP ini. Harus dipanggil langsung dari klik tombol:
 * requestPermission() dipanggil paling awal supaya iOS menganggapnya aksi user.
 */
export async function enablePush(): Promise<PushState> {
    if (!hasPushApi()) return detectPushState();

    const permission = await Notification.requestPermission();
    if (permission !== 'granted') return permission === 'denied' ? 'denied' : 'off';

    const config = await pushConfig();
    if (!config.enabled || !config.public_key) return 'server-off';

    const reg = (await registration()) ?? (await navigator.serviceWorker.ready);
    const subscription =
        (await reg.pushManager.getSubscription()) ??
        (await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlBase64ToUint8Array(config.public_key) }));

    const json = subscription.toJSON();
    const encodings = (window.PushManager as unknown as { supportedContentEncodings?: string[] }).supportedContentEncodings ?? [];

    await apiData('/push/subscriptions', {
        method: 'POST',
        body: {
            endpoint: json.endpoint,
            keys: json.keys,
            content_encoding: encodings.includes('aes128gcm') ? 'aes128gcm' : 'aesgcm',
        },
    });

    return 'on';
}

/** Matikan push di HP ini (juga dipanggil saat Keluar, supaya HP bersama tidak menerima push akun lain). */
export async function disablePush(): Promise<void> {
    const subscription = await currentSubscription();
    if (!subscription) return;

    await apiData('/push/subscriptions', { method: 'DELETE', body: { endpoint: subscription.endpoint } }).catch(() => undefined);
    await subscription.unsubscribe().catch(() => false);
}

interface PushStore {
    state: PushState | null;
    busy: boolean;
    refresh: () => Promise<void>;
    enable: () => Promise<PushState>;
    disable: () => Promise<void>;
}

export const usePush = create<PushStore>((set) => ({
    state: null,
    busy: false,
    refresh: async () => {
        set({ state: await detectPushState().catch(() => 'off' as const) });
    },
    enable: async () => {
        set({ busy: true });
        try {
            const state = await enablePush();
            set({ state });

            return state;
        } finally {
            set({ busy: false });
        }
    },
    disable: async () => {
        set({ busy: true });
        try {
            await disablePush();
            set({ state: 'off' });
        } finally {
            set({ busy: false });
        }
    },
}));

/** Pesan dari service worker saat notifikasi diketuk: pindah ke halaman tujuannya. */
export function listenForPushNavigation(navigate: (path: string) => void): void {
    if (typeof navigator === 'undefined' || !('serviceWorker' in navigator)) return;

    navigator.serviceWorker.addEventListener('message', (event: MessageEvent<{ type?: string; url?: string }>) => {
        if (event.data?.type === 'navigate' && typeof event.data.url === 'string') {
            const url = new URL(event.data.url, window.location.origin);
            if (url.origin === window.location.origin && url.pathname.startsWith('/app')) {
                navigate((url.pathname.replace(/^\/app/, '') || '/') + url.search);
            }
        }
    });
}
