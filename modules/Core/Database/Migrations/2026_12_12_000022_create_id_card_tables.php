<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kartu identitas siswa/santri & pegawai (PRD-012 KT-2).
 *
 * - `id_card_designs`: desain unggahan per lembaga & jenis kartu (latar depan/belakang, warna teks). Berkas di disk
 *   privat `local`.
 * - `id_cards`: kode QR cek keaslian per orang × lembaga × jenis. Cetak ulang memakai kode yang sama; "kode baru"
 *   mengisi `replaced_at` pada baris lama (kartu lama tidak berlaku) dan membuat baris baru.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('id_card_designs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('organization_id');
            $table->string('kind', 10);
            $table->string('front_path', 255)->nullable();
            $table->string('back_path', 255)->nullable();
            $table->string('text_color', 10)->default('GELAP');
            $table->timestampsTz();

            $table->foreign('tenant_id')->references('id')->on('tenants');
            $table->foreign('organization_id')->references('id')->on('organizations');
            $table->unique(['tenant_id', 'organization_id', 'kind']);
        });

        DB::statement("ALTER TABLE id_card_designs ADD CONSTRAINT id_card_designs_kind_check CHECK (kind IN ('SISWA', 'PEGAWAI'))");
        DB::statement("ALTER TABLE id_card_designs ADD CONSTRAINT id_card_designs_text_color_check CHECK (text_color IN ('GELAP', 'PUTIH'))");

        Schema::create('id_cards', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('membership_id');
            $table->uuid('organization_id');
            $table->string('kind', 10);
            $table->date('valid_until');
            $table->uuid('issued_by_membership_id')->nullable();
            $table->timestampTz('printed_at');
            $table->timestampTz('replaced_at')->nullable();
            $table->timestampsTz();

            $table->foreign('tenant_id')->references('id')->on('tenants');
            $table->foreign('membership_id')->references('id')->on('memberships');
            $table->foreign('organization_id')->references('id')->on('organizations');
            $table->index(['tenant_id', 'organization_id', 'kind']);
        });

        DB::statement("ALTER TABLE id_cards ADD COLUMN verify_token char(32) NOT NULL DEFAULT replace(gen_random_uuid()::text, '-', '')");
        DB::statement('ALTER TABLE id_cards ADD CONSTRAINT id_cards_verify_token_unique UNIQUE (verify_token)');
        DB::statement("ALTER TABLE id_cards ADD CONSTRAINT id_cards_verify_token_check CHECK (verify_token ~ '^[0-9a-f]{32}$')");
        DB::statement("ALTER TABLE id_cards ADD CONSTRAINT id_cards_kind_check CHECK (kind IN ('SISWA', 'PEGAWAI'))");
        // Satu kartu berlaku per orang × lembaga × jenis.
        DB::statement('CREATE UNIQUE INDEX id_cards_current_unique ON id_cards (tenant_id, membership_id, organization_id, kind) WHERE replaced_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('id_cards');
        Schema::dropIfExists('id_card_designs');
    }
};
