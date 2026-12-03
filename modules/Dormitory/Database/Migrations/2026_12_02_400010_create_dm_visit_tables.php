<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-010 DM-10: kunjungan wali santri (buku tamu) dan jadwal kunjungan opsional per asrama.
 * Kunjungan: Datang (arrived_at) → Pulang (left_at). Satu kunjungan berlangsung (left_at kosong) per santri.
 * Kamar = kamar santri saat kunjungan dicatat (FK gabungan ke kamar asrama itu). Tanpa nomor KTP/HP pengunjung.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dm_visit_schedules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('dormitory_id');
            // 1 = Senin … 7 = Ahad (ISO-8601).
            $table->unsignedTinyInteger('weekday');
            $table->time('start_time');
            $table->time('end_time');
            $table->timestampsTz();

            $table->index(['tenant_id', 'dormitory_id', 'weekday']);
            $table->foreign(['tenant_id', 'organization_id', 'dormitory_id'])
                ->references(['tenant_id', 'organization_id', 'id'])->on('dm_dormitories')->cascadeOnDelete();
        });
        DB::statement('ALTER TABLE dm_visit_schedules ADD CONSTRAINT dm_visit_schedules_check CHECK (weekday BETWEEN 1 AND 7 AND end_time > start_time)');

        Schema::create('dm_visits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('dormitory_id');
            $table->uuid('room_id');
            $table->uuid('placement_id');
            $table->uuid('membership_id');
            $table->uuid('guardian_membership_id')->nullable();
            $table->string('visitor_name', 100);
            $table->string('visitor_relation', 10);
            $table->unsignedSmallInteger('visitor_count');
            $table->timestampTz('arrived_at');
            $table->timestampTz('left_at')->nullable();
            $table->boolean('outside_schedule')->default(false);
            $table->string('note', 200)->nullable();
            $table->uuid('recorded_by')->nullable();
            $table->uuid('left_by')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'organization_id', 'arrived_at']);
            $table->index(['tenant_id', 'membership_id', 'arrived_at']);

            $table->foreign(['tenant_id', 'organization_id', 'dormitory_id', 'room_id'])
                ->references(['tenant_id', 'organization_id', 'dormitory_id', 'id'])->on('dm_rooms')->restrictOnDelete();
            $table->foreign(['tenant_id', 'membership_id'])->references(['tenant_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign(['tenant_id', 'guardian_membership_id'])->references(['tenant_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign('placement_id')->references('id')->on('dm_placements')->restrictOnDelete();
            $table->foreign('recorded_by')->references('id')->on('memberships')->nullOnDelete();
            $table->foreign('left_by')->references('id')->on('memberships')->nullOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX dm_visits_one_ongoing_per_person ON dm_visits (tenant_id, membership_id) WHERE left_at IS NULL');
        DB::statement(<<<'SQL'
            ALTER TABLE dm_visits ADD CONSTRAINT dm_visits_values_check CHECK (
                visitor_relation IN ('AYAH', 'IBU', 'WALI', 'KELUARGA', 'LAINNYA')
                AND visitor_count BETWEEN 1 AND 20
                AND char_length(btrim(visitor_name)) >= 2
                AND (left_at IS NULL OR left_at >= arrived_at)
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('dm_visits');
        Schema::dropIfExists('dm_visit_schedules');
    }
};
