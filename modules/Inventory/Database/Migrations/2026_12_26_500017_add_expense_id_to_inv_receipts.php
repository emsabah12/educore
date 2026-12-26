<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-013 IV-13 §17.1: pengeluaran Keuangan yang bertaut ke penerimaan. Tanpa foreign key lintas modul; tautan
 * sumbernya di Finance (`fn_expense_links`, lewat kontrak ExpenseLinks) dan ditulis dalam satu transaksi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inv_receipts', function (Blueprint $table): void {
            $table->uuid('expense_id')->nullable();
            $table->index(['tenant_id', 'expense_id']);
        });
    }

    public function down(): void
    {
        Schema::table('inv_receipts', function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'expense_id']);
            $table->dropColumn('expense_id');
        });
    }
};
