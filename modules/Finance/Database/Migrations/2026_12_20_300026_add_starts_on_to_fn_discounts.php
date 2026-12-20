<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FN-7a bulan mulai berlaku potongan (PRD-003 §24.2, OD-FN-20): `starts_on` = tanggal 1 bulan pertama potongan berlaku
 * untuk jenis biaya bulanan; kosong = seluruh tahun ajaran (perilaku lama, termasuk potongan yang sudah ada).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fn_discounts', function (Blueprint $table) {
            $table->date('starts_on')->nullable();
        });

        DB::statement('ALTER TABLE fn_discounts ADD CONSTRAINT fn_discounts_starts_on_check CHECK (starts_on IS NULL OR EXTRACT(DAY FROM starts_on) = 1)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE fn_discounts DROP CONSTRAINT IF EXISTS fn_discounts_starts_on_check');

        Schema::table('fn_discounts', function (Blueprint $table) {
            $table->dropColumn('starts_on');
        });
    }
};
