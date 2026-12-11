<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Indeks pencarian orang (perbaikan impor siswa lambat, 2026-12-11).
 *
 * Tambah siswa/pegawai (satu per satu maupun impor) mencari orang yang sama lewat nama yang dinormalkan dan
 * nomor HP. Tanpa indeks, setiap pencarian menyisir seluruh tabel `persons`, sehingga impor ratusan siswa
 * (siswa + ayah + ibu per baris) makin lambat seiring bertambahnya data dan melewati batas waktu proxy.
 *
 * Ekspresi indeks harus sama persis dengan yang dipakai query supaya indeksnya terpakai:
 * - nama: DuplicateCandidates, ManageGuardians::membershipFor, CreateEmployee, validator impor siswa & pegawai
 *   → lower(regexp_replace(trim(name), '\s+', ' ', 'g'))
 * - HP orang tua/wali: ManageGuardians::guardiansByPhone & GuardianDirectory → ltrim(phone, '+')
 * - HP persis: ManageGuardians::membershipFor → phone
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("CREATE INDEX persons_comparable_name_index ON persons ((lower(regexp_replace(trim(name), '\\s+', ' ', 'g'))))");
        DB::statement("CREATE INDEX persons_phone_digits_index ON persons ((ltrim(phone, '+')))");
        DB::statement('CREATE INDEX persons_phone_index ON persons (phone)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS persons_phone_index');
        DB::statement('DROP INDEX IF EXISTS persons_phone_digits_index');
        DB::statement('DROP INDEX IF EXISTS persons_comparable_name_index');
    }
};
