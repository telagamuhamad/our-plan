<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 5: tanggal spesial, surat "Buka Saat…", jadwal call/date, ide date.
 */
return new class extends Migration
{
    /** Ide date bawaan (couple_id null = milik semua couple). */
    public const DEFAULT_IDEAS = [
        ['Nonton film yang sama sambil video call', 'nonton'],
        ['Masak menu yang sama, makan bareng di call', 'masak'],
        ['Main game online berdua', 'game'],
        ['Baca bab yang sama dari satu buku, lalu bahas', 'ngobrol'],
        ['Tur virtual museum atau kota impian', 'jalan'],
        ['Bikin playlist untuk satu sama lain', 'kreatif'],
        ['Kuis "seberapa kenal aku?"', 'ngobrol'],
        ['Belanja online: pilihkan hadiah kecil Rp 50 ribu', 'kreatif'],
        ['Workout atau yoga bareng lewat video', 'sehat'],
        ['Rencanakan detail ketemuan berikutnya', 'ngobrol'],
        ['Gambar potret satu sama lain, lalu tunjukkan', 'kreatif'],
        ['Tidur sambil teleponan', 'santai'],
    ];

    public function up(): void
    {
        Schema::create('special_dates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('couple_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->date('date');
            $table->string('kind', 20)->default('other'); // anniversary | birthday | other
            $table->boolean('repeats_yearly')->default(true);
            $table->timestamps();
            $table->index(['couple_id', 'date']);
        });

        Schema::create('letters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('couple_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->text('content');
            $table->string('unlock_type', 10); // date | mood | manual
            $table->timestamp('unlock_at')->nullable();
            $table->timestamp('unlock_notified_at')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['couple_id', 'recipient_id']);
            $table->index(['unlock_type', 'unlock_at', 'unlock_notified_at']);
        });

        Schema::create('date_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('couple_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('meeting_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('kind', 20)->default('call'); // call | online_date | offline
            $table->timestamp('starts_at');
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
            $table->index(['couple_id', 'starts_at']);
            $table->index(['starts_at', 'reminded_at']);
        });

        Schema::create('date_ideas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('couple_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('category', 30)->nullable();
            $table->timestamps();
        });

        $now = now();
        DB::table('date_ideas')->insert(array_map(
            fn (array $idea) => ['couple_id' => null, 'title' => $idea[0], 'category' => $idea[1], 'created_at' => $now, 'updated_at' => $now],
            self::DEFAULT_IDEAS,
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('date_ideas');
        Schema::dropIfExists('date_plans');
        Schema::dropIfExists('letters');
        Schema::dropIfExists('special_dates');
    }
};
