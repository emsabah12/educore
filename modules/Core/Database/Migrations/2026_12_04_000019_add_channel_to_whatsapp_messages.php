<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-010 DM-17: WA Web (WAHA) sebagai jalur utama, Kapso cadangan.
 * - whatsapp_messages.channel: saluran yang mengirim (WAWEB/KAPSO; kosong selama belum dikirim).
 * - whatsapp_messages.fallback_reason: alasan pesan dialihkan dari WA Web ke Kapso.
 * - whatsapp_settings.web_daily_limit: batas harian WA Web (kosong = bawaan 150); web_next_slot_at: slot kirim
 *   berikutnya untuk jeda acak antar pesan WA Web.
 * Pesan lama yang punya kode penyedia dikirim lewat Kapso (DM-16).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->string('channel', 10)->nullable();
            $table->string('fallback_reason', 300)->nullable();
        });
        DB::statement("ALTER TABLE whatsapp_messages ADD CONSTRAINT whatsapp_messages_channel_check CHECK (channel IS NULL OR channel IN ('WAWEB', 'KAPSO'))");
        DB::table('whatsapp_messages')->whereNotNull('provider_message_id')->update(['channel' => 'KAPSO']);

        Schema::table('whatsapp_settings', function (Blueprint $table) {
            $table->unsignedInteger('web_daily_limit')->nullable();
            $table->timestampTz('web_next_slot_at')->nullable();
        });
        DB::statement('ALTER TABLE whatsapp_settings ADD CONSTRAINT whatsapp_settings_web_daily_limit_check CHECK (web_daily_limit IS NULL OR web_daily_limit BETWEEN 1 AND 5000)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE whatsapp_settings DROP CONSTRAINT whatsapp_settings_web_daily_limit_check');
        Schema::table('whatsapp_settings', function (Blueprint $table) {
            $table->dropColumn(['web_daily_limit', 'web_next_slot_at']);
        });
        DB::statement('ALTER TABLE whatsapp_messages DROP CONSTRAINT whatsapp_messages_channel_check');
        Schema::table('whatsapp_messages', function (Blueprint $table) {
            $table->dropColumn(['channel', 'fallback_reason']);
        });
    }
};
