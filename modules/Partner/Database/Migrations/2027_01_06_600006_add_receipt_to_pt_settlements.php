<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Konfirmasi penerimaan uang oleh mitra (PRD-015 §7.2 butir 6 & 8, MT-6). `receipt_remind_on` = tanggal mitra diingatkan
 * bila belum menjawab; kosong untuk penarikan yang sudah dibayar sebelum MT-6, supaya tidak ada pengingat massal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pt_settlements', function (Blueprint $table) {
            $table->string('receipt_status', 10)->nullable();
            $table->string('receipt_note', 200)->nullable();
            $table->timestampTz('receipt_at')->nullable();
            $table->foreignUuid('receipt_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->date('receipt_remind_on')->nullable()->index();
        });

        DB::statement("ALTER TABLE pt_settlements ADD CONSTRAINT pt_settlements_receipt_check CHECK (
            (receipt_status IS NULL OR (receipt_status IN ('DITERIMA', 'BELUM') AND status = 'DIBAYAR'))
            AND (receipt_status IS NULL) = (receipt_at IS NULL)
            AND (receipt_note IS NOT NULL) = (receipt_status IS NOT NULL AND receipt_status = 'BELUM')
            AND (receipt_remind_on IS NULL OR (status = 'DIBAYAR' AND receipt_status IS NULL))
        )");
    }

    public function down(): void
    {
        if (DB::table('pt_settlements')->whereNotNull('receipt_status')->exists()) {
            throw new RuntimeException('Sudah ada konfirmasi penerimaan dari mitra; migrasi ini tidak bisa dibatalkan tanpa menghilangkan catatannya.');
        }

        DB::statement('ALTER TABLE pt_settlements DROP CONSTRAINT pt_settlements_receipt_check');
        Schema::table('pt_settlements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('receipt_by');
            $table->dropColumn(['receipt_status', 'receipt_note', 'receipt_at', 'receipt_remind_on']);
        });
    }
};
