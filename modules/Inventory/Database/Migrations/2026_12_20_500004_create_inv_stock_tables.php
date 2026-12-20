<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Barang habis pakai IV-4a (PRD-013 §8.1–§8.3):
 *
 * - `inv_supplies`: katalog barang habis pakai per yayasan (nama unik tanpa membedakan huruf besar/kecil).
 * - `inv_receipts.kind`: penerimaan aset tetap (`ASET`) atau habis pakai (`HABIS_PAKAI`).
 * - `inv_stock_balances`: saldo per lembaga × gudang × barang, CHECK ≥ 0 (saldo tidak pernah minus, OD-IV-13).
 * - `inv_stock_movements`: riwayat stok append-only (trigger), jumlah bertanda (+ masuk, − keluar) dan saldo sesudahnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_supplies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('category_id');
            $table->string('name', 100);
            $table->string('unit', 20);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'category_id']);
            $table->foreign('category_id')->references('id')->on('inv_categories')->restrictOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX inv_supplies_name_unique ON inv_supplies (tenant_id, lower(name))');
        DB::statement("ALTER TABLE inv_supplies ADD CONSTRAINT inv_supplies_text_check CHECK (btrim(name) <> '' AND btrim(unit) <> '')");

        Schema::table('inv_receipts', function (Blueprint $table) {
            $table->string('kind', 12)->default('ASET');
        });

        DB::statement("ALTER TABLE inv_receipts ADD CONSTRAINT inv_receipts_kind_check CHECK (kind IN ('ASET', 'HABIS_PAKAI'))");

        Schema::create('inv_stock_balances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('location_id');
            $table->uuid('supply_id');
            $table->integer('quantity')->default(0);
            $table->timestampTz('updated_at')->useCurrent();

            $table->unique(['organization_id', 'location_id', 'supply_id']);
            $table->index(['tenant_id', 'location_id']);

            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
            $table->foreign('location_id')->references('id')->on('inv_locations')->restrictOnDelete();
            $table->foreign('supply_id')->references('id')->on('inv_supplies')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE inv_stock_balances ADD CONSTRAINT inv_stock_balances_quantity_check CHECK (quantity >= 0)');

        Schema::create('inv_stock_movements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('location_id');
            $table->uuid('supply_id');
            $table->string('type', 20);
            $table->integer('quantity');
            $table->integer('balance_after');
            $table->date('happened_on');
            $table->uuid('receipt_id')->nullable();
            $table->bigInteger('unit_price')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['organization_id', 'location_id', 'supply_id', 'happened_on']);
            $table->index('receipt_id');

            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
            $table->foreign('location_id')->references('id')->on('inv_locations')->restrictOnDelete();
            $table->foreign('supply_id')->references('id')->on('inv_supplies')->restrictOnDelete();
            $table->foreign('receipt_id')->references('id')->on('inv_receipts')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('memberships')->nullOnDelete();
        });

        DB::statement("ALTER TABLE inv_stock_movements ADD CONSTRAINT inv_stock_movements_type_check CHECK (type IN ('MASUK', 'BATAL_MASUK', 'KELUAR', 'DISERAHKAN', 'BATAL_KELUAR'))");
        DB::statement('ALTER TABLE inv_stock_movements ADD CONSTRAINT inv_stock_movements_quantity_check CHECK (quantity <> 0 AND balance_after >= 0)');
        DB::statement('ALTER TABLE inv_stock_movements ADD CONSTRAINT inv_stock_movements_price_check CHECK (unit_price IS NULL OR unit_price >= 0)');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION inv_stock_movements_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Riwayat stok tidak bisa diubah atau dihapus' USING ERRCODE = 'restrict_violation';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER inv_stock_movements_append_only
                BEFORE UPDATE OR DELETE ON inv_stock_movements
                FOR EACH ROW EXECUTE FUNCTION inv_stock_movements_append_only();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS inv_stock_movements_append_only ON inv_stock_movements; DROP FUNCTION IF EXISTS inv_stock_movements_append_only();');
        Schema::dropIfExists('inv_stock_movements');
        Schema::dropIfExists('inv_stock_balances');
        DB::statement('ALTER TABLE inv_receipts DROP CONSTRAINT IF EXISTS inv_receipts_kind_check');
        Schema::table('inv_receipts', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
        Schema::dropIfExists('inv_supplies');
    }
};
