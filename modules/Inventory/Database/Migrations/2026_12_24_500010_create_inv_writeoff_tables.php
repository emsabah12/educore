<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IV-7a (PRD-013 §11.1): penghapusan aset tetap.
 *
 * - `inv_assets`: status baru `DIAJUKAN_DIHAPUS` (per unit selama diajukan), `DIHAPUSKAN`, `HILANG` (OD-IV-06,
 *   OD-IV-33); jumlah kolektif yang sedang diajukan per kondisi (`qty_writeoff_*`). Bagian yang diajukan, dirawat, dan
 *   dipinjam tidak boleh tumpang tindih (CHECK).
 * - `inv_writeoffs` + `inv_writeoff_items`: pengajuan & barangnya; persetujuan dua tahap (pola KS-5).
 * Pengajuan tidak pernah dihapus (trigger).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE inv_assets DROP CONSTRAINT inv_assets_status_check');
        DB::statement("ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_status_check CHECK (status IN ('AKTIF', 'DIPINJAM', 'DALAM_PERBAIKAN', 'DIAJUKAN_DIHAPUS', 'DIHAPUSKAN', 'HILANG', 'DIBATALKAN'))");

        Schema::table('inv_assets', function (Blueprint $table): void {
            $table->integer('qty_writeoff_good')->default(0);
            $table->integer('qty_writeoff_minor')->default(0);
            $table->integer('qty_writeoff_major')->default(0);
        });

        DB::statement('ALTER TABLE inv_assets DROP CONSTRAINT inv_assets_repair_check');
        DB::statement('ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_repair_check CHECK (qty_repair_good >= 0 AND qty_repair_minor >= 0 AND qty_repair_major >= 0 AND qty_writeoff_good >= 0 AND qty_writeoff_minor >= 0 AND qty_writeoff_major >= 0 AND qty_repair_minor + qty_writeoff_minor <= qty_minor AND qty_repair_major + qty_writeoff_major <= qty_major AND qty_loaned + qty_repair_good + qty_writeoff_good <= qty_good)');
        DB::statement("ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_writeoff_status_check CHECK (tracking = 'KOLEKTIF' OR (status = 'DIAJUKAN_DIHAPUS') = (qty_writeoff_good + qty_writeoff_minor + qty_writeoff_major > 0))");

        Schema::create('inv_writeoffs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->string('number', 30);
            $table->string('reason', 12);
            $table->string('explanation', 500);
            $table->string('method', 12)->nullable();
            $table->bigInteger('proceeds')->nullable();
            $table->bigInteger('total_value');
            $table->string('status', 20);
            $table->foreignUuid('submitted_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignUuid('first_decided_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestampTz('first_decided_at')->nullable();
            $table->string('first_note', 300)->nullable();
            $table->bigInteger('limit_applied')->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('decision_note', 300)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'organization_id', 'status']);
            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE inv_writeoffs ADD CONSTRAINT inv_writeoffs_reason_check CHECK (reason IN ('RUSAK_BERAT', 'HILANG', 'USANG', 'LAINNYA'))");
        DB::statement("ALTER TABLE inv_writeoffs ADD CONSTRAINT inv_writeoffs_method_check CHECK ((reason = 'HILANG') = (method IS NULL) AND (method IS NULL OR method IN ('DIMUSNAHKAN', 'DIJUAL', 'DIHIBAHKAN', 'LAINNYA')) AND (proceeds IS NULL OR (method = 'DIJUAL' AND proceeds >= 0)))");
        DB::statement("ALTER TABLE inv_writeoffs ADD CONSTRAINT inv_writeoffs_status_check CHECK (status IN ('DIAJUKAN', 'MENUNGGU_YAYASAN', 'DISETUJUI', 'DITOLAK', 'DIBATALKAN'))");
        DB::statement('ALTER TABLE inv_writeoffs ADD CONSTRAINT inv_writeoffs_explanation_check CHECK (char_length(btrim(explanation)) >= 10 AND total_value >= 0)');
        DB::statement("ALTER TABLE inv_writeoffs ADD CONSTRAINT inv_writeoffs_stage_check CHECK ((status = 'MENUNGGU_YAYASAN') <= (first_decided_by IS NOT NULL) AND (status IN ('DISETUJUI', 'DITOLAK', 'DIBATALKAN')) = (decided_at IS NOT NULL) AND (status <> 'DITOLAK' OR char_length(btrim(coalesce(decision_note, ''))) >= 5))");

        Schema::create('inv_writeoff_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('writeoff_id')->constrained('inv_writeoffs')->restrictOnDelete();
            $table->foreignUuid('asset_id')->constrained('inv_assets')->restrictOnDelete();
            $table->integer('qty_good');
            $table->integer('qty_minor');
            $table->integer('qty_major');
            $table->bigInteger('unit_value')->nullable();

            $table->unique(['writeoff_id', 'asset_id']);
            $table->index('asset_id');
        });

        DB::statement('ALTER TABLE inv_writeoff_items ADD CONSTRAINT inv_writeoff_items_qty_check CHECK (qty_good >= 0 AND qty_minor >= 0 AND qty_major >= 0 AND qty_good + qty_minor + qty_major >= 1 AND (unit_value IS NULL OR unit_value >= 0))');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION inv_writeoff_no_delete() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Pengajuan penghapusan tidak boleh dihapus' USING ERRCODE = 'check_violation';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER inv_writeoffs_no_delete BEFORE DELETE ON inv_writeoffs FOR EACH ROW EXECUTE FUNCTION inv_writeoff_no_delete();
            CREATE TRIGGER inv_writeoff_items_no_delete BEFORE DELETE ON inv_writeoff_items FOR EACH ROW EXECUTE FUNCTION inv_writeoff_no_delete();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS inv_writeoff_items_no_delete ON inv_writeoff_items; DROP TRIGGER IF EXISTS inv_writeoffs_no_delete ON inv_writeoffs; DROP FUNCTION IF EXISTS inv_writeoff_no_delete();');
        Schema::dropIfExists('inv_writeoff_items');
        Schema::dropIfExists('inv_writeoffs');
        DB::statement('ALTER TABLE inv_assets DROP CONSTRAINT IF EXISTS inv_assets_writeoff_status_check');
        DB::statement('ALTER TABLE inv_assets DROP CONSTRAINT inv_assets_repair_check');
        DB::statement('ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_repair_check CHECK (qty_repair_good >= 0 AND qty_repair_minor >= 0 AND qty_repair_major >= 0 AND qty_repair_minor <= qty_minor AND qty_repair_major <= qty_major AND qty_loaned + qty_repair_good <= qty_good)');

        Schema::table('inv_assets', function (Blueprint $table): void {
            $table->dropColumn(['qty_writeoff_good', 'qty_writeoff_minor', 'qty_writeoff_major']);
        });

        DB::statement('ALTER TABLE inv_assets DROP CONSTRAINT inv_assets_status_check');
        DB::statement("ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_status_check CHECK (status IN ('AKTIF', 'DIPINJAM', 'DALAM_PERBAIKAN', 'DIBATALKAN'))");
    }
};
