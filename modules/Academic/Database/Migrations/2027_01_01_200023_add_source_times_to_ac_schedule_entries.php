<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jam jadwal reguler asal salinan (PRD-002 §27.2, AC-14c-1b). Hanya terisi pada baris periode jadwal khusus
 * yang dibuat dengan cara "Dipendekkan": dipakai mengisi ulang tabel "jam lama → jam baru" dan, nanti,
 * menghitung honor pilihan "Tetap" (AC-14c-1c).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ac_schedule_entries', function (Blueprint $table) {
            $table->time('source_start_time')->nullable()->after('end_time');
            $table->time('source_end_time')->nullable()->after('source_start_time');
        });

        DB::statement('ALTER TABLE ac_schedule_entries ADD CONSTRAINT ac_schedule_entries_source_check CHECK ((source_start_time IS NULL AND source_end_time IS NULL) OR (schedule_period_id IS NOT NULL AND source_start_time IS NOT NULL AND source_end_time IS NOT NULL AND source_end_time > source_start_time))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE ac_schedule_entries DROP CONSTRAINT ac_schedule_entries_source_check');

        Schema::table('ac_schedule_entries', function (Blueprint $table) {
            $table->dropColumn(['source_start_time', 'source_end_time']);
        });
    }
};
