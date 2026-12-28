<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data mitra & tempat usahanya (PRD-015 §4, MT-1a).
 *
 * - Mitra milik yayasan, BUKAN node pohon lembaga (OD-MT-09): tidak ada `organization_id` di `pt_partners`.
 * - Tempat usaha = mitra × jenis usaha × lembaga. FK gabungan `(tenant_id, …)` menjamin mitra dan lembaganya berada di
 *   yayasan yang sama. Tidak dihapus, hanya dinonaktifkan, agar rujukan tagihan & settlement tetap utuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pt_partners', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('contact_name', 100);
            $table->string('phone', 20);
            $table->string('bank_name', 60);
            $table->string('account_number', 30);
            $table->string('account_holder', 100);
            $table->string('address', 300)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('note', 300)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
        });

        DB::statement('CREATE UNIQUE INDEX pt_partners_name_unique ON pt_partners (tenant_id, lower(name))');
        DB::statement("ALTER TABLE pt_partners ADD CONSTRAINT pt_partners_text_check CHECK (btrim(name) <> '' AND btrim(contact_name) <> '' AND btrim(bank_name) <> '' AND btrim(account_holder) <> '')");
        DB::statement("ALTER TABLE pt_partners ADD CONSTRAINT pt_partners_phone_check CHECK (phone ~ '^\\+?[0-9]{8,19}$')");
        DB::statement("ALTER TABLE pt_partners ADD CONSTRAINT pt_partners_account_number_check CHECK (account_number ~ '^[0-9]{5,30}$')");

        Schema::create('pt_partner_units', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('partner_id');
            $table->uuid('organization_id');
            $table->string('kind', 20);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['partner_id', 'organization_id', 'kind']);
            $table->index(['tenant_id', 'organization_id', 'kind']);

            $table->foreign(['tenant_id', 'partner_id'])
                ->references(['tenant_id', 'id'])->on('pt_partners')->restrictOnDelete();
            $table->foreign(['tenant_id', 'organization_id'])
                ->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE pt_partner_units ADD CONSTRAINT pt_partner_units_kind_check CHECK (kind IN ('LAUNDRY'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('pt_partner_units');
        Schema::dropIfExists('pt_partners');
    }
};
