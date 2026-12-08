<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Agenda kalender akademik (PRD-002 §24 AC-11).
 *
 * - Agenda milik satu tahun ajaran (dan kalendernya); rentang tanggal di dalam tahun ajaran dicek service.
 * - Berlaku untuk seluruh lembaga pemakai kalender (`all_organizations`) atau lembaga tertentu
 *   (`ac_agenda_event_organizations`). Lembaga yang dicentang dicek service memakai kalender yang sama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ac_agenda_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('calendar_id');
            $table->uuid('academic_year_id');
            $table->string('title', 100);
            $table->string('category', 20);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('description', 300)->nullable();
            $table->boolean('all_organizations')->default(false);
            $table->boolean('show_to_guardians')->default(false);
            $table->uuid('created_by_membership_id')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'calendar_id', 'start_date']);

            $table->foreign(['tenant_id', 'calendar_id'])
                ->references(['tenant_id', 'id'])->on('ac_academic_calendars')->restrictOnDelete();
            $table->foreign(['tenant_id', 'academic_year_id'])
                ->references(['tenant_id', 'id'])->on('ac_academic_years')->restrictOnDelete();
            $table->foreign('created_by_membership_id')->references('id')->on('memberships')->nullOnDelete();
        });

        DB::statement('ALTER TABLE ac_agenda_events ADD CONSTRAINT ac_agenda_events_dates_check CHECK (end_date >= start_date AND end_date - start_date <= 30)');
        DB::statement("ALTER TABLE ac_agenda_events ADD CONSTRAINT ac_agenda_events_title_not_blank_check CHECK (btrim(title) <> '')");
        DB::statement("ALTER TABLE ac_agenda_events ADD CONSTRAINT ac_agenda_events_category_check CHECK (category IN ('UJIAN', 'PRAKTIK', 'KEGIATAN', 'BATAS_WAKTU', 'RAPOR', 'LAINNYA'))");

        Schema::create('ac_agenda_event_organizations', function (Blueprint $table) {
            $table->uuid('tenant_id');
            $table->uuid('agenda_event_id');
            $table->uuid('organization_id');

            $table->primary(['agenda_event_id', 'organization_id']);
            $table->index(['tenant_id', 'organization_id']);

            $table->foreign(['tenant_id', 'agenda_event_id'])
                ->references(['tenant_id', 'id'])->on('ac_agenda_events')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'organization_id'])
                ->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ac_agenda_event_organizations');
        Schema::dropIfExists('ac_agenda_events');
    }
};
