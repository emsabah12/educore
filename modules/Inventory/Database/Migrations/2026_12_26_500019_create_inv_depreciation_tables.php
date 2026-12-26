<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-013 IV-14b §18.4–18.5: proses penyusutan bulanan (satu bulan untuk seluruh yayasan), baris per aset
 * (penyusutan & penghapusan, beserta keadaan per satuan sesudah bulan itu), dan jurnal Pembukuan per lembaga.
 * Id akun & jurnal Pembukuan disimpan tanpa foreign key lintas modul (lewat kontrak LedgerPostings).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_depreciation_runs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->date('month');
            $table->string('status', 12);
            $table->integer('asset_count')->default(0);
            $table->bigInteger('depreciation_total')->default(0);
            $table->integer('disposal_count')->default(0);
            $table->bigInteger('disposal_cost')->default(0);
            $table->foreignUuid('processed_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestampTz('processed_at');
            $table->foreignUuid('voided_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestampTz('voided_at')->nullable();
            $table->string('void_reason', 300)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'month']);
        });

        DB::statement("ALTER TABLE inv_depreciation_runs ADD CONSTRAINT inv_depreciation_runs_status_check CHECK (status IN ('DIPROSES', 'DIBATALKAN'))");
        DB::statement('ALTER TABLE inv_depreciation_runs ADD CONSTRAINT inv_depreciation_runs_month_check CHECK (EXTRACT(DAY FROM month) = 1)');
        DB::statement("ALTER TABLE inv_depreciation_runs ADD CONSTRAINT inv_depreciation_runs_void_check CHECK ((status = 'DIBATALKAN') = (voided_at IS NOT NULL AND void_reason IS NOT NULL))");
        // Satu proses sah per bulan.
        DB::statement("CREATE UNIQUE INDEX inv_depreciation_runs_month_unique ON inv_depreciation_runs (tenant_id, month) WHERE status = 'DIPROSES'");

        Schema::create('inv_depreciation_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('run_id')->constrained('inv_depreciation_runs')->cascadeOnDelete();
            $table->date('month');
            $table->foreignUuid('asset_id')->constrained('inv_assets')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('ledger_organization_id')->nullable();
            $table->uuid('category_id');
            $table->string('kind', 12);
            $table->integer('quantity');
            $table->bigInteger('amount')->default(0);
            $table->bigInteger('cost')->default(0);
            $table->bigInteger('accumulated')->default(0);
            $table->bigInteger('loss')->default(0);
            $table->uuid('writeoff_id')->nullable();
            $table->uuid('asset_account_id')->nullable();
            $table->uuid('accumulated_account_id')->nullable();
            $table->uuid('expense_account_id')->nullable();
            // Keadaan per satuan sesudah bulan ini (hanya baris PENYUSUTAN) — titik lanjut bulan berikutnya (§18.3 butir 8).
            $table->bigInteger('unit_accumulated')->nullable();
            $table->integer('months_done')->nullable();
            $table->bigInteger('book_at_fiscal_start')->nullable();

            $table->index(['asset_id', 'kind', 'month']);
            $table->index(['run_id', 'ledger_organization_id']);
            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
            $table->foreign('category_id')->references('id')->on('inv_categories')->restrictOnDelete();
            $table->foreign('writeoff_id')->references('id')->on('inv_writeoffs')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE inv_depreciation_lines ADD CONSTRAINT inv_depreciation_lines_kind_check CHECK (kind IN ('PENYUSUTAN', 'PENGHAPUSAN'))");
        DB::statement('ALTER TABLE inv_depreciation_lines ADD CONSTRAINT inv_depreciation_lines_amount_check CHECK (quantity >= 1 AND amount >= 0 AND cost >= 0 AND accumulated >= 0 AND loss >= 0)');
        DB::statement("ALTER TABLE inv_depreciation_lines ADD CONSTRAINT inv_depreciation_lines_state_check CHECK ((kind = 'PENYUSUTAN') = (unit_accumulated IS NOT NULL AND months_done IS NOT NULL) AND (kind = 'PENGHAPUSAN') = (writeoff_id IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX inv_depreciation_lines_asset_unique ON inv_depreciation_lines (run_id, asset_id) WHERE kind = 'PENYUSUTAN'");

        Schema::create('inv_depreciation_journals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('run_id')->constrained('inv_depreciation_runs')->restrictOnDelete();
            $table->uuid('organization_id')->nullable();
            $table->uuid('journal_id');
            $table->bigInteger('amount');

            $table->index('run_id');
            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inv_depreciation_journals');
        Schema::dropIfExists('inv_depreciation_lines');
        Schema::dropIfExists('inv_depreciation_runs');
    }
};
