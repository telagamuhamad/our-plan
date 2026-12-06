<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->unique()->after('name');
        });

        // Generate username from existing users' email (MySQL only; fresh
        // non-MySQL databases have no rows to backfill at migration time).
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('UPDATE users SET username = SUBSTRING_INDEX(email, "@", 1) WHERE username IS NULL');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('username');
        });
    }
};
