<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * PRD-013 IV-14 §18.1 / PRD-007 §11: sumber jurnal baru `ASET` (penyusutan & penghapusan dari Sarpras lewat kontrak
 * LedgerPostings) dan akun bawaan 5-1800 Rugi penghapusan aset untuk yayasan yang sudah punya COA.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE fn_journals DROP CONSTRAINT fn_journals_source_check');
        DB::statement("ALTER TABLE fn_journals ADD CONSTRAINT fn_journals_source_check CHECK (source IN ('TAGIHAN', 'KAS', 'MUTASI', 'SALDO_REKENING', 'SALDO_AWAL', 'MANUAL', 'ASET'))");

        $now = now();

        foreach (DB::table('fn_ledger_accounts')->select('tenant_id')->distinct()->pluck('tenant_id') as $tenantId) {
            if (DB::table('fn_ledger_accounts')->where('tenant_id', $tenantId)->where('code', '5-1800')->exists()) {
                continue;
            }

            DB::table('fn_ledger_accounts')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'code' => '5-1800',
                'name' => 'Rugi penghapusan aset',
                'account_group' => 'BEBAN',
                'is_header' => false,
                'parent_id' => DB::table('fn_ledger_accounts')->where('tenant_id', $tenantId)->where('code', '5-0000')->where('is_header', true)->value('id'),
                'normal_balance' => 'DEBIT',
                'is_cash' => false,
                'is_restricted' => false,
                'cash_flow_activity' => 'OPERASI',
                'system_key' => null,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE fn_journals DROP CONSTRAINT fn_journals_source_check');
        DB::statement("ALTER TABLE fn_journals ADD CONSTRAINT fn_journals_source_check CHECK (source IN ('TAGIHAN', 'KAS', 'MUTASI', 'SALDO_REKENING', 'SALDO_AWAL', 'MANUAL'))");
    }
};
