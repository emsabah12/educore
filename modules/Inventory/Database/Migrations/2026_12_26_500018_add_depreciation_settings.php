<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-013 IV-14a §18.2: pengaturan penyusutan per kategori aset tetap (OD-IV-61, OD-IV-62) dan per aset.
 * Kosong = ikut bawaan (kategori: garis lurus 4 tahun, akun bawaan COA; aset: ikut kategori, residu 0).
 * Akun disimpan sebagai id akun Pembukuan tanpa foreign key lintas modul (diperiksa lewat kontrak LedgerPostings).
 */
return new class extends Migration
{
    private const METHODS = "('GARIS_LURUS', 'SALDO_MENURUN', 'TIDAK_DISUSUTKAN')";

    public function up(): void
    {
        Schema::table('inv_categories', function (Blueprint $table): void {
            $table->string('depreciation_method', 20)->nullable();
            $table->integer('useful_life_months')->nullable();
            $table->uuid('asset_account_id')->nullable();
            $table->uuid('accumulated_account_id')->nullable();
            $table->uuid('expense_account_id')->nullable();
        });

        Schema::table('inv_assets', function (Blueprint $table): void {
            $table->string('depreciation_method', 20)->nullable();
            $table->integer('useful_life_months')->nullable();
            $table->bigInteger('residual_value')->nullable();
        });

        foreach (['inv_categories', 'inv_assets'] as $table) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_depreciation_check CHECK (depreciation_method IS NULL OR depreciation_method IN ".self::METHODS.')');
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_life_check CHECK (useful_life_months IS NULL OR (useful_life_months BETWEEN 12 AND 600 AND useful_life_months % 12 = 0))");
        }

        DB::statement('ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_residual_check CHECK (residual_value IS NULL OR residual_value >= 0)');
        DB::statement("ALTER TABLE inv_categories ADD CONSTRAINT inv_categories_depreciation_kind_check CHECK (kind = 'ASET' OR (depreciation_method IS NULL AND useful_life_months IS NULL))");

        // Bawaan §18.2: 8 tahun untuk furnitur, alat lab/bengkel, kendaraan; 4 tahun untuk lainnya; garis lurus.
        DB::table('inv_categories')->where('kind', 'ASET')->update([
            'depreciation_method' => 'GARIS_LURUS',
            'useful_life_months' => DB::raw("CASE WHEN code IN ('FUR', 'LAB', 'PRK', 'KND') THEN 96 ELSE 48 END"),
        ]);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE inv_categories DROP CONSTRAINT inv_categories_depreciation_kind_check');

        Schema::table('inv_assets', function (Blueprint $table): void {
            $table->dropColumn(['depreciation_method', 'useful_life_months', 'residual_value']);
        });

        Schema::table('inv_categories', function (Blueprint $table): void {
            $table->dropColumn(['depreciation_method', 'useful_life_months', 'asset_account_id', 'accumulated_account_id', 'expense_account_id']);
        });
    }
};
