<?php

namespace App\Support\Media;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Memindahkan media lama dari disk "public" (bisa dibuka siapa saja lewat /storage)
 * ke disk privat "media", lalu membuat thumbnail WebP untuk foto.
 *
 * Path relatif di database tidak berubah (mis. "travel-photos/abc.jpg"), hanya
 * lokasi file-nya. Aman dijalankan berulang: file yang sudah pindah dilewati.
 * Dipanggil dari migration 2026_12_07_000300_move_media_to_private_disk.
 */
class LegacyMediaMigrator
{
    /** @var array{moved: int, already_private: int, missing: list<string>, thumbnails: int} */
    private array $stats = ['moved' => 0, 'already_private' => 0, 'missing' => [], 'thumbnails' => 0];

    public function __construct(private MediaStorage $media) {}

    /**
     * @return array{moved: int, already_private: int, missing: list<string>, thumbnails: int}
     */
    public function toPrivate(): array
    {
        DB::table('travel_photos')->whereNotNull('photo_path')->orderBy('id')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    if (! $this->moveToPrivate($row->photo_path)) {
                        continue;
                    }

                    $update = [
                        'mime_type' => $this->media->disk()->mimeType($row->photo_path) ?: null,
                        'size_bytes' => $this->media->disk()->size($row->photo_path),
                    ];

                    if ($row->thumb_path === null && ($thumb = $this->thumbnail($row->photo_path))) {
                        $update += $thumb;
                    }

                    DB::table('travel_photos')->where('id', $row->id)->update($update);
                }
            });

        DB::table('timeline_posts')->whereNotNull('attachment_path')->orderBy('id')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    if (! $this->moveToPrivate($row->attachment_path)) {
                        continue;
                    }

                    $isImage = str_starts_with((string) $row->attachment_mime_type, 'image/');

                    if ($isImage && $row->thumb_path === null && ($thumb = $this->thumbnail($row->attachment_path))) {
                        DB::table('timeline_posts')->where('id', $row->id)->update($thumb);
                    }
                }
            });

        DB::table('users')->where('avatar_url', 'like', '/storage/%')->orderBy('id')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    $path = substr($row->avatar_url, strlen('/storage/'));

                    if ($this->moveToPrivate($path)) {
                        DB::table('users')->where('id', $row->id)->update(['avatar_path' => $path, 'avatar_url' => null]);
                    }
                }
            });

        return $this->stats;
    }

    /**
     * Kebalikan dari toPrivate() (untuk migrate:rollback): file kembali ke disk
     * "public" dan thumbnail dihapus.
     */
    public function toPublic(): void
    {
        DB::table('travel_photos')->whereNotNull('photo_path')->orderBy('id')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    $this->moveToPublic($row->photo_path);
                    $this->media->delete($row->thumb_path);
                }
            });

        DB::table('timeline_posts')->whereNotNull('attachment_path')->orderBy('id')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    $this->moveToPublic($row->attachment_path);
                    $this->media->delete($row->thumb_path);
                }
            });

        DB::table('users')->whereNotNull('avatar_path')->orderBy('id')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    $this->moveToPublic($row->avatar_path);
                    DB::table('users')->where('id', $row->id)
                        ->update(['avatar_url' => '/storage/'.$row->avatar_path, 'avatar_path' => null]);
                }
            });
    }

    /**
     * @return bool true bila file sekarang ada di disk media
     */
    private function moveToPrivate(string $path): bool
    {
        if ($this->media->disk()->exists($path)) {
            $this->stats['already_private']++;

            return true;
        }

        if (! $this->public()->exists($path)) {
            $this->stats['missing'][] = $path;

            return false;
        }

        $this->copy($this->public(), $this->media->disk(), $path);
        $this->public()->delete($path);
        $this->stats['moved']++;

        return true;
    }

    private function moveToPublic(string $path): void
    {
        if (! $this->media->disk()->exists($path) || $this->public()->exists($path)) {
            return;
        }

        $this->copy($this->media->disk(), $this->public(), $path);
        $this->media->delete($path);
    }

    /**
     * @return array{thumb_path: string, width: int, height: int}|null
     */
    private function thumbnail(string $path): ?array
    {
        $thumb = $this->media->thumbnailFor($path);

        if ($thumb !== null) {
            $this->stats['thumbnails']++;
        }

        return $thumb;
    }

    private function copy(Filesystem $from, Filesystem $to, string $path): void
    {
        $stream = $from->readStream($path);
        $to->writeStream($path, $stream);

        if (is_resource($stream)) {
            fclose($stream);
        }
    }

    private function public(): Filesystem
    {
        return Storage::disk('public');
    }
}
