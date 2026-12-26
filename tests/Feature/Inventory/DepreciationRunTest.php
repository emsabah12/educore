<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Application\Authorization\FinanceAccess;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Category\ManageCategories;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Proses penyusutan bulanan IV-14b (PRD-013 §18.4–18.7). Barang MTs diterima 10 Des 2026: laptop Rp7.200.000 (Komputer
 * 4 th → Rp150.000/bulan), proyektor Rp8.000.000 (Elektronik 4 th → Rp166.666), 40 kursi @Rp350.000 (Furnitur 8 th →
 * Rp3.645/kursi), mouse tanpa nilai. Pembukuan mulai 1 Jan 2027; hari ini 5 Feb 2027.
 */

const IVV_JANUARY = 150000 + 166666 + 3645 * 40;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 09:00:00', BusinessClock::timezone()));
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $unit1 = CoreFixtures::node($this->tenant, 'PONPES-U1');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    app(ManageCategories::class)->fillDefaults($this->tenant->id);
    $category = fn (string $code): string => (string) Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');

    $locations = app(ManageLocations::class);
    $building = $locations->create($this->tenant->id, $unit1->id, null, LocationLevel::Building, 'GA', 'Gedung A', null);
    $room = $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Room, 'LAB', 'Lab Komputer', RoomType::Lab);

    $this->admin = DevAccounts::user('admin.yayasan');
    $this->actingAs($this->admin);
    $this->post(route('inventory.receipts.store'), [
        'organization_id' => $this->mts->id, 'location_id' => $room->id, 'received_on' => '2026-12-10', 'source' => 'HIBAH',
        'lines' => [
            ['category_id' => $category('KOM'), 'name' => 'Laptop guru', 'tracking' => 'UNIT', 'quantity' => '1', 'unit_value' => '7200000'],
            ['category_id' => $category('ELK'), 'name' => 'Proyektor', 'tracking' => 'UNIT', 'quantity' => '1', 'unit_value' => '8000000'],
            ['category_id' => $category('FUR'), 'name' => 'Kursi siswa', 'tracking' => 'KOLEKTIF', 'quantity' => '40', 'unit_value' => '350000'],
            ['category_id' => $category('KOM'), 'name' => 'Mouse lama', 'tracking' => 'UNIT', 'quantity' => '1'],
        ],
    ])->assertSessionHasNoErrors();
    $this->asset = fn (string $name): Asset => Asset::query()->withoutGlobalScope('tenant')->where('name', $name)->firstOrFail();

    $this->travelTo(CarbonImmutable::parse('2027-02-05 09:00:00', BusinessClock::timezone()));
});

function ivvActivate(mixed $test, string $start = '2027-01-01'): void
{
    $test->post(route('finance.ledger-period.set'), ['start_date' => $start, 'fiscal_start_month' => '1'])->assertSessionHasNoErrors();
    $test->post(route('finance.ledger-rebuild'))->assertSessionHasNoErrors();

    for ($i = 0; $i < 20 && DB::table('fn_ledger_settings')->whereNotNull('rebuild_version')->exists(); $i++) {
        $test->post(route('finance.ledger-rebuild'))->assertSessionHasNoErrors();
    }
}

function ivvAccount(string $code): string
{
    return (string) DB::table('fn_ledger_accounts')->where('code', $code)->value('id');
}

/** @return array<string, array{debit: int, credit: int}> kode akun → jumlah */
function ivvJournal(string $date): array
{
    $journal = DB::table('fn_journals')->where('source', 'ASET')->where('journal_date', $date)->where('status', 'SAH')->first();
    expect($journal)->not->toBeNull();
    $lines = [];

    foreach (DB::table('fn_journal_lines as l')->join('fn_ledger_accounts as a', 'a.id', '=', 'l.account_id')->where('l.journal_id', $journal->id)->orderBy('l.line_no')->get(['a.code', 'l.debit', 'l.credit']) as $line) {
        $lines[$line->code] = ['debit' => ($lines[$line->code]['debit'] ?? 0) + (int) $line->debit, 'credit' => ($lines[$line->code]['credit'] ?? 0) + (int) $line->credit];
    }

    return $lines;
}

function ivvBook(mixed $test, Asset $asset): mixed
{
    return $test->get(route('inventory.assets.show', ['asset' => $asset->id]))->assertOk();
}

