<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IV-6b (PRD-013 §10.2): perawatan / servis aset tetap.
 *
 * - `inv_assets`: status baru `DALAM_PERBAIKAN` (per unit, OD-IV-06) dan jumlah yang sedang dirawat per kondisi
 *   (`qty_repair_good|minor|major`). Jumlah per kondisi aset TIDAK berubah sampai perawatan selesai; bagian yang dirawat
 *   tidak bisa dipinjam (Baik yang dipinjam + Baik yang diservis ≤ Baik).
 * - `inv_maintenances`: satu perawatan satu aset. Jumlah yang dirawat dicatat per kondisi asal (`qty_*`), hasilnya per
 *   kondisi (`result_*`, jumlahnya sama). Biaya hanya catatan (OD-IV-31). Laporan kerusakan Diterima hanya boleh
 *   ditindaklanjuti satu perawatan yang belum dibatalkan.
 * Perawatan tidak pernah dihapus (trigger).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE inv_assets DROP CONSTRAINT inv_assets_status_check');
        DB::statement("ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_status_check CHECK (status IN ('AKTIF', 'DIPINJAM', 'DALAM_PERBAIKAN', 'DIBATALKAN'))");

        Schema::table('inv_assets', function (Blueprint $table): void {
            $table->integer('qty_repair_good')->default(0);
            $table->integer('qty_repair_minor')->default(0);
            $table->integer('qty_repair_major')->default(0);
        });

        DB::statement('ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_repair_check CHECK (qty_repair_good >= 0 AND qty_repair_minor >= 0 AND qty_repair_major >= 0 AND qty_repair_minor <= qty_minor AND qty_repair_major <= qty_major AND qty_loaned + qty_repair_good <= qty_good)');
        DB::statement("ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_repair_status_check CHECK (tracking = 'KOLEKTIF' OR (status = 'DALAM_PERBAIKAN') = (qty_repair_good + qty_repair_minor + qty_repair_major > 0))");

        Schema::create('inv_maintenances', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->foreignUuid('asset_id')->constrained('inv_assets')->restrictOnDelete();
            $table->foreignUuid('report_id')->nullable()->constrained('inv_damage_reports')->restrictOnDelete();
            $table->string('kind', 14);
            $table->integer('qty_good');
            $table->integer('qty_minor');
            $table->integer('qty_major');
            $table->string('handled_by', 10);
            $table->string('vendor_name', 150)->nullable();
            $table->date('started_on');
            $table->date('finished_on')->nullable();
            $table->integer('result_good')->nullable();
            $table->integer('result_minor')->nullable();
            $table->integer('result_major')->nullable();
            $table->bigInteger('cost')->nullable();
            $table->string('document_number', 60)->nullable();
            $table->string('invoice_path', 255)->nullable();
            $table->string('invoice_name', 150)->nullable();
            $table->string('note', 300)->nullable();
            $table->string('status', 12);
            $table->string('cancel_reason', 300)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignUuid('finished_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignUuid('cancelled_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'organization_id', 'status']);
            $table->index(['asset_id', 'status']);
            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE inv_maintenances ADD CONSTRAINT inv_maintenances_kind_check CHECK (kind IN ('PERBAIKAN', 'SERVIS_RUTIN'))");
        DB::statement("ALTER TABLE inv_maintenances ADD CONSTRAINT inv_maintenances_status_check CHECK (status IN ('BERJALAN', 'SELESAI', 'DIBATALKAN'))");
        DB::statement("ALTER TABLE inv_maintenances ADD CONSTRAINT inv_maintenances_handled_check CHECK (handled_by IN ('INTERNAL', 'VENDOR') AND (handled_by = 'INTERNAL' OR char_length(btrim(coalesce(vendor_name, ''))) >= 2))");
        // Perbaikan: barang rusak saja. Servis rutin: barang Baik saja (§10.2 kind).
        DB::statement("ALTER TABLE inv_maintenances ADD CONSTRAINT inv_maintenances_qty_check CHECK (qty_good >= 0 AND qty_minor >= 0 AND qty_major >= 0 AND qty_good + qty_minor + qty_major >= 1 AND ((kind = 'PERBAIKAN' AND qty_good = 0) OR (kind = 'SERVIS_RUTIN' AND qty_minor = 0 AND qty_major = 0)))");
        DB::statement("ALTER TABLE inv_maintenances ADD CONSTRAINT inv_maintenances_result_check CHECK ((status = 'SELESAI') = (result_good IS NOT NULL) AND (result_good IS NULL OR (result_good >= 0 AND result_minor >= 0 AND result_major >= 0 AND result_good + result_minor + result_major = qty_good + qty_minor + qty_major)) AND ((result_good IS NULL) = (result_minor IS NULL)) AND ((result_good IS NULL) = (result_major IS NULL)))");
        DB::statement("ALTER TABLE inv_maintenances ADD CONSTRAINT inv_maintenances_finish_check CHECK ((status = 'SELESAI') = (finished_on IS NOT NULL) AND (finished_on IS NULL OR finished_on >= started_on))");
        DB::statement('ALTER TABLE inv_maintenances ADD CONSTRAINT inv_maintenances_cost_check CHECK (cost IS NULL OR cost >= 0)');
        DB::statement("ALTER TABLE inv_maintenances ADD CONSTRAINT inv_maintenances_cancel_check CHECK (status <> 'DIBATALKAN' OR char_length(btrim(coalesce(cancel_reason, ''))) >= 5)");
        DB::statement("CREATE UNIQUE INDEX inv_maintenances_report_unique ON inv_maintenances (report_id) WHERE report_id IS NOT NULL AND status <> 'DIBATALKAN'");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION inv_maintenance_no_delete() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Data perawatan tidak boleh dihapus' USING ERRCODE = 'check_violation';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER inv_maintenances_no_delete BEFORE DELETE ON inv_maintenances FOR EACH ROW EXECUTE FUNCTION inv_maintenance_no_delete();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS inv_maintenances_no_delete ON inv_maintenances; DROP FUNCTION IF EXISTS inv_maintenance_no_delete();');
        Schema::dropIfExists('inv_maintenances');
        DB::statement('ALTER TABLE inv_assets DROP CONSTRAINT IF EXISTS inv_assets_repair_status_check');
        DB::statement('ALTER TABLE inv_assets DROP CONSTRAINT IF EXISTS inv_assets_repair_check');

        Schema::table('inv_assets', function (Blueprint $table): void {
            $table->dropColumn(['qty_repair_good', 'qty_repair_minor', 'qty_repair_major']);
        });

        DB::statement('ALTER TABLE inv_assets DROP CONSTRAINT inv_assets_status_check');
        DB::statement("ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_status_check CHECK (status IN ('AKTIF', 'DIPINJAM', 'DIBATALKAN'))");
    }
};
