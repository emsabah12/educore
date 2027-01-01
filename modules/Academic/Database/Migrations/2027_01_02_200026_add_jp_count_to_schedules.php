<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jumlah JP dari slot jam pelajaran (PRD-002 §27.3, AC-14b-1): 1 slot = 1 JP (OD-AC-42).
 *
 * - `jp_count`: JP baris jadwal yang diisi lewat slot, disalin ke catatan presensi mengajar. Kosong = jam bebas;
 *   honor menghitungnya dari durasi seperti sebelumnya, jadi data lama tidak berubah.
 * - `source_jp_count`: JP jadwal reguler asal salinan (periode khusus), untuk honor pilihan "Tetap".
 * - `ac_schedule_periods.slot_set_id`: paket jam yang dipakai periode; kosong = paket reguler.
 */
return new class extends Migration
{
    private const TABLES = ['ac_schedule_entries', 'ac_teaching_records'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->unsignedSmallInteger('jp_count')->nullable();
                $table->unsignedSmallInteger('source_jp_count')->nullable();
            });

            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_jp_check CHECK (jp_count BETWEEN 1 AND 20 AND source_jp_count BETWEEN 1 AND 20)");
        }

        Schema::table('ac_schedule_periods', function (Blueprint $table) {
            $table->uuid('slot_set_id')->nullable();
            $table->foreign(['tenant_id', 'slot_set_id'])->references(['tenant_id', 'id'])->on('ac_lesson_slot_sets')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ac_schedule_periods', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'slot_set_id']);
            $table->dropColumn('slot_set_id');
        });

        foreach (self::TABLES as $name) {
            DB::statement("ALTER TABLE {$name} DROP CONSTRAINT {$name}_jp_check");

            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn(['jp_count', 'source_jp_count']);
            });
        }
    }
};
