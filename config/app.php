<?php

return [

    'name' => env('APP_NAME', 'Laravel'),

    'env' => env('APP_ENV', 'production'),

    'debug' => (bool) env('APP_DEBUG', false),

    'url' => env('APP_URL', 'http://localhost'),

    // Alamat PWA (dipakai di link email, mis. reset password). Satu domain dengan API.
    // Alamat PWA (dipakai di link reset password). Default: APP_URL/app.
    'frontend_url' => env('FRONTEND_URL', rtrim((string) env('APP_URL', 'http://localhost'), '/').'/app'),

    /*
    | Zona waktu aplikasi kini env-driven (APP_TIMEZONE, default UTC).
    | Tampilan waktu per-user (WIB/WIBT/WIT) ditangani di Fase 1.
    */
    'timezone' => env('APP_TIMEZONE', 'UTC'),

    'locale' => env('APP_LOCALE', 'id'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
