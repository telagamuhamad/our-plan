<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Keuangan harian: pocket per orang + catatan pemasukan/pengeluaran.
 * Saldo pocket tidak disimpan, selalu dihitung dari saldo awal + transaksi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_pockets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('couple_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            $table->string('icon', 16)->nullable();
            $table->bigInteger('opening_balance')->default(0); // rupiah utuh
            $table->timestamps();
            $table->softDeletes();
            $table->index(['couple_id', 'user_id']);
        });

        Schema::create('finance_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('couple_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pocket_id')->constrained('finance_pockets')->cascadeOnDelete();
            $table->string('type', 10); // income | expense
            $table->string('category', 30);
            $table->string('name', 100);
            $table->bigInteger('amount'); // rupiah utuh, selalu positif
            $table->date('transaction_date');
            // Hanya untuk category "savings": tabungan tujuan dan setoran yang dibuat di sana.
            $table->foreignId('saving_id')->nullable()->constrained('savings')->nullOnDelete();
            $table->foreignId('saving_transaction_id')->nullable()->constrained('saving_transactions')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['couple_id', 'user_id', 'transaction_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_transactions');
        Schema::dropIfExists('finance_pockets');
    }
};
