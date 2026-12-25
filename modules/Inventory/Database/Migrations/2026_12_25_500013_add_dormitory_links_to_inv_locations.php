<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-013 IV-10 §14.2: tautan lokasi Sarpras ↔ asrama. Gedung boleh tertaut ke satu gedung asrama, ruangan berjenis
 * Kamar asrama ke satu kamar asrama; masing-masing unik per yayasan. Tanpa foreign key ke tabel Asrama (batas modul,
 * dijaga lewat kontrak publik Dormitory).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inv_locations', function (Blueprint $table) {
            $table->uuid('dormitory_building_id')->nullable();
            $table->uuid('dormitory_room_id')->nullable();
        });

        DB::statement('CREATE UNIQUE INDEX inv_locations_dormitory_building_unique ON inv_locations (tenant_id, dormitory_building_id) WHERE dormitory_building_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX inv_locations_dormitory_room_unique ON inv_locations (tenant_id, dormitory_room_id) WHERE dormitory_room_id IS NOT NULL');
        DB::statement("ALTER TABLE inv_locations ADD CONSTRAINT inv_locations_dormitory_building_level CHECK (dormitory_building_id IS NULL OR level = 'GEDUNG')");
        DB::statement("ALTER TABLE inv_locations ADD CONSTRAINT inv_locations_dormitory_room_level CHECK (dormitory_room_id IS NULL OR (level = 'RUANGAN' AND room_type = 'KAMAR'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE inv_locations DROP CONSTRAINT IF EXISTS inv_locations_dormitory_room_level');
        DB::statement('ALTER TABLE inv_locations DROP CONSTRAINT IF EXISTS inv_locations_dormitory_building_level');
        DB::statement('DROP INDEX IF EXISTS inv_locations_dormitory_room_unique');
        DB::statement('DROP INDEX IF EXISTS inv_locations_dormitory_building_unique');

        Schema::table('inv_locations', function (Blueprint $table) {
            $table->dropColumn(['dormitory_building_id', 'dormitory_room_id']);
        });
    }
};
