<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kesehatan santri, alamat sekolah asal, dan keterangan hubungan wali (PRD-002 §29.1–§29.2, AC-16a-3).
 *
 * Alergi & riwayat penyakit terenkripsi. Kebutuhan khusus = kode F-PD Dapodik, boleh lebih dari satu; null = belum
 * diisi, ["TIDAK"] = tidak ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ac_student_health', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('student_id')->unique();
            $table->string('blood_type', 2)->nullable();
            $table->text('allergies_encrypted')->nullable();
            $table->text('medical_history_encrypted')->nullable();
            $table->jsonb('special_needs')->nullable();
            $table->timestampsTz();
            $table->foreign(['tenant_id', 'student_id'])->references(['tenant_id', 'id'])->on('ac_students')->cascadeOnDelete();
        });

        DB::statement("ALTER TABLE ac_student_health ADD CONSTRAINT ac_student_health_blood_check CHECK (blood_type IN ('A', 'B', 'AB', 'O'))");

        Schema::table('ac_enrollments', fn (Blueprint $table) => $table->string('previous_school_address', 300)->nullable());
        Schema::table('ac_student_guardians', fn (Blueprint $table) => $table->string('relation_note', 50)->nullable());
        DB::statement("ALTER TABLE ac_student_guardians ADD CONSTRAINT ac_student_guardians_relation_note_check CHECK (relation_note IS NULL OR relation IN ('WALI', 'LAINNYA'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE ac_student_guardians DROP CONSTRAINT ac_student_guardians_relation_note_check');
        Schema::table('ac_student_guardians', fn (Blueprint $table) => $table->dropColumn('relation_note'));
        Schema::table('ac_enrollments', fn (Blueprint $table) => $table->dropColumn('previous_school_address'));
        Schema::dropIfExists('ac_student_health');
    }
};