test('IV14-4: pratinjau & proses Januari → jurnal MTs Dr 5-1700 / Cr 1-2900 bertanggal 31 Jan, sumber ASET; kartu Beranda hilang', function () {
    $this->get(route('inventory.depreciation.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/depreciation')->where('canProcess', true)->where('preview', null)->where('schedule.active', false));

    ivvActivate($this);
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards) => (collect($cards)->firstWhere('key', 'inventory.depreciation_due')['value'] ?? 0) === 1));
    $this->get(route('inventory.depreciation.index'))->assertInertia(fn (Assert $page) => $page
        ->where('canProcess', true)->where('schedule.next', '2027-01')->where('schedule.due', 1)
        ->where('preview.month', '2027-01')->where('preview.total', IVV_JANUARY)
        ->where('preview.warnings', fn ($warnings) => collect($warnings)->contains('1 aset tanpa nilai perolehan tidak disusutkan.'))
        ->where('preview.journals.0.organization', $this->mts->name)
        // Saldo awal 1 Jan: belum ada penyusutan sebelum Januari; cek kecocokan: aset belum dibukukan.
        ->where('opening.0.cost', 7200000 + 8000000 + 14000000)->where('opening.0.accumulated', 0)
        ->where('reconciliation.rows.0.cost_difference', 7200000 + 8000000 + 14000000));

    $this->post(route('inventory.depreciation.process'), ['month' => '2027-01'])->assertSessionHasNoErrors();

    $journal = ivvJournal('2027-01-31');
    expect($journal)->toBe(['5-1700' => ['debit' => IVV_JANUARY, 'credit' => 0], '1-2900' => ['debit' => 0, 'credit' => IVV_JANUARY]])
        ->and(DB::table('fn_journals')->where('source', 'ASET')->value('organization_id'))->toBe($this->mts->id)
        ->and(DB::table('fn_journals')->where('source', 'ASET')->value('description'))->toBe('Penyusutan aset Januari 2027')
        ->and(DB::table('inv_depreciation_lines')->count())->toBe(3)
        ->and(DB::table('audit_logs')->where('action', InventoryAuditAction::DEPRECIATION_PROCESSED)->count())->toBe(1);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards) => collect($cards)->firstWhere('key', 'inventory.depreciation_due') === null));
    $this->get(route('finance.journals.index', ['sumber' => 'ASET']))->assertOk();
    // Jurnal ASET tampil di Pembukuan dengan tautan ke halaman Penyusutan, tanpa tombol batal di Keuangan.
    $this->get(route('finance.journals.show', ['journal' => DB::table('fn_journals')->where('source', 'ASET')->value('id')]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('source_url', '/sarpras/penyusutan')->where('canVoid', false));
    $this->get(route('inventory.depreciation.index'))->assertInertia(fn (Assert $page) => $page
        ->where('preview', null)->where('runs.0.status', 'DIPROSES')->where('runs.0.depreciation_total', IVV_JANUARY)->where('runs.0.can_void', true)
        ->where('reconciliation.rows.0.accumulated', IVV_JANUARY)->where('reconciliation.rows.0.accumulated_difference', 0));

    // Nilai buku: Januari dibekukan; detail aset menandai bulan yang sudah dijurnal.
    ivvBook($this, ($this->asset)('Laptop guru'))->assertInertia(fn (Assert $page) => $page
        ->where('bookValue.book', 7050000)->where('bookValue.processed_through', '2027-01')
        ->where('bookValue.history', [['month' => '2027-01', 'amount' => 150000, 'processed' => true]]));

    // Ringkasan & dashboard memuat nilai buku.
    $this->get(route('inventory.reports.summary'))->assertInertia(fn (Assert $page) => $page
        ->where('summary.totals.book', 29200000 - IVV_JANUARY)
        ->where('summary.groups.kategori', fn ($rows) => collect($rows)->firstWhere('label', 'Komputer')['book'] === 7050000));
    $this->get(route('inventory.dashboard'))->assertInertia(fn (Assert $page) => $page->where('dashboard.totals.book', 29200000 - IVV_JANUARY));
});

test('IV14-5: Maret sebelum Februari ditolak; bulan yang sudah diproses ditolak; bulan berjalan ditolak', function () {
    ivvActivate($this);
    $this->travelTo(CarbonImmutable::parse('2027-04-05 09:00:00', BusinessClock::timezone()));

    $this->post(route('inventory.depreciation.process'), ['month' => '2027-02'])->assertSessionHasErrors(['form' => 'Bulan yang bisa diproses sekarang hanya Januari 2027 (berurutan, satu kali per bulan).']);
    $this->post(route('inventory.depreciation.process'), ['month' => '2027-01'])->assertSessionHasNoErrors();
    $this->post(route('inventory.depreciation.process'), ['month' => '2027-01'])->assertSessionHasErrors('form');
    $this->post(route('inventory.depreciation.process'), ['month' => '2027-03'])->assertSessionHasErrors('form');
    $this->post(route('inventory.depreciation.process'), ['month' => '2027-02'])->assertSessionHasNoErrors();
    $this->post(route('inventory.depreciation.process'), ['month' => '2027-03'])->assertSessionHasNoErrors();
    $this->post(route('inventory.depreciation.process'), ['month' => '2027-04'])->assertSessionHasErrors('form');

    expect(DB::table('inv_depreciation_runs')->where('status', 'DIPROSES')->count())->toBe(3)
        ->and(DB::table('fn_journals')->where('source', 'ASET')->count())->toBe(3);
    ivvBook($this, ($this->asset)('Laptop guru'))->assertInertia(fn (Assert $page) => $page->where('bookValue.accumulated', 450000));
});

