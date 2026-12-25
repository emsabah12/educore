<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-013 IV-10 (OD-IV-45): penanda asrama yang inventaris kamarnya sudah disatukan ke Sarpras. Terisi → DM-12 asrama itu
 * baca saja. Tanpa modul Sarpras (paket mitra PRD-011) kolom ini tidak pernah terisi. Riwayat barang mendapat jenis PINDAH
 * (barang keluar dari daftar DM-12 karena dipindah ke Sarpras).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dm_dormitories', function (Blueprint $table) {
            $table->timestampTz('inventory_unified_at')->nullable();
        });

        DB::statement('ALTER TABLE dm_inventory_events DROP CONSTRAINT dm_inventory_events_kind_check');
        DB::statement("ALTER TABLE dm_inventory_events ADD CONSTRAINT dm_inventory_events_kind_check CHECK (kind IN ('TAMBAH', 'UBAH', 'CEK', 'HAPUS', 'PINDAH'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE dm_inventory_events DROP CONSTRAINT dm_inventory_events_kind_check');
        DB::statement("ALTER TABLE dm_inventory_events ADD CONSTRAINT dm_inventory_events_kind_check CHECK (kind IN ('TAMBAH', 'UBAH', 'CEK', 'HAPUS'))");

        Schema::table('dm_dormitories', function (Blueprint $table) {
            $table->dropColumn('inventory_unified_at');
        });
    }
};
