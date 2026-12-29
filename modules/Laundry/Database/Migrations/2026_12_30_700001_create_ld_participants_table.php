<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Peserta laundry (PRD-014 §4–§5, LD-1): pendaftaran santri × mitra × periode.
 *
 * - `end_on` = hari TERAKHIR menjadi peserta. Kosong = masih berjalan.
 * - `end_on = start_on − 1` = tidak pernah berlaku (dibatalkan, atau mitranya diganti tepat di tanggal mulai).
 * - Partial unique: satu kepesertaan berjalan per pendaftaran. Trigger: periode satu pendaftaran tidak boleh tumpang
 *   tindih. Trigger dipakai karena EXCLUDE butuh ekstensi btree_gist, yang sengaja tidak dipakai di Educore.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ld_participants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('enrollment_id');
            $table->uuid('partner_id');
            $table->date('start_on');
            $table->date('end_on')->nullable();
            $table->string('end_kind', 30)->nullable();
            $table->string('end_reason', 200)->nullable();
            $table->uuid('created_by')->nullable();
            $table->uuid('ended_by')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'organization_id', 'end_on']);
            $table->index(['partner_id', 'end_on']);
            $table->index(['enrollment_id', 'start_on']);

            $table->foreign(['tenant_id', 'organization_id', 'enrollment_id'])
                ->references(['tenant_id', 'organization_id', 'id'])->on('ac_enrollments')->restrictOnDelete();
            $table->foreign(['tenant_id', 'partner_id'])
                ->references(['tenant_id', 'id'])->on('pt_partners')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('memberships')->nullOnDelete();
            $table->foreign('ended_by')->references('id')->on('memberships')->nullOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX ld_participants_one_open_per_enrollment ON ld_participants (enrollment_id) WHERE end_on IS NULL');
        DB::statement('ALTER TABLE ld_participants ADD CONSTRAINT ld_participants_dates_check CHECK (end_on IS NULL OR end_on >= start_on - 1)');
        DB::statement(<<<'SQL'
            ALTER TABLE ld_participants ADD CONSTRAINT ld_participants_end_check CHECK (
                (end_on IS NULL AND end_kind IS NULL AND end_reason IS NULL)
                OR (end_on IS NOT NULL AND end_kind IN ('BERHENTI', 'DIBATALKAN') AND end_reason IS NOT NULL AND btrim(end_reason) <> '')
                OR (end_on IS NOT NULL AND end_kind IN ('GANTI_MITRA', 'PENDAFTARAN_DITUTUP') AND end_reason IS NULL)
            )
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION ld_participants_no_overlap() RETURNS trigger AS $$
            BEGIN
                -- Dua petugas menyimpan santri yang sama bersamaan: yang kedua menunggu, lalu melihat baris yang pertama.
                PERFORM pg_advisory_xact_lock(hashtextextended('ld_participants:' || NEW.enrollment_id::text, 0));

                IF COALESCE(NEW.end_on, 'infinity'::date) >= NEW.start_on AND EXISTS (
                    SELECT 1 FROM ld_participants p
                    WHERE p.enrollment_id = NEW.enrollment_id
                      AND p.id <> NEW.id
                      AND COALESCE(p.end_on, 'infinity'::date) >= p.start_on
                      AND p.start_on <= COALESCE(NEW.end_on, 'infinity'::date)
                      AND COALESCE(p.end_on, 'infinity'::date) >= NEW.start_on
                ) THEN
                    RAISE EXCEPTION 'ld_participants: periode peserta tumpang tindih' USING ERRCODE = 'exclusion_violation';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER ld_participants_no_overlap BEFORE INSERT OR UPDATE OF enrollment_id, start_on, end_on ON ld_participants
                FOR EACH ROW EXECUTE FUNCTION ld_participants_no_overlap();
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('ld_participants');
        DB::unprepared('DROP FUNCTION IF EXISTS ld_participants_no_overlap()');
    }
};
