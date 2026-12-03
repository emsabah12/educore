<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-010 DM-12: inventaris aset milik asrama per kamar.
 * - Barang menyimpan jumlah per kondisi (Baik, Rusak ringan, Rusak berat, Hilang); jumlah barang = totalnya (1–500).
 * - Barang tidak dihapus permanen: removed_at + alasan.
 * - Pemeriksaan (lembar cek) per kamar dan riwayat perubahan per barang (sebelum/sesudah).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dm_inventory_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('dormitory_id');
            $table->uuid('room_id');
            $table->string('name', 100);
            $table->string('code', 40)->nullable();
            $table->unsignedSmallInteger('good_qty')->default(0);
            $table->unsignedSmallInteger('minor_qty')->default(0);
            $table->unsignedSmallInteger('major_qty')->default(0);
            $table->unsignedSmallInteger('lost_qty')->default(0);
            $table->string('note', 200)->nullable();
            $table->timestampTz('removed_at')->nullable();
            $table->string('remove_reason', 200)->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'room_id']);
            $table->index(['tenant_id', 'dormitory_id']);
            $table->foreign(['tenant_id', 'organization_id', 'dormitory_id', 'room_id'])
                ->references(['tenant_id', 'organization_id', 'dormitory_id', 'id'])->on('dm_rooms')->restrictOnDelete();
        });
        DB::statement('CREATE UNIQUE INDEX dm_inventory_items_code_unique ON dm_inventory_items (tenant_id, dormitory_id, lower(code)) WHERE code IS NOT NULL AND removed_at IS NULL');
        DB::statement(<<<'SQL'
            ALTER TABLE dm_inventory_items ADD CONSTRAINT dm_inventory_items_check CHECK (
                good_qty + minor_qty + major_qty + lost_qty BETWEEN 1 AND 500
                AND char_length(btrim(name)) >= 2
                AND ((removed_at IS NULL AND remove_reason IS NULL) OR (removed_at IS NOT NULL AND remove_reason IS NOT NULL))
            )
            SQL);

        Schema::create('dm_inventory_checks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('dormitory_id');
            $table->uuid('room_id');
            $table->date('checked_on');
            $table->unsignedSmallInteger('items');
            $table->unsignedSmallInteger('problem_units');
            $table->string('note', 200)->nullable();
            $table->uuid('checked_by')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'room_id', 'created_at']);
            $table->foreign(['tenant_id', 'organization_id', 'dormitory_id', 'room_id'])
                ->references(['tenant_id', 'organization_id', 'dormitory_id', 'id'])->on('dm_rooms')->restrictOnDelete();
            $table->foreign('checked_by')->references('id')->on('memberships')->nullOnDelete();
        });

        Schema::create('dm_inventory_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('item_id');
            $table->uuid('room_id');
            $table->uuid('check_id')->nullable();
            $table->string('kind', 10);
            $table->jsonb('before')->nullable();
            $table->jsonb('after')->nullable();
            $table->uuid('actor_id')->nullable();
            $table->timestampTz('created_at');

            $table->index(['tenant_id', 'room_id', 'created_at']);
            $table->foreign('item_id')->references('id')->on('dm_inventory_items')->restrictOnDelete();
            $table->foreign('check_id')->references('id')->on('dm_inventory_checks')->restrictOnDelete();
            $table->foreign('actor_id')->references('id')->on('memberships')->nullOnDelete();
        });
        DB::statement("ALTER TABLE dm_inventory_events ADD CONSTRAINT dm_inventory_events_kind_check CHECK (kind IN ('TAMBAH', 'UBAH', 'CEK', 'HAPUS'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('dm_inventory_events');
        Schema::dropIfExists('dm_inventory_checks');
        Schema::dropIfExists('dm_inventory_items');
    }
};
