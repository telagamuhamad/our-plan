<?php

use App\Exceptions\ApiExceptionRenderer;
use App\Http\Controllers\MediaController;
use App\Http\Middleware\EnsureActiveCouple;
use App\Http\Middleware\EnsureLegacyCoupleResources;
use App\Http\Middleware\EnsureUserBelongsToCouple;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\PairingThrottle;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Sentry\Laravel\Integration as Sentry;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        // routes/web.php dan routes/api.php masih memakai nama route yang sama
        // (mis. "login", "meetings.index"). Di Laravel 10 route web yang menang;
        // di Laravel 13 route yang didaftarkan PERTAMA yang menang, jadi web
        // didaftarkan lebih dulu agar route('...') di Blade tetap ke halaman web.
        // Duplikasi nama ini dihapus di Fase 1/5 REVAMP_PLAN.md.
        using: function () {
            // Media privat: akses dijaga signed URL (tanpa sesi, tanpa rate limit
            // API, karena satu galeri bisa memuat puluhan gambar sekaligus).
            Route::get('media/{path}', MediaController::class)
                ->where('path', '.*')
                ->middleware('signed:relative')
                ->name('media.show');

            Route::middleware('web')
                ->group(base_path('routes/web.php'));

            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            // API v1: JSON selalu, cookie Sanctum untuk PWA (domain stateful),
            // token Bearer untuk klien lain. Nama route diawali "v1.".
            Route::middleware([
                ForceJsonResponse::class,
                EnsureFrontendRequestsAreStateful::class,
                'throttle:v1',
                SubstituteBindings::class,
            ])
                ->prefix('api/v1')
                ->name('v1.')
                ->group(base_path('routes/api_v1.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'belongs.to.couple' => EnsureUserBelongsToCouple::class,
            'couple.active' => EnsureActiveCouple::class,
            'couple.legacy-resources' => EnsureLegacyCoupleResources::class,
            'pairing.throttle' => PairingThrottle::class,
        ]);

        // Laravel 10 menjalankan throttle:api di grup "api"; dipertahankan.
        $middleware->throttleApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        Sentry::handles($exceptions);

        $exceptions->render(function (Throwable $e, Request $request) {
            $isV1 = $request->is('api/v1', 'api/v1/*');

            // v1 selalu JSON, termasuk untuk URL yang tidak cocok dengan route mana pun.
            if ($isV1 || $request->expectsJson()) {
                return ApiExceptionRenderer::render($e, legacy: ! $isV1);
            }

            return null;
        });
    })->create();
