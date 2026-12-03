<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-010 DM-14: pindah asrama ke lembaga pemilik lain.
 * - dm_dormitory_owner_changes: riwayat perpindahan pemilik (tidak diubah/dihapus).
 * - Semua FK berantai pemilik antar-tabel Dormitory dibuat DEFERRABLE INITIALLY IMMEDIATE: perilaku sehari-hari sama
 *   (diperiksa tiap perintah), tetapi saat pindah pemilik pemeriksaannya bisa ditunda (SET CONSTRAINTS ... DEFERRED)
 *   sampai semua tabel diperbarui, lalu dipaksa lagi sebelum transaksi selesai.
 */
return new class extends Migration
{
    /** Tabel induk yang dirujuk lewat kunci gabungan berisi organization_id. */
    private const PARENTS = ['dm_dormitories', 'dm_buildings', 'dm_rooms', 'dm_beds', 'dm_lockers', 'dm_attendance_kinds', 'dm_violation_types'];

    public function up(): void
    {
        Schema::create('dm_dormitory_owner_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('dormitory_id')->constrained('dm_dormitories')->restrictOnDelete();
            $table->uuid('from_organization_id');
            $table->uuid('to_organization_id');
            $table->string('reason', 300);
            $table->jsonb('summary');
            $table->uuid('changed_by')->nullable();
            $table->timestampTz('created_at');

            $table->index(['tenant_id', 'dormitory_id']);
            $table->foreign(['tenant_id', 'from_organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'to_organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
            $table->foreign('changed_by')->references('id')->on('memberships')->nullOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE dm_dormitory_owner_changes ADD CONSTRAINT dm_dormitory_owner_changes_check CHECK (
                from_organization_id <> to_organization_id AND char_length(btrim(reason)) >= 5
            )
            SQL);

        $this->setDeferrable(true);
    }

    public function down(): void
    {
        $this->setDeferrable(false);
        Schema::dropIfExists('dm_dormitory_owner_changes');
    }

    private function setDeferrable(bool $deferrable): void
    {
        $mode = $deferrable ? 'DEFERRABLE INITIALLY IMMEDIATE' : 'NOT DEFERRABLE';

        foreach ($this->chainConstraints() as $constraint) {
            DB::statement(sprintf('ALTER TABLE %s ALTER CONSTRAINT %s %s', $constraint->table_name, $constraint->conname, $mode));
        }
    }

    /**
     * @return list<object{table_name: string, conname: string}>
     */
    private function chainConstraints(): array
    {
        $parents = "'".implode("','", self::PARENTS)."'";

        /** @var list<object{table_name: string, conname: string}> */
        return DB::select(<<<SQL
            SELECT quote_ident(c.conrelid::regclass::text) AS table_name, quote_ident(c.conname) AS conname
            FROM pg_constraint c
            WHERE c.contype = 'f'
              AND c.confrelid::regclass::text IN ({$parents})
              AND c.conrelid::regclass::text LIKE 'dm\\_%'
              AND pg_get_constraintdef(c.oid) LIKE '%organization_id%'
            ORDER BY 1, 2
            SQL);
    }
};
