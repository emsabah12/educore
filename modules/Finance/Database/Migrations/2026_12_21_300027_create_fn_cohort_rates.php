<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tarif per angkatan (PRD-003 §25.3, FN-10a, OD-FN-27).
 *
 * - `fn_fee_cohort_rates`: tarif jenis biaya × lembaga × angkatan. Angkatan = tahun awal tahun ajaran masuk
 *   (2023 = 2023/2024), tidak terikat tahun ajaran tagihan, sehingga tahun lama tidak perlu ada di kalender.
 * - `fn_cohort_overrides`: angkatan tarif yang ditetapkan manual untuk satu pendaftaran (alasan wajib).
 * - `fn_invoices.cohort`: angkatan yang dipakai saat tagihan dibuat (null = tarif biasa).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fn_fee_cohort_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('fee_type_id');
            $table->uuid('organization_id');
            $table->unsignedSmallInteger('cohort');
            $table->bigInteger('amount');
            $table->uuid('updated_by_membership_id')->nullable();
            $table->timestamps();

            $table->unique(['fee_type_id', 'organization_id', 'cohort']);
            $table->index(['tenant_id', 'organization_id']);

            $table->foreign(['tenant_id', 'fee_type_id'])->references(['tenant_id', 'id'])->on('fn_fee_types')->restrictOnDelete();
            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'updated_by_membership_id'])->references(['tenant_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE fn_fee_cohort_rates ADD CONSTRAINT fn_fee_cohort_rates_cohort_check CHECK (cohort BETWEEN 2000 AND 2100)');
        DB::statement('ALTER TABLE fn_fee_cohort_rates ADD CONSTRAINT fn_fee_cohort_rates_amount_check CHECK (amount BETWEEN 1 AND 100000000)');

        Schema::create('fn_cohort_overrides', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('enrollment_id');
            $table->unsignedSmallInteger('cohort');
            $table->string('reason', 200);
            $table->uuid('set_by_membership_id')->nullable();
            $table->timestamps();

            $table->unique('enrollment_id');
            $table->index(['tenant_id', 'organization_id']);

            // Pendaftaran wajib di lembaga yang sama dengan penetapan.
            $table->foreign(['tenant_id', 'organization_id', 'enrollment_id'])->references(['tenant_id', 'organization_id', 'id'])->on('ac_enrollments')->restrictOnDelete();
            $table->foreign(['tenant_id', 'set_by_membership_id'])->references(['tenant_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE fn_cohort_overrides ADD CONSTRAINT fn_cohort_overrides_cohort_check CHECK (cohort BETWEEN 2000 AND 2100)');
        DB::statement("ALTER TABLE fn_cohort_overrides ADD CONSTRAINT fn_cohort_overrides_reason_check CHECK (btrim(reason) <> '')");

        Schema::table('fn_invoices', function (Blueprint $table) {
            $table->unsignedSmallInteger('cohort')->nullable();
        });

        DB::statement('ALTER TABLE fn_invoices ADD CONSTRAINT fn_invoices_cohort_check CHECK (cohort IS NULL OR cohort BETWEEN 2000 AND 2100)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE fn_invoices DROP CONSTRAINT IF EXISTS fn_invoices_cohort_check');

        Schema::table('fn_invoices', function (Blueprint $table) {
            $table->dropColumn('cohort');
        });

        Schema::dropIfExists('fn_cohort_overrides');
        Schema::dropIfExists('fn_fee_cohort_rates');
    }
};
