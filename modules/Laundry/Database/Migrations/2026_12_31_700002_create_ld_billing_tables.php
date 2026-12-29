<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fee pesantren & mitra per tagihan laundry (PRD-014 §4, §6; LD-2).
 *
 * - `ld_fees`: fee per tagihan, per lembaga × tahun ajaran. Tarifnya di Keuangan (`fn_fee_rates`); keduanya disimpan
 *   dalam satu transaksi.
 * - `ld_invoice_partners`: per tagihan, mitra bulan itu beserta tarif, fee, dan hak mitra yang disalin saat terbit.
 *   Nominal tidak pernah berubah; hanya mitranya yang bisa disesuaikan bila santri ganti mitra (§6.2 butir 4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ld_fees', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('academic_year_id');
            $table->bigInteger('amount');
            $table->uuid('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'academic_year_id']);
            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'academic_year_id'])->references(['tenant_id', 'id'])->on('ac_academic_years')->restrictOnDelete();
            $table->foreign('updated_by')->references('id')->on('memberships')->nullOnDelete();
        });

        DB::statement('ALTER TABLE ld_fees ADD CONSTRAINT ld_fees_amount_check CHECK (amount >= 0)');

        Schema::create('ld_invoice_partners', function (Blueprint $table) {
            $table->uuid('invoice_id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('enrollment_id');
            $table->uuid('partner_id');
            $table->date('period');
            $table->bigInteger('tariff');
            $table->bigInteger('fee');
            $table->bigInteger('partner_amount');
            $table->timestamps();

            $table->index(['partner_id', 'organization_id', 'period']);
            $table->index('enrollment_id');
            $table->foreign('invoice_id')->references('id')->on('fn_invoices')->restrictOnDelete();
            $table->foreign(['tenant_id', 'organization_id', 'enrollment_id'])
                ->references(['tenant_id', 'organization_id', 'id'])->on('ac_enrollments')->restrictOnDelete();
            $table->foreign(['tenant_id', 'partner_id'])->references(['tenant_id', 'id'])->on('pt_partners')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE ld_invoice_partners ADD CONSTRAINT ld_invoice_partners_amounts_check CHECK (fee >= 0 AND partner_amount >= 0 AND partner_amount = tariff - fee)');
    }

    public function down(): void
    {
        Schema::dropIfExists('ld_invoice_partners');
        Schema::dropIfExists('ld_fees');
    }
};
