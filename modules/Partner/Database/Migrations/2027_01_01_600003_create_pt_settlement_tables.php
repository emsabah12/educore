<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hak mitra & settlement (PRD-015 §4, §7; MT-2).
 *
 * - `pt_entitlements`: satu sumber (mis. satu tagihan laundry) = satu hak. `settlement_id` = settlement yang sedang
 *   memuatnya; karena hanya satu kolom, satu hak tidak mungkin ada di dua settlement aktif. `withdrawn_at` = ditarik
 *   (kuitansi batal, santri tidak lagi ikut) dan hidup lagi bila sumbernya lunas kembali.
 * - `available_on`: baru boleh dibayarkan sejak tanggal ini (tanggal lunas atau awal bulan tagihan, mana yang lebih
 *   akhir) [OWNER 2026-12-29, OD-MT-10].
 * - `pt_settlement_items` menyimpan rinciannya, tetap ada walau settlement dibatalkan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pt_settlements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('partner_id');
            $table->uuid('organization_id');
            $table->string('number', 20);
            $table->date('cutoff_on');
            $table->bigInteger('total');
            $table->integer('item_count');
            $table->string('status', 12);
            $table->uuid('expense_request_id');
            $table->date('paid_on')->nullable();
            $table->string('cancel_reason', 220)->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'number']);
            $table->unique(['id', 'partner_id', 'organization_id']);
            $table->index(['tenant_id', 'organization_id', 'status']);
            $table->index(['partner_id', 'status']);
            $table->foreign(['tenant_id', 'partner_id'])->references(['tenant_id', 'id'])->on('pt_partners')->restrictOnDelete();
            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
            $table->foreign(['tenant_id', 'expense_request_id'])->references(['tenant_id', 'id'])->on('fn_expense_requests')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('memberships')->nullOnDelete();
        });

        DB::statement("ALTER TABLE pt_settlements ADD CONSTRAINT pt_settlements_status_check CHECK (status IN ('MENUNGGU', 'DISETUJUI', 'DIBAYAR', 'DIBATALKAN'))");
        DB::statement('ALTER TABLE pt_settlements ADD CONSTRAINT pt_settlements_total_check CHECK (total > 0 AND item_count > 0)');
        DB::statement("ALTER TABLE pt_settlements ADD CONSTRAINT pt_settlements_paid_check CHECK ((status = 'DIBAYAR') = (paid_on IS NOT NULL))");

        Schema::create('pt_entitlements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('partner_id');
            $table->uuid('organization_id');
            $table->string('kind', 20);
            $table->uuid('source_id');
            $table->string('description', 300);
            $table->bigInteger('gross');
            $table->bigInteger('fee');
            $table->bigInteger('net');
            $table->date('available_on');
            $table->uuid('settlement_id')->nullable();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'kind', 'source_id']);
            $table->index('settlement_id');
            $table->foreign(['tenant_id', 'partner_id'])->references(['tenant_id', 'id'])->on('pt_partners')->restrictOnDelete();
            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
            // Hak hanya bisa masuk settlement mitra & lembaga yang sama.
            $table->foreign(['settlement_id', 'partner_id', 'organization_id'])->references(['id', 'partner_id', 'organization_id'])->on('pt_settlements')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE pt_entitlements ADD CONSTRAINT pt_entitlements_amounts_check CHECK (fee >= 0 AND net > 0 AND net = gross - fee)');
        DB::statement('ALTER TABLE pt_entitlements ADD CONSTRAINT pt_entitlements_state_check CHECK (settlement_id IS NULL OR withdrawn_at IS NULL)');
        DB::statement('CREATE INDEX pt_entitlements_open ON pt_entitlements (partner_id, organization_id, available_on) WHERE settlement_id IS NULL AND withdrawn_at IS NULL');

        Schema::create('pt_settlement_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('settlement_id');
            $table->uuid('entitlement_id');
            $table->string('kind', 20);
            $table->string('description', 300);
            $table->bigInteger('gross');
            $table->bigInteger('fee');
            $table->bigInteger('net');

            $table->unique(['settlement_id', 'entitlement_id']);
            $table->foreign(['tenant_id', 'settlement_id'])->references(['tenant_id', 'id'])->on('pt_settlements')->restrictOnDelete();
            $table->foreign(['tenant_id', 'entitlement_id'])->references(['tenant_id', 'id'])->on('pt_entitlements')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pt_settlement_items');
        Schema::dropIfExists('pt_entitlements');
        Schema::dropIfExists('pt_settlements');
    }
};
