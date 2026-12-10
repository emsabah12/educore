<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jadwal gabungan (PRD-002 §25, AC-12): beberapa kelas mengikuti satu pelajaran di satu tempat & waktu.
 *
 * - `ac_schedule_entries.schedule_group_id`: baris jadwal (di kelas berbeda) dengan penanda yang sama =
 *   satu gabungan. Kosong = jadwal biasa. Anggota gabungan dijaga service (lembaga, tahun ajaran, mapel,
 *   hari, jam, dan pengampu sama; satu baris per kelas).
 * - `ac_teaching_records` & `ac_attendance_sessions`: penanda disalin saat dicatat (AC-12b/12c) supaya
 *   pertemuan gabungan tetap dihitung sekali walau gabungannya kemudian diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ac_schedule_entries', function (Blueprint $table) {
            $table->uuid('schedule_group_id')->nullable()->after('class_subject_id');
            $table->index(['schedule_group_id']);
        });

        Schema::table('ac_teaching_records', function (Blueprint $table) {
            $table->uuid('schedule_group_id')->nullable()->after('schedule_entry_id');
            $table->index(['schedule_group_id', 'date']);
        });

        Schema::table('ac_attendance_sessions', function (Blueprint $table) {
            $table->uuid('schedule_group_id')->nullable()->after('schedule_entry_id');
            $table->index(['schedule_group_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::table('ac_attendance_sessions', function (Blueprint $table) {
            $table->dropIndex(['schedule_group_id', 'date']);
            $table->dropColumn('schedule_group_id');
        });

        Schema::table('ac_teaching_records', function (Blueprint $table) {
            $table->dropIndex(['schedule_group_id', 'date']);
            $table->dropColumn('schedule_group_id');
        });

        Schema::table('ac_schedule_entries', function (Blueprint $table) {
            $table->dropIndex(['schedule_group_id']);
            $table->dropColumn('schedule_group_id');
        });
    }
};