test('IV14-6: batalkan Januari ditolak saat periode dikunci; sesudah dibuka → jurnal BATAL, nilai buku kembali, bisa diproses ulang', function () {
    ivvActivate($this);
    $this->post(route('inventory.depreciation.process'), ['month' => '2027-01'])->assertSessionHasNoErrors();
    $run = (string) DB::table('inv_depreciation_runs')->value('id');

    $this->post(route('inventory.depreciation.void', ['run' => $run]), ['reason' => 'x'])->assertSessionHasErrorsIn('void', ['reason']);
    $this->post(route('finance.ledger-lock.lock'), ['locked_through' => '2027-01-31'])->assertSessionHasNoErrors();
    $this->get(route('inventory.depreciation.index'))->assertOk();
    $this->post(route('inventory.depreciation.void', ['run' => $run]), ['reason' => 'Masa manfaat salah'])->assertSessionHasErrorsIn('void', ['form']);
    expect(DB::table('inv_depreciation_runs')->value('status'))->toBe('DIPROSES');

    $this->post(route('finance.ledger-lock.unlock'), ['reason' => 'Koreksi penyusutan Januari'])->assertSessionHasNoErrors();
    $this->post(route('inventory.depreciation.void', ['run' => $run]), ['reason' => 'Masa manfaat salah'])->assertSessionHasNoErrors();

    expect(DB::table('inv_depreciation_runs')->value('status'))->toBe('DIBATALKAN')
        ->and(DB::table('fn_journals')->where('source', 'ASET')->value('status'))->toBe('BATAL')
        ->and(DB::table('inv_depreciation_lines')->count())->toBe(0)
        ->and(DB::table('audit_logs')->where('action', InventoryAuditAction::DEPRECIATION_VOIDED)->count())->toBe(1);
    ivvBook($this, ($this->asset)('Laptop guru'))->assertInertia(fn (Assert $page) => $page->where('bookValue.processed_through', null)->where('bookValue.book', 7050000));

    // Masa manfaat laptop diubah lalu diproses ulang: jurnal baru dengan pengaturan baru.
    $this->post(route('inventory.assets.depreciation', ['asset' => ($this->asset)('Laptop guru')->id]), ['life_years' => '3'])->assertSessionHasNoErrors();
    $this->post(route('inventory.depreciation.process'), ['month' => '2027-01'])->assertSessionHasNoErrors();
    expect(ivvJournal('2027-01-31')['5-1700']['debit'])->toBe(200000 + 166666 + 3645 * 40);
});

