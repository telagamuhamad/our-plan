<?php

use App\Exceptions\ApiExceptionRenderer;
use App\Http\Middleware\EnsureUserBelongsToCouple;
use App\Http\Middleware\PairingThrottle;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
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
            Route::middleware('web')
                ->group(base_path('routes/web.php'));

            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'belongs.to.couple' => EnsureUserBelongsToCouple::class,
            'pairing.throttle' => PairingThrottle::class,
        ]);

        // Laravel 10 menjalankan throttle:api di grup "api"; dipertahankan.
        $middleware->throttleApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        Sentry::handles($exceptions);

        $exceptions->render(function (Throwable $e, Request $request) {
            if ($request->expectsJson()) {
                return ApiExceptionRenderer::render($e);
            }

            return null;
        });
    })->create();
