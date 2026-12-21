<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Application\Fee\ManageFeeRates;
use Modules\Finance\Application\Fee\ManageFeeTypes;
use Modules\Finance\Domain\Fee\FeeKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Hapus permanen satu yayasan (docs/operations/HAPUS-YAYASAN.md). Yayasan A = YAYASAN dari seeder (akun uji, siswa,
 * tagihan, jurnal, bulan tutup buku → trigger audit & kunci periode ikut diuji). Yayasan B = CONTOH, tidak boleh tersentuh.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-05 09:00:00', BusinessClock::timezone()));
    Storage::fake('local');
    $this->seed();

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $smp = CoreFixtures::node($this->tenant, 'U3-SMP');
    $year = AcademicYear::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('is_current', true)->sole();
    $this->actingAs(DevAccounts::user('admin.yayasan'));

    $this->post(route('academic.students.store'), [
        'name' => 'Ahmad Fauzi', 'gender' => 'L', 'organization_id' => $smp->id, 'start_date' => '2026-07-13', 'entry_type' => 'BARU',
    ])->assertSessionHasNoErrors();
    $spp = app(ManageFeeTypes::class)->create($this->tenant->id, 'SPP', 'SPP', FeeKind::Monthly)->id;
    app(ManageFeeRates::class)->set($this->tenant->id, $spp, $smp->id, $year->id, null, '150000', null);
    $this->post(route('finance.invoices.generate'), [
        'organization_id' => $smp->id, 'academic_year_id' => $year->id, 'fee_type_id' => $spp, 'from' => '2026-07', 'to' => '2026-10',
    ])->assertSessionHasNoErrors();
    $this->post(route('finance.ledger-period.set'), ['start_date' => '2026-07-01', 'fiscal_start_month' => '1'])->assertSessionHasNoErrors();
    $this->artisan('finance:ledger-process')->assertSuccessful();
    $this->post(route('finance.ledger-lock.lock'), ['locked_through' => '2026-09-30'])->assertSessionHasNoErrors();

    // Yayasan B: admin.yayasan juga anggota di sana (akun dipakai bersama), plus satu akun khusus B.
    $this->other = CoreFixtures::tenant('CONTOH', 'Yayasan Contoh');
    $this->otherUnit = CoreFixtures::unit($this->other, 'CTH-U1');
    CoreFixtures::member(DevAccounts::user('admin.yayasan'), $this->other);
    $this->otherOnly = User::factory()->create();
    CoreFixtures::member($this->otherOnly, $this->other);

    // Superadmin yang juga anggota yayasan A tetap disimpan.
    $this->superadmin = User::factory()->create();
    $this->superadmin->forceFill(['is_superadmin' => true])->save();
    CoreFixtures::member($this->superadmin, $this->tenant);

    Storage::disk('local')->put("tenants/{$this->tenant->id}/core/person-photos/a.jpg", 'a');
    Storage::disk('local')->put("tenants/{$this->other->id}/core/person-photos/b.jpg", 'b');
});

afterEach(function () {
    app()->maintenanceMode()->deactivate();
});

/**
 * @return array<string, int> tabel ber-tenant_id => jumlah baris milik yayasan itu
 */
