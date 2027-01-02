<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Agama & alamat terpisah (PRD-002 §29.1, AC-16a-1). Semuanya opsional. Kolom `address` yang lama menjadi
 * jalan/dusun; isinya tidak diubah.
 */
return new class extends Migration
{
    private const AREAS = ['village', 'district', 'regency', 'province'];

    public function up(): void
    {
        Schema::table('persons', function (Blueprint $table) {
            $table->string('religion', 20)->nullable();
            $table->string('address_rt', 3)->nullable();
            $table->string('address_rw', 3)->nullable();

            foreach (self::AREAS as $column) {
                $table->string($column, 100)->nullable();
            }

            $table->string('postal_code', 5)->nullable();
        });

        DB::statement("ALTER TABLE persons ADD CONSTRAINT persons_religion_check CHECK (religion IN ('ISLAM', 'KRISTEN', 'KATOLIK', 'HINDU', 'BUDDHA', 'KHONGHUCU', 'KEPERCAYAAN'))");
        DB::statement("ALTER TABLE persons ADD CONSTRAINT persons_address_numbers_check CHECK (address_rt ~ '^[0-9]{1,3}$' AND address_rw ~ '^[0-9]{1,3}$' AND postal_code ~ '^[0-9]{5}$')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE persons DROP CONSTRAINT persons_religion_check');
        DB::statement('ALTER TABLE persons DROP CONSTRAINT persons_address_numbers_check');

        Schema::table('persons', function (Blueprint $table) {
            $table->dropColumn(['religion', 'address_rt', 'address_rw', ...self::AREAS, 'postal_code']);
        });
    }
};
