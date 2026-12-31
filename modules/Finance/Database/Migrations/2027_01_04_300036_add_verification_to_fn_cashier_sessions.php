<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Pemeriksaan sesi kasir (PRD-017 TK-2): bendahara menghitung uang yang diserahkan, lalu menandai DIPERIKSA atau
 * mengembalikannya (DIKEMBALIKAN) untuk dihitung ulang. Selisih akhir masuk buku kas sebagai satu baris bersumber
 * SELISIH, dengan akun Beban/Pendapatan selisih kas (OD-TK-04).
 */
return new class extends Migration
{
    private const ACCOUNTS = [
        ['CASH_OVER', '4-9200', 'Pendapatan selisih kas', 'PENDAPATAN', '4-0000', 'KREDIT'],
        ['CASH_SHORT', '5-9200', 'Beban selisih kas', 'BEBAN', '5-0000', 'DEBIT'],
    ];

    public function up(): void
    {
        Schema::table('fn_cashier_sessions', function (Blueprint $table) {
            $table->foreignUuid('verified_by_membership_id')->nullable()->constrained('memberships')->restrictOnDelete();
            $table->timestampTz('verified_at')->nullable();
            // Uang yang dihitung bendahara, dan angka sistem saat itu (sudah termasuk koreksi sesudah sesi ditutup).
            $table->bigInteger('verified_amount')->nullable();
            $table->bigInteger('verified_expected')->nullable();
            $table->string('verified_note', 200)->nullable();
            $table->foreignUuid('returned_by_membership_id')->nullable()->constrained('memberships')->restrictOnDelete();
            $table->timestampTz('returned_at')->nullable();
            $table->string('returned_note', 200)->nullable();
            $table->unsignedSmallInteger('return_count')->default(0);
        });

        $this->statuses("'TERBUKA', 'DIHITUNG', 'DITUTUP', 'DIKEMBALIKAN', 'DIPERIKSA'", "'DITUTUP', 'DIKEMBALIKAN', 'DIPERIKSA'");
        DB::statement("ALTER TABLE fn_cashier_sessions ADD CONSTRAINT fn_cashier_sessions_verified_check CHECK ((status = 'DIPERIKSA') = (verified_at IS NOT NULL AND verified_by_membership_id IS NOT NULL AND verified_amount IS NOT NULL AND verified_expected IS NOT NULL))");
        DB::statement('ALTER TABLE fn_cashier_sessions ADD CONSTRAINT fn_cashier_sessions_verifier_check CHECK (verified_by_membership_id IS NULL OR verified_by_membership_id <> cashier_membership_id)');
        DB::statement("ALTER TABLE fn_cashier_sessions ADD CONSTRAINT fn_cashier_sessions_returned_check CHECK (status <> 'DIKEMBALIKAN' OR (returned_at IS NOT NULL AND returned_note IS NOT NULL))");

        $this->sources("'MANUAL', 'PEMBAYARAN', 'PENGELUARAN', 'MUTASI', 'TABUNGAN', 'SELISIH'");
        DB::statement("CREATE UNIQUE INDEX fn_cash_entries_cashier_difference_unique ON fn_cash_entries (source_id) WHERE source = 'SELISIH'");
        $this->accounts();
    }

    public function down(): void
    {
        if (DB::table('fn_cashier_sessions')->whereIn('status', ['DIKEMBALIKAN', 'DIPERIKSA'])->exists()) {
            throw new RuntimeException('Sudah ada sesi kasir yang diperiksa atau dikembalikan; migrasi ini tidak bisa dibatalkan tanpa menghilangkan catatannya.');
        }

        DB::statement('DROP INDEX fn_cash_entries_cashier_difference_unique');
        $this->sources("'MANUAL', 'PEMBAYARAN', 'PENGELUARAN', 'MUTASI', 'TABUNGAN'");

        foreach (['verified', 'verifier', 'returned'] as $name) {
            DB::statement("ALTER TABLE fn_cashier_sessions DROP CONSTRAINT fn_cashier_sessions_{$name}_check");
        }

        $this->statuses("'TERBUKA', 'DIHITUNG', 'DITUTUP'", "'DITUTUP'");
        Schema::table('fn_cashier_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verified_by_membership_id');
            $table->dropConstrainedForeignId('returned_by_membership_id');
            $table->dropColumn(['verified_at', 'verified_amount', 'verified_expected', 'verified_note', 'returned_at', 'returned_note', 'return_count']);
        });
    }

    private function statuses(string $all, string $finished): void
    {
        DB::statement('ALTER TABLE fn_cashier_sessions DROP CONSTRAINT fn_cashier_sessions_status_check');
        DB::statement('ALTER TABLE fn_cashier_sessions DROP CONSTRAINT fn_cashier_sessions_closed_check');
        DB::statement('DROP INDEX fn_cashier_sessions_current_unique');
        DB::statement("ALTER TABLE fn_cashier_sessions ADD CONSTRAINT fn_cashier_sessions_status_check CHECK (status IN ({$all}))");
        DB::statement("ALTER TABLE fn_cashier_sessions ADD CONSTRAINT fn_cashier_sessions_closed_check CHECK (status NOT IN ({$finished}) OR (closed_at IS NOT NULL AND counted_amount IS NOT NULL AND expected_amount IS NOT NULL AND (counted_amount = expected_amount OR difference_note IS NOT NULL)))");
        // Satu kasir paling banyak satu sesi yang masih berjalan per lembaga.
        DB::statement("CREATE UNIQUE INDEX fn_cashier_sessions_current_unique ON fn_cashier_sessions (organization_id, cashier_membership_id) WHERE status NOT IN ({$finished})");
    }

    private function sources(string $all): void
    {
        DB::statement('ALTER TABLE fn_cash_entries DROP CONSTRAINT fn_cash_entries_source_check');
        DB::statement("ALTER TABLE fn_cash_entries ADD CONSTRAINT fn_cash_entries_source_check CHECK (source IN ({$all}))");
    }

    /** Yayasan yang sudah punya COA mendapat kedua akun selisih; kode terpakai → kode bebas berikutnya. */
    private function accounts(): void
    {
        foreach (DB::table('fn_ledger_accounts')->select('tenant_id')->distinct()->pluck('tenant_id') as $tenantId) {
            foreach (self::ACCOUNTS as [$key, $code, $name, $group, $parent, $normal]) {
                $accounts = DB::table('fn_ledger_accounts')->where('tenant_id', $tenantId);

                if ((clone $accounts)->where('system_key', $key)->exists()) {
                    continue;
                }

                [$prefix, $number] = explode('-', $code);

                while ((clone $accounts)->where('code', "{$prefix}-{$number}")->exists()) {
                    $number = (string) ((int) $number + 1);
                }

                DB::table('fn_ledger_accounts')->insert([
                    'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'code' => "{$prefix}-{$number}", 'name' => $name, 'account_group' => $group,
                    'is_header' => false, 'parent_id' => (clone $accounts)->where('code', $parent)->where('is_header', true)->value('id'),
                    'normal_balance' => $normal, 'is_cash' => false, 'is_restricted' => false, 'cash_flow_activity' => 'OPERASI', 'system_key' => $key,
                    'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }
};
