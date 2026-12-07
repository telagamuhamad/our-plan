<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Cerita Ketemuan" (REVAMP_PLAN 3.2): pengganti rating bintang. Setelah ketemuan dimulai,
 * masing-masing menulis highlight + maks. 3 foto favorit.
 *
 * Komentar dari meeting_feedbacks lama disalin sebagai highlight (rating tidak dipakai lagi).
 * Tabel lama dibiarkan selama versi Blade masih ada (dihapus di Fase 5).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meeting_stories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('couple_id')->constrained()->cascadeOnDelete();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('highlight');
            $table->timestamps();

            $table->unique(['meeting_id', 'user_id']);
        });

        Schema::create('meeting_story_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('couple_id')->constrained()->cascadeOnDelete();
            $table->foreignId('meeting_story_id')->constrained()->cascadeOnDelete();
            $table->string('photo_path');
            $table->string('thumb_path')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->string('mime_type', 50)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->unsignedTinyInteger('order')->default(0);
            $table->timestamps();

            $table->index(['couple_id', 'created_at']);
        });

        DB::table('meeting_feedbacks')
            ->join('meetings', 'meetings.id', '=', 'meeting_feedbacks.meeting_id')
            ->whereNull('meeting_feedbacks.deleted_at')
            ->whereNull('meetings.deleted_at')
            ->whereNotNull('meeting_feedbacks.comment')
            ->where('meeting_feedbacks.comment', '!=', '')
            ->orderBy('meeting_feedbacks.id')
            ->select([
                'meeting_feedbacks.couple_id', 'meeting_feedbacks.meeting_id', 'meeting_feedbacks.user_id',
                'meeting_feedbacks.comment', 'meeting_feedbacks.created_at', 'meeting_feedbacks.updated_at',
            ])
            ->get()
            ->each(fn ($row) => DB::table('meeting_stories')->insertOrIgnore([
                'couple_id' => $row->couple_id,
                'meeting_id' => $row->meeting_id,
                'user_id' => $row->user_id,
                'highlight' => $row->comment,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ]));
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_story_photos');
        Schema::dropIfExists('meeting_stories');
    }
};