test('IV14-7 & IV14-3: laptop & 3 kursi dihapuskan 15 Mar → jurnal Maret memuat penghapusan; April menyusutkan 37 kursi', function () {
    ivvActivate($this);
    $laptop = ($this->asset)('Laptop guru');
    $chairs = ($this->asset)('Kursi siswa');
    $writeoff = (string) Str::uuid7();
    DB::table('inv_writeoffs')->insert([
        'id' => $writeoff, 'tenant_id' => $this->tenant->id, 'organization_id' => $this->mts->id, 'number' => 'PH-2027-0001', 'reason' => 'RUSAK_BERAT',
        'explanation' => 'Rusak berat.', 'method' => 'DIMUSNAHKAN', 'total_value' => 7200000 + 1050000, 'status' => 'DISETUJUI',
        'decided_at' => CarbonImmutable::parse('2027-03-15 10:00:00', BusinessClock::timezone()), 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('inv_writeoff_items')->insert([
        ['id' => (string) Str::uuid7(), 'writeoff_id' => $writeoff, 'asset_id' => $laptop->id, 'qty_good' => 1, 'qty_minor' => 0, 'qty_major' => 0, 'unit_value' => 7200000],
        ['id' => (string) Str::uuid7(), 'writeoff_id' => $writeoff, 'asset_id' => $chairs->id, 'qty_good' => 3, 'qty_minor' => 0, 'qty_major' => 0, 'unit_value' => 350000],
    ]);
    DB::table('inv_assets')->where('id', $laptop->id)->update(['status' => 'DIHAPUSKAN']);
    DB::table('inv_assets')->where('id', $chairs->id)->update(['qty_good' => 37]);

    $this->travelTo(CarbonImmutable::parse('2027-05-05 09:00:00', BusinessClock::timezone()));
    foreach (['2027-01', '2027-02', '2027-03'] as $month) {
        $this->post(route('inventory.depreciation.process'), ['month' => $month])->assertSessionHasNoErrors();
    }

    // Februari: laptop & 40 kursi masih dimiliki penuh.
    expect(ivvJournal('2027-02-28')['5-1700']['debit'])->toBe(IVV_JANUARY);

    $march = ivvJournal('2027-03-31');
    $chairAccumulated = 3645 * 3 * 3;
    expect($march['5-1700']['debit'])->toBe(IVV_JANUARY)
        ->and($march['1-2900'])->toBe(['debit' => 450000 + $chairAccumulated, 'credit' => IVV_JANUARY])
        ->and($march['5-1800']['debit'])->toBe(6750000 + 1050000 - $chairAccumulated)
        ->and($march['1-2200']['credit'])->toBe(7200000 + 1050000)
        ->and(DB::table('fn_journals')->where('journal_date', '2027-03-31')->value('description'))->toBe('Penyusutan & penghapusan aset Maret 2027');

    $this->get(route('inventory.depreciation.index'))->assertInertia(fn (Assert $page) => $page
        ->where('preview.month', '2027-04')->where('preview.total', 166666 + 3645 * 37)->where('preview.disposals', []));
    $this->post(route('inventory.depreciation.process'), ['month' => '2027-04'])->assertSessionHasNoErrors();
    expect((int) DB::table('inv_depreciation_lines')->where('asset_id', $chairs->id)->where('month', '2027-04-01')->value('quantity'))->toBe(37);
    ivvBook($this, ($this->asset)('Kursi siswa'))->assertInertia(fn (Assert $page) => $page->where('bookValue.accumulated', 3645 * 4 * 37));
});

test('bulan sebelum tanggal mulai pembukuan dihitung tetapi tidak dijurnal; saldo awal memuat akumulasinya', function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-05 09:00:00', BusinessClock::timezone()));
    ivvActivate($this, '2027-02-01');

    $this->get(route('inventory.depreciation.index'))->assertInertia(fn (Assert $page) => $page
        ->where('schedule.next', '2027-02')->where('preview.total', IVV_JANUARY)
        ->where('opening.0.accumulated', IVV_JANUARY)->where('opening.0.book', 29200000 - IVV_JANUARY));
    $this->post(route('inventory.depreciation.process'), ['month' => '2027-02'])->assertSessionHasNoErrors();

    expect(ivvJournal('2027-02-28')['5-1700']['debit'])->toBe(IVV_JANUARY);
    ivvBook($this, ($this->asset)('Laptop guru'))->assertInertia(fn (Assert $page) => $page->where('bookValue.accumulated', 300000));
    // Saldo awal tetap memakai keadaan terproses walau pengaturan diubah sesudahnya.
    $this->post(route('inventory.assets.depreciation', ['asset' => ($this->asset)('Laptop guru')->id]), ['life_years' => '3'])->assertSessionHasNoErrors();
    $this->get(route('inventory.depreciation.index'))->assertInertia(fn (Assert $page) => $page->where('opening.0.accumulated', IVV_JANUARY));
});

test('IV14-10: Admin Sarpras & Bendahara tidak bisa memproses (403); kepala melihat halaman tanpa angka yayasan', function () {
    ivvActivate($this);
    $officer = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($officer, $this->tenant), $this->mts), InventoryAccess::ROLE_ADMIN_SARPRAS);
    $treasurer = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($treasurer, $this->tenant), $this->mts), FinanceAccess::ROLE_BENDAHARA);

    foreach ([$officer, $treasurer] as $user) {
        $this->flushSession();
        $this->actingAs($user);
        $this->post(route('inventory.depreciation.process'), ['month' => '2027-01'])->assertForbidden();
    }

    $this->get(route('inventory.depreciation.index'))->assertForbidden();

    $this->flushSession();
    $this->actingAs($this->admin);
    $this->post(route('inventory.depreciation.process'), ['month' => '2027-01'])->assertSessionHasNoErrors();
    $run = (string) DB::table('inv_depreciation_runs')->value('id');

    $this->flushSession();
    $this->actingAs(DevAccounts::user('kepala.unit1'));
    $this->get(route('inventory.depreciation.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('canProcess', false)->where('opening', null)->where('reconciliation', null)
        ->where('runs.0.depreciation_total', null)->where('runs.0.journals', [])->where('runs.0.can_void', false));
    $this->post(route('inventory.depreciation.void', ['run' => $run]), ['reason' => 'Coba batalkan'])->assertForbidden();
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards) => collect($cards)->firstWhere('key', 'inventory.depreciation_due') === null));
});
