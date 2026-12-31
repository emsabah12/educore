<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Penarikan yang diajukan mitra (PRD-015 §7.2, MT-5): DIAJUKAN → diperiksa kasir per santri → menjadi pengajuan
 * pengeluaran seperti settlement biasa. `origin` MITRA = diajukan mitra, PESANTREN = dibuat bendahara (MT-2).
 *
 * `total` & `item_count` = yang lolos pemeriksaan; `requested_*` = yang diajukan mitra. Hak yang tidak lolos tetap ada
 * di `pt_settlement_items` beserta alasannya, tetapi sudah kembali ke saldo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pt_settlements', function (Blueprint $table) {
            $table->uuid('expense_request_id')->nullable()->change();
            $table->string('origin', 10)->default('PESANTREN');
            $table->bigInteger('requested_total')->nullable();
            $table->integer('requested_count')->nullable();
            $table->foreignUuid('checked_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestampTz('checked_at')->nullable();
        });
        Schema::table('pt_settlement_items', function (Blueprint $table) {
            $table->string('reject_reason', 200)->nullable();
        });

        $this->statuses("'DIAJUKAN', 'MENUNGGU', 'DISETUJUI', 'DIBAYAR', 'DIBATALKAN'");
        DB::statement("ALTER TABLE pt_settlements ADD CONSTRAINT pt_settlements_origin_check CHECK (origin IN ('MITRA', 'PESANTREN') AND (origin = 'MITRA') = (requested_total IS NOT NULL AND requested_count IS NOT NULL))");
        // Uang hanya bisa keluar lewat pengajuan pengeluaran, dan pengajuan mitra hanya sesudah diperiksa.
        DB::statement("ALTER TABLE pt_settlements ADD CONSTRAINT pt_settlements_expense_check CHECK (status IN ('DIAJUKAN', 'DIBATALKAN') OR (expense_request_id IS NOT NULL AND (origin = 'PESANTREN' OR checked_at IS NOT NULL)))");
        DB::statement("ALTER TABLE pt_settlements ADD CONSTRAINT pt_settlements_requested_check CHECK (status <> 'DIAJUKAN' OR (origin = 'MITRA' AND expense_request_id IS NULL AND checked_at IS NULL))");
        // Paling banyak satu penarikan yang belum selesai per mitra per lembaga (§7.2 butir 1).
        DB::statement("CREATE UNIQUE INDEX pt_settlements_open_withdrawal ON pt_settlements (partner_id, organization_id) WHERE origin = 'MITRA' AND status IN ('DIAJUKAN', 'MENUNGGU', 'DISETUJUI')");
    }

    public function down(): void
    {
        if (DB::table('pt_settlements')->where('origin', 'MITRA')->exists()) {
            throw new RuntimeException('Sudah ada penarikan yang diajukan mitra; migrasi ini tidak bisa dibatalkan tanpa menghilangkan catatannya.');
        }

        DB::statement('DROP INDEX pt_settlements_open_withdrawal');

        foreach (['origin', 'expense', 'requested'] as $name) {
            DB::statement("ALTER TABLE pt_settlements DROP CONSTRAINT pt_settlements_{$name}_check");
        }

        $this->statuses("'MENUNGGU', 'DISETUJUI', 'DIBAYAR', 'DIBATALKAN'");
        Schema::table('pt_settlement_items', fn (Blueprint $table) => $table->dropColumn('reject_reason'));
        Schema::table('pt_settlements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('checked_by');
            $table->dropColumn(['origin', 'requested_total', 'requested_count', 'checked_at']);
            $table->uuid('expense_request_id')->nullable(false)->change();
        });
    }

    private function statuses(string $all): void
    {
        DB::statement('ALTER TABLE pt_settlements DROP CONSTRAINT pt_settlements_status_check');
        DB::statement("ALTER TABLE pt_settlements ADD CONSTRAINT pt_settlements_status_check CHECK (status IN ({$all}))");
    }
};
