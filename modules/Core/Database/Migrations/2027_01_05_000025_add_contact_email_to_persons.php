<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email kontak santri & orang tua/wali (PRD-002 §29, AC-16a-3). Hanya kontak: bukan email akun login (`users.email`)
 * dan tidak dipakai mengirim notifikasi. Boleh sama pada beberapa orang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('persons', fn (Blueprint $table) => $table->string('contact_email', 150)->nullable());
    }

    public function down(): void
    {
        Schema::table('persons', fn (Blueprint $table) => $table->dropColumn('contact_email'));
    }
};
