<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-013 IV-11 §15 (OD-IV-49 s.d. OD-IV-52): hitung stok barang habis pakai per gudang.
 *
 * - `inv_supply_counts`: satu sesi (lembaga × gudang), satu sesi berjalan per lembaga × gudang.
 * - `inv_supply_count_items`: satu barang dalam sesi — jumlah fisik, saldo sistem saat baris diisi (tidak dikirim ke
 *   penghitung, hitung buta), penyesuaian yang diterapkan saat ditutup.
 * - `inv_stock_movements`: jenis baru PENYESUAIAN dengan rujukan sesi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_supply_counts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('number', 20);
            $table->uuid('organization_id');
            $table->uuid('warehouse_id');
            $table->string('note', 200)->nullable();
            $table->string('status', 12)->default('BERJALAN');
            $table->date('started_on');
            $table->uuid('created_by');
            $table->timestampTz('done_at')->nullable();
            $table->uuid('done_by')->nullable();
            $table->uuid('closed_by')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->string('cancel_reason', 300)->nullable();
            $table->timestampsTz();

            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign('warehouse_id')->references('id')->on('inv_locations')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('memberships')->restrictOnDelete();
            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'status']);
        });

        DB::statement("ALTER TABLE inv_supply_counts ADD CONSTRAINT inv_supply_counts_status_check CHECK (status IN ('BERJALAN', 'DITUTUP', 'DIBATALKAN'))");
        DB::statement("CREATE UNIQUE INDEX inv_supply_counts_running_unique ON inv_supply_counts (organization_id, warehouse_id) WHERE status = 'BERJALAN'");

        Schema::create('inv_supply_count_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('count_id');
            $table->uuid('supply_id');
            $table->unsignedInteger('counted_qty')->nullable();
            $table->unsignedInteger('system_qty')->nullable();
            $table->integer('adjustment')->nullable();
            $table->boolean('capped')->default(false);
            $table->string('note', 200)->nullable();
            $table->uuid('counted_by')->nullable();
            $table->timestampTz('counted_at')->nullable();
            $table->boolean('added')->default(false);
            $table->timestampsTz();

            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('count_id')->references('id')->on('inv_supply_counts')->cascadeOnDelete();
            $table->foreign('supply_id')->references('id')->on('inv_supplies')->restrictOnDelete();
            $table->unique(['count_id', 'supply_id']);
        });

        DB::statement('ALTER TABLE inv_supply_count_items ADD CONSTRAINT inv_supply_count_items_counted_check CHECK ((counted_qty IS NULL) = (system_qty IS NULL) AND (counted_qty IS NULL OR counted_qty <= 1000000))');

        Schema::table('inv_stock_movements', function (Blueprint $table) {
            $table->uuid('supply_count_id')->nullable();
            $table->foreign('supply_count_id')->references('id')->on('inv_supply_counts')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE inv_stock_movements DROP CONSTRAINT inv_stock_movements_type_check');
        DB::statement("ALTER TABLE inv_stock_movements ADD CONSTRAINT inv_stock_movements_type_check CHECK (type IN ('MASUK', 'BATAL_MASUK', 'KELUAR', 'DISERAHKAN', 'BATAL_KELUAR', 'PENYESUAIAN'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE inv_stock_movements DROP CONSTRAINT inv_stock_movements_type_check');
        DB::statement("ALTER TABLE inv_stock_movements ADD CONSTRAINT inv_stock_movements_type_check CHECK (type IN ('MASUK', 'BATAL_MASUK', 'KELUAR', 'DISERAHKAN', 'BATAL_KELUAR'))");

        Schema::table('inv_stock_movements', function (Blueprint $table) {
            $table->dropForeign(['supply_count_id']);
            $table->dropColumn('supply_count_id');
        });

        Schema::dropIfExists('inv_supply_count_items');
        Schema::dropIfExists('inv_supply_counts');
    }
};
