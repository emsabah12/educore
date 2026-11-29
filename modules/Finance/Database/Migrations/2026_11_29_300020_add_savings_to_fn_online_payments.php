<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Setoran tabungan lewat pembayaran online (PRD-006 §18 MG-4, PRD-005 §16; OD-MG-09 diubah owner 2026-11-29).
 *
 * - fn_online_payments.savings_amount: setoran tabungan yang ikut dibayar di pesanan (0 = tanpa tabungan). Tagihan
 *   boleh 0 bila ada setoran; total = tagihan + setoran + biaya layanan.
 * - fn_online_payments.overpaid_to_savings: kelebihan bayar tagihan (OD-MG-07) yang otomatis disetorkan ke tabungan.
 * - fn_online_payments.savings_entry_id: transaksi tabungan yang terbit saat lunas.
 * - fn_savings_entries: cara ONLINE + tautan ke pesanan online.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fn_online_payments', function (Blueprint $table) {
            $table->bigInteger('savings_amount')->default(0)->after('invoice_amount');
            $table->bigInteger('overpaid_to_savings')->default(0)->after('overpaid_amount');
            $table->uuid('savings_entry_id')->nullable()->after('payment_id');
        });

        DB::statement('ALTER TABLE fn_online_payments DROP CONSTRAINT fn_online_payments_amount_check');
        DB::statement('ALTER TABLE fn_online_payments ADD CONSTRAINT fn_online_payments_amount_check CHECK (invoice_amount >= 0 AND savings_amount >= 0 AND invoice_amount + savings_amount >= 1 AND fee_amount >= 0 AND gross_amount = invoice_amount + savings_amount + fee_amount)');
        DB::statement('ALTER TABLE fn_online_payments ADD CONSTRAINT fn_online_payments_overpaid_savings_check CHECK (overpaid_to_savings >= 0)');

        Schema::table('fn_savings_entries', function (Blueprint $table) {
            $table->uuid('online_payment_id')->nullable()->after('payment_id');
            $table->foreign('online_payment_id')->references('id')->on('fn_online_payments')->restrictOnDelete();
        });

        Schema::table('fn_online_payments', function (Blueprint $table) {
            $table->foreign('savings_entry_id')->references('id')->on('fn_savings_entries')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE fn_savings_entries DROP CONSTRAINT fn_savings_entries_method_check');
        DB::statement("ALTER TABLE fn_savings_entries ADD CONSTRAINT fn_savings_entries_method_check CHECK (method IS NULL OR method IN ('TUNAI', 'TRANSFER', 'ONLINE'))");
        // Setoran online selalu tertaut ke pesanannya, dan hanya setoran online.
        DB::statement("ALTER TABLE fn_savings_entries ADD CONSTRAINT fn_savings_entries_online_check CHECK ((method = 'ONLINE') = (online_payment_id IS NOT NULL) AND (method <> 'ONLINE' OR kind = 'SETOR'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE fn_savings_entries DROP CONSTRAINT fn_savings_entries_online_check');
        DB::statement('ALTER TABLE fn_savings_entries DROP CONSTRAINT fn_savings_entries_method_check');
        DB::statement("ALTER TABLE fn_savings_entries ADD CONSTRAINT fn_savings_entries_method_check CHECK (method IS NULL OR method IN ('TUNAI', 'TRANSFER'))");

        Schema::table('fn_online_payments', function (Blueprint $table) {
            $table->dropForeign(['savings_entry_id']);
        });

        Schema::table('fn_savings_entries', function (Blueprint $table) {
            $table->dropForeign(['online_payment_id']);
            $table->dropColumn('online_payment_id');
        });

        DB::statement('ALTER TABLE fn_online_payments DROP CONSTRAINT fn_online_payments_overpaid_savings_check');
        DB::statement('ALTER TABLE fn_online_payments DROP CONSTRAINT fn_online_payments_amount_check');
        DB::statement('ALTER TABLE fn_online_payments ADD CONSTRAINT fn_online_payments_amount_check CHECK (invoice_amount >= 1 AND fee_amount >= 0 AND gross_amount = invoice_amount + fee_amount)');

        Schema::table('fn_online_payments', function (Blueprint $table) {
            $table->dropColumn(['savings_amount', 'overpaid_to_savings', 'savings_entry_id']);
        });
    }
};
