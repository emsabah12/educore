<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lingkup tagihan (PRD-003 §25.4, FN-10b, OD-FN-25): sekolah/kelas dan asrama/gedung/kamar santri pada tanggal
 * acuan tagihan, direkam saat tagihan terbit sehingga laporan lama tidak berubah walau santri pindah.
 *
 * - `fn_invoice_scopes`: nol atau lebih baris per tagihan. SEKOLAH = pendaftaran santri di lembaga lain (formal &
 *   nonformal) + kelasnya; ASRAMA = tempat tinggalnya. Id disalin beserta nama saat itu (nama kelas, asrama, gedung,
 *   kamar), sehingga Finance tidak perlu membaca tabel Akademik/Asrama untuk menampilkan atau menyaring.
 * - `fn_invoices.scopes_recorded_at`: kapan lingkupnya direkam; tagihan lama (null) diisi sekali lewat
 *   `php artisan finance:record-invoice-scopes`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fn_invoice_scopes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('invoice_id');
            $table->string('kind', 10);
            // SEKOLAH: lembaga sekolahnya; ASRAMA: lembaga pemilik asrama.
            $table->uuid('organization_id');
            $table->uuid('class_id')->nullable();
            $table->string('class_name', 100)->nullable();
            $table->uuid('dormitory_id')->nullable();
            $table->string('dormitory_name', 100)->nullable();
            $table->uuid('building_id')->nullable();
            $table->string('building_name', 100)->nullable();
            $table->uuid('room_id')->nullable();
            $table->string('room_name', 140)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('invoice_id');
            $table->index(['tenant_id', 'kind', 'organization_id']);
            $table->index(['tenant_id', 'dormitory_id']);

            $table->foreign('invoice_id')->references('id')->on('fn_invoices')->restrictOnDelete();
            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE fn_invoice_scopes ADD CONSTRAINT fn_invoice_scopes_kind_check CHECK (
                (kind = 'SEKOLAH' AND dormitory_id IS NULL AND building_id IS NULL AND room_id IS NULL)
                OR (kind = 'ASRAMA' AND class_id IS NULL AND class_name IS NULL
                    AND dormitory_id IS NOT NULL AND dormitory_name IS NOT NULL
                    AND building_id IS NOT NULL AND building_name IS NOT NULL
                    AND room_id IS NOT NULL AND room_name IS NOT NULL)
            )
        SQL);

        Schema::table('fn_invoices', function (Blueprint $table) {
            $table->timestamp('scopes_recorded_at')->nullable();
        });

        // Tagihan yang lingkupnya belum direkam (diisi perintah sekali jalan).
        DB::statement('CREATE INDEX fn_invoices_scopes_pending_index ON fn_invoices (tenant_id, id) WHERE scopes_recorded_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS fn_invoices_scopes_pending_index');

        Schema::table('fn_invoices', function (Blueprint $table) {
            $table->dropColumn('scopes_recorded_at');
        });

        Schema::dropIfExists('fn_invoice_scopes');
    }
};
