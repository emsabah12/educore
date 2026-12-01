<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * PRD-009 KR-1: kartu presensi & kios HR-11 dipindah ke tabel Core (`attendance_cards`, `attendance_kiosks`) agar
 * dipakai bersama Akademik & Asrama. Pemilik kartu menjadi keanggotaan pegawai (`hr_employees.membership_id`).
 * ID, sidik digital, hash kode & token disalin apa adanya: e-KTP yang terdaftar dan kios yang sudah aktif tetap
 * berfungsi tanpa didaftarkan ulang. Tabel HR lama lalu dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            INSERT INTO attendance_cards (id, tenant_id, membership_id, kind, fingerprint, hint, status, registered_by_membership_id, revoked_at, revoked_by_membership_id, created_at, updated_at)
            SELECT c.id, c.tenant_id, e.membership_id, c.kind, c.fingerprint, c.hint, c.status, c.registered_by_membership_id, c.revoked_at, c.revoked_by_membership_id, c.created_at, c.updated_at
            FROM hr_attendance_cards c JOIN hr_employees e ON e.id = c.employee_id
            SQL);
        DB::statement(<<<'SQL'
            INSERT INTO attendance_kiosks (id, tenant_id, organization_id, mode, name, activation_code_hash, activation_expires_at, token_hash, activated_at, last_seen_at, status, revoked_at, created_by_membership_id, created_at, updated_at)
            SELECT id, tenant_id, organization_id, 'SEKOLAH', name, activation_code_hash, activation_expires_at, token_hash, activated_at, last_seen_at, status, revoked_at, created_by_membership_id, created_at, updated_at
            FROM hr_attendance_kiosks
            SQL);

        DB::statement('DROP TABLE hr_attendance_kiosks');
        DB::statement('DROP TABLE hr_attendance_cards');
    }

    public function down(): void
    {
        throw new RuntimeException('Pemindahan kartu & kios ke Core tidak bisa dibatalkan otomatis; pulihkan dari backup.');
    }
};
