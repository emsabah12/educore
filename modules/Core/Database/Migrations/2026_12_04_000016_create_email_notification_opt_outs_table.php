<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-010 DM-15: notifikasi email. Bawaan semua jenis aktif; pengguna yang mematikan satu jenis dicatat di sini.
 * Jenis = kunci dari registri EmailNotificationKinds (mis. dormitory.permit_pending), bukan daftar tetap di database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_notification_opt_outs', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 60);
            $table->timestampTz('created_at');

            $table->primary(['user_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_notification_opt_outs');
    }
};
