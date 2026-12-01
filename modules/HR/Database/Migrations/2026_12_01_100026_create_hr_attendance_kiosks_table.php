<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kios presensi tap kartu (PRD-001 §22.2, HR-11b; OD-HR-31).
 *
 * - `hr_attendance_kiosks`: perangkat (PC/tablet + pembaca kartu) per lembaga. Diaktifkan dengan kode sekali pakai
 *   (disimpan hash, berlaku 24 jam); sesudah aktif, perangkat dikenali dari cookie rahasia yang hanya disimpan hash-nya.
 *   Dicabut = status DICABUT, kode & token dikosongkan. Kios tidak memakai akun login siapa pun.
 * - `hr_attendances`: sumber jam baru KIOS (absen lewat tap kartu).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_attendance_kiosks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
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

        DB::statement('CREATE UNIQUE INDEX hr_attendance_kiosks_token_unique ON hr_attendance_kiosks (token_hash) WHERE token_hash IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX hr_attendance_kiosks_code_unique ON hr_attendance_kiosks (activation_code_hash) WHERE activation_code_hash IS NOT NULL');
        DB::statement("ALTER TABLE hr_attendance_kiosks ADD CONSTRAINT hr_attendance_kiosks_status_check CHECK (status IN ('AKTIF', 'DICABUT') AND (status = 'DICABUT') = (revoked_at IS NOT NULL) AND (status = 'AKTIF' OR (token_hash IS NULL AND activation_code_hash IS NULL)) AND (activation_code_hash IS NULL) = (activation_expires_at IS NULL))");

        DB::statement('ALTER TABLE hr_attendances DROP CONSTRAINT hr_attendances_source_check');
        DB::statement("ALTER TABLE hr_attendances ADD CONSTRAINT hr_attendances_source_check CHECK ((check_in_source IS NULL OR check_in_source IN ('MANDIRI', 'PETUGAS', 'KIOS')) AND (check_out_source IS NULL OR check_out_source IN ('MANDIRI', 'PETUGAS', 'KIOS')))");
    }

    public function down(): void
    {
        DB::statement("UPDATE hr_attendances SET check_in_source = 'PETUGAS' WHERE check_in_source = 'KIOS'");
        DB::statement("UPDATE hr_attendances SET check_out_source = 'PETUGAS' WHERE check_out_source = 'KIOS'");
        DB::statement('ALTER TABLE hr_attendances DROP CONSTRAINT hr_attendances_source_check');
        DB::statement("ALTER TABLE hr_attendances ADD CONSTRAINT hr_attendances_source_check CHECK ((check_in_source IS NULL OR check_in_source IN ('MANDIRI', 'PETUGAS')) AND (check_out_source IS NULL OR check_out_source IN ('MANDIRI', 'PETUGAS')))");
        Schema::dropIfExists('hr_attendance_kiosks');
    }
};
