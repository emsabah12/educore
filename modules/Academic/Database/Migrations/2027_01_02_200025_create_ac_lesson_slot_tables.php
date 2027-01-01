<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paket jam pelajaran & slotnya (PRD-002 §27.3, AC-14a).
 *
 * - `ac_lesson_slot_sets`: paket per lembaga, mis. "Reguler" dan "Ramadan"; paling banyak satu paket reguler.
 * - `ac_lesson_slots`: jam ke-1, ke-2, … per hari. Istirahat tidak disimpan: terbaca sebagai jeda antar-slot.
 *   Slot sehari tidak beririsan dan nomornya urut menurut jam (dijaga service).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ac_lesson_slot_sets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('organization_id');
            $table->string('name', 60);
            $table->boolean('is_regular')->default(false);
            $table->timestamps();

            // Target foreign key gabungan dari slot.
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'organization_id']);
            $table->foreign(['tenant_id', 'organization_id'])->references(['tenant_id', 'id'])->on('organizations')->restrictOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX ac_lesson_slot_sets_name_unique ON ac_lesson_slot_sets (organization_id, lower(name))');
        DB::statement('CREATE UNIQUE INDEX ac_lesson_slot_sets_regular_unique ON ac_lesson_slot_sets (organization_id) WHERE is_regular');

        Schema::create('ac_lesson_slots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('slot_set_id');
            $table->unsignedSmallInteger('day_of_week');
            $table->unsignedSmallInteger('slot_no');
            $table->time('start_time');
            $table->time('end_time');

            $table->unique(['slot_set_id', 'day_of_week', 'slot_no']);
            $table->foreign(['tenant_id', 'slot_set_id'])->references(['tenant_id', 'id'])->on('ac_lesson_slot_sets')->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE ac_lesson_slots ADD CONSTRAINT ac_lesson_slots_day_check CHECK (day_of_week BETWEEN 1 AND 7)');
        DB::statement('ALTER TABLE ac_lesson_slots ADD CONSTRAINT ac_lesson_slots_no_check CHECK (slot_no BETWEEN 1 AND 20)');
        DB::statement('ALTER TABLE ac_lesson_slots ADD CONSTRAINT ac_lesson_slots_time_check CHECK (end_time > start_time)');
    }

    public function down(): void
    {
        Schema::dropIfExists('ac_lesson_slots');
        Schema::dropIfExists('ac_lesson_slot_sets');
    }
};
