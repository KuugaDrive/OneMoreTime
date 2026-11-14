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
        Schema::table('packing_lists', function (Blueprint $table) {
            $table->string('agent_name', 100)->nullable()->after('id_cab');
            $table->string('nama_file_pdf', 255)->nullable()->after('agent_name');
            $table->text('catatan_ekstraksi')->nullable()->after('nama_file_pdf');
        });

        Schema::table('cashlesses', function (Blueprint $table) {
            $table->string('agent_name', 100)->nullable()->after('id_cab');
            $table->string('nama_file_pdf', 255)->nullable()->after('agent_name');
            $table->text('catatan_ekstraksi')->nullable()->after('nama_file_pdf');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('packing_lists', function (Blueprint $table) {
            $table->dropColumn(['agent_name', 'nama_file_pdf', 'catatan_ekstraksi']);
        });

        Schema::table('cashlesses', function (Blueprint $table) {
            $table->dropColumn(['agent_name', 'nama_file_pdf', 'catatan_ekstraksi']);
        });
    }
};
