<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-003 §26 FN-11: tarif angkatan boleh khusus satu sekolah (kosong = semua sekolah), dan tagihan menyimpan sekolah
 * santri yang dipakai saat terbit (OD-FN-28). Tarif angkatan lama otomatis menjadi tarif semua sekolah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fn_fee_cohort_rates', function (Blueprint $table): void {
            $table->uuid('school_organization_id')->nullable()->after('cohort');
            $table->foreign(['tenant_id', 'school_organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
            $table->dropUnique(['fee_type_id', 'organization_id', 'cohort']);
        });

        // Satu tarif per jenis × lembaga × angkatan × sekolah; "semua sekolah" (null) dihitung satu nilai.
        DB::statement('CREATE UNIQUE INDEX fn_fee_cohort_rates_unique ON fn_fee_cohort_rates (fee_type_id, organization_id, cohort, school_organization_id) NULLS NOT DISTINCT');

        Schema::table('fn_invoices', function (Blueprint $table): void {
            $table->uuid('cohort_school_organization_id')->nullable()->after('cohort');
            $table->foreign(['tenant_id', 'cohort_school_organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE fn_invoices ADD CONSTRAINT fn_invoices_cohort_school_check CHECK (cohort_school_organization_id IS NULL OR cohort IS NOT NULL)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE fn_invoices DROP CONSTRAINT IF EXISTS fn_invoices_cohort_school_check');

        Schema::table('fn_invoices', function (Blueprint $table): void {
            $table->dropForeign(['tenant_id', 'cohort_school_organization_id']);
            $table->dropColumn('cohort_school_organization_id');
        });

        DB::statement('DROP INDEX IF EXISTS fn_fee_cohort_rates_unique');
        DB::table('fn_fee_cohort_rates')->whereNotNull('school_organization_id')->delete();

        Schema::table('fn_fee_cohort_rates', function (Blueprint $table): void {
            $table->dropForeign(['tenant_id', 'school_organization_id']);
            $table->dropColumn('school_organization_id');
            $table->unique(['fee_type_id', 'organization_id', 'cohort']);
        });
    }
};
