<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-003 §27 FN-12: riwayat impor potongan per lembaga × tahun ajaran (potongan baru / diganti, tagihan disesuaikan).
 * Potongannya sendiri tetap di fn_discounts (satu per pendaftaran × jenis biaya × tahun ajaran).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fn_discount_imports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('academic_year_id');
            $table->string('file_name', 200);
            $table->unsignedInteger('row_count');
            $table->unsignedInteger('created_count');
            $table->unsignedInteger('replaced_count');
            $table->boolean('applied');
            $table->unsignedInteger('invoices_changed')->default(0);
            $table->unsignedInteger('invoices_skipped')->default(0);
            $table->uuid('imported_by_membership_id')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'organization_id', 'created_at']);

            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'academic_year_id'])->references(['tenant_id', 'id'])->on('ac_academic_years')->restrictOnDelete();
            $table->foreign(['tenant_id', 'imported_by_membership_id'])->references(['tenant_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE fn_discount_imports ADD CONSTRAINT fn_discount_imports_counts_check CHECK (row_count >= 1 AND created_count + replaced_count = row_count AND (applied OR (invoices_changed = 0 AND invoices_skipped = 0)))');
    }

    public function down(): void
    {
        Schema::dropIfExists('fn_discount_imports');
    }
};
