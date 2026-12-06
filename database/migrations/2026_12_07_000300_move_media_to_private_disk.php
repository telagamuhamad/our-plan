<?php

use App\Support\Media\LegacyMediaMigrator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Media privat (Fase 1c).
 *
 * 1. Kolom baru untuk thumbnail dan ukuran gambar, plus users.avatar_path.
 * 2. File lama dipindah dari storage/app/public ke storage/app/private/media
 *    (tidak bisa dibuka lagi lewat /storage) dan dibuatkan thumbnail WebP.
 *    Path di database tidak berubah. File yang hilang dicatat di log, tidak menggagalkan migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('travel_photos', function (Blueprint $table) {
            $table->string('thumb_path')->nullable()->after('photo_path');
            $table->unsignedInteger('width')->nullable()->after('thumb_path');
            $table->unsignedInteger('height')->nullable()->after('width');
            $table->string('mime_type', 100)->nullable()->after('height');
            $table->unsignedBigInteger('size_bytes')->nullable()->after('mime_type');
        });

        Schema::table('timeline_posts', function (Blueprint $table) {
            $table->string('thumb_path')->nullable()->after('attachment_path');
            $table->unsignedInteger('width')->nullable()->after('thumb_path');
            $table->unsignedInteger('height')->nullable()->after('width');
            $table->unsignedInteger('duration_ms')->nullable()->after('attachment_size_bytes');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('avatar_path')->nullable()->after('avatar_url');
        });

        $stats = app(LegacyMediaMigrator::class)->toPrivate();

        if ($stats['moved'] > 0 || $stats['missing'] !== []) {
            Log::info('Media dipindah ke disk privat.', $stats);
        }
    }

    public function down(): void
    {
        app(LegacyMediaMigrator::class)->toPublic();

        Schema::table('travel_photos', function (Blueprint $table) {
            $table->dropColumn(['thumb_path', 'width', 'height', 'mime_type', 'size_bytes']);
        });

        Schema::table('timeline_posts', function (Blueprint $table) {
            $table->dropColumn(['thumb_path', 'width', 'height', 'duration_ms']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('avatar_path');
        });
    }
};
