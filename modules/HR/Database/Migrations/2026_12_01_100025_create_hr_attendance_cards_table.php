<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kartu presensi pegawai (PRD-001 §22, HR-11a): e-KTP atau kartu NFC lain yang di-tap di kios (HR-11b).
 *
 * - Yang disimpan hanya SIDIK DIGITAL nomor chip (HMAC-SHA256 dengan kunci aplikasi), bukan nomor chip mentah, dan
 *   4 karakter terakhirnya sebagai penanda. Isi KTP (NIK, foto, dsb.) tidak pernah dibaca.
 * - Satu kartu aktif hanya milik satu pegawai per yayasan (indeks unik parsial). Maks. 2 kartu aktif per pegawai
 *   dijaga service (kunci baris pegawai).
 * - Kartu tidak dihapus; dicabut (status DICABUT + waktu & petugas) agar riwayat tetap ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_attendance_cards', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('employee_id');
            $table->string('kind', 10);
            $table->char('fingerprint', 64);
            $table->string('hint', 4);
            $table->string('status', 10)->default('AKTIF');
            $table->uuid('registered_by_membership_id')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->uuid('revoked_by_membership_id')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'employee_id']);
            $table->foreign(['tenant_id', 'employee_id'])->references(['tenant_id', 'id'])->on('hr_employees')->restrictOnDelete();
            $table->foreign(['tenant_id', 'registered_by_membership_id'])->references(['tenant_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign(['tenant_id', 'revoked_by_membership_id'])->references(['tenant_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        DB::statement("CREATE UNIQUE INDEX hr_attendance_cards_active_unique ON hr_attendance_cards (tenant_id, fingerprint) WHERE status = 'AKTIF'");
        DB::statement("ALTER TABLE hr_attendance_cards ADD CONSTRAINT hr_attendance_cards_values_check CHECK (kind IN ('EKTP', 'LAINNYA') AND status IN ('AKTIF', 'DICABUT') AND fingerprint ~ '^[0-9a-f]{64}$' AND hint ~ '^[0-9A-F]{1,4}$')");
        DB::statement("ALTER TABLE hr_attendance_cards ADD CONSTRAINT hr_attendance_cards_revoked_check CHECK ((status = 'DICABUT') = (revoked_at IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_attendance_cards');
    }
};
