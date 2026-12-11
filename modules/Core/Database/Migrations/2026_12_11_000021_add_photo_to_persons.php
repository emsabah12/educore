<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foto orang (PRD-012 KT-1): satu foto per orang, dipakai siswa & pegawai. Berkas di disk privat `local`;
 * `photo_updated_at` dipakai sebagai versi alamat foto supaya peramban memuat ulang setelah diganti.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('persons', function (Blueprint $table) {
            $table->string('photo_path', 255)->nullable();
            $table->timestampTz('photo_updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('persons', function (Blueprint $table) {
            $table->dropColumn(['photo_path', 'photo_updated_at']);
        });
    }
};
