<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-013 IV-13 §17.1 / PRD-004 §14: rujukan dari modul lain (Sarpras) ke pengeluaran yang direalisasi.
 * Finance hanya menyimpan label, alamat, dan nilai rujukan; tidak tahu isi modul sumbernya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fn_expense_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('expense_request_id');
            $table->string('source', 20);
            $table->uuid('reference_id');
            $table->string('label', 200);
            $table->string('url', 200);
            $table->bigInteger('value');
            $table->uuid('linked_by_membership_id')->nullable();
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'expense_request_id'])->references(['tenant_id', 'id'])->on('fn_expense_requests')->restrictOnDelete();
            $table->unique(['source', 'reference_id']);
            $table->index('expense_request_id');
        });

        DB::statement("ALTER TABLE fn_expense_links ADD CONSTRAINT fn_expense_links_source_check CHECK (source IN ('SARPRAS'))");
        DB::statement('ALTER TABLE fn_expense_links ADD CONSTRAINT fn_expense_links_value_check CHECK (value >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('fn_expense_links');
    }
};
