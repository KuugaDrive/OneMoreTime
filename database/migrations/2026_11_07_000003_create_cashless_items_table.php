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
        // Arsip cashless per connote; tidak masuk perhitungan laba/pendapatan.
        Schema::create('cashless_items', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->string('kode_trx_cs', 20)->index();
            $table->foreign('kode_trx_cs')->references('kode_trx_cs')->on('cashlesses')->cascadeOnDelete();
            $table->string('merchant', 100);
            $table->string('user_id_jne', 50);
            $table->string('cnote_no', 30)->unique();
            $table->string('approved', 10)->default('Y');
            $table->decimal('cnote_amount', 15, 2);
            $table->string('destination', 20);
            $table->string('services', 20);
            $table->decimal('goods_val', 15, 2)->default(0.00);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cashless_items');
    }
};