function ctpRowsOf(string $tenantId): array
{
    $tables = DB::select("SELECT c.relname AS name FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
        JOIN pg_attribute a ON a.attrelid = c.oid AND a.attname = 'tenant_id' AND NOT a.attisdropped
        WHERE n.nspname = current_schema() AND c.relkind IN ('r', 'p') ORDER BY c.relname");
    $rows = [];

    foreach ($tables as $table) {
        $count = (int) DB::table((string) $table->name)->where('tenant_id', $tenantId)->count();

        if ($count > 0) {
            $rows[(string) $table->name] = $count;
        }
    }

    return $rows;
}

test('menolak bila aplikasi tidak dalam mode pemeliharaan; mode uji & kode salah tidak menghapus apa pun', function () {
    $before = ctpRowsOf($this->tenant->id);
    expect($before)->toHaveKeys(['organizations', 'memberships', 'fn_invoices', 'fn_journals', 'audit_logs']);

    $this->artisan('educore:purge-tenant', ['tenant' => 'yayasan', '--confirm' => 'YAYASAN'])->assertFailed();

    app()->maintenanceMode()->activate([]);
    $this->artisan('educore:purge-tenant', ['tenant' => 'YAYASAN', '--dry-run' => true])
        ->expectsOutputToContain('Mode uji selesai')
        ->assertSuccessful();
    $this->artisan('educore:purge-tenant', ['tenant' => 'YAYASAN', '--confirm' => 'CONTOH'])->assertFailed();
    $this->artisan('educore:purge-tenant', ['tenant' => 'TIDAKADA', '--confirm' => 'TIDAKADA'])->assertFailed();

    expect(ctpRowsOf($this->tenant->id))->toBe($before)
        ->and(Tenant::query()->whereKey($this->tenant->id)->exists())->toBeTrue()
        ->and(Storage::disk('local')->exists("tenants/{$this->tenant->id}/core/person-photos/a.jpg"))->toBeTrue();

    // Trigger kembali menyala: audit log tetap tidak bisa dihapus.
    expect(fn () => DB::table('audit_logs')->where('tenant_id', $this->tenant->id)->delete())->toThrow(Exception::class);
});

test('menghapus semua data yayasan A, akun & orang yang hanya dipakai A, dan filenya; yayasan B utuh', function () {
    $otherBefore = ctpRowsOf($this->other->id);
    $operatorPerson = DevAccounts::user('operator.smp')->person_id;
    $studentPerson = DB::table('persons')->where('name', 'Ahmad Fauzi')->value('id');

    app()->maintenanceMode()->activate([]);
    $this->artisan('educore:purge-tenant', ['tenant' => 'YAYASAN', '--confirm' => 'YAYASAN'])
        ->expectsOutputToContain('sudah dihapus')
        ->assertSuccessful();

    expect(ctpRowsOf($this->tenant->id))->toBe([])
        ->and(Tenant::query()->whereKey($this->tenant->id)->exists())->toBeFalse()
        ->and(DB::table('persons')->where('id', $operatorPerson)->exists())->toBeFalse()
        ->and(User::query()->where('username', 'operator.smp')->exists())->toBeFalse()
        ->and(DB::table('persons')->where('id', $studentPerson)->exists())->toBeFalse()
        // Dipakai bersama / superadmin / di luar yayasan: tetap ada.
        ->and(User::query()->where('username', 'admin.yayasan')->exists())->toBeTrue()
        ->and(User::query()->whereKey($this->superadmin->id)->exists())->toBeTrue()
        ->and(User::query()->where('username', 'superadmin')->exists())->toBeTrue()
        ->and(User::query()->whereKey($this->otherOnly->id)->exists())->toBeTrue()
        ->and(ctpRowsOf($this->other->id))->toBe($otherBefore)
        ->and(Storage::disk('local')->exists("tenants/{$this->tenant->id}/core/person-photos/a.jpg"))->toBeFalse()
        ->and(Storage::disk('local')->exists("tenants/{$this->other->id}/core/person-photos/b.jpg"))->toBeTrue()
        ->and(DB::table('audit_logs')->whereNull('tenant_id')->where('action', AuditAction::TENANT_PURGED)->where('subject_id', $this->tenant->id)->exists())->toBeTrue();
});

test('yayasan baru yang kosong bisa dibuat lagi dengan kode yang sama sesudah dihapus', function () {
    app()->maintenanceMode()->activate([]);
    $this->artisan('educore:purge-tenant', ['tenant' => 'YAYASAN', '--confirm' => 'YAYASAN'])->assertSuccessful();

    $this->artisan('educore:create-tenant', ['code' => 'yayasan', 'name' => '  Yayasan   Asshiddiqiyah '])->assertSuccessful();
    $this->artisan('educore:create-tenant', ['code' => 'YAYASAN', 'name' => 'Duplikat'])->assertFailed();
    $this->artisan('educore:create-tenant', ['code' => 'KODE SALAH', 'name' => 'Yayasan X'])->assertFailed();
    $this->artisan('educore:create-tenant', ['code' => 'YX', 'name' => 'Y'])->assertFailed();

    $tenant = Tenant::query()->where('code', 'YAYASAN')->sole();

    expect($tenant->name)->toBe('Yayasan Asshiddiqiyah')
        ->and(ctpRowsOf($tenant->id))->toBe([])
        ->and(DB::table('audit_logs')->whereNull('tenant_id')->where('action', AuditAction::TENANT_CREATED)->where('subject_id', $tenant->id)->exists())->toBeTrue();
});
