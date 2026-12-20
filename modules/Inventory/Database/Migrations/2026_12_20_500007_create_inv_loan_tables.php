<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IV-5 (PRD-013 §9): peminjaman aset tetap.
 *
 * - `inv_assets`: status baru `DIPINJAM` (per unit) dan `qty_loaned` (kolektif; jumlah sedang dipinjam ≤ jumlah Baik).
 * - `inv_loans`: satu peminjaman (satu lembaga pemilik), status DIAJUKAN/DIPINJAM/SELESAI/DITOLAK/DIBATALKAN.
 * - `inv_loan_items`: barang & jumlah; kolom kembali diisi sekali (jumlah per kondisi = jumlah dipinjam).
 * Baris peminjaman & barangnya tidak pernah dihapus (trigger).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE inv_assets DROP CONSTRAINT inv_assets_status_check');
        DB::statement("ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_status_check CHECK (status IN ('AKTIF', 'DIPINJAM', 'DIBATALKAN'))");
        Schema::table('inv_assets', function (Blueprint $table): void {
            $table->integer('qty_loaned')->default(0);
        });
        DB::statement("ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_loaned_check CHECK (qty_loaned >= 0 AND qty_loaned <= qty_good AND (tracking = 'KOLEKTIF' OR qty_loaned = 0) AND (status <> 'DIPINJAM' OR tracking = 'UNIT'))");

        Schema::create('inv_loans', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->foreignUuid('borrower_id')->constrained('memberships')->restrictOnDelete();
            $table->string('borrower_kind', 10);
            $table->foreignUuid('responsible_id')->constrained('memberships')->restrictOnDelete();
            $table->string('purpose', 200);
            $table->date('loaned_on')->nullable();
            $table->date('due_on');
            $table->string('status', 12);
            $table->foreignUuid('requested_by')->nullable()->constrained('memberships')->restrictOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->foreignUuid('decided_by')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->string('reject_reason', 300)->nullable();
            $table->timestampTz('late_notified_at')->nullable();
            $table->date('finished_on')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'organization_id', 'status']);
            $table->index(['status', 'due_on']);
            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE inv_loans ADD CONSTRAINT inv_loans_status_check CHECK (status IN ('DIAJUKAN', 'DIPINJAM', 'SELESAI', 'DITOLAK', 'DIBATALKAN'))");
        DB::statement("ALTER TABLE inv_loans ADD CONSTRAINT inv_loans_kind_check CHECK (borrower_kind IN ('PEGAWAI', 'SISWA'))");
        DB::statement('ALTER TABLE inv_loans ADD CONSTRAINT inv_loans_purpose_check CHECK (char_length(btrim(purpose)) >= 5)');
        DB::statement('ALTER TABLE inv_loans ADD CONSTRAINT inv_loans_dates_check CHECK (loaned_on IS NULL OR (due_on >= loaned_on AND due_on <= loaned_on + 90))');
        DB::statement("ALTER TABLE inv_loans ADD CONSTRAINT inv_loans_loaned_check CHECK (status IN ('DIAJUKAN', 'DITOLAK', 'DIBATALKAN') OR loaned_on IS NOT NULL)");
        DB::statement("ALTER TABLE inv_loans ADD CONSTRAINT inv_loans_reject_check CHECK (status <> 'DITOLAK' OR char_length(btrim(coalesce(reject_reason, ''))) >= 5)");
        DB::statement("ALTER TABLE inv_loans ADD CONSTRAINT inv_loans_employee_check CHECK (borrower_kind <> 'PEGAWAI' OR responsible_id = borrower_id)");

        Schema::create('inv_loan_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('loan_id')->constrained('inv_loans')->restrictOnDelete();
            $table->foreignUuid('asset_id')->constrained('inv_assets')->restrictOnDelete();
            $table->integer('quantity');
            $table->date('returned_on')->nullable();
            $table->integer('returned_good')->nullable();
            $table->integer('returned_minor')->nullable();
            $table->integer('returned_major')->nullable();
            $table->string('return_note', 300)->nullable();
            $table->foreignUuid('returned_by')->nullable()->constrained('memberships')->nullOnDelete();

            $table->unique(['loan_id', 'asset_id']);
            $table->index(['asset_id', 'returned_on']);
        });

        DB::statement('ALTER TABLE inv_loan_items ADD CONSTRAINT inv_loan_items_qty_check CHECK (quantity >= 1)');
        DB::statement('ALTER TABLE inv_loan_items ADD CONSTRAINT inv_loan_items_return_check CHECK ('
            .'(returned_on IS NULL AND returned_good IS NULL AND returned_minor IS NULL AND returned_major IS NULL) OR '
            .'(returned_on IS NOT NULL AND returned_good >= 0 AND returned_minor >= 0 AND returned_major >= 0 AND returned_good + returned_minor + returned_major = quantity))');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION inv_loans_no_delete() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Catatan peminjaman tidak boleh dihapus' USING ERRCODE = 'check_violation';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER inv_loans_no_delete BEFORE DELETE ON inv_loans FOR EACH ROW EXECUTE FUNCTION inv_loans_no_delete();
            CREATE TRIGGER inv_loan_items_no_delete BEFORE DELETE ON inv_loan_items FOR EACH ROW EXECUTE FUNCTION inv_loans_no_delete();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS inv_loan_items_no_delete ON inv_loan_items; DROP TRIGGER IF EXISTS inv_loans_no_delete ON inv_loans; DROP FUNCTION IF EXISTS inv_loans_no_delete();');
        Schema::dropIfExists('inv_loan_items');
        Schema::dropIfExists('inv_loans');
        DB::statement('ALTER TABLE inv_assets DROP CONSTRAINT IF EXISTS inv_assets_loaned_check');
        Schema::table('inv_assets', function (Blueprint $table): void {
            $table->dropColumn('qty_loaned');
        });
        DB::statement('ALTER TABLE inv_assets DROP CONSTRAINT inv_assets_status_check');
        DB::statement("ALTER TABLE inv_assets ADD CONSTRAINT inv_assets_status_check CHECK (status IN ('AKTIF', 'DIBATALKAN'))");
    }
};
