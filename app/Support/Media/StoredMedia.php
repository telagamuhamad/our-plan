<?php

namespace App\Support\Media;

/**
 * Hasil penyimpanan satu file media di disk privat.
 */
final readonly class StoredMedia
{
    public function __construct(
        public string $path,
        public string $mimeType,
        public int $sizeBytes,
        public ?string $thumbPath = null,
        public ?int $width = null,
        public ?int $height = null,
    ) {}

    /**
     * Semua path yang dibuat, untuk dibersihkan bila penyimpanan ke database gagal.
     *
     * @return list<string>
     */
    public function paths(): array
    {
        return array_values(array_filter([$this->path, $this->thumbPath]));
    }
}
