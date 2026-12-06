<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom uang: decimal → bigInteger (rupiah utuh, tanpa sen).
 *
 * Rupiah tidak memakai pecahan, jadi nilai seperti 150000.00 berubah menjadi
 * 150000 tanpa kehilangan apa pun. Bila ternyata ada nilai berpecahan
 * (mis. 150000.50), migration berhenti dan menyebutkan barisnya. Tidak ada
 * pembulatan diam-diam untuk uang.
 */
return new class extends Migration
{
    /**
     * tabel => kolom => [nullable, default, presisi lama untuk down()].
     *
     * @var array<string, array<string, array{0: bool, 1: int|null, 2: array{0: int, 1: int}}>>
     */
    private array $columns = [
        'savings' => [
            'target_amount' => [true, null, [28, 2]],
            'current_amount' => [false, 0, [28, 2]],
        ],
        'saving_transactions' => [
            'amount' => [true, null, [15, 2]],
        ],
        'recurring_savings' => [
            'amount' => [false, null, [15, 2]],
            'total_deposited_amount' => [false, 0, [15, 2]],
        ],
    ];

    public function up(): void
    {
        $this->assertNoFractions();

        foreach ($this->columns as $table => $columns) {
            Schema::table($table, function (Blueprint $t) use ($columns) {
                foreach ($columns as $column => [$nullable, $default]) {
                    $definition = $t->bigInteger($column)->nullable($nullable);
                    if ($default !== null) {
                        $definition->default($default);
                    }
                    $definition->change();
                }
            });
        }
    }

    public function down(): void
    {
        foreach ($this->columns as $table => $columns) {
            Schema::table($table, function (Blueprint $t) use ($columns) {
                foreach ($columns as $column => [$nullable, $default, [$precision, $scale]]) {
                    $definition = $t->decimal($column, $precision, $scale)->nullable($nullable);
                    if ($default !== null) {
                        $definition->default($default);
                    }
                    $definition->change();
                }
            });
        }
    }

    private function assertNoFractions(): void
    {
        $problems = [];

        foreach ($this->columns as $table => $columns) {
            foreach (array_keys($columns) as $column) {
                $ids = DB::table($table)
                    ->whereNotNull($column)
                    ->whereRaw("{$column} <> ROUND({$column}, 0)")
                    ->limit(10)
                    ->pluck('id');

                if ($ids->isNotEmpty()) {
                    $problems[] = "{$table}.{$column} (id: {$ids->implode(', ')})";
                }
            }
        }

        if ($problems !== []) {
            throw new RuntimeException(
                'Konversi uang ke integer berhenti: ada nilai berpecahan di '.implode('; ', $problems)
                .'. Rupiah tidak memakai sen; bulatkan nilai tersebut secara manual, lalu jalankan migrate lagi.'
            );
        }
    }
};
