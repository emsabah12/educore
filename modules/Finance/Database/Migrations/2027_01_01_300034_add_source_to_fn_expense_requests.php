<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pengajuan pengeluaran yang dibuat modul lain (PRD-004 §17, PRD-015 §7; MT-2), mis. settlement mitra. Satu sumber
 * hanya punya satu pengajuan; jumlahnya tetap (disetujui penuh atau ditolak).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fn_expense_requests', function (Blueprint $table) {
            $table->string('source', 20)->nullable();
            $table->uuid('source_id')->nullable();
            $table->string('source_label', 100)->nullable();
            $table->string('source_url', 200)->nullable();
        });

        DB::statement('CREATE UNIQUE INDEX fn_expense_requests_source_unique ON fn_expense_requests (tenant_id, source, source_id) WHERE source IS NOT NULL');
        DB::statement('ALTER TABLE fn_expense_requests ADD CONSTRAINT fn_expense_requests_source_check CHECK ((source IS NULL) = (source_id IS NULL) AND (source IS NULL) = (source_label IS NULL) AND (source IS NULL) = (source_url IS NULL))');
        DB::statement('ALTER TABLE fn_expense_requests ADD CONSTRAINT fn_expense_requests_source_amount_check CHECK (source IS NULL OR approved_amount IS NULL OR approved_amount = amount)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE fn_expense_requests DROP CONSTRAINT IF EXISTS fn_expense_requests_source_amount_check');
        DB::statement('ALTER TABLE fn_expense_requests DROP CONSTRAINT IF EXISTS fn_expense_requests_source_check');
        DB::statement('DROP INDEX IF EXISTS fn_expense_requests_source_unique');
        Schema::table('fn_expense_requests', fn (Blueprint $table) => $table->dropColumn(['source', 'source_id', 'source_label', 'source_url']));
    }
};
