<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Aset tetap & penerimaan barang (PRD-013 §6, IV-2a).
 *
 * - `inv_receipts`: satu nota/dokumen penerimaan; tidak diubah sesudah disimpan, hanya dibatalkan (OD-IV-18).
 * - `inv_assets`: barang per unit atau kolektif (OD-IV-02). Jumlah per kondisi disimpan di tiga kolom; CHECK
 *   menjaga per unit tepat 1 dan kolektif ≥ 2. Kode unik per yayasan, dibuat dari `inv_code_counters` (OD-IV-05).
 *   `location_id` menunjuk lokasi (harus Ruangan, dijaga trigger), `organization_id` = lembaga pemilik barang.
 * - `inv_asset_events`: riwayat per barang, append-only (trigger menolak UPDATE/DELETE).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_receipts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('location_id');
            $table->date('received_on');
            $table->string('source', 20);
            $table->string('document_number', 60)->nullable();
            $table->string('supplier', 150)->nullable();
            $table->string('note', 300)->nullable();
            $table->string('file_path', 255)->nullable();
            $table->string('file_name', 255)->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestampTz('voided_at')->nullable();
            $table->uuid('voided_by')->nullable();
            $table->string('void_reason', 300)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'organization_id', 'received_on']);
            $table->unique(['tenant_id', 'id']);

            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
            $table->foreign('location_id')->references('id')->on('inv_locations')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('memberships')->nullOnDelete();
            $table->foreign('voided_by')->references('id')->on('memberships')->nullOnDelete();
        });

        DB::statement("ALTER TABLE inv_receipts ADD CONSTRAINT inv_receipts_source_check CHECK (source IN ('PEMBELIAN', 'HIBAH', 'WAKAF', 'SEWA_PINJAM'))");
        DB::statement("ALTER TABLE inv_receipts ADD CONSTRAINT inv_receipts_document_check CHECK (source <> 'PEMBELIAN' OR (document_number IS NOT NULL AND btrim(document_number) <> ''))");
        DB::statement('ALTER TABLE inv_receipts ADD CONSTRAINT inv_receipts_void_check CHECK ((voided_at IS NULL AND void_reason IS NULL) OR (voided_at IS NOT NULL AND void_reason IS NOT NULL))');

        Schema::create('inv_code_counters', function (Blueprint $table) {
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('prefix', 60);
            $table->integer('last_number');

            $table->primary(['tenant_id', 'prefix']);
        });

        Schema::create('inv_assets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('category_id');
            $table->uuid('location_id');
            $table->uuid('receipt_id')->nullable();
            $table->string('code', 80);
            $table->string('name', 150);
            $table->string('brand_model', 100)->nullable();
            $table->string('serial_number', 100)->nullable();
            $table->string('specification', 1000)->nullable();
            $table->string('tracking', 10);
            $table->integer('qty_good')->default(0);
            $table->integer('qty_minor')->default(0);
            $table->integer('qty_major')->default(0);
            $table->string('status', 20)->default('AKTIF');
            $table->string('acquisition_source', 20);
            $table->date('acquired_on');
            $table->bigInteger('unit_value')->nullable();
            $table->string('document_number', 60)->nullable();
            $table->string('verify_token', 32)->default(DB::raw("replace(gen_random_uuid()::text, '-', '')"));
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
            $table->unique('verify_token');
            $table->index(['tenant_id', 'organization_id', 'status']);
            $table->index(['location_id', 'status']);
            $table->index(['receipt_id']);

            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
            $table->foreign('category_id')->references('id')->on('inv_categories')->restrictOnDelete();
            $table->foreign('location_id')->references('id')->on('inv_locations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'receipt_id'])->references(['tenant_id', 'id'])->on('inv_receipts')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_tracking_check CHECK (tracking IN ('UNIT', 'KOLEKTIF'))");
        DB::statement('ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_qty_check CHECK (qty_good >= 0 AND qty_minor >= 0 AND qty_major >= 0 AND ('
            ."(tracking = 'UNIT' AND qty_good + qty_minor + qty_major = 1) OR "
            ."(tracking = 'KOLEKTIF' AND qty_good + qty_minor + qty_major >= 2)))");
        DB::statement("ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_serial_check CHECK (tracking = 'UNIT' OR serial_number IS NULL)");
        DB::statement("ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_status_check CHECK (status IN ('AKTIF', 'DIBATALKAN'))");
        DB::statement("ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_source_check CHECK (acquisition_source IN ('PEMBELIAN', 'HIBAH', 'WAKAF', 'SEWA_PINJAM', 'INVENTARISASI_AWAL'))");
        DB::statement('ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_value_check CHECK (unit_value IS NULL OR unit_value >= 0)');
        DB::statement("ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_name_not_blank_check CHECK (btrim(name) <> '')");
        DB::statement("ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_token_check CHECK (verify_token ~ '^[0-9a-f]{32}$')");

        // Barang hanya ditempatkan di lokasi tingkat Ruangan (PRD-013 §6.1).
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION inv_assets_room_guard() RETURNS trigger AS $$
            BEGIN
                IF (SELECT level FROM inv_locations WHERE id = NEW.location_id) IS DISTINCT FROM 'RUANGAN' THEN
                    RAISE EXCEPTION 'Barang hanya boleh berada di ruangan' USING ERRCODE = 'check_violation';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER inv_assets_room_guard
                BEFORE INSERT OR UPDATE OF location_id ON inv_assets
                FOR EACH ROW EXECUTE FUNCTION inv_assets_room_guard();
            SQL);

        Schema::create('inv_asset_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('asset_id');
            $table->string('type', 30);
            $table->date('happened_on');
            $table->jsonb('details')->default('{}');
            $table->uuid('actor_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['asset_id', 'created_at']);

            $table->foreign('asset_id')->references('id')->on('inv_assets')->restrictOnDelete();
            $table->foreign('actor_id')->references('id')->on('memberships')->nullOnDelete();
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION inv_asset_events_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Riwayat barang tidak bisa diubah atau dihapus' USING ERRCODE = 'restrict_violation';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER inv_asset_events_append_only
                BEFORE UPDATE OR DELETE ON inv_asset_events
                FOR EACH ROW EXECUTE FUNCTION inv_asset_events_append_only();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS inv_asset_events_append_only ON inv_asset_events; DROP FUNCTION IF EXISTS inv_asset_events_append_only();');
        Schema::dropIfExists('inv_asset_events');
        DB::unprepared('DROP TRIGGER IF EXISTS inv_assets_room_guard ON inv_assets; DROP FUNCTION IF EXISTS inv_assets_room_guard();');
        Schema::dropIfExists('inv_assets');
        Schema::dropIfExists('inv_code_counters');
        Schema::dropIfExists('inv_receipts');
    }
};
