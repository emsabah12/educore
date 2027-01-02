<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data pelengkap siswa & sekolah asal (PRD-002 §29.1, AC-16a-1). Semuanya opsional.
 *
 * - No. KK, nomor akta lahir, dan nomor KIP terenkripsi. No. KK tidak unik: dipakai sekeluarga.
 * - Sekolah asal ada di pendaftaran: santri bisa masuk MTs dari SD A, lalu masuk SMK dari SMP B.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ac_students', function (Blueprint $table) {
            $table->text('family_card_encrypted')->nullable();
            $table->text('birth_certificate_encrypted')->nullable();
            $table->text('aid_card_encrypted')->nullable();
            $table->unsignedSmallInteger('child_order')->nullable();
            $table->unsignedSmallInteger('sibling_count')->nullable();
            $table->string('residence_type', 20)->nullable();
            $table->string('uniform_size', 5)->nullable();
        });

        DB::statement('ALTER TABLE ac_students ADD CONSTRAINT ac_students_siblings_check CHECK (child_order BETWEEN 1 AND 30 AND sibling_count BETWEEN 0 AND 30)');
        DB::statement("ALTER TABLE ac_students ADD CONSTRAINT ac_students_residence_check CHECK (residence_type IN ('ORANG_TUA', 'WALI', 'KOS', 'ASRAMA', 'PANTI_ASUHAN'))");
        DB::statement("ALTER TABLE ac_students ADD CONSTRAINT ac_students_uniform_check CHECK (uniform_size IN ('XS', 'S', 'M', 'L', 'XL', 'XXL', 'XXXL'))");

        Schema::table('ac_enrollments', function (Blueprint $table) {
            $table->string('previous_school', 150)->nullable();
            $table->string('previous_school_npsn', 8)->nullable();
            $table->string('previous_certificate_number', 50)->nullable();
        });

        DB::statement("ALTER TABLE ac_enrollments ADD CONSTRAINT ac_enrollments_previous_npsn_check CHECK (previous_school_npsn ~ '^[0-9]{8}$')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE ac_enrollments DROP CONSTRAINT ac_enrollments_previous_npsn_check');

        Schema::table('ac_enrollments', function (Blueprint $table) {
            $table->dropColumn(['previous_school', 'previous_school_npsn', 'previous_certificate_number']);
        });

        foreach (['siblings', 'residence', 'uniform'] as $name) {
            DB::statement("ALTER TABLE ac_students DROP CONSTRAINT ac_students_{$name}_check");
        }

        Schema::table('ac_students', function (Blueprint $table) {
            $table->dropColumn(['family_card_encrypted', 'birth_certificate_encrypted', 'aid_card_encrypted', 'child_order', 'sibling_count', 'residence_type', 'uniform_size']);
        });
    }
};
