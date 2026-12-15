<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\UserResource;
use App\Services\AvatarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\PersonalAccessToken;

class MeController extends Controller
{
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function update(Request $request): UserResource
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'username' => ['sometimes', 'required', 'string', 'min:3', 'max:30', 'regex:/^[a-zA-Z0-9_]+$/',
                Rule::unique('users', 'username')->ignore($user->id)],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($user->id)],
            'timezone' => ['sometimes', 'required', 'timezone:all'],
            // Jam tenang (jam lokal): isi keduanya, atau null keduanya untuk mematikan.
            'quiet_hours_start' => ['nullable', 'date_format:H:i', 'required_with:quiet_hours_end'],
            'quiet_hours_end' => ['nullable', 'date_format:H:i', 'required_with:quiet_hours_start'],
        ], [
            'quiet_hours_start.required_with' => __('api.quiet_hours.both_required'),
            'quiet_hours_end.required_with' => __('api.quiet_hours.both_required'),
        ]);

        $user->update($data);

        return new UserResource($user);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [
            'current_password.current_password' => __('api.me.current_password_wrong'),
        ]);

        $user = $request->user();
        $user->update(['password' => $request->string('password')->value()]);

        // Token di perangkat lain dicabut; token/sesi yang sedang dipakai tetap jalan.
        $current = $user->currentAccessToken();
        $user->tokens()
            ->when($current && isset($current->id), fn ($query) => $query->whereKeyNot($current->id))
            ->delete();

        // PWA (sesi cookie): cookie "ingat saya" menyimpan hash password lama, jadi HP ini
        // akan ter-logout begitu sesinya habis. Terbitkan ulang untuk password baru;
        // perangkat lain tetap keluar karena cookie mereka masih memakai hash lama.
        if (! $current instanceof PersonalAccessToken && $request->hasSession()) {
            Auth::guard('web')->login($user, true);
        }

        return response()->json(['message' => __('api.me.password_updated')]);
    }

    public function updateAvatar(Request $request, AvatarService $avatars): UserResource
    {
        $request->validate([
            'avatar' => ['required', 'image', 'mimes:jpeg,jpg,png,webp,gif', 'max:5120'],
        ]);

        return new UserResource($avatars->update($request->user(), $request->file('avatar')));
    }

    public function destroyAvatar(Request $request, AvatarService $avatars): UserResource
    {
        return new UserResource($avatars->remove($request->user()));
    }
}
