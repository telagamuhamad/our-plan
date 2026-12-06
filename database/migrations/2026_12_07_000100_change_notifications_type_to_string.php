<?php

use App\Enums\NotificationType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * notifications.type: ENUM → string(50).
 *
 * Sebelumnya setiap jenis notifikasi baru butuh migration ALTER ENUM (sudah
 * ada 4). Sekarang daftar jenis ada di App\Enums\NotificationType dan
 * divalidasi oleh model Notification. Nilai yang tersimpan tidak berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->string('type', 50)->default(NotificationType::Reaction->value)->change();
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->enum('type', NotificationType::values())
                ->default(NotificationType::Reaction->value)
                ->change();
        });
    }
};
