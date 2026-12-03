<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * PRD-010 DM-15: email "santri terlambat kembali" dikirim sekali per izin; kolom ini menandai yang sudah dikirim.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dm_permits', function (Blueprint $table) {
            $table->timestampTz('late_notified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('dm_permits', function (Blueprint $table) {
            $table->dropColumn('late_notified_at');
        });
    }
};
