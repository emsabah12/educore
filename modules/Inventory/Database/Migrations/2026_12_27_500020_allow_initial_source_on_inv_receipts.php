<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * IV-16 (PRD-013 §20, OD-IV-69): impor stok awal habis pakai dicatat sebagai penerimaan bersumber Inventarisasi awal.
 * Form penerimaan tetap menolak sumber ini (§6.2); hanya impor yang memakainya.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE inv_receipts DROP CONSTRAINT inv_receipts_source_check');
        DB::statement("ALTER TABLE inv_receipts ADD CONSTRAINT inv_receipts_source_check CHECK (source IN ('PEMBELIAN', 'HIBAH', 'WAKAF', 'SEWA_PINJAM', 'INVENTARISASI_AWAL'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE inv_receipts DROP CONSTRAINT inv_receipts_source_check');
        DB::statement("ALTER TABLE inv_receipts ADD CONSTRAINT inv_receipts_source_check CHECK (source IN ('PEMBELIAN', 'HIBAH', 'WAKAF', 'SEWA_PINJAM'))");
    }
};
