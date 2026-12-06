<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1. saving_categories.couple_id: kategori bawaan (is_default) tetap global
 *    (couple_id NULL); kategori buatan sendiri jadi milik satu couple.
 *    Backfill dari tabungan yang memakai kategori itu; kategori tanpa tabungan
 *    masuk ke satu-satunya couple. Bila couple lebih dari satu dan pemiliknya
 *    tidak bisa ditentukan, migration berhenti (tidak menebak).
 *
 * 2. daily_questions.question_date dulu UNIQUE untuk seluruh tabel, sehingga
 *    hanya satu couple yang bisa mendapat pertanyaan per tanggal. Yang benar
 *    unik per (couple_id, question_date), dan index itu sudah ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('saving_categories', 'couple_id')) {
            // Pemilik dihitung SEBELUM tabel diubah: di SQLite menambah FK berarti
            // membangun ulang tabel, dan savings.category_id (ON DELETE SET NULL) bisa ikut kosong.
            $owners = $this->resolveCategoryOwners();
            $snapshot = DB::table('savings')->whereNotNull('category_id')->pluck('category_id', 'id');

            Schema::table('saving_categories', function (Blueprint $table) {
                $table->foreignId('couple_id')->nullable()->after('id')->constrained('couples')->cascadeOnDelete();
            });

            foreach ($snapshot as $savingId => $categoryId) {
                DB::table('savings')->where('id', $savingId)->whereNull('category_id')->update(['category_id' => $categoryId]);
            }

            foreach ($owners as $categoryId => $coupleId) {
                DB::table('saving_categories')->where('id', $categoryId)->update(['couple_id' => $coupleId]);
            }
        }

        Schema::table('daily_questions', function (Blueprint $table) {
            $table->dropUnique(['question_date']);
        });
    }

    public function down(): void
    {
        Schema::table('daily_questions', function (Blueprint $table) {
            $table->unique('question_date');
        });

        Schema::table('saving_categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('couple_id');
        });
    }

    /**
     * @return array<int, int> category_id => couple_id untuk kategori buatan sendiri.
     */
    private function resolveCategoryOwners(): array
    {
        $owners = [];
        $custom = DB::table('saving_categories')->where('is_default', false)->pluck('id');

        foreach ($custom as $categoryId) {
            $coupleIds = DB::table('savings')->where('category_id', $categoryId)->whereNotNull('couple_id')->distinct()->pluck('couple_id');

            if ($coupleIds->count() === 1) {
                $owners[$categoryId] = (int) $coupleIds->first();

                continue;
            }

            $couples = DB::table('couples')->whereNull('deleted_at')->pluck('id');

            if ($couples->count() !== 1) {
                throw new RuntimeException(
                    "Backfill saving_categories.couple_id berhenti: kategori #{$categoryId} dipakai oleh "
                    .$coupleIds->count().' couple / tidak dipakai, dan ada '.$couples->count()
                    .' couple. Isi couple_id kategori itu manual, lalu jalankan migrate lagi.'
                );
            }

            $owners[$categoryId] = (int) $couples->first();
        }

        return $owners;
    }
};
