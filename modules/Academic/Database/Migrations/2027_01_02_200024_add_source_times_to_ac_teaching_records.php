<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jam jadwal reguler asal salinan, disalin ke catatan presensi mengajar saat dicatat (PRD-002 §27.2, AC-14c-1c).
 * Dipakai honor jam hidup pilihan "Tetap"; kosong = pertemuan bukan hasil salinan. Disimpan di catatan supaya
 * perubahan jadwal sesudahnya tidak mengubah honor pertemuan yang sudah terlaksana.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ac_teaching_records', function (Blueprint $table) {
            $table->time('source_start_time')->nullable()->after('end_time');
            $table->time('source_end_time')->nullable()->after('source_start_time');
        });

        // Catatan yang dibuat sebelum kolom ini ada.
        DB::statement('UPDATE ac_teaching_records r SET source_start_time = e.source_start_time, source_end_time = e.source_end_time FROM ac_schedule_entries e WHERE e.id = r.schedule_entry_id AND e.source_start_time IS NOT NULL');
        DB::statement('ALTER TABLE ac_teaching_records ADD CONSTRAINT ac_teaching_records_source_check CHECK ((source_start_time IS NULL AND source_end_time IS NULL) OR (source_start_time IS NOT NULL AND source_end_time IS NOT NULL AND source_end_time > source_start_time))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE ac_teaching_records DROP CONSTRAINT ac_teaching_records_source_check');

        Schema::table('ac_teaching_records', function (Blueprint $table) {
            $table->dropColumn(['source_start_time', 'source_end_time']);
        });
    }
};
