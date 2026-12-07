/*
 * Web Push untuk PWA Our Plan. Dimuat oleh service worker hasil build
 * (vite.config.ts → workbox.importScripts). Payload dari App\Support\Push\PushMessage:
 * { title, body, url, tag?, notification_id?, badge? }
 */

self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch {
        data = { body: event.data ? event.data.text() : '' };
    }

    const title = data.title || 'Our Plan';
    const options = {
        body: data.body || '',
        icon: '/icons/pwa-192x192.png',
        badge: '/icons/pwa-64x64.png',
        tag: data.tag || undefined,
        // Push dengan tag sama menggantikan yang lama, tapi tetap berbunyi lagi.
        renotify: Boolean(data.tag),
        data: { url: data.url || '/app/' },
    };

    const tasks = [self.registration.showNotification(title, options)];
    if (typeof data.badge === 'number' && 'setAppBadge' in self.navigator) {
        tasks.push(data.badge > 0 ? self.navigator.setAppBadge(data.badge) : self.navigator.clearAppBadge());
    }

    event.waitUntil(Promise.all(tasks).catch(() => undefined));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = new URL((event.notification.data && event.notification.data.url) || '/app/', self.location.origin);

    // Hanya rute PWA di origin sendiri yang boleh dibuka.
    const url = target.origin === self.location.origin && target.pathname.startsWith('/app') ? target.href : new URL('/app/', self.location.origin).href;

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
            const app = windows.find((client) => new URL(client.url).pathname.startsWith('/app'));

            if (app) {
                app.postMessage({ type: 'navigate', url });

                return app.focus();
            }

            return self.clients.openWindow(url);
        }),
    );
});
