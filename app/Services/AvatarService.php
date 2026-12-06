<?php

namespace App\Services;

use App\Models\User;
use App\Support\Media\MediaStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Foto profil di disk privat. Dipakai oleh API v1, /api lama, dan halaman Blade.
 */
class AvatarService
{
    public function __construct(private MediaStorage $media) {}

    public function update(User $user, UploadedFile $file): User
    {
        $stored = $this->media->storeImage($file, 'avatars');

        $this->deleteCurrent($user);

        // Avatar cukup thumbnail-nya saja (480 px); file ukuran penuh tidak dipakai.
        $this->media->delete($stored->path);

        $user->forceFill(['avatar_path' => $stored->thumbPath, 'avatar_url' => null])->save();

        return $user;
    }

    public function remove(User $user): User
    {
        $this->deleteCurrent($user);

        $user->forceFill(['avatar_path' => null, 'avatar_url' => null])->save();

        return $user;
    }

    private function deleteCurrent(User $user): void
    {
        $this->media->delete($user->avatar_path);

        // Avatar lama sebelum migrasi media privat (masih di disk public).
        $legacy = $user->getRawOriginal('avatar_url');

        if ($legacy && str_starts_with($legacy, '/storage/')) {
            Storage::disk('public')->delete(substr($legacy, strlen('/storage/')));
        }
    }
}
