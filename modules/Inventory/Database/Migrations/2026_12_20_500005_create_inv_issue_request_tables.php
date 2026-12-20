<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Barang keluar & permintaan barang IV-4b (PRD-013 §8.4–§8.5):
 *
 * - `inv_stock_issues`: satu catatan barang keluar (gudang, tanggal, penerima pegawai ATAU nama bebas, keperluan),
 *   barisnya = riwayat stok (`inv_stock_movements.issue_id`). Tidak diubah; salah catat → dibatalkan (stok kembali).
 * - `inv_supply_requests` + `inv_supply_request_lines`: permintaan pegawai (Diajukan → Diserahkan / Ditolak /
 *   Dibatalkan), penyerahan sekali menjadi satu catatan barang keluar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_supply_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('requester_id');
            $table->string('status', 12)->default('DIAJUKAN');
            $table->string('note', 300)->nullable();
            $table->uuid('decided_by')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->string('reject_reason', 300)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'organization_id', 'status']);
            $table->index(['requester_id', 'created_at']);

            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
            $table->foreign('requester_id')->references('id')->on('memberships')->restrictOnDelete();
            $table->foreign('decided_by')->references('id')->on('memberships')->nullOnDelete();
        });

        DB::statement("ALTER TABLE inv_supply_requests ADD CONSTRAINT inv_supply_requests_status_check CHECK (status IN ('DIAJUKAN', 'DISERAHKAN', 'DITOLAK', 'DIBATALKAN'))");
        DB::statement("ALTER TABLE inv_supply_requests ADD CONSTRAINT inv_supply_requests_reject_check CHECK (status <> 'DITOLAK' OR (reject_reason IS NOT NULL AND char_length(btrim(reject_reason)) >= 5))");

        Schema::create('inv_supply_request_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('request_id');
            $table->uuid('supply_id');
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('quantity_given')->nullable();

            $table->unique(['request_id', 'supply_id']);
            $table->foreign('request_id')->references('id')->on('inv_supply_requests')->cascadeOnDelete();
            $table->foreign('supply_id')->references('id')->on('inv_supplies')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE inv_supply_request_lines ADD CONSTRAINT inv_supply_request_lines_qty_check CHECK (quantity >= 1 AND (quantity_given IS NULL OR quantity_given <= quantity))');

        Schema::create('inv_stock_issues', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('location_id');
            $table->date('issued_on');
            $table->uuid('recipient_id')->nullable();
            $table->string('recipient_name', 150)->nullable();
            $table->string('purpose', 200);
            $table->uuid('request_id')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestampTz('voided_at')->nullable();
            $table->uuid('voided_by')->nullable();
            $table->string('void_reason', 300)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'organization_id', 'issued_on']);
            $table->index('request_id');

            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
            $table->foreign('location_id')->references('id')->on('inv_locations')->restrictOnDelete();
            $table->foreign('recipient_id')->references('id')->on('memberships')->restrictOnDelete();
            $table->foreign('request_id')->references('id')->on('inv_supply_requests')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('memberships')->nullOnDelete();
            $table->foreign('voided_by')->references('id')->on('memberships')->nullOnDelete();
        });

        DB::statement("ALTER TABLE inv_stock_issues ADD CONSTRAINT inv_stock_issues_recipient_check CHECK ((recipient_id IS NULL) <> (recipient_name IS NULL OR btrim(recipient_name) = ''))");
        DB::statement('ALTER TABLE inv_stock_issues ADD CONSTRAINT inv_stock_issues_purpose_check CHECK (char_length(btrim(purpose)) >= 5)');
        DB::statement('ALTER TABLE inv_stock_issues ADD CONSTRAINT inv_stock_issues_void_check CHECK ((voided_at IS NULL AND void_reason IS NULL) OR (voided_at IS NOT NULL AND void_reason IS NOT NULL))');

        Schema::table('inv_stock_movements', function (Blueprint $table) {
            $table->uuid('issue_id')->nullable();
            $table->index('issue_id');
            $table->foreign('issue_id')->references('id')->on('inv_stock_issues')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inv_stock_movements', function (Blueprint $table) {
            $table->dropForeign(['issue_id']);
            $table->dropColumn('issue_id');
        });
        Schema::dropIfExists('inv_stock_issues');
        Schema::dropIfExists('inv_supply_request_lines');
        Schema::dropIfExists('inv_supply_requests');
    }
};
