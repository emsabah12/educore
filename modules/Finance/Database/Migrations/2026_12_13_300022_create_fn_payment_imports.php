<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Impor pembayaran (PRD-003 §22.1, FN-8a).
 *
 * - `fn_payment_imports`: riwayat setiap impor yang disimpan (lembaga, sumber, nama file, jumlah baris/kuitansi,
 *   total rupiah, pengimpor). Sumber TEMPLATE di FN-8a; BJB & SITRENDI disiapkan untuk FN-8b.
 * - `fn_payments.import_id`: kuitansi hasil impor menunjuk ke impornya.
 * - `fn_payments.reference_no`: nomor referensi transfer / nomor kuitansi lama (OD-FN-12). Unik per lembaga di antara
 *   pembayaran SAH agar file yang sama tidak bisa diimpor dua kali; pembayaran yang dibatalkan melepas nomornya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fn_payment_imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->string('source', 10);
            $table->string('file_name', 200);
            $table->unsignedInteger('row_count');
            $table->unsignedInteger('payment_count');
            $table->bigInteger('total_amount');
            $table->uuid('imported_by_membership_id')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'organization_id', 'created_at']);

            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'imported_by_membership_id'])->references(['tenant_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE fn_payment_imports ADD CONSTRAINT fn_payment_imports_source_check CHECK (source IN ('TEMPLATE', 'BJB', 'SITRENDI'))");
        DB::statement('ALTER TABLE fn_payment_imports ADD CONSTRAINT fn_payment_imports_counts_check CHECK (row_count >= 1 AND payment_count >= 1 AND total_amount >= 1)');

        Schema::table('fn_payments', function (Blueprint $table) {
            $table->uuid('import_id')->nullable();
            $table->string('reference_no', 60)->nullable();

            $table->index('import_id');
            $table->foreign(['tenant_id', 'import_id'])->references(['tenant_id', 'id'])->on('fn_payment_imports')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE fn_payments ADD CONSTRAINT fn_payments_reference_no_check CHECK (reference_no IS NULL OR btrim(reference_no) <> '')");
        DB::statement("CREATE UNIQUE INDEX fn_payments_reference_unique ON fn_payments (organization_id, reference_no) WHERE status = 'SAH' AND reference_no IS NOT NULL");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS fn_payments_reference_unique');
        DB::statement('ALTER TABLE fn_payments DROP CONSTRAINT IF EXISTS fn_payments_reference_no_check');

        Schema::table('fn_payments', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'import_id']);
            $table->dropIndex(['import_id']);
            $table->dropColumn(['import_id', 'reference_no']);
        });

        Schema::dropIfExists('fn_payment_imports');
    }
};
