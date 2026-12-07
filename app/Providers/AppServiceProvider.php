<?php

namespace App\Providers;

use App\Models\User;
use App\Repositories\MeetingRepository;
use App\Support\Push\PushGateway;
use App\Support\Push\WebPushGateway;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(MeetingRepository::class);
        $this->app->singleton(PushGateway::class, fn () => new WebPushGateway(config('services.webpush')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Dipindahkan dari RouteServiceProvider (Laravel 10).
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // API v1 dipakai PWA: satu layar bisa memanggil beberapa endpoint sekaligus.
        RateLimiter::for('v1', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        // Login, daftar, lupa/reset password: dibatasi per IP dan per akun yang dicoba,
        // untuk menahan tebak-tebakan password dan spam email reset.
        RateLimiter::for('v1-auth', function (Request $request) {
            $login = Str::lower((string) ($request->input('login') ?? $request->input('email')));

            return [
                Limit::perMinute(10)->by('ip:'.$request->ip()),
                Limit::perMinute(5)->by('login:'.$login.'|'.$request->ip()),
            ];
        });

        // Link reset password mengarah ke halaman PWA, bukan ke route Blade.
        ResetPassword::createUrlUsing(function (User $user, string $token) {
            return rtrim((string) config('app.frontend_url'), '/').'/reset-password?'.http_build_query([
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ]);
        });

        // Dokumentasi API (/docs/api): semua endpoint memakai token Sanctum.
        // Di luar APP_ENV=local, Scramble hanya bisa dibuka bila gate
        // viewApiDocs mengizinkan; gate itu sengaja tidak didefinisikan,
        // jadi dokumentasi tertutup di production.
        Scramble::configure()->withDocumentTransformers(function (OpenApi $openApi) {
            $openApi->secure(SecurityScheme::http('bearer'));
        });
    }
}
