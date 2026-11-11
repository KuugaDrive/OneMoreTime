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
        // Arsip cashless; tidak masuk perhitungan laba/pendapatan. TODO: komisi cashless menunggu konfirmasi pemilik.
        Schema::create('cashlesses', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->string('kode_trx_cs', 20)->primary();
            $table->date('tanggal_cashless')->index();
            $table->string('id_cab', 10)->index();
            $table->foreign('id_cab')->references('id_cab')->on('cabangs')->restrictOnDelete();
            $table->unsignedInteger('jumlah_connote');
            $table->decimal('total_cnote_amount', 15, 2);
            $table->decimal('total_goods_val', 15, 2)->nullable();
            $table->text('ket_cashless')->nullable();
            $table->string('created_by', 10);
            $table->foreign('created_by')->references('id_user')->on('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cashlesses');
    }
};
