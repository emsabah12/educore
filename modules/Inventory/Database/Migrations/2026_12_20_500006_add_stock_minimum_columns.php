<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IV-4c (PRD-013 §8.6): stok minimum per lembaga × gudang × barang (kosong = tanpa minimum) dan penanda email
 * "stok menipis" sudah terkirim (dikosongkan lagi saat saldo naik di atas minimum).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inv_stock_balances', function (Blueprint $table): void {
            $table->integer('minimum')->nullable();
            $table->timestampTz('low_notified_at')->nullable();
        });

        DB::statement('ALTER TABLE inv_stock_balances ADD CONSTRAINT inv_stock_balances_minimum_check CHECK (minimum IS NULL OR (minimum >= 0 AND minimum <= 1000000))');
        DB::statement('CREATE INDEX inv_stock_balances_low_idx ON inv_stock_balances (tenant_id, organization_id) WHERE minimum IS NOT NULL AND quantity <= minimum');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS inv_stock_balances_low_idx');
        Schema::table('inv_stock_balances', function (Blueprint $table): void {
            $table->dropColumn(['minimum', 'low_notified_at']);
        });
    }
};
