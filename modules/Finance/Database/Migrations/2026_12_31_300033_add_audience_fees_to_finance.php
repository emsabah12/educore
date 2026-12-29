<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Jenis biaya khusus peserta usaha mitra (PRD-014 §3, §6, §8; LD-2).
 *
 * - `fn_fee_types.audience`: sasaran yang ditentukan modul lain (mis. LAUNDRY). Selalu bulanan; satu jenis per yayasan
 *   per sasaran.
 * - `fn_invoices.partner_amount`: hak mitra (tarif − fee) yang disalin saat tagihan terbit. Jurnal tagihan membacanya
 *   dari sini, sehingga susun ulang jurnal selalu memberi hasil yang sama.
 * - Akun baru: Utang mitra & Pendapatan fee laundry, ditambahkan juga ke yayasan yang sudah punya COA.
 */
return new class extends Migration
{
    private const ACCOUNTS = [
        ['PARTNER_PAYABLE', '2-1200', 'Utang mitra', 'LIABILITAS', '2-1000'],
        ['LAUNDRY_FEE_REVENUE', '4-1800', 'Pendapatan fee laundry', 'PENDAPATAN', '4-0000'],
    ];

    public function up(): void
    {
        Schema::table('fn_fee_types', fn ($table) => $table->string('audience', 20)->nullable());
        DB::statement('CREATE UNIQUE INDEX fn_fee_types_one_per_audience ON fn_fee_types (tenant_id, audience) WHERE audience IS NOT NULL');
        DB::statement("ALTER TABLE fn_fee_types ADD CONSTRAINT fn_fee_types_audience_check CHECK (audience IS NULL OR (kind = 'BULANAN' AND NOT dormitory_only))");

        Schema::table('fn_invoices', fn ($table) => $table->bigInteger('partner_amount')->default(0));
        DB::statement('ALTER TABLE fn_invoices ADD CONSTRAINT fn_invoices_partner_amount_check CHECK (partner_amount >= 0 AND partner_amount <= base_amount)');

        $now = now();

        foreach (DB::table('fn_ledger_accounts')->select('tenant_id')->distinct()->pluck('tenant_id') as $tenantId) {
            foreach (self::ACCOUNTS as [$key, $code, $name, $group, $parent]) {
                $accounts = DB::table('fn_ledger_accounts')->where('tenant_id', $tenantId);

                if ((clone $accounts)->where('system_key', $key)->exists()) {
                    continue;
                }

                // Yayasan bisa sudah membuat akun sendiri dengan kode ini: pakai kode bebas berikutnya.
                [$prefix, $number] = explode('-', $code);

                while ((clone $accounts)->where('code', "{$prefix}-{$number}")->exists()) {
                    $number = (string) ((int) $number + 1);
                }

                DB::table('fn_ledger_accounts')->insert([
                    'id' => (string) Str::uuid7(),
                    'tenant_id' => $tenantId,
                    'code' => "{$prefix}-{$number}",
                    'name' => $name,
                    'account_group' => $group,
                    'is_header' => false,
                    'parent_id' => (clone $accounts)->where('code', $parent)->where('is_header', true)->value('id'),
                    'normal_balance' => 'KREDIT',
                    'is_cash' => false,
                    'is_restricted' => false,
                    'cash_flow_activity' => 'OPERASI',
                    'system_key' => $key,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE fn_invoices DROP CONSTRAINT IF EXISTS fn_invoices_partner_amount_check');
        Schema::table('fn_invoices', fn ($table) => $table->dropColumn('partner_amount'));
        DB::statement('ALTER TABLE fn_fee_types DROP CONSTRAINT IF EXISTS fn_fee_types_audience_check');
        DB::statement('DROP INDEX IF EXISTS fn_fee_types_one_per_audience');
        Schema::table('fn_fee_types', fn ($table) => $table->dropColumn('audience'));
    }
};
