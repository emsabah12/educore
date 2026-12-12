<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data induk Sarpras (PRD-013 §5, IV-1): kategori barang, pohon lokasi, PIC ruangan.
 *
 * - Kategori milik yayasan (OD-IV-11): kode 2–10 huruf besar/angka (dipakai di kode barang, OD-IV-05), unik per
 *   yayasan; nama unik tanpa membedakan huruf besar/kecil.
 * - Lokasi: pohon Gedung → Lantai → Ruangan milik satu node lembaga (OD-IV-07, OD-IV-08). Semua turunan menyalin
 *   `organization_id` induknya; FK gabungan `(tenant_id, organization_id, parent_id)` menjamin anak tidak bisa
 *   menunjuk induk di pohon lembaga lain. Pasangan tingkat anak–induk (lantai di bawah gedung, ruangan di bawah
 *   lantai/gedung) dijaga trigger karena CHECK tidak bisa membaca baris lain.
 * - PIC ruangan: satu penugasan aktif per ruangan (partial unique, OD-IV-09); tidak dihapus, diakhiri dengan end_on.
 */
return new class extends Migration
{
    private const CODE_PATTERN = "'^[A-Z0-9]+(-[A-Z0-9]+)*$'";

    public function up(): void
    {
        Schema::create('inv_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code', 10);
            $table->string('name', 60);
            $table->string('kind', 12);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'kind']);
        });

        DB::statement('CREATE UNIQUE INDEX inv_categories_name_unique ON inv_categories (tenant_id, lower(name))');
        DB::statement("ALTER TABLE inv_categories ADD CONSTRAINT inv_categories_code_format_check CHECK (code ~ '^[A-Z0-9]{2,10}$')");
        DB::statement("ALTER TABLE inv_categories ADD CONSTRAINT inv_categories_name_not_blank_check CHECK (btrim(name) <> '')");
        DB::statement("ALTER TABLE inv_categories ADD CONSTRAINT inv_categories_kind_check CHECK (kind IN ('ASET', 'HABIS_PAKAI'))");

        Schema::create('inv_locations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('parent_id')->nullable();
            $table->string('level', 10);
            $table->string('code', 30);
            $table->string('name', 100);
            $table->string('room_type', 15)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'organization_id']);
            $table->index(['parent_id']);
            $table->unique(['tenant_id', 'organization_id', 'id']);

            $table->foreign(['tenant_id', 'organization_id'])
                ->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'organization_id', 'parent_id'])
                ->references(['tenant_id', 'organization_id', 'id'])->on('inv_locations')->restrictOnDelete();
        });

        $pattern = self::CODE_PATTERN;

        // Kode unik per induk; gedung (tanpa induk) unik per lembaga pemilik.
        DB::statement('CREATE UNIQUE INDEX inv_locations_code_per_parent ON inv_locations (parent_id, code) WHERE parent_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX inv_locations_code_per_owner ON inv_locations (tenant_id, organization_id, code) WHERE parent_id IS NULL');
        DB::statement("ALTER TABLE inv_locations ADD CONSTRAINT inv_locations_code_format_check CHECK (code ~ {$pattern})");
        DB::statement("ALTER TABLE inv_locations ADD CONSTRAINT inv_locations_name_not_blank_check CHECK (btrim(name) <> '')");
        DB::statement('ALTER TABLE inv_locations ADD CONSTRAINT inv_locations_level_check CHECK ('
            ."(level = 'GEDUNG' AND parent_id IS NULL AND room_type IS NULL) OR "
            ."(level = 'LANTAI' AND parent_id IS NOT NULL AND room_type IS NULL) OR "
            ."(level = 'RUANGAN' AND parent_id IS NOT NULL AND room_type IS NOT NULL AND room_type IN "
            ."('KELAS', 'KANTOR', 'LAB', 'BENGKEL', 'PERPUSTAKAAN', 'GUDANG', 'KAMAR', 'AULA', 'IBADAH', 'LAINNYA')))");

        // Tingkat induk: lantai hanya di bawah gedung; ruangan di bawah lantai atau gedung (OD-IV-07).
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION inv_locations_parent_level_guard() RETURNS trigger AS $$
            DECLARE
                parent_level varchar(10);
            BEGIN
                IF NEW.parent_id IS NULL THEN
                    RETURN NEW;
                END IF;

                SELECT level INTO parent_level FROM inv_locations WHERE id = NEW.parent_id;

                IF NEW.level = 'LANTAI' AND parent_level <> 'GEDUNG' THEN
                    RAISE EXCEPTION 'Lantai hanya boleh berada di bawah gedung' USING ERRCODE = 'check_violation';
                END IF;

                IF NEW.level = 'RUANGAN' AND parent_level NOT IN ('GEDUNG', 'LANTAI') THEN
                    RAISE EXCEPTION 'Ruangan hanya boleh berada di bawah gedung atau lantai' USING ERRCODE = 'check_violation';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER inv_locations_parent_level_guard
                BEFORE INSERT OR UPDATE OF parent_id, level ON inv_locations
                FOR EACH ROW EXECUTE FUNCTION inv_locations_parent_level_guard();
            SQL);

        Schema::create('inv_room_pics', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('location_id');
            $table->uuid('membership_id');
            $table->date('start_on');
            $table->date('end_on')->nullable();
            $table->string('note', 200)->nullable();
            $table->uuid('created_by')->nullable();
            $table->uuid('ended_by')->nullable();
            $table->timestamps();

            $table->index(['location_id', 'end_on']);
            $table->index(['tenant_id', 'membership_id']);

            $table->foreign(['tenant_id', 'organization_id', 'location_id'])
                ->references(['tenant_id', 'organization_id', 'id'])->on('inv_locations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'membership_id'])
                ->references(['tenant_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('memberships')->nullOnDelete();
            $table->foreign('ended_by')->references('id')->on('memberships')->nullOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX inv_room_pics_one_active_per_room ON inv_room_pics (location_id) WHERE end_on IS NULL');
        DB::statement('ALTER TABLE inv_room_pics ADD CONSTRAINT inv_room_pics_dates_check CHECK (end_on IS NULL OR end_on >= start_on)');
    }

    public function down(): void
    {
        Schema::dropIfExists('inv_room_pics');
        DB::unprepared('DROP TRIGGER IF EXISTS inv_locations_parent_level_guard ON inv_locations; DROP FUNCTION IF EXISTS inv_locations_parent_level_guard();');
        Schema::dropIfExists('inv_locations');
        Schema::dropIfExists('inv_categories');
    }
};
