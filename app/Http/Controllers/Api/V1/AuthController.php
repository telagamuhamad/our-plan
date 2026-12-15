<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Auth\LoginRequest;
use App\Http\Requests\V1\Auth\RegisterRequest;
use App\Http\Resources\V1\UserResource;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Autentikasi API v1.
 *
 * - PWA (domain stateful Sanctum): ambil /sanctum/csrf-cookie dulu, lalu login
 *   tanpa device_name. Sesi disimpan di cookie httpOnly, tidak ada token di JS.
 * - Klien lain (native): kirim device_name, terima token Bearer.
 */
class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = User::create([
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => $data['email'],
            'password' => $data['password'],
            'timezone' => $data['timezone'] ?? 'Asia/Jakarta',
        ]);

        return $this->authenticated($request, $user, 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $login = $request->string('login')->trim()->value();
        $field = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $user = User::where($field, $login)->first();

        if (! $user || ! Hash::check($request->string('password')->value(), $user->password)) {
            throw ValidationException::withMessages(['login' => __('api.auth.failed')]);
        }

        return $this->authenticated($request, $user, 200);
    }

    public function logout(Request $request): Response
    {
        $token = $request->user()->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        } else {
            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        }

        return response()->noContent();
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'string', 'email']]);

        // Jawaban selalu sama, supaya tidak bisa dipakai mengecek email mana yang terdaftar.
        Password::sendResetLink($request->only('email'));

        return response()->json(['message' => __('api.auth.reset_link_sent')]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                // Semua sesi token lama (mis. HP yang hilang) ikut dicabut.
                $user->tokens()->delete();

                event(new PasswordReset($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        return response()->json(['message' => __('api.auth.password_reset')]);
    }

    private function authenticated(Request $request, User $user, int $status): JsonResponse
    {
        if ($request->filled('device_name')) {
            $token = $user->createToken($request->string('device_name')->value())->plainTextToken;

            return response()->json([
                'data' => ['user' => new UserResource($user), 'token' => $token],
            ], $status);
        }

        if (! $request->hasSession()) {
            throw ValidationException::withMessages(['device_name' => __('api.auth.device_name_required')]);
        }

        // "Ingat saya" aktif secara default (login & daftar): saat sesi server habis
        // (SESSION_LIFETIME), cookie ini membuat user tetap masuk sampai menekan Keluar.
        Auth::guard('web')->login($user, $request->boolean('remember', true));
        $request->session()->regenerate();
        $request->setUserResolver(fn () => $user);

        return response()->json(['data' => ['user' => new UserResource($user)]], $status);
    }
}
