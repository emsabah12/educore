<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-010 DM-16a: notifikasi WhatsApp.
 * - whatsapp_consents: persetujuan menerima WhatsApp per keanggotaan (riwayat tetap; dicabut = revoked_at terisi).
 * - whatsapp_messages: setiap pesan yang diantrekan & statusnya dari penyedia. Berisi nama santri di parameter, jadi
 *   dihapus otomatis sesudah 180 hari (notifications:prune-whatsapp).
 * - email_notification_opt_outs mendapat kolom channel (EMAIL/WHATSAPP): sakelar per jenis per saluran.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_consents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('membership_id');
            $table->string('source', 10);
            $table->timestampTz('consented_at');
            $table->uuid('recorded_by')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->string('revoke_source', 10)->nullable();
            $table->uuid('revoked_by')->nullable();

            $table->index(['tenant_id', 'membership_id']);
            $table->foreign('membership_id')->references('id')->on('memberships')->cascadeOnDelete();
            $table->foreign('recorded_by')->references('id')->on('memberships')->nullOnDelete();
            $table->foreign('revoked_by')->references('id')->on('memberships')->nullOnDelete();
        });
        DB::statement('CREATE UNIQUE INDEX whatsapp_consents_active_unique ON whatsapp_consents (membership_id) WHERE revoked_at IS NULL');
        DB::statement(<<<'SQL'
            ALTER TABLE whatsapp_consents ADD CONSTRAINT whatsapp_consents_check CHECK (
                source IN ('PETUGAS', 'MANDIRI')
                AND (revoked_at IS NULL) = (revoke_source IS NULL)
                AND (revoke_source IS NULL OR revoke_source IN ('PETUGAS', 'MANDIRI', 'BALASAN'))
            )
            SQL);

        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('membership_id')->nullable();
            $table->string('phone', 20);
            $table->string('kind', 60);
            $table->string('template', 100);
            $table->jsonb('parameters');
            $table->string('status', 10);
            $table->string('provider_message_id', 200)->nullable()->unique();
            $table->string('error', 300)->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampTz('read_at')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'created_at']);
            $table->foreign('membership_id')->references('id')->on('memberships')->nullOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE whatsapp_messages ADD CONSTRAINT whatsapp_messages_check CHECK (
                status IN ('ANTRE', 'TERKIRIM', 'DITERIMA', 'DIBACA', 'GAGAL', 'NONAKTIF')
                AND phone ~ '^[0-9]{10,15}$'
            )
            SQL);

        Schema::table('email_notification_opt_outs', function (Blueprint $table) {
            $table->string('channel', 10)->default('EMAIL');
        });
        DB::statement('ALTER TABLE email_notification_opt_outs DROP CONSTRAINT email_notification_opt_outs_pkey');
        DB::statement('ALTER TABLE email_notification_opt_outs ADD PRIMARY KEY (user_id, kind, channel)');
        DB::statement("ALTER TABLE email_notification_opt_outs ADD CONSTRAINT email_notification_opt_outs_channel_check CHECK (channel IN ('EMAIL', 'WHATSAPP'))");
    }

    public function down(): void
    {
        DB::table('email_notification_opt_outs')->where('channel', 'WHATSAPP')->delete();
        DB::statement('ALTER TABLE email_notification_opt_outs DROP CONSTRAINT email_notification_opt_outs_channel_check');
        DB::statement('ALTER TABLE email_notification_opt_outs DROP CONSTRAINT email_notification_opt_outs_pkey');
        DB::statement('ALTER TABLE email_notification_opt_outs ADD PRIMARY KEY (user_id, kind)');
        Schema::table('email_notification_opt_outs', function (Blueprint $table) {
            $table->dropColumn('channel');
        });
        Schema::dropIfExists('whatsapp_messages');
        Schema::dropIfExists('whatsapp_consents');
    }
};
