<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indeks nomor induk per lembaga (perbaikan impor siswa lambat, 2026-12-11).
 *
 * CreateStudent & ManageEnrollments memeriksa "nomor induk sudah dipakai di lembaga ini" termasuk riwayat
 * pendaftaran yang sudah berakhir, jadi indeks unik parsial `ac_enrollments_open_number_unique` (hanya yang
 * masih aktif) tidak bisa dipakai query itu. Tiga kolom sesuai syarat query (tenant, lembaga, nomor induk) supaya
 * selalu dipilih, juga saat statistik tabel masih kecil.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ac_enrollments', function (Blueprint $table) {
            $table->index(['tenant_id', 'organization_id', 'student_number']);
        });
    }

    public function down(): void
    {
        Schema::table('ac_enrollments', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'organization_id', 'student_number']);
        });
    }
};
