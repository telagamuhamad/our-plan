import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { fileURLToPath, URL } from 'node:url';
import { defineConfig } from 'vite';
import { VitePWA } from 'vite-plugin-pwa';

/**
 * PWA "Our Plan" (React) dilayani Laravel di /app (resources/views/app.blade.php).
 * Aset hasil build ada di public/build, sedangkan service worker dan manifest
 * ditulis ke public/ (sw.js di root boleh mengontrol scope /app/).
 */
const APP_SCOPE = '/app/';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/js/main.tsx'],
            refresh: true,
        }),
        react(),
        tailwindcss(),
        VitePWA({
            registerType: 'prompt',
            injectRegister: false,
            outDir: 'public',
            buildBase: '/',
            scope: APP_SCOPE,
            filename: 'sw.js',
            // Manifest statis di public/manifest.webmanifest (plugin menulisnya ke public/build,
            // sedangkan precache & <link rel="manifest"> butuh /manifest.webmanifest).
            manifest: false,
            workbox: {
                // Precache: JS/CSS hasil build + font (subset latin) + ikon + manifest.
                globDirectory: 'public',
                globPatterns: ['build/assets/**/*.{js,css,woff2}', 'icons/*.{png,svg,ico}', 'manifest.webmanifest'],
                globIgnores: ['**/*-{cyrillic,cyrillic-ext,greek,greek-ext,vietnamese}-*.woff2'],
                navigateFallback: null,
                cleanupOutdatedCaches: true,
                // Handler push & klik notifikasi (public/sw-push.js).
                importScripts: ['/sw-push.js'],
                runtimeCaching: [
                    {
                        // Halaman PWA (shell Blade): network-first, fallback ke cache saat offline.
                        urlPattern: ({ request, url }) => request.mode === 'navigate' && url.pathname.startsWith('/app'),
                        handler: 'NetworkFirst',
                        options: {
                            cacheName: 'app-shell',
                            networkTimeoutSeconds: 4,
                            plugins: [
                                {
                                    // Rute /app/* apa pun yang belum pernah dibuka: pakai shell yang tersimpan.
                                    handlerDidError: async () => (await caches.match('/app', { ignoreSearch: true, cacheName: 'app-shell' })) ?? Response.error(),
                                },
                            ],
                        },
                    },
                    {
                        // Data API (GET): data terakhir tetap bisa dilihat saat offline.
                        urlPattern: ({ request, url }) => request.method === 'GET' && url.pathname.startsWith('/api/v1/'),
                        handler: 'NetworkFirst',
                        options: {
                            cacheName: 'api-v1',
                            networkTimeoutSeconds: 6,
                            expiration: { maxEntries: 200, maxAgeSeconds: 7 * 24 * 60 * 60 },
                            cacheableResponse: { statuses: [200] },
                        },
                    },
                    {
                        // Media privat: nama file unik (ULID), signature berganti harian → abaikan query.
                        urlPattern: ({ url }) => url.pathname.startsWith('/media/'),
                        handler: 'CacheFirst',
                        options: {
                            cacheName: 'media',
                            matchOptions: { ignoreSearch: true },
                            expiration: { maxEntries: 200, maxAgeSeconds: 30 * 24 * 60 * 60 },
                            cacheableResponse: { statuses: [200] },
                        },
                    },
                ],
            },
        }),
    ],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },
    build: {
        rolldownOptions: {
            output: {
                // Pustaka yang jarang berubah dipisah supaya tetap ter-cache antar rilis.
                codeSplitting: {
                    groups: [
                        { name: 'react', test: /node_modules[\\/](react|react-dom|scheduler|react-router)[\\/]/, priority: 30 },
                        { name: 'data', test: /node_modules[\\/](@tanstack|zustand)[\\/]/, priority: 20 },
                        { name: 'ui', test: /node_modules[\\/](motion|motion-dom|motion-utils|framer-motion|@radix-ui|lucide-react)[\\/]/, priority: 20 },
                        { name: 'forms', test: /node_modules[\\/](zod|react-hook-form|@hookform)[\\/]/, priority: 20 },
                    ],
                },
            },
        },
    },
});
