<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * PRD-010 DM-9b: kode verifikasi acak surat izin untuk halaman cek keaslian /cek/izin/{kode} (tanpa login, dipindai
 * petugas gerbang). Pola sama dengan kuitansi (UX-4a): dibuat PostgreSQL sebagai DEFAULT (gen_random_uuid(), 122 bit
 * acak, tanpa "-"), jadi izin lama ikut terisi dan tidak bisa ditebak dari ID.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE dm_permits ADD COLUMN verify_token char(32) NOT NULL DEFAULT replace(gen_random_uuid()::text, '-', '')");
        DB::statement('ALTER TABLE dm_permits ADD CONSTRAINT dm_permits_verify_token_unique UNIQUE (verify_token)');
        DB::statement("ALTER TABLE dm_permits ADD CONSTRAINT dm_permits_verify_token_check CHECK (verify_token ~ '^[0-9a-f]{32}$')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE dm_permits DROP COLUMN verify_token');
    }
};
