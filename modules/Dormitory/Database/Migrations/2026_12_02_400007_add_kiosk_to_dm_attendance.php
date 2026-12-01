<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-009 KR-3: tap kartu di kios asrama.
 * - dm_attendance_kinds.open_from/open_until: jam buka tap per jenis absen (OD-KR-3); keduanya kosong = hanya absen manual.
 *   Tidak melewati tengah malam; jam buka jenis aktif di satu asrama tidak boleh bertumpuk (dijaga service, OD-KR-8).
 * - dm_attendance_records.tapped_at/tapped_kiosk_id: tap pertama & perangkatnya; tetap ada saat wali kamar menyimpan.
 * Sesi dari kios = recorded_by kosong sampai disimpan wali kamar/pengurus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dm_attendance_kinds', function (Blueprint $table) {
            $table->time('open_from')->nullable();
            $table->time('open_until')->nullable();
        });

        DB::statement('ALTER TABLE dm_attendance_kinds ADD CONSTRAINT dm_attendance_kinds_hours_check CHECK ((open_from IS NULL AND open_until IS NULL) OR (open_from IS NOT NULL AND open_until IS NOT NULL AND open_from < open_until))');

        Schema::table('dm_attendance_records', function (Blueprint $table) {
            $table->timestampTz('tapped_at')->nullable();
            $table->uuid('tapped_kiosk_id')->nullable();

            $table->foreign('tapped_kiosk_id')->references('id')->on('attendance_kiosks')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('dm_attendance_records', function (Blueprint $table) {
            $table->dropForeign(['tapped_kiosk_id']);
            $table->dropColumn(['tapped_at', 'tapped_kiosk_id']);
        });

        DB::statement('ALTER TABLE dm_attendance_kinds DROP CONSTRAINT dm_attendance_kinds_hours_check');

        Schema::table('dm_attendance_kinds', function (Blueprint $table) {
            $table->dropColumn(['open_from', 'open_until']);
        });
    }
};
