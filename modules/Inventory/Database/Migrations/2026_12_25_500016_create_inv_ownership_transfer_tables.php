<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-013 IV-12a §16 (OD-IV-53 s.d. OD-IV-55): pindah kepemilikan aset antar lembaga.
 *
 * - `inv_assets`: status baru DIAJUKAN_PINDAH (per unit) dan jumlah kolektif yang sedang diajukan pindah per kondisi
 *   (`qty_transfer_*`); bagian dipinjam/dirawat/diajukan dihapus/diajukan pindah tidak boleh tumpang tindih.
 * - `inv_ownership_transfers`: satu pengajuan lembaga asal → lembaga tujuan. Tidak dihapus.
 * - `inv_ownership_transfer_items`: barang dalam pengajuan, kode asal, jumlah per kondisi, aset & kode hasil.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE inv_assets DROP CONSTRAINT inv_assets_status_check');
        DB::statement("ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_status_check CHECK (status IN ('AKTIF', 'DIPINJAM', 'DALAM_PERBAIKAN', 'DIAJUKAN_DIHAPUS', 'DIAJUKAN_PINDAH', 'DIHAPUSKAN', 'HILANG', 'DIBATALKAN'))");

        Schema::table('inv_assets', function (Blueprint $table): void {
            $table->integer('qty_transfer_good')->default(0);
            $table->integer('qty_transfer_minor')->default(0);
            $table->integer('qty_transfer_major')->default(0);
        });

        DB::statement('ALTER TABLE inv_assets DROP CONSTRAINT inv_assets_repair_check');
        DB::statement('ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_repair_check CHECK ('
            .'qty_repair_good >= 0 AND qty_repair_minor >= 0 AND qty_repair_major >= 0 '
            .'AND qty_writeoff_good >= 0 AND qty_writeoff_minor >= 0 AND qty_writeoff_major >= 0 '
            .'AND qty_transfer_good >= 0 AND qty_transfer_minor >= 0 AND qty_transfer_major >= 0 '
            .'AND qty_repair_minor + qty_writeoff_minor + qty_transfer_minor <= qty_minor '
            .'AND qty_repair_major + qty_writeoff_major + qty_transfer_major <= qty_major '
            .'AND qty_loaned + qty_repair_good + qty_writeoff_good + qty_transfer_good <= qty_good)');
        DB::statement("ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_transfer_status_check CHECK (tracking = 'KOLEKTIF' OR (status = 'DIAJUKAN_PINDAH') = (qty_transfer_good + qty_transfer_minor + qty_transfer_major > 0))");

        Schema::create('inv_ownership_transfers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('number', 20);
            $table->uuid('from_organization_id');
            $table->uuid('to_organization_id');
            $table->string('reason', 300);
            $table->string('status', 12)->default('DIAJUKAN');
            $table->uuid('submitted_by');
            $table->uuid('decided_by')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->string('reject_reason', 300)->nullable();
            $table->uuid('to_location_id')->nullable();
            $table->date('received_on')->nullable();
            $table->timestampsTz();

            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('from_organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign('to_organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign('submitted_by')->references('id')->on('memberships')->restrictOnDelete();
            $table->foreign('to_location_id')->references('id')->on('inv_locations')->restrictOnDelete();
            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'status']);
        });

        DB::statement("ALTER TABLE inv_ownership_transfers ADD CONSTRAINT inv_ownership_transfers_status_check CHECK (status IN ('DIAJUKAN', 'DITERIMA', 'DITOLAK', 'DIBATALKAN'))");
        DB::statement('ALTER TABLE inv_ownership_transfers ADD CONSTRAINT inv_ownership_transfers_org_check CHECK (from_organization_id <> to_organization_id)');
        DB::statement("ALTER TABLE inv_ownership_transfers ADD CONSTRAINT inv_ownership_transfers_received_check CHECK ((status = 'DITERIMA') = (to_location_id IS NOT NULL AND received_on IS NOT NULL))");

        Schema::create('inv_ownership_transfer_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('transfer_id');
            $table->uuid('asset_id');
            $table->string('old_code', 60);
            $table->integer('qty_good');
            $table->integer('qty_minor');
            $table->integer('qty_major');
            $table->bigInteger('unit_value')->nullable();
            $table->uuid('new_asset_id')->nullable();
            $table->string('new_code', 60)->nullable();

            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('transfer_id')->references('id')->on('inv_ownership_transfers')->restrictOnDelete();
            $table->foreign('asset_id')->references('id')->on('inv_assets')->restrictOnDelete();
            $table->foreign('new_asset_id')->references('id')->on('inv_assets')->restrictOnDelete();
            $table->unique(['transfer_id', 'asset_id']);
            $table->index('asset_id');
        });

        DB::statement('ALTER TABLE inv_ownership_transfer_items ADD CONSTRAINT inv_ownership_transfer_items_qty_check CHECK (qty_good >= 0 AND qty_minor >= 0 AND qty_major >= 0 AND qty_good + qty_minor + qty_major > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('inv_ownership_transfer_items');
        Schema::dropIfExists('inv_ownership_transfers');
        DB::statement('ALTER TABLE inv_assets DROP CONSTRAINT inv_assets_transfer_status_check');
        DB::statement('ALTER TABLE inv_assets DROP CONSTRAINT inv_assets_repair_check');
        DB::statement('ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_repair_check CHECK (qty_repair_good >= 0 AND qty_repair_minor >= 0 AND qty_repair_major >= 0 AND qty_writeoff_good >= 0 AND qty_writeoff_minor >= 0 AND qty_writeoff_major >= 0 AND qty_repair_minor + qty_writeoff_minor <= qty_minor AND qty_repair_major + qty_writeoff_major <= qty_major AND qty_loaned + qty_repair_good + qty_writeoff_good <= qty_good)');

        Schema::table('inv_assets', function (Blueprint $table): void {
            $table->dropColumn(['qty_transfer_good', 'qty_transfer_minor', 'qty_transfer_major']);
        });

        DB::statement('ALTER TABLE inv_assets DROP CONSTRAINT inv_assets_status_check');
        DB::statement("ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_status_check CHECK (status IN ('AKTIF', 'DIPINJAM', 'DALAM_PERBAIKAN', 'DIAJUKAN_DIHAPUS', 'DIHAPUSKAN', 'HILANG', 'DIBATALKAN'))");
    }
};
