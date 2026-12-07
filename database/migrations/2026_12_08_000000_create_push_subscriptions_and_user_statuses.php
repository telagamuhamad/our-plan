<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3: Web Push, status kesibukan, dan jam tenang.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Satu baris per browser/HP yang mengizinkan notifikasi.
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('endpoint');
            // Endpoint bisa lebih dari 255 karakter; keunikan dijaga lewat hash-nya.
            $table->char('endpoint_hash', 64)->unique();
            $table->string('public_key');
            $table->string('auth_token');
            $table->string('content_encoding', 20)->default('aes128gcm');
            $table->string('user_agent')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        // Status singkat yang hilang sendiri (Kerja, Di jalan, Tidur, Free, Kangen).
        Schema::create('user_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 20);
            $table->string('note', 80)->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        // Jam tenang, dalam jam lokal user. Keduanya null = tidak aktif.
        Schema::table('users', function (Blueprint $table) {
            $table->time('quiet_hours_start')->nullable()->after('timezone');
            $table->time('quiet_hours_end')->nullable()->after('quiet_hours_start');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['quiet_hours_start', 'quiet_hours_end']);
        });

        Schema::dropIfExists('user_statuses');
        Schema::dropIfExists('push_subscriptions');
    }
};
