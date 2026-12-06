<?php

namespace App\Support\Media;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;
use Intervention\Image\Interfaces\ImageManagerInterface;
use Throwable;

/**
 * Satu-satunya pintu untuk menyimpan dan menampilkan media (foto, voice note, avatar).
 *
 * - File disimpan di disk privat "media" (storage/app/private/media), tidak bisa
 *   ditebak atau dibuka lewat /storage.
 * - Foto diubah ke WebP (maks 2048 px) + thumbnail WebP 480 px. Metadata EXIF
 *   (termasuk lokasi GPS) dibuang, orientasi dari kamera HP tetap benar.
 * - URL yang dikirim ke klien adalah signed URL dengan masa berlaku per hari,
 *   sehingga URL sama sepanjang hari dan bisa di-cache oleh PWA.
 */
class MediaStorage
{
    public const DISK = 'media';

    public const MAX_DIMENSION = 2048;

    public const THUMB_DIMENSION = 480;

    public const WEBP_QUALITY = 82;

    public function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }

    /**
     * Simpan foto: WebP ukuran penuh + thumbnail. GIF disimpan apa adanya
     * (supaya animasinya tidak hilang) dan hanya thumbnail-nya yang WebP.
     */
    public function storeImage(UploadedFile $file, string $directory): StoredMedia
    {
        $base = $this->newBasePath($directory);

        if ($file->getMimeType() === 'image/gif') {
            $path = $base.'.gif';
            $this->disk()->put($path, $file->getContent());
            $image = $this->images()->decodePath($file->getRealPath());
            $original = ['width' => $image->width(), 'height' => $image->height()];
            $mime = 'image/gif';
            $size = $file->getSize();
        } else {
            $image = $this->images()->decodePath($file->getRealPath());
            $image->scaleDown(self::MAX_DIMENSION, self::MAX_DIMENSION);
            $encoded = (string) $image->encode(new WebpEncoder(self::WEBP_QUALITY, strip: true));
            $path = $base.'.webp';
            $this->disk()->put($path, $encoded);
            $original = ['width' => $image->width(), 'height' => $image->height()];
            $mime = 'image/webp';
            $size = strlen($encoded);
        }

        $thumbPath = $this->writeThumbnail($image, $base);

        return new StoredMedia($path, $mime, $size, $thumbPath, $original['width'], $original['height']);
    }

    /**
     * Simpan file non-gambar (voice note) apa adanya dengan nama acak.
     */
    public function storeFile(UploadedFile $file, string $directory): StoredMedia
    {
        $extension = $file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin';
        $path = $this->newBasePath($directory).'.'.strtolower($extension);
        $this->disk()->put($path, $file->getContent());

        return new StoredMedia($path, (string) $file->getMimeType(), (int) $file->getSize());
    }

    /**
     * Buat thumbnail untuk file gambar yang sudah ada di disk media.
     * Dipakai saat memindahkan foto lama. Mengembalikan null bila file bukan gambar yang valid.
     *
     * @return array{thumb_path: string, width: int, height: int}|null
     */
    public function thumbnailFor(string $path): ?array
    {
        try {
            $image = $this->images()->decodeBinary((string) $this->disk()->get($path));
        } catch (Throwable) {
            return null;
        }

        $width = $image->width();
        $height = $image->height();
        $thumbPath = $this->writeThumbnail($image, preg_replace('/\.[^.\/]+$/', '', $path));

        return ['thumb_path' => $thumbPath, 'width' => $width, 'height' => $height];
    }

    /**
     * Signed URL untuk satu path di disk media. Berlaku sampai akhir hari berikutnya (UTC).
     */
    public function url(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        $expires = CarbonImmutable::now('UTC')->startOfDay()->addDays(2);

        return url(URL::temporarySignedRoute('media.show', $expires, ['path' => $path], absolute: false));
    }

    public function delete(?string ...$paths): void
    {
        $paths = array_values(array_filter($paths));

        if ($paths !== []) {
            $this->disk()->delete($paths);
        }
    }

    /**
     * Path yang boleh dilayani: hanya karakter aman, tanpa "..".
     */
    public static function isSafePath(string $path): bool
    {
        return preg_match('#^[A-Za-z0-9][A-Za-z0-9/_.\-]*$#', $path) === 1
            && ! str_contains($path, '..');
    }

    private function writeThumbnail(ImageInterface $image, string $base): string
    {
        $thumb = clone $image;
        $thumb->scaleDown(self::THUMB_DIMENSION, self::THUMB_DIMENSION);
        $thumbPath = $base.'_thumb.webp';
        $this->disk()->put($thumbPath, (string) $thumb->encode(new WebpEncoder(75, strip: true)));

        return $thumbPath;
    }

    private function newBasePath(string $directory): string
    {
        return trim($directory, '/').'/'.now()->format('Y/m').'/'.Str::lower((string) Str::ulid());
    }

    private function images(): ImageManagerInterface
    {
        return ImageManager::usingDriver(GdDriver::class, autoOrientation: true, decodeAnimation: false, strip: true);
    }
}
