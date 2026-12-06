<?php

namespace App\Http\Controllers;

use App\Support\Media\MediaStorage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Melayani file dari disk privat "media". Aksesnya dijaga oleh signed URL
 * (middleware "signed:relative" di route), bukan oleh login, supaya bisa dipakai
 * langsung di <img> dan <audio>.
 */
class MediaController extends Controller
{
    public function __invoke(string $path, MediaStorage $media): StreamedResponse
    {
        abort_unless(MediaStorage::isSafePath($path) && $media->disk()->exists($path), 404);

        return $media->disk()->response($path, headers: [
            // URL berganti tiap hari (lihat MediaStorage::url), jadi aman di-cache sehari.
            'Cache-Control' => 'private, max-age=86400, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
