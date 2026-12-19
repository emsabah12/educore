<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FN-9a tunggakan awal (PRD-003 §23): tagihan dari masa sebelum memakai EduCore.
 *
 * - `is_opening` menandai tunggakan awal; `billed_on` = tanggal tagihan yang diisi petugas (wajib untuk tunggakan awal,
 *   kosong untuk tagihan lain). Tunggakan awal tidak berperiode (seperti sekali bayar).
 * - Tanggal jurnal tagihan kini: periode (bulanan) → tanggal tagihan (tunggakan awal) → tanggal dibuat (sekali bayar).
 *   Fungsi database `fn_ledger_row_date` (pengaman kunci periode PB-4) ikut diperbarui, sehingga tunggakan awal yang
 *   bertanggal di periode terkunci — termasuk sebelum tanggal mulai pembukuan bila bulan pertamanya terkunci — ditolak.
 * - Aturan "satu tagihan sekali bayar per siswa × jenis × tahun ajaran" (FN-2b) tidak berlaku untuk tunggakan awal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fn_invoices', function (Blueprint $table) {
            $table->boolean('is_opening')->default(false);
            $table->date('billed_on')->nullable();
        });

        DB::statement('ALTER TABLE fn_invoices ADD CONSTRAINT fn_invoices_opening_check CHECK (
            (is_opening AND billed_on IS NOT NULL AND period IS NULL AND discount_amount = 0)
            OR (NOT is_opening AND billed_on IS NULL)
        )');

        DB::statement('DROP INDEX IF EXISTS fn_invoices_once_unique');
        DB::statement("CREATE UNIQUE INDEX fn_invoices_once_unique ON fn_invoices (enrollment_id, fee_type_id, academic_year_id) WHERE status <> 'BATAL' AND period IS NULL AND NOT is_opening");

        $this->rowDateFunction(withBilledOn: true);
    }

    public function down(): void
    {
        $this->rowDateFunction(withBilledOn: false);

        DB::statement('DROP INDEX IF EXISTS fn_invoices_once_unique');
        // Tunggakan awal yang tersisa bisa bentrok dengan indeks lama; down hanya untuk pengembangan.
        DB::statement("CREATE UNIQUE INDEX fn_invoices_once_unique ON fn_invoices (enrollment_id, fee_type_id, academic_year_id) WHERE status <> 'BATAL' AND period IS NULL");
        DB::statement('ALTER TABLE fn_invoices DROP CONSTRAINT IF EXISTS fn_invoices_opening_check');

        Schema::table('fn_invoices', function (Blueprint $table) {
            $table->dropColumn(['is_opening', 'billed_on']);
        });
    }

    /**
     * Sama dengan fungsi dari migrasi PB-4 (2026_11_11_300018), hanya cabang tagihan yang berubah.
     */
    private function rowDateFunction(bool $withBilledOn): void
    {
        // Zona waktu sekolah dikirim trigger pemanggil sebagai argumen `tz` (lihat migrasi PB-4).
        $invoice = $withBilledOn
            ? "COALESCE((j->>'period')::date, (j->>'billed_on')::date, (((j->>'created_at')::timestamp AT TIME ZONE 'UTC') AT TIME ZONE tz)::date)"
            : "COALESCE((j->>'period')::date, (((j->>'created_at')::timestamp AT TIME ZONE 'UTC') AT TIME ZONE tz)::date)";

        DB::unprepared(<<<SQL
            CREATE OR REPLACE FUNCTION fn_ledger_row_date(kind text, j jsonb, tz text) RETURNS date AS \$\$
            BEGIN
                IF kind = 'invoice' THEN
                    -- Bulanan: tanggal 1 bulan periode; tunggakan awal: tanggal tagihan; sekali bayar: tanggal dibuat.
                    RETURN {$invoice};
                ELSIF kind = 'opening' THEN
                    IF COALESCE((j->>'opening_balance')::bigint, 0) = 0 THEN
                        RETURN NULL;
                    END IF;
                    RETURN (j->>'opening_date')::date;
                ELSIF kind = 'line' THEN
                    RETURN (SELECT journal_date FROM fn_journals WHERE id = (j->>'journal_id')::uuid);
                ELSIF kind = 'always' THEN
                    -- Saldo tambahan masuk jurnal saldo awal di tanggal mulai, yang selalu terkunci bila ada kunci.
                    RETURN '-infinity'::date;
                END IF;

                RETURN (j->>kind)::date;
            END;
            \$\$ LANGUAGE plpgsql STABLE;
        SQL);
    }
};
