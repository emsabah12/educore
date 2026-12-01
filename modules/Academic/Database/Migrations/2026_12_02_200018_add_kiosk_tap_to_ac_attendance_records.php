<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-009 KR-2: jam tap kartu siswa di kios presensi pada catatan presensi harian.
 * - tapped_at: tap pertama hari itu (zona waktu disimpan UTC); tetap ada walau wali kelas mengubah statusnya.
 * - tapped_kiosk_id: perangkat kios tempat tap (tabel Core attendance_kiosks, tidak pernah dihapus).
 * Sesi harian yang dibuat dari kios = recorded_by_membership_id kosong sampai wali kelas menyimpan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ac_attendance_records', function (Blueprint $table) {
            $table->timestampTz('tapped_at')->nullable();
            $table->uuid('tapped_kiosk_id')->nullable();

            $table->foreign('tapped_kiosk_id')->references('id')->on('attendance_kiosks')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ac_attendance_records', function (Blueprint $table) {
            $table->dropForeign(['tapped_kiosk_id']);
            $table->dropColumn(['tapped_at', 'tapped_kiosk_id']);
        });
    }
};
