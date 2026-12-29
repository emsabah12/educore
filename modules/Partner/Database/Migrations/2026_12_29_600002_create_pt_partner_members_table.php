<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tautan orang ↔ mitra (PRD-015 §4, §6; MT-1b): sumber hak menu Usaha saya, bukan role.
 *
 * - Aktif selama `end_on` kosong. Partial unique: satu orang paling banyak aktif di SATU mitra, dijaga database.
 * - `account_created_by_partner`: akunnya dibuat penanggung jawab mitra. Hanya akun seperti ini yang sandinya boleh
 *   ia atur ulang (§6.2).
 * - Tidak dihapus; diakhiri dengan `end_on`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pt_partner_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('partner_id');
            $table->uuid('membership_id');
            $table->string('role', 20);
            $table->boolean('account_created_by_partner')->default(false);
            $table->date('start_on');
            $table->date('end_on')->nullable();
            $table->uuid('created_by')->nullable();
            $table->uuid('ended_by')->nullable();
            $table->timestamps();

            $table->index(['partner_id', 'end_on']);

            $table->foreign(['tenant_id', 'partner_id'])
                ->references(['tenant_id', 'id'])->on('pt_partners')->restrictOnDelete();
            $table->foreign(['tenant_id', 'membership_id'])
                ->references(['tenant_id', 'id'])->on('memberships')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('memberships')->nullOnDelete();
            $table->foreign('ended_by')->references('id')->on('memberships')->nullOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX pt_partner_members_one_active_per_person ON pt_partner_members (tenant_id, membership_id) WHERE end_on IS NULL');
        DB::statement("ALTER TABLE pt_partner_members ADD CONSTRAINT pt_partner_members_role_check CHECK (role IN ('PENANGGUNG_JAWAB', 'PEGAWAI'))");
        DB::statement('ALTER TABLE pt_partner_members ADD CONSTRAINT pt_partner_members_dates_check CHECK (end_on IS NULL OR end_on >= start_on)');
    }

    public function down(): void
    {
        Schema::dropIfExists('pt_partner_members');
    }
};
