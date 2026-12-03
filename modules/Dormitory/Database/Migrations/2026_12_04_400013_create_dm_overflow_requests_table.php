<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-010 DM-13: kelebihan muatan darurat dengan izin khusus (pengecualian terbatas aturan kapasitas PRD-008).
 * - dm_overflow_requests: diajukan pengurus, disetujui Kepala Asrama (bukan pengaju) = langsung dilaksanakan.
 * - dm_placements.overflow_until: terisi = penempatan sedang kelebihan muatan darurat (tanpa bed/loker) s.d. tanggal
 *   itu; dikosongkan saat santri mendapat bed/loker. overflow_request_id menautkan ke izinnya (riwayat).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dm_overflow_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('dormitory_id');
            $table->uuid('room_id');
            $table->string('kind', 10);
            $table->uuid('membership_id');
            $table->uuid('from_placement_id')->nullable();
            $table->string('category', 12);
            $table->string('reason', 500);
            $table->date('until_date');
            $table->string('status', 12);
            $table->uuid('requested_by')->nullable();
            $table->uuid('decided_by')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->string('decision_note', 300)->nullable();
            $table->uuid('placement_id')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'organization_id', 'status']);
            $table->foreign(['tenant_id', 'organization_id', 'dormitory_id', 'room_id'])
                ->references(['tenant_id', 'organization_id', 'dormitory_id', 'id'])->on('dm_rooms')->restrictOnDelete();
            $table->foreign(['tenant_id', 'membership_id'])->references(['tenant_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign('from_placement_id')->references('id')->on('dm_placements')->restrictOnDelete();
            $table->foreign('placement_id')->references('id')->on('dm_placements')->restrictOnDelete();
            $table->foreign('requested_by')->references('id')->on('memberships')->nullOnDelete();
            $table->foreign('decided_by')->references('id')->on('memberships')->nullOnDelete();
        });
        DB::statement("CREATE UNIQUE INDEX dm_overflow_requests_one_open ON dm_overflow_requests (tenant_id, membership_id) WHERE status = 'DIAJUKAN'");
        DB::statement(<<<'SQL'
            ALTER TABLE dm_overflow_requests ADD CONSTRAINT dm_overflow_requests_check CHECK (
                kind IN ('TEMPATKAN', 'PINDAH')
                AND category IN ('KESEHATAN', 'KEAMANAN', 'KONFLIK', 'FASILITAS', 'LAINNYA')
                AND status IN ('DIAJUKAN', 'DISETUJUI', 'DITOLAK', 'DIBATALKAN')
                AND char_length(btrim(reason)) >= 10
                AND ((kind = 'PINDAH') = (from_placement_id IS NOT NULL))
                AND ((status = 'DISETUJUI') = (placement_id IS NOT NULL))
                AND (status <> 'DITOLAK' OR decision_note IS NOT NULL)
            )
            SQL);

        Schema::table('dm_placements', function (Blueprint $table) {
            $table->uuid('overflow_request_id')->nullable();
            $table->date('overflow_until')->nullable();
            $table->foreign('overflow_request_id')->references('id')->on('dm_overflow_requests')->restrictOnDelete();
        });
        // Kelebihan muatan darurat hanya untuk santri dan tidak memegang bed/loker.
        DB::statement("ALTER TABLE dm_placements ADD CONSTRAINT dm_placements_overflow_check CHECK (overflow_until IS NULL OR (overflow_request_id IS NOT NULL AND category = 'PENGHUNI' AND bed_id IS NULL AND locker_id IS NULL))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE dm_placements DROP CONSTRAINT dm_placements_overflow_check');
        Schema::table('dm_placements', function (Blueprint $table) {
            $table->dropForeign(['overflow_request_id']);
            $table->dropColumn(['overflow_request_id', 'overflow_until']);
        });
        Schema::dropIfExists('dm_overflow_requests');
    }
};
