<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-013 IV-10b §14.4 (OD-IV-48): lembar cek kamar asrama di Sarpras.
 *
 * - `inv_room_checks`: satu pemeriksaan ruangan (tanggal, pemeriksa, ringkasan, catatan, pengajuan Hilang lanjutan).
 * - `inv_room_check_items`: hasil per aset — jumlah yang bisa dicek per kondisi sebelum & sesudah, serta jumlah yang
 *   tidak ditemukan (dicatat menurut kondisi sebelumnya). Total sesudah + tidak ditemukan = total sebelum.
 * Keduanya tidak diubah sesudah tersimpan, kecuali tautan pengajuan Hilang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_room_checks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('organization_id');
            $table->uuid('location_id');
            $table->uuid('dormitory_room_id')->nullable();
            $table->date('checked_on');
            $table->uuid('checked_by');
            $table->unsignedInteger('item_count');
            $table->unsignedInteger('problem_units');
            $table->unsignedInteger('missing_units');
            $table->string('note', 200)->nullable();
            $table->uuid('writeoff_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('organization_id')->references('id')->on('organizations')->restrictOnDelete();
            $table->foreign('location_id')->references('id')->on('inv_locations')->restrictOnDelete();
            $table->foreign('checked_by')->references('id')->on('memberships')->restrictOnDelete();
            $table->foreign('writeoff_id')->references('id')->on('inv_writeoffs')->restrictOnDelete();
            $table->index(['tenant_id', 'location_id', 'checked_on']);
        });

        Schema::create('inv_room_check_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('check_id');
            $table->uuid('asset_id');
            foreach (['before', 'after', 'missing'] as $prefix) {
                $table->unsignedInteger("{$prefix}_good");
                $table->unsignedInteger("{$prefix}_minor");
                $table->unsignedInteger("{$prefix}_major");
            }

            $table->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
            $table->foreign('check_id')->references('id')->on('inv_room_checks')->cascadeOnDelete();
            $table->foreign('asset_id')->references('id')->on('inv_assets')->restrictOnDelete();
            $table->unique(['check_id', 'asset_id']);
            $table->index('asset_id');
        });

        DB::statement('ALTER TABLE inv_room_check_items ADD CONSTRAINT inv_room_check_items_balance CHECK ('
            .'after_good + after_minor + after_major + missing_good + missing_minor + missing_major = before_good + before_minor + before_major '
            .'AND missing_good <= before_good AND missing_minor <= before_minor AND missing_major <= before_major)');
    }

    public function down(): void
    {
        Schema::dropIfExists('inv_room_check_items');
        Schema::dropIfExists('inv_room_checks');
    }
};
