<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * UX-4a QR verifikasi (STATUS § Usulan UX-3 butir 3): setiap kuitansi pembayaran dan slip tabungan mendapat kode
 * verifikasi acak 32 karakter heksadesimal untuk halaman cek keaslian /cek/{kode} (tanpa login).
 *
 * Nilainya dibuat PostgreSQL sendiri (gen_random_uuid() = UUID v4 acak kriptografis, 122 bit acak, tanpa tanda "-"),
 * sebagai DEFAULT kolom: baris lama terisi saat migrasi, baris baru terisi otomatis tanpa perubahan kode penyimpan.
 * Kode tidak berurutan dan tidak bisa ditebak dari nomor kuitansi atau ID.
 */
return new class extends Migration
{
    private const TABLES = ['fn_payments', 'fn_savings_entries'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("ALTER TABLE {$table} ADD COLUMN verify_token char(32) NOT NULL DEFAULT replace(gen_random_uuid()::text, '-', '')");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_verify_token_unique UNIQUE (verify_token)");
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_verify_token_check CHECK (verify_token ~ '^[0-9a-f]{32}$')");
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("ALTER TABLE {$table} DROP COLUMN verify_token");
        }
    }
};
