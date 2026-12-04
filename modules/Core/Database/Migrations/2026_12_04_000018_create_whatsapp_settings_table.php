<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-010 DM-16b: batas pesan WhatsApp per bulan per yayasan (diatur Admin Yayasan di halaman Pemantauan WhatsApp),
 * dan status pesan baru BATAS (tidak dikirim karena batas bulanan tercapai).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_settings', function (Blueprint $table) {
            $table->foreignUuid('tenant_id')->primary()->constrained('tenants')->cascadeOnDelete();
            $table->unsignedInteger('monthly_limit')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestampTz('updated_at');

            $table->foreign('updated_by')->references('id')->on('memberships')->nullOnDelete();
        });
        DB::statement('ALTER TABLE whatsapp_settings ADD CONSTRAINT whatsapp_settings_limit_check CHECK (monthly_limit IS NULL OR monthly_limit BETWEEN 1 AND 1000000)');

        DB::statement('ALTER TABLE whatsapp_messages DROP CONSTRAINT whatsapp_messages_check');
        DB::statement(<<<'SQL'
            ALTER TABLE whatsapp_messages ADD CONSTRAINT whatsapp_messages_check CHECK (
                status IN ('ANTRE', 'TERKIRIM', 'DITERIMA', 'DIBACA', 'GAGAL', 'NONAKTIF', 'BATAS')
                AND phone ~ '^[0-9]{10,15}$'
            )
            SQL);
    }

    public function down(): void
    {
        DB::table('whatsapp_messages')->where('status', 'BATAS')->update(['status' => 'GAGAL', 'error' => 'Batas bulanan tercapai.']);
        DB::statement('ALTER TABLE whatsapp_messages DROP CONSTRAINT whatsapp_messages_check');
        DB::statement(<<<'SQL'
            ALTER TABLE whatsapp_messages ADD CONSTRAINT whatsapp_messages_check CHECK (
                status IN ('ANTRE', 'TERKIRIM', 'DITERIMA', 'DIBACA', 'GAGAL', 'NONAKTIF')
                AND phone ~ '^[0-9]{10,15}$'
            )
            SQL);
        Schema::dropIfExists('whatsapp_settings');
    }
};
