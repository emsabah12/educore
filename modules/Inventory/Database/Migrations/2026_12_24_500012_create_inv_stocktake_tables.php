<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IV-8a (PRD-013 §12.1): stok opname aset tetap.
 *
 * - `inv_stocktakes`: sesi per lembaga (barang lembaga itu & turunannya); satu sesi berjalan per lembaga (indeks unik
 *   parsial). `summary` = ringkasan hasil penutupan (jumlah temuan & peringatan).
 * - `inv_stocktake_rooms`: ruangan dalam sesi + tanda Selesai dihitung.
 * - `inv_stocktake_items`: snapshot barang saat sesi dibuat (ruangan & jumlah harapan per kondisi, sidik jari keadaan
 *   untuk mendeteksi perubahan selama opname) dan hasil hitungnya.
 * Tidak pernah dihapus (trigger).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_stocktakes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->string('number', 30);
            $table->string('title', 100);
            $table->string('status', 12);
            $table->date('started_on');
            $table->foreignUuid('created_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignUuid('closed_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestampTz('closed_at')->nullable();
            $table->string('cancel_reason', 300)->nullable();
            $table->foreignUuid('writeoff_id')->nullable()->constrained('inv_writeoffs')->nullOnDelete();
            $table->jsonb('summary')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'organization_id', 'status']);
            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE inv_stocktakes ADD CONSTRAINT inv_stocktakes_status_check CHECK (status IN ('BERJALAN', 'DITUTUP', 'DIBATALKAN') AND char_length(btrim(title)) >= 5 AND (status <> 'DIBATALKAN' OR char_length(btrim(coalesce(cancel_reason, ''))) >= 5) AND ((status = 'BERJALAN') = (closed_at IS NULL)))");
        DB::statement("CREATE UNIQUE INDEX inv_stocktakes_running_unique ON inv_stocktakes (tenant_id, organization_id) WHERE status = 'BERJALAN'");

        Schema::create('inv_stocktake_rooms', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('stocktake_id')->constrained('inv_stocktakes')->restrictOnDelete();
            $table->foreignUuid('location_id')->constrained('inv_locations')->restrictOnDelete();
            $table->foreignUuid('done_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestampTz('done_at')->nullable();

            $table->unique(['stocktake_id', 'location_id']);
        });

        Schema::create('inv_stocktake_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('stocktake_id')->constrained('inv_stocktakes')->restrictOnDelete();
            $table->foreignUuid('asset_id')->constrained('inv_assets')->restrictOnDelete();
            $table->foreignUuid('room_id')->constrained('inv_locations')->restrictOnDelete();
            $table->integer('expected_good');
            $table->integer('expected_minor');
            $table->integer('expected_major');
            $table->string('fingerprint', 200);
            $table->string('result', 14)->default('BELUM');
            $table->foreignUuid('found_room_id')->nullable()->constrained('inv_locations')->restrictOnDelete();
            $table->integer('counted_good')->nullable();
            $table->integer('counted_minor')->nullable();
            $table->integer('counted_major')->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignUuid('counted_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestampTz('counted_at')->nullable();
            $table->boolean('by_qr')->default(false);
            $table->string('outcome', 30)->nullable();

            $table->unique(['stocktake_id', 'asset_id']);
            $table->index(['stocktake_id', 'room_id']);
            $table->index('asset_id');
        });

        DB::statement("ALTER TABLE inv_stocktake_items ADD CONSTRAINT inv_stocktake_items_result_check CHECK (result IN ('BELUM', 'ADA', 'TIDAK_ADA', 'DI_RUANG_LAIN') AND (result = 'DI_RUANG_LAIN') = (found_room_id IS NOT NULL) AND (result IN ('ADA', 'DI_RUANG_LAIN')) = (counted_good IS NOT NULL) AND (counted_good IS NULL) = (counted_minor IS NULL) AND (counted_good IS NULL) = (counted_major IS NULL) AND (counted_good IS NULL OR (counted_good >= 0 AND counted_minor >= 0 AND counted_major >= 0)) AND expected_good >= 0 AND expected_minor >= 0 AND expected_major >= 0)");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION inv_stocktake_no_delete() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Data stok opname tidak boleh dihapus' USING ERRCODE = 'check_violation';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER inv_stocktakes_no_delete BEFORE DELETE ON inv_stocktakes FOR EACH ROW EXECUTE FUNCTION inv_stocktake_no_delete();
            CREATE TRIGGER inv_stocktake_rooms_no_delete BEFORE DELETE ON inv_stocktake_rooms FOR EACH ROW EXECUTE FUNCTION inv_stocktake_no_delete();
            CREATE TRIGGER inv_stocktake_items_no_delete BEFORE DELETE ON inv_stocktake_items FOR EACH ROW EXECUTE FUNCTION inv_stocktake_no_delete();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS inv_stocktake_items_no_delete ON inv_stocktake_items; DROP TRIGGER IF EXISTS inv_stocktake_rooms_no_delete ON inv_stocktake_rooms; DROP TRIGGER IF EXISTS inv_stocktakes_no_delete ON inv_stocktakes; DROP FUNCTION IF EXISTS inv_stocktake_no_delete();');
        Schema::dropIfExists('inv_stocktake_items');
        Schema::dropIfExists('inv_stocktake_rooms');
        Schema::dropIfExists('inv_stocktakes');
    }
};
