<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Periode jadwal khusus (PRD-002 AC-14c), mis. "Ramadan 1448": jadwal kedua milik satu lembaga yang berlaku
 * pada rentang tanggal tertentu. Selama periode AKTIF, jadwal reguler lembaga itu tidak berlaku.
 *
 * - `ac_schedule_entries.schedule_period_id` kosong = jadwal reguler (semua data lama).
 * - Baris dan periodenya selalu di lembaga & tahun ajaran yang sama (FK gabungan).
 * - Periode satu lembaga tidak tumpang tindih: dijaga service saat mengaktifkan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ac_schedule_periods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('academic_year_id');
            $table->string('name', 100);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 10)->default('DRAF');
            $table->timestamps();

            // Target foreign key gabungan dari baris jadwal.
            $table->unique(['tenant_id', 'organization_id', 'academic_year_id', 'id'], 'ac_schedule_periods_scope_unique');
            $table->index(['tenant_id', 'status', 'start_date', 'end_date']);

            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'academic_year_id'])->references(['tenant_id', 'id'])->on('ac_academic_years')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE ac_schedule_periods ADD CONSTRAINT ac_schedule_periods_date_check CHECK (end_date >= start_date)');
        DB::statement("ALTER TABLE ac_schedule_periods ADD CONSTRAINT ac_schedule_periods_status_check CHECK (status IN ('DRAF', 'AKTIF'))");

        Schema::table('ac_schedule_entries', function (Blueprint $table) {
            $table->uuid('schedule_period_id')->nullable()->after('schedule_group_id');
            $table->index(['schedule_period_id']);

            $table->foreign(['tenant_id', 'organization_id', 'academic_year_id', 'schedule_period_id'], 'ac_schedule_entries_period_foreign')
                ->references(['tenant_id', 'organization_id', 'academic_year_id', 'id'])->on('ac_schedule_periods')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        // Baris milik periode tidak boleh berubah menjadi jadwal reguler saat kolomnya dihapus.
        DB::table('ac_schedule_entries')->whereNotNull('schedule_period_id')->delete();

        Schema::table('ac_schedule_entries', function (Blueprint $table) {
            $table->dropForeign('ac_schedule_entries_period_foreign');
            $table->dropIndex(['schedule_period_id']);
            $table->dropColumn('schedule_period_id');
        });

        Schema::dropIfExists('ac_schedule_periods');
    }
};
