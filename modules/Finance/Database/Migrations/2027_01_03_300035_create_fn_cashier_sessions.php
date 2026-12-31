<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sesi kasir (PRD-017 TK-1): modal awal, hitungan fisik, dan selisih per kasir per lembaga. Transaksi tetap di tabel
 * asalnya; kolom `cashier_session_id` hanya menandai sesi yang mencatatnya.
 */
return new class extends Migration
{
    private const LINKED = ['fn_payments', 'fn_savings_entries', 'fn_cash_entries'];

    public function up(): void
    {
        Schema::create('fn_cashier_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('cashier_membership_id')->constrained('memberships')->restrictOnDelete();
            $table->date('business_date');
            $table->string('status', 20);
            $table->bigInteger('opening_amount');
            $table->timestampTz('opened_at');
            // Hitungan fisik: pecahan → lembar/keping. Hitungan pertama disimpan supaya hitung ulang tetap terlihat.
            $table->jsonb('counts')->nullable();
            $table->bigInteger('counted_amount')->nullable();
            $table->bigInteger('first_counted_amount')->nullable();
            $table->unsignedSmallInteger('count_attempts')->default(0);
            // Angka menurut sistem saat dihitung; dibekukan di sini.
            $table->bigInteger('cash_in')->nullable();
            $table->bigInteger('cash_out')->nullable();
            $table->bigInteger('expected_amount')->nullable();
            $table->string('difference_note', 200)->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'organization_id', 'business_date']);
            $table->index(['cashier_membership_id', 'business_date']);
        });

        DB::statement("ALTER TABLE fn_cashier_sessions ADD CONSTRAINT fn_cashier_sessions_status_check CHECK (status IN ('TERBUKA', 'DIHITUNG', 'DITUTUP'))");
        DB::statement('ALTER TABLE fn_cashier_sessions ADD CONSTRAINT fn_cashier_sessions_amount_check CHECK (opening_amount >= 0 AND (counted_amount IS NULL OR counted_amount >= 0))');
        DB::statement("ALTER TABLE fn_cashier_sessions ADD CONSTRAINT fn_cashier_sessions_closed_check CHECK (status <> 'DITUTUP' OR (closed_at IS NOT NULL AND counted_amount IS NOT NULL AND expected_amount IS NOT NULL AND (counted_amount = expected_amount OR difference_note IS NOT NULL)))");
        // Satu kasir paling banyak satu sesi yang belum ditutup per lembaga.
        DB::statement("CREATE UNIQUE INDEX fn_cashier_sessions_current_unique ON fn_cashier_sessions (organization_id, cashier_membership_id) WHERE status <> 'DITUTUP'");

        foreach (self::LINKED as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignUuid('cashier_session_id')->nullable()->constrained('fn_cashier_sessions')->restrictOnDelete();
            });
            DB::statement("CREATE INDEX {$name}_cashier_session_index ON {$name} (cashier_session_id) WHERE cashier_session_id IS NOT NULL");
        }
    }

    public function down(): void
    {
        foreach (self::LINKED as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('cashier_session_id');
            });
        }

        Schema::dropIfExists('fn_cashier_sessions');
    }
};
