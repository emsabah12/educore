<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IV-6a (PRD-013 §10.1): laporan kerusakan aset tetap.
 *
 * - `inv_damage_reports`: satu laporan (satu aset). Tingkat & jumlah yang DILAPORKAN disimpan apa adanya; tingkat &
 *   jumlah hasil verifikasi petugas (boleh lebih kecil, OD-IV-30) di kolom `accepted_*`, terisi hanya bila Diterima.
 *   `organization_id` = lembaga pemilik aset saat dilaporkan (pemilik aset tidak pernah pindah, OD-IV-19); hak
 *   akses petugas mengikuti kolom ini.
 * - `inv_damage_photos`: 1–3 foto per laporan di disk privat (path acak).
 * Laporan & fotonya tidak pernah dihapus (trigger).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_damage_reports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->foreignUuid('asset_id')->constrained('inv_assets')->restrictOnDelete();
            $table->foreignUuid('reporter_id')->constrained('memberships')->restrictOnDelete();
            $table->string('severity', 12);
            $table->integer('quantity');
            $table->string('description', 500);
            $table->string('status', 12);
            $table->string('accepted_severity', 12)->nullable();
            $table->integer('accepted_quantity')->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('reject_reason', 300)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'organization_id', 'status']);
            $table->index(['asset_id', 'status']);
            $table->index(['reporter_id', 'created_at']);
            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE inv_damage_reports ADD CONSTRAINT inv_damage_reports_severity_check CHECK (severity IN ('RUSAK_RINGAN', 'RUSAK_BERAT') AND (accepted_severity IS NULL OR accepted_severity IN ('RUSAK_RINGAN', 'RUSAK_BERAT')))");
        DB::statement("ALTER TABLE inv_damage_reports ADD CONSTRAINT inv_damage_reports_status_check CHECK (status IN ('DILAPORKAN', 'DITERIMA', 'DITOLAK', 'DIBATALKAN'))");
        DB::statement('ALTER TABLE inv_damage_reports ADD CONSTRAINT inv_damage_reports_qty_check CHECK (quantity >= 1)');
        DB::statement('ALTER TABLE inv_damage_reports ADD CONSTRAINT inv_damage_reports_description_check CHECK (char_length(btrim(description)) >= 10)');
        DB::statement("ALTER TABLE inv_damage_reports ADD CONSTRAINT inv_damage_reports_accepted_check CHECK ((status = 'DITERIMA') = (accepted_severity IS NOT NULL) AND (accepted_severity IS NULL) = (accepted_quantity IS NULL) AND (accepted_quantity IS NULL OR (accepted_quantity >= 1 AND accepted_quantity <= quantity)))");
        DB::statement("ALTER TABLE inv_damage_reports ADD CONSTRAINT inv_damage_reports_reject_check CHECK (status <> 'DITOLAK' OR char_length(btrim(coalesce(reject_reason, ''))) >= 5)");
        DB::statement("ALTER TABLE inv_damage_reports ADD CONSTRAINT inv_damage_reports_decided_check CHECK (status = 'DILAPORKAN' OR decided_at IS NOT NULL)");

        Schema::create('inv_damage_photos', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('report_id')->constrained('inv_damage_reports')->restrictOnDelete();
            $table->string('path', 255);
            $table->string('mime', 30);
            $table->integer('size_bytes');
            $table->smallInteger('position');
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['report_id', 'position']);
        });

        DB::statement('ALTER TABLE inv_damage_photos ADD CONSTRAINT inv_damage_photos_position_check CHECK (position BETWEEN 1 AND 3)');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION inv_damage_no_delete() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Laporan kerusakan tidak boleh dihapus' USING ERRCODE = 'check_violation';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER inv_damage_reports_no_delete BEFORE DELETE ON inv_damage_reports FOR EACH ROW EXECUTE FUNCTION inv_damage_no_delete();
            CREATE TRIGGER inv_damage_photos_no_delete BEFORE DELETE ON inv_damage_photos FOR EACH ROW EXECUTE FUNCTION inv_damage_no_delete();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS inv_damage_photos_no_delete ON inv_damage_photos; DROP TRIGGER IF EXISTS inv_damage_reports_no_delete ON inv_damage_reports; DROP FUNCTION IF EXISTS inv_damage_no_delete();');
        Schema::dropIfExists('inv_damage_photos');
        Schema::dropIfExists('inv_damage_reports');
    }
};
