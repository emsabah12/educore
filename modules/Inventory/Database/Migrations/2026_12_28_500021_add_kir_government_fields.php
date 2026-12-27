<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IV-17a (PRD-013 §21.2–§21.3, OD-IV-74/75): sumber dana per yayasan, ukuran/bahan/sumber dana di aset & penerimaan,
 * dan identitas cetak (kepala kartu & penanda tangan) per lembaga untuk KIR format pemerintah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_fund_sources', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('code', 20);
            $table->string('name', 60);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
        });

        DB::statement('CREATE UNIQUE INDEX inv_fund_sources_code_unique ON inv_fund_sources (tenant_id, upper(code))');
        DB::statement('CREATE UNIQUE INDEX inv_fund_sources_name_unique ON inv_fund_sources (tenant_id, lower(name))');
        DB::statement("ALTER TABLE inv_fund_sources ADD CONSTRAINT inv_fund_sources_code_format_check CHECK (code ~ '^[A-Z0-9-]{1,20}$')");
        DB::statement("ALTER TABLE inv_fund_sources ADD CONSTRAINT inv_fund_sources_name_not_blank_check CHECK (btrim(name) <> '')");

        Schema::table('inv_assets', function (Blueprint $table) {
            $table->string('size', 50)->nullable();
            $table->string('material', 50)->nullable();
            $table->uuid('fund_source_id')->nullable();

            $table->index(['tenant_id', 'fund_source_id']);
            $table->foreign(['tenant_id', 'fund_source_id'])->references(['tenant_id', 'id'])->on('inv_fund_sources')->restrictOnDelete();
        });

        Schema::table('inv_receipts', function (Blueprint $table) {
            $table->uuid('fund_source_id')->nullable();

            $table->foreign(['tenant_id', 'fund_source_id'])->references(['tenant_id', 'id'])->on('inv_fund_sources')->restrictOnDelete();
        });

        Schema::create('inv_print_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->string('title', 100)->nullable();
            $table->jsonb('header_lines')->default('[]');
            $table->string('location_code', 40)->nullable();
            $table->string('city', 60)->nullable();
            $table->string('left_title', 60)->nullable();
            $table->string('left_name', 100)->nullable();
            $table->string('left_number', 30)->nullable();
            $table->string('right_title', 60)->nullable();
            $table->string('right_name', 100)->nullable();
            $table->string('right_number', 30)->nullable();
            $table->string('footer_note', 300)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'organization_id']);
            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE inv_print_profiles ADD CONSTRAINT inv_print_profiles_header_lines_array_check CHECK (jsonb_typeof(header_lines) = 'array' AND jsonb_array_length(header_lines) <= 7)");
    }

    public function down(): void
    {
        Schema::dropIfExists('inv_print_profiles');

        Schema::table('inv_receipts', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'fund_source_id']);
            $table->dropColumn('fund_source_id');
        });

        Schema::table('inv_assets', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'fund_source_id']);
            $table->dropIndex(['tenant_id', 'fund_source_id']);
            $table->dropColumn(['size', 'material', 'fund_source_id']);
        });

        Schema::dropIfExists('inv_fund_sources');
    }
};
