<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-010 DM-9: izin keluar/pulang santri.
 * MENUNGGU → DISETUJUI/DITOLAK/DIBATALKAN; DISETUJUI → KELUAR (berangkat) → KEMBALI. Satu izin terbuka
 * (MENUNGGU/DISETUJUI/KELUAR) per santri. Kamar = kamar santri saat izin dicatat (FK gabungan ke kamar asrama itu).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dm_permits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('dormitory_id');
            $table->uuid('room_id');
            $table->uuid('placement_id');
            $table->uuid('membership_id');
            $table->string('kind', 10);
            $table->string('purpose', 300);
            $table->string('destination', 150)->nullable();
            $table->timestampTz('planned_out_at');
            $table->timestampTz('planned_return_at');
            $table->string('pickup_name', 100)->nullable();
            $table->string('pickup_relation', 30)->nullable();
            $table->string('status', 12);
            $table->uuid('requested_by')->nullable();
            $table->uuid('decided_by')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->string('decision_note', 300)->nullable();
            $table->timestampTz('out_at')->nullable();
            $table->uuid('out_by')->nullable();
            $table->timestampTz('returned_at')->nullable();
            $table->uuid('returned_by')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'organization_id', 'status']);
            $table->index(['tenant_id', 'membership_id', 'out_at']);

            $table->foreign(['tenant_id', 'organization_id', 'dormitory_id', 'room_id'])
                ->references(['tenant_id', 'organization_id', 'dormitory_id', 'id'])->on('dm_rooms')->restrictOnDelete();
            $table->foreign(['tenant_id', 'membership_id'])->references(['tenant_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign('placement_id')->references('id')->on('dm_placements')->restrictOnDelete();
            $table->foreign('requested_by')->references('id')->on('memberships')->nullOnDelete();
            $table->foreign('decided_by')->references('id')->on('memberships')->nullOnDelete();
            $table->foreign('out_by')->references('id')->on('memberships')->nullOnDelete();
            $table->foreign('returned_by')->references('id')->on('memberships')->nullOnDelete();
        });

        DB::statement("CREATE UNIQUE INDEX dm_permits_one_open_per_person ON dm_permits (tenant_id, membership_id) WHERE status IN ('MENUNGGU', 'DISETUJUI', 'KELUAR')");
        DB::statement(<<<'SQL'
            ALTER TABLE dm_permits ADD CONSTRAINT dm_permits_values_check CHECK (
                kind IN ('KELUAR', 'PULANG')
                AND status IN ('MENUNGGU', 'DISETUJUI', 'DITOLAK', 'DIBATALKAN', 'KELUAR', 'KEMBALI')
                AND planned_return_at > planned_out_at
                AND (kind = 'PULANG' OR (pickup_name IS NULL AND pickup_relation IS NULL))
            )
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE dm_permits ADD CONSTRAINT dm_permits_state_check CHECK (
                (status <> 'DITOLAK' OR decision_note IS NOT NULL)
                AND (status NOT IN ('KELUAR', 'KEMBALI') OR out_at IS NOT NULL)
                AND (status <> 'KEMBALI' OR (returned_at IS NOT NULL AND returned_at >= out_at))
                AND (status IN ('KELUAR', 'KEMBALI') OR (out_at IS NULL AND returned_at IS NULL))
            )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('dm_permits');
    }
};
