<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Data tambahan orang tua/wali (PRD-002 §29.2, AC-16a-2). Satu baris per orang, berlaku untuk semua anaknya.
 * Nama, HP, tempat & tanggal lahir tetap di `persons`. Semua opsional; kosong = belum diisi.
 */
return new class extends Migration
{
    private const CHOICES = [
        'life_status' => ['HIDUP', 'MENINGGAL', 'TIDAK_DIKETAHUI'],
        'last_education' => ['TIDAK_SEKOLAH', 'PUTUS_SD', 'SD', 'SMP', 'SMA', 'D1', 'D2', 'D3', 'S1', 'S2', 'S3'],
        'occupation' => ['TIDAK_BEKERJA', 'NELAYAN', 'PETANI', 'PETERNAK', 'PNS_TNI_POLRI', 'KARYAWAN_SWASTA', 'PEDAGANG_KECIL', 'PEDAGANG_BESAR', 'WIRASWASTA', 'WIRAUSAHA', 'BURUH', 'PENSIUNAN', 'LAINNYA'],
        'income_range' => ['DI_BAWAH_500_RIBU', '500_999_RIBU', '1_2_JUTA', '2_5_JUTA', '5_20_JUTA', 'DI_ATAS_20_JUTA', 'TIDAK_BERPENGHASILAN'],
    ];

    public function up(): void
    {
        Schema::create('ac_guardian_details', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('membership_id')->unique();

            foreach (array_keys(self::CHOICES) as $column) {
                $table->string($column, 30)->nullable();
            }

            $table->timestampsTz();
            $table->foreign(['tenant_id', 'membership_id'])->references(['tenant_id', 'id'])->on('memberships')->cascadeOnDelete();
        });

        foreach (self::CHOICES as $column => $values) {
            DB::statement("ALTER TABLE ac_guardian_details ADD CONSTRAINT ac_guardian_details_{$column}_check CHECK ({$column} IN ('".implode("', '", $values)."'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ac_guardian_details');
    }
};
