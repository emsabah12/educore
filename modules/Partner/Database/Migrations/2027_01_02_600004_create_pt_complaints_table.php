<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Komplain kinerja mitra (PRD-015 §8a, MT-3): BARU → DITERUSKAN → DITANGGAPI → SELESAI, atau BARU → DITOLAK.
 * Uraian tidak pernah diubah atau dihapus; tiap langkah menyimpan waktu dan penangannya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pt_complaints', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('partner_id');
            $table->uuid('organization_id');
            $table->string('kind', 20);
            $table->string('source', 10);
            $table->uuid('reporter_id');
            $table->uuid('student_membership_id')->nullable();
            $table->string('body', 500);
            $table->string('status', 12)->default('BARU');
            $table->uuid('reviewed_by')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('reject_reason', 200)->nullable();
            $table->string('response', 500)->nullable();
            $table->uuid('responded_by')->nullable();
            $table->timestampTz('responded_at')->nullable();
            $table->uuid('closed_by')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'organization_id', 'status']);
            $table->index(['partner_id', 'status']);
            $table->index(['reporter_id', 'student_membership_id']);
            $table->foreign(['partner_id', 'organization_id', 'kind'])->references(['partner_id', 'organization_id', 'kind'])->on('pt_partner_units')->restrictOnDelete();
            $table->foreign(['tenant_id', 'partner_id'])->references(['tenant_id', 'id'])->on('pt_partners')->restrictOnDelete();

            foreach (['reporter_id', 'student_membership_id', 'reviewed_by', 'responded_by', 'closed_by'] as $column) {
                $table->foreign(['tenant_id', $column])->references(['tenant_id', 'id'])->on('memberships')->restrictOnDelete();
            }
        });

        DB::statement("ALTER TABLE pt_complaints ADD CONSTRAINT pt_complaints_source_check CHECK (source IN ('WALI', 'PENGURUS', 'SANTRI'))");
        // Dari wali atau atas nama santri: santrinya wajib disebut.
        DB::statement("ALTER TABLE pt_complaints ADD CONSTRAINT pt_complaints_student_check CHECK (source = 'PENGURUS' OR student_membership_id IS NOT NULL)");
        DB::statement('ALTER TABLE pt_complaints ADD CONSTRAINT pt_complaints_body_check CHECK (char_length(btrim(body)) >= 10)');
        DB::statement("ALTER TABLE pt_complaints ADD CONSTRAINT pt_complaints_status_check CHECK (status IN ('BARU', 'DITERUSKAN', 'DITANGGAPI', 'SELESAI', 'DITOLAK'))");
        DB::statement("ALTER TABLE pt_complaints ADD CONSTRAINT pt_complaints_steps_check CHECK (
            (status = 'BARU') = (reviewed_at IS NULL)
            AND (status = 'DITOLAK') = (reject_reason IS NOT NULL)
            AND (response IS NULL) = (responded_at IS NULL)
            AND (status <> 'DITANGGAPI' OR response IS NOT NULL)
            AND (status NOT IN ('BARU', 'DITERUSKAN', 'DITOLAK') OR response IS NULL)
            AND (status = 'SELESAI') = (closed_at IS NOT NULL)
        )");
    }

    public function down(): void
    {
        Schema::dropIfExists('pt_complaints');
    }
};
