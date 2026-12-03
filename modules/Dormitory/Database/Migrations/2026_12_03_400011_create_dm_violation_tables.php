<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-010 DM-11: pelanggaran & poin asrama.
 * - Katalog jenis pelanggaran & batas sanksi per lembaga pemilik asrama (OD-DA-13).
 * - Catatan pelanggaran menyalin nama jenis, kategori, dan poin saat dicatat; tahun ajaran disimpan sebagai nama
 *   (kalender lembaga pemilik). Batal = cancelled_at + alasan; tetap tersimpan, tidak dihitung.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dm_violation_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->string('name', 100);
            $table->string('category', 10);
            $table->unsignedSmallInteger('points');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'organization_id', 'id']);
            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
        });
        DB::statement('CREATE UNIQUE INDEX dm_violation_types_name_unique ON dm_violation_types (tenant_id, organization_id, lower(name))');
        DB::statement("ALTER TABLE dm_violation_types ADD CONSTRAINT dm_violation_types_check CHECK (category IN ('RINGAN', 'SEDANG', 'BERAT') AND points BETWEEN 1 AND 100 AND char_length(btrim(name)) >= 2)");

        Schema::create('dm_sanction_levels', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->unsignedSmallInteger('min_points');
            $table->string('name', 60);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'organization_id', 'min_points']);
            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE dm_sanction_levels ADD CONSTRAINT dm_sanction_levels_check CHECK (min_points BETWEEN 1 AND 1000 AND char_length(btrim(name)) >= 2)');

        Schema::create('dm_violations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('dormitory_id');
            $table->uuid('room_id');
            $table->uuid('placement_id');
            $table->uuid('membership_id');
            $table->uuid('type_id');
            $table->string('type_name', 100);
            $table->string('category', 10);
            $table->unsignedSmallInteger('points');
            $table->date('occurred_on');
            $table->string('academic_year_name', 50);
            $table->string('note', 300)->nullable();
            $table->uuid('recorded_by')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->uuid('cancelled_by')->nullable();
            $table->string('cancel_reason', 300)->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'organization_id', 'academic_year_name', 'membership_id']);
            $table->index(['tenant_id', 'membership_id', 'occurred_on']);

            $table->foreign(['tenant_id', 'organization_id', 'dormitory_id', 'room_id'])
                ->references(['tenant_id', 'organization_id', 'dormitory_id', 'id'])->on('dm_rooms')->restrictOnDelete();
            $table->foreign(['tenant_id', 'organization_id', 'type_id'])
                ->references(['tenant_id', 'organization_id', 'id'])->on('dm_violation_types')->restrictOnDelete();
            $table->foreign(['tenant_id', 'membership_id'])->references(['tenant_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign('placement_id')->references('id')->on('dm_placements')->restrictOnDelete();
            $table->foreign('recorded_by')->references('id')->on('memberships')->nullOnDelete();
            $table->foreign('cancelled_by')->references('id')->on('memberships')->nullOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE dm_violations ADD CONSTRAINT dm_violations_check CHECK (
                category IN ('RINGAN', 'SEDANG', 'BERAT')
                AND points BETWEEN 1 AND 100
                AND ((cancelled_at IS NULL AND cancel_reason IS NULL AND cancelled_by IS NULL)
                    OR (cancelled_at IS NOT NULL AND cancel_reason IS NOT NULL))
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('dm_violations');
        Schema::dropIfExists('dm_sanction_levels');
        Schema::dropIfExists('dm_violation_types');
    }
};
