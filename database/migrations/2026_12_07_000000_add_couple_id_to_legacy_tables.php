<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 1 (temuan 1.1): tabel lama tidak punya couple_id sehingga data bisa
 * dibaca/diubah lintas couple. Migration ini:
 *
 * 1. menambah couple_id (nullable dulu) di tabel lama,
 * 2. mengisi couple_id dari pemilik datanya (urutan induk → anak),
 * 3. sisa baris tanpa pemilik jelas dimasukkan ke satu-satunya couple bila
 *    di database memang hanya ada satu couple (kondisi app pribadi ini);
 *    bila tidak, migration berhenti dengan pesan, bukan menebak,
 * 4. menjadikan couple_id NOT NULL + foreign key.
 *
 * Aman diulang: langkah yang sudah selesai dilewati.
 */
return new class extends Migration
{
    /**
     * Tabel => daftar [kolom lokal, tabel sumber, kolom kunci di sumber, kolom couple di sumber].
     * Urutan penting: tabel induk diisi lebih dulu.
     *
     * @var array<string, list<array{0: string, 1: string, 2: string, 3: string}>>
     */
    private array $sources = [
        'meetings' => [['travelling_user_id', 'users', 'id', 'couple_id']],
        'savings' => [['user_id', 'users', 'id', 'couple_id']],
        'travels' => [['meeting_id', 'meetings', 'id', 'couple_id']],
        'recurring_savings' => [
            ['saving_id', 'savings', 'id', 'couple_id'],
            ['user_id', 'users', 'id', 'couple_id'],
        ],
        'saving_transactions' => [
            ['saving_id', 'savings', 'id', 'couple_id'],
            ['actor_user_id', 'users', 'id', 'couple_id'],
        ],
        'travel_journals' => [
            ['travel_id', 'travels', 'id', 'couple_id'],
            ['user_id', 'users', 'id', 'couple_id'],
        ],
        'travel_photos' => [
            ['travel_id', 'travels', 'id', 'couple_id'],
            ['uploaded_by', 'users', 'id', 'couple_id'],
        ],
        'meeting_feedbacks' => [
            ['meeting_id', 'meetings', 'id', 'couple_id'],
            ['user_id', 'users', 'id', 'couple_id'],
        ],
    ];

    public function up(): void
    {
        // 1. Kolom nullable.
        foreach (array_keys($this->sources) as $table) {
            if (! Schema::hasColumn($table, 'couple_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->unsignedBigInteger('couple_id')->nullable()->after('id')->index();
                });
            }
        }

        // 2. Backfill dari pemilik data.
        foreach ($this->sources as $table => $sources) {
            foreach ($sources as [$localColumn, $sourceTable, $sourceKey, $sourceCouple]) {
                $this->fillFrom($table, $localColumn, $sourceTable, $sourceKey, $sourceCouple);
            }
        }

        // 3. Sisa baris tanpa pemilik jelas.
        $this->fillOrphans();

        // 4. NOT NULL + foreign key.
        foreach (array_keys($this->sources) as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->unsignedBigInteger('couple_id')->nullable(false)->change();
            });

            if (! $this->hasCoupleForeignKey($table)) {
                Schema::table($table, function (Blueprint $t) {
                    $t->foreign('couple_id')->references('id')->on('couples');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (array_reverse(array_keys($this->sources)) as $table) {
            if (! Schema::hasColumn($table, 'couple_id')) {
                continue;
            }

            Schema::table($table, function (Blueprint $t) use ($table) {
                if ($this->hasCoupleForeignKey($table)) {
                    $t->dropForeign(['couple_id']);
                }
                $t->dropIndex(['couple_id']);
                $t->dropColumn('couple_id');
            });
        }
    }

    private function fillFrom(string $table, string $localColumn, string $sourceTable, string $sourceKey, string $sourceCouple): void
    {
        $rows = DB::table($table)
            ->whereNull('couple_id')
            ->whereNotNull($localColumn)
            ->select('id', $localColumn)
            ->get();

        foreach ($rows as $row) {
            $coupleId = DB::table($sourceTable)
                ->where($sourceKey, $row->{$localColumn})
                ->value($sourceCouple);

            if ($coupleId !== null) {
                DB::table($table)->where('id', $row->id)->update(['couple_id' => $coupleId]);
            }
        }
    }

    private function fillOrphans(): void
    {
        $orphans = [];
        foreach (array_keys($this->sources) as $table) {
            $count = DB::table($table)->whereNull('couple_id')->count();
            if ($count > 0) {
                $orphans[$table] = $count;
            }
        }

        if ($orphans === []) {
            return;
        }

        $coupleIds = DB::table('couples')->pluck('id');

        if ($coupleIds->count() !== 1) {
            $detail = collect($orphans)->map(fn ($n, $t) => "{$t}: {$n}")->implode(', ');

            throw new RuntimeException(
                "Backfill couple_id berhenti: ada baris tanpa pemilik jelas ({$detail}) dan jumlah couple "
                ."di database {$coupleIds->count()}, jadi tidak bisa ditebak. Isi couple_id baris tersebut "
                .'secara manual (atau hapus bila tidak dipakai), lalu jalankan migrate lagi.'
            );
        }

        foreach (array_keys($orphans) as $table) {
            DB::table($table)->whereNull('couple_id')->update(['couple_id' => $coupleIds->first()]);
        }
    }

    private function hasCoupleForeignKey(string $table): bool
    {
        return collect(Schema::getForeignKeys($table))
            ->contains(fn (array $fk) => $fk['columns'] === ['couple_id']);
    }
};
