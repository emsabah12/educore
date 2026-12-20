<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mutasi lokasi aset (PRD-013 §7, IV-3): satu mutasi = satu kali pindah ke satu ruangan tujuan, berisi banyak barang.
 * Tidak bisa diubah/dihapus (salah pindah → mutasi baru), dijaga trigger seperti riwayat barang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_transfers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('to_location_id');
            $table->date('moved_on');
            $table->string('reason', 300);
            $table->uuid('created_by')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['tenant_id', 'moved_on']);
            $table->index(['tenant_id', 'to_location_id']);

            $table->foreign('to_location_id')->references('id')->on('inv_locations')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('memberships')->nullOnDelete();
        });

        DB::statement('ALTER TABLE inv_transfers ADD CONSTRAINT inv_transfers_reason_check CHECK (char_length(btrim(reason)) >= 5)');

        Schema::create('inv_transfer_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('transfer_id');
            $table->uuid('asset_id');
            $table->uuid('from_location_id');
            $table->unsignedInteger('qty_good');
            $table->unsignedInteger('qty_minor');
            $table->unsignedInteger('qty_major');
            // Terisi bila barang kolektif dipindah sebagian (OD-IV-21): aset baru hasil pecahan.
            $table->uuid('new_asset_id')->nullable()->unique();

            $table->unique(['transfer_id', 'asset_id']);
            $table->index('asset_id');

            $table->foreign('transfer_id')->references('id')->on('inv_transfers')->restrictOnDelete();
            $table->foreign('asset_id')->references('id')->on('inv_assets')->restrictOnDelete();
            $table->foreign('from_location_id')->references('id')->on('inv_locations')->restrictOnDelete();
            $table->foreign('new_asset_id')->references('id')->on('inv_assets')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE inv_transfer_items ADD CONSTRAINT inv_transfer_items_qty_check CHECK (qty_good + qty_minor + qty_major >= 1)');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION inv_transfers_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Mutasi tidak bisa diubah atau dihapus' USING ERRCODE = 'restrict_violation';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER inv_transfers_append_only
                BEFORE UPDATE OR DELETE ON inv_transfers
                FOR EACH ROW EXECUTE FUNCTION inv_transfers_append_only();

            CREATE TRIGGER inv_transfer_items_append_only
                BEFORE UPDATE OR DELETE ON inv_transfer_items
                FOR EACH ROW EXECUTE FUNCTION inv_transfers_append_only();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS inv_transfer_items_append_only ON inv_transfer_items; DROP TRIGGER IF EXISTS inv_transfers_append_only ON inv_transfers; DROP FUNCTION IF EXISTS inv_transfers_append_only();');
        Schema::dropIfExists('inv_transfer_items');
        Schema::dropIfExists('inv_transfers');
    }
};
