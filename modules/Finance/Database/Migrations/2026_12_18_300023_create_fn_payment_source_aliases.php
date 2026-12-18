<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pemetaan impor mutasi (PRD-003 §22.2, FN-8b): kunci dari file mutasi (nama pengirim / nomor VA Bank BJB, nama santri /
 * nomor rekening Sitrendi) → pendaftaran siswa, supaya impor berikutnya langsung cocok. Satu kunci per yayasan × sumber ×
 * jenis kunci; nilai disimpan sudah dirapikan (huruf besar, spasi tunggal).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fn_payment_source_aliases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->uuid('enrollment_id');
            $table->string('source', 10);
            $table->string('key_type', 20);
            $table->string('key_value', 150);
            $table->uuid('created_by_membership_id')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'source', 'key_type', 'key_value']);
            $table->index(['tenant_id', 'organization_id']);

            $table->foreign(['tenant_id', 'organization_id', 'enrollment_id'])->references(['tenant_id', 'organization_id', 'id'])->on('ac_enrollments')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'created_by_membership_id'])->references(['tenant_id', 'id'])->on('memberships')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE fn_payment_source_aliases ADD CONSTRAINT fn_payment_source_aliases_source_check CHECK (source IN ('BJB', 'SITRENDI'))");
        DB::statement("ALTER TABLE fn_payment_source_aliases ADD CONSTRAINT fn_payment_source_aliases_key_check CHECK (key_type IN ('PENGIRIM_BJB', 'VA_BJB', 'NAMA_SITRENDI', 'REKENING_SITRENDI') AND btrim(key_value) <> '')");
    }

    public function down(): void
    {
        Schema::dropIfExists('fn_payment_source_aliases');
    }
};
