<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IV-7b (PRD-013 §11.1, OD-IV-36): lampiran pengajuan penghapusan, 0–3 file (foto JPG/PNG/WebP disimpan ulang JPEG
 * tanpa EXIF, atau PDF), disk privat. Tidak pernah dihapus (trigger).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_writeoff_files', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('writeoff_id')->constrained('inv_writeoffs')->restrictOnDelete();
            $table->string('path', 255);
            $table->string('mime', 30);
            $table->string('name', 150);
            $table->integer('size_bytes');
            $table->smallInteger('position');
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['writeoff_id', 'position']);
        });

        DB::statement('ALTER TABLE inv_writeoff_files ADD CONSTRAINT inv_writeoff_files_position_check CHECK (position BETWEEN 1 AND 3)');
        DB::unprepared('CREATE TRIGGER inv_writeoff_files_no_delete BEFORE DELETE ON inv_writeoff_files FOR EACH ROW EXECUTE FUNCTION inv_writeoff_no_delete();');
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS inv_writeoff_files_no_delete ON inv_writeoff_files;');
        Schema::dropIfExists('inv_writeoff_files');
    }
};
