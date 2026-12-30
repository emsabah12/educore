<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * NT-1 (PRD-016): kotak notifikasi & push.
 * - user_notifications: riwayat di ikon lonceng, per keanggotaan (jadi per yayasan).
 * - push_subscriptions: perangkat yang menyalakan push, per akun. Alamat push unik (hash karena panjang).
 * - email_notification_opt_outs menerima saluran PUSH.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('membership_id');
            $table->string('kind', 60);
            $table->string('title', 200);
            $table->text('body');
            $table->string('path', 300);
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('created_at');

            $table->foreign(['tenant_id', 'membership_id'])->references(['tenant_id', 'id'])->on('memberships')->cascadeOnDelete();
            $table->index(['membership_id', 'created_at']);
            $table->index('created_at');
        });
        DB::statement('CREATE INDEX user_notifications_unread_index ON user_notifications (membership_id) WHERE read_at IS NULL');

        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('endpoint');
            $table->char('endpoint_hash', 64)->unique();
            $table->string('public_key', 100);
            $table->string('auth_token', 50);
            $table->string('label', 60);
            $table->timestampTz('last_sent_at')->nullable();
            $table->timestampsTz();

            $table->index('user_id');
        });

        DB::statement('ALTER TABLE email_notification_opt_outs DROP CONSTRAINT email_notification_opt_outs_channel_check');
        DB::statement("ALTER TABLE email_notification_opt_outs ADD CONSTRAINT email_notification_opt_outs_channel_check CHECK (channel IN ('EMAIL', 'WHATSAPP', 'PUSH'))");
    }

    public function down(): void
    {
        DB::table('email_notification_opt_outs')->where('channel', 'PUSH')->delete();
        DB::statement('ALTER TABLE email_notification_opt_outs DROP CONSTRAINT email_notification_opt_outs_channel_check');
        DB::statement("ALTER TABLE email_notification_opt_outs ADD CONSTRAINT email_notification_opt_outs_channel_check CHECK (channel IN ('EMAIL', 'WHATSAPP'))");
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('user_notifications');
    }
};
