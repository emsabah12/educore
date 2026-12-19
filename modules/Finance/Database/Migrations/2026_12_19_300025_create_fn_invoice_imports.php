<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Impor tunggakan awal massal (PRD-003 §23, FN-9b).
 *
 * - `fn_invoice_imports`: riwayat setiap impor tunggakan awal yang disimpan (lembaga, nama file, jumlah baris/tagihan,
 *   total rupiah, pengimpor).
 * - `fn_invoices.import_id`: tunggakan awal hasil impor menunjuk ke impornya (hanya tunggakan awal).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fn_invoice_imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->string('file_name', 200);
            $table->unsignedInteger('row_count');
            $table->unsignedInteger('invoice_count');
            $table->bigInteger('total_amount');
            $table->uuid('imported_by_membership_id')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'organization_id', 'created_at']);

            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'imported_by_membership_id'])->references(['tenant_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE fn_invoice_imports ADD CONSTRAINT fn_invoice_imports_counts_check CHECK (row_count >= 1 AND invoice_count >= 1 AND total_amount >= 1)');

        Schema::table('fn_invoices', function (Blueprint $table) {
            $table->uuid('import_id')->nullable();

            $table->index('import_id');
            $table->foreign(['tenant_id', 'import_id'])->references(['tenant_id', 'id'])->on('fn_invoice_imports')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE fn_invoices ADD CONSTRAINT fn_invoices_import_opening_check CHECK (import_id IS NULL OR is_opening)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE fn_invoices DROP CONSTRAINT IF EXISTS fn_invoices_import_opening_check');

        Schema::table('fn_invoices', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'import_id']);
            $table->dropIndex(['import_id']);
            $table->dropColumn('import_id');
        });

        Schema::dropIfExists('fn_invoice_imports');
    }
};
