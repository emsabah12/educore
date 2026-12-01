<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kartu presensi & kios tap kartu milik Core (PRD-009 KR-1): dipakai bersama presensi pegawai (HR), presensi kelas
 * (Akademik), dan absen asrama (Asrama) tanpa modul-modul itu saling bergantung (ADR-001).
 *
 * - `attendance_cards`: pemilik = keanggotaan (orang × yayasan), bukan pegawai/siswa. Yang disimpan hanya sidik digital
 *   nomor chip (HMAC) + 4 karakter terakhir; satu kartu aktif = satu orang per yayasan.
 * - `attendance_kiosks`: perangkat kios per lembaga, `mode` SEKOLAH (pegawai + siswa lembaga itu) atau ASRAMA (satu
 *   asrama, `dormitory_id` tanpa FK karena tabel asrama milik modul Asrama; diperiksa modul Asrama).
 * Data HR-11 (`hr_attendance_cards`, `hr_attendance_kiosks`) dipindah oleh migrasi HR `2026_12_02_100027`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_cards', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('membership_id');
            $table->string('kind', 10);
            $table->char('fingerprint', 64);
            $table->string('hint', 4);
            $table->string('status', 10)->default('AKTIF');
            $table->uuid('registered_by_membership_id')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->uuid('revoked_by_membership_id')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'membership_id']);
            $table->foreign(['tenant_id', 'membership_id'])->references(['tenant_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign(['tenant_id', 'registered_by_membership_id'])->references(['tenant_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign(['tenant_id', 'revoked_by_membership_id'])->references(['tenant_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        DB::statement("CREATE UNIQUE INDEX attendance_cards_active_unique ON attendance_cards (tenant_id, fingerprint) WHERE status = 'AKTIF'");
        DB::statement("ALTER TABLE attendance_cards ADD CONSTRAINT attendance_cards_values_check CHECK (kind IN ('EKTP', 'LAINNYA') AND status IN ('AKTIF', 'DICABUT') AND fingerprint ~ '^[0-9a-f]{64}$' AND hint ~ '^[0-9A-F]{1,4}$')");
        DB::statement("ALTER TABLE attendance_cards ADD CONSTRAINT attendance_cards_revoked_check CHECK ((status = 'DICABUT') = (revoked_at IS NOT NULL))");

        Schema::create('attendance_kiosks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->string('mode', 10)->default('SEKOLAH');
            $table->uuid('dormitory_id')->nullable();
            $table->string('name', 60);
            $table->char('activation_code_hash', 64)->nullable();
            $table->timestampTz('activation_expires_at')->nullable();
            $table->char('token_hash', 64)->nullable();
            $table->timestampTz('activated_at')->nullable();
            $table->timestampTz('last_seen_at')->nullable();
            $table->string('status', 10)->default('AKTIF');
            $table->timestampTz('revoked_at')->nullable();
            $table->uuid('created_by_membership_id')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'organization_id']);
            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'created_by_membership_id'])->references(['tenant_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX attendance_kiosks_token_unique ON attendance_kiosks (token_hash) WHERE token_hash IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX attendance_kiosks_code_unique ON attendance_kiosks (activation_code_hash) WHERE activation_code_hash IS NOT NULL');
        DB::statement("ALTER TABLE attendance_kiosks ADD CONSTRAINT attendance_kiosks_status_check CHECK (status IN ('AKTIF', 'DICABUT') AND (status = 'DICABUT') = (revoked_at IS NOT NULL) AND (status = 'AKTIF' OR (token_hash IS NULL AND activation_code_hash IS NULL)) AND (activation_code_hash IS NULL) = (activation_expires_at IS NULL))");
        DB::statement("ALTER TABLE attendance_kiosks ADD CONSTRAINT attendance_kiosks_mode_check CHECK ((mode = 'SEKOLAH' AND dormitory_id IS NULL) OR (mode = 'ASRAMA' AND dormitory_id IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_kiosks');
        Schema::dropIfExists('attendance_cards');
    }
};
