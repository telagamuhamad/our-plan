<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nama couple dan tanggal jadian (untuk "812 hari bersama" di beranda).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('couples', function (Blueprint $table) {
            $table->string('name', 100)->nullable()->after('invite_code');
            $table->date('together_since')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('couples', function (Blueprint $table) {
            $table->dropColumn(['name', 'together_since']);
        });
    }
};
