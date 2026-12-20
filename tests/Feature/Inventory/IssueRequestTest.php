<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Category\ManageCategories;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use Modules\Inventory\Domain\Stock\StockIssue;
use Modules\Inventory\Domain\Stock\Supply;
use Modules\Inventory\Domain\Stock\SupplyRequest;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Barang keluar & permintaan barang IV-4b (PRD-013 §8.4–§8.5). Hari ini 20 Des 2026. Gudang ATK (pohon Unit 1)
 * berisi 20 rim HVS + 5 box spidol milik MTs Unit 1. Pegawai: Rina (guru MTs Unit 1), Dodi (guru SMK Unit 3).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 09:00:00', BusinessClock::timezone()));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $unit1 = CoreFixtures::node($this->tenant, 'PONPES-U1');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    $this->smk = CoreFixtures::node($this->tenant, 'U3-SMK');
    app(ManageCategories::class)->fillDefaults($this->tenant->id);
    $atk = Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', 'ATK')->firstOrFail();

    $locations = app(ManageLocations::class);
    $building = $locations->create($this->tenant->id, $unit1->id, null, LocationLevel::Building, 'GA', 'Gedung A', null);
    $this->warehouse = $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Room, 'GDG', 'Gudang ATK', RoomType::Warehouse);
    $this->classroom = $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Room, '8A', 'Kelas 8A', RoomType::Classroom);

    $this->admin = DevAccounts::user('admin.yayasan');
    $this->actingAs($this->admin);

    $this->post(route('inventory.supplies.store'), ['category_id' => $atk->id, 'name' => 'Kertas HVS A4', 'unit' => 'rim'])->assertSessionHasNoErrors();
    $this->post(route('inventory.supplies.store'), ['category_id' => $atk->id, 'name' => 'Spidol papan', 'unit' => 'box'])->assertSessionHasNoErrors();
    $this->paper = Supply::query()->withoutGlobalScope('tenant')->where('name', 'Kertas HVS A4')->firstOrFail();
    $this->marker = Supply::query()->withoutGlobalScope('tenant')->where('name', 'Spidol papan')->firstOrFail();

    $this->post(route('inventory.receipts.store-supplies'), [
        'organization_id' => $this->mts->id, 'location_id' => $this->warehouse->id, 'received_on' => '2026-12-18',
        'source' => 'PEMBELIAN', 'document_number' => 'INV/ATK/0091', 'supplier' => 'Toko Sinar',
        'lines' => [['supply_id' => $this->paper->id, 'quantity' => '20'], ['supply_id' => $this->marker->id, 'quantity' => '5']],
    ])->assertSessionHasNoErrors();

    $this->rina = ivkEmployee($this, 'Rina Kartika', $this->mts->id);
    $this->dodi = ivkEmployee($this, 'Dodi Saputra', $this->smk->id);
});

/**
 * Pegawai aktif + akun login; mengembalikan [user, membershipId].
 *
 * @return array{0: User, 1: string}
 */
function ivkEmployee(mixed $test, string $name, string $organizationId): array
{
    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $test->tenant->id)->where('code', $code)->value('id');
    $membership = app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $test->tenant->id, membershipId: null, name: $name, gender: Gender::Female, birthPlace: null, birthDate: null, phone: null,
        address: null, employeeNumber: null, nuptk: null, educationLevel: null, educationMajor: null,
        employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'), classificationId: null, startDate: '2020-07-01',
        organizationId: $organizationId, positionId: $catalog(CatalogKind::Position, 'GURU'),
    ))->membership_id;

    return [User::factory()->create(['person_id' => DB::table('memberships')->where('id', $membership)->value('person_id')]), $membership];
}

function ivkActAs(mixed $test, User $user): void
{
    $test->flushSession();
    $test->actingAs($user);
}

function ivkBalance(mixed $test, Supply $supply): int
{
    return (int) DB::table('inv_stock_balances')->where('location_id', $test->warehouse->id)->where('supply_id', $supply->id)->value('quantity');
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function ivkIssue(mixed $test, array $overrides = []): array
{
    return array_merge([
        'organization_id' => $test->mts->id,
        'location_id' => $test->warehouse->id,
        'issued_on' => '2026-12-20',
        'recipient_id' => '',
        'recipient_name' => 'Panitia Class Meeting',
        'purpose' => 'Lomba poster class meeting',
        'lines' => [['supply_id' => $test->paper->id, 'quantity' => '15']],
    ], $overrides);
}

test('barang keluar: catat ke pegawai/nama bebas → saldo, kartu stok, detail, audit; batalkan → stok kembali', function () {
    $this->post(route('inventory.issues.store'), ivkIssue($this, ['recipient_id' => $this->rina[1], 'recipient_name' => '', 'lines' => [
        ['supply_id' => $this->paper->id, 'quantity' => '3'],
        ['supply_id' => $this->marker->id, 'quantity' => '1'],
    ]]))->assertRedirect()->assertSessionHasNoErrors();

    $issue = StockIssue::query()->withoutGlobalScope('tenant')->firstOrFail();
    expect(ivkBalance($this, $this->paper))->toBe(17)
        ->and(ivkBalance($this, $this->marker))->toBe(4)
        ->and($issue->recipient_id)->toBe($this->rina[1])
        ->and(DB::table('inv_stock_movements')->where('issue_id', $issue->id)->where('type', 'KELUAR')->count())->toBe(2)
        ->and(DB::table('audit_logs')->where('action', InventoryAuditAction::STOCK_ISSUED)->count())->toBe(1);

    $this->get(route('inventory.issues.show', ['issue' => $issue->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/issues/show')
        ->where('issue.recipient', 'Rina Kartika')
        ->where('issue.recipient_is_employee', true)
        ->has('lines', 2)
        ->where('lines.0.supply', 'Kertas HVS A4')
        ->where('lines.0.quantity', 3)
        ->where('canManage', true));
    $this->get(route('inventory.stock.index'))->assertInertia(fn (Assert $page) => $page
        ->where('issues.rows.0.recipient', 'Rina Kartika')
        ->where('issues.rows.0.lines', 2)
        ->where('issues.rows.0.voided', false));

    $this->post(route('inventory.issues.void', ['issue' => $issue->id]), ['reason' => 'x'])->assertSessionHasErrorsIn("void-{$issue->id}", ['reason']);
    $this->post(route('inventory.issues.void', ['issue' => $issue->id]), ['reason' => 'Salah catat jumlah'])->assertSessionHasNoErrors();
    expect($issue->fresh()->isVoided())->toBeTrue()
        ->and(ivkBalance($this, $this->paper))->toBe(20)
        ->and(ivkBalance($this, $this->marker))->toBe(5)
        ->and(DB::table('inv_stock_movements')->where('issue_id', $issue->id)->where('type', 'BATAL_KELUAR')->count())->toBe(2);

    // Dua kali batal ditolak.
    $this->post(route('inventory.issues.void', ['issue' => $issue->id]), ['reason' => 'Ulang batal lagi'])->assertSessionHasErrorsIn("void-{$issue->id}", ['reason']);
    expect(ivkBalance($this, $this->paper))->toBe(20);
});

test('IV4-3 & IV4-4: keluar melebihi saldo ditolak; keluar kedua 15 rim dari sisa 5 ditolak; validasi form', function () {
    $this->post(route('inventory.issues.store'), ivkIssue($this, ['lines' => [['supply_id' => $this->paper->id, 'quantity' => '25']]]))
        ->assertSessionHasErrorsIn('issue', ['lines.0.quantity']);
    expect(ivkBalance($this, $this->paper))->toBe(20)->and(StockIssue::query()->withoutGlobalScope('tenant')->count())->toBe(0);

    // IV4-4: saldo dikunci per baris (SELECT … FOR UPDATE); keluaran berurutan kedua mendapati sisa 5 → ditolak.
    $this->post(route('inventory.issues.store'), ivkIssue($this))->assertSessionHasNoErrors();
    $this->post(route('inventory.issues.store'), ivkIssue($this))->assertSessionHasErrorsIn('issue', ['lines.0.quantity']);
    expect(ivkBalance($this, $this->paper))->toBe(5)->and(StockIssue::query()->withoutGlobalScope('tenant')->count())->toBe(1);

    // Semua-atau-tidak: baris kedua gagal → baris pertama ikut batal.
    $this->post(route('inventory.issues.store'), ivkIssue($this, ['lines' => [
        ['supply_id' => $this->marker->id, 'quantity' => '2'],
        ['supply_id' => $this->paper->id, 'quantity' => '6'],
    ]]))->assertSessionHasErrorsIn('issue');
    expect(ivkBalance($this, $this->marker))->toBe(5);

    $this->post(route('inventory.issues.store'), ivkIssue($this, ['purpose' => 'abc']))->assertSessionHasErrorsIn('issue', ['purpose']);
    $this->post(route('inventory.issues.store'), ivkIssue($this, ['issued_on' => '2026-12-21']))->assertSessionHasErrorsIn('issue', ['issued_on']);
    $this->post(route('inventory.issues.store'), ivkIssue($this, ['issued_on' => '2026-11-01']))->assertSessionHasErrorsIn('issue', ['issued_on']);
    $this->post(route('inventory.issues.store'), ivkIssue($this, ['recipient_name' => '']))->assertSessionHasErrorsIn('issue', ['recipient_name']);
    $this->post(route('inventory.issues.store'), ivkIssue($this, ['location_id' => $this->classroom->id]))->assertSessionHasErrorsIn('issue', ['location_id']);
    $this->post(route('inventory.issues.store'), ivkIssue($this, ['lines' => [
        ['supply_id' => $this->marker->id, 'quantity' => '1'],
        ['supply_id' => $this->marker->id, 'quantity' => '1'],
    ]]))->assertSessionHasErrorsIn('issue');
    expect(ivkBalance($this, $this->marker))->toBe(5);

    // Lembaga yang tidak dikelola & akun tanpa izin kelola.
    ivkActAs($this, DevAccounts::user('kepala.unit1'));
    $this->post(route('inventory.issues.store'), ivkIssue($this))->assertSessionHasErrorsIn('issue', ['organization_id']);
    $this->get(route('inventory.issues.create'))->assertForbidden();
    $this->get(route('inventory.issues.recipients', ['q' => 'Rina']))->assertForbidden();
});

test('IV4-6: pegawai minta 10 rim; petugas serahkan 6 → Diserahkan (6), saldo −6, pengaju melihat 6; batal keluar → kembali Diajukan', function () {
    ivkActAs($this, $this->rina[0]);
    $this->get(route('inventory.my-requests.create'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/my-requests/create')->has('organizations', 1)->where('organizations.0.value', $this->mts->id));
    $this->post(route('inventory.my-requests.store'), [
        'organization_id' => $this->mts->id,
        'lines' => [['supply_id' => $this->paper->id, 'quantity' => '10'], ['supply_id' => $this->marker->id, 'quantity' => '2']],
        'note' => 'Untuk ujian semester',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $request = SupplyRequest::query()->withoutGlobalScope('tenant')->firstOrFail();
    expect($request->status->value)->toBe('DIAJUKAN')
        ->and(DB::table('audit_logs')->where('action', InventoryAuditAction::REQUEST_SUBMITTED)->count())->toBe(1);
    $this->get(route('inventory.my-requests.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('requests', 1)->where('requests.0.status', 'DIAJUKAN'));

    ivkActAs($this, $this->admin);
    $this->get(route('inventory.stock.index'))->assertInertia(fn (Assert $page) => $page
        ->where('pendingRequests', 1)->has('requests', 1)->where('requests.0.requester', 'Rina Kartika'));
    $lines = DB::table('inv_supply_request_lines')->where('request_id', $request->id)->pluck('id', 'supply_id');
    $this->get(route('inventory.requests.show', ['supplyRequest' => $request->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/requests/show')
        ->has('lines', 2)
        ->has('warehouses', 1)
        ->where("stock.{$this->warehouse->id}.{$this->paper->id}", 20));

    // Melebihi yang diminta & semua nol ditolak.
    $this->post(route('inventory.requests.fulfill', ['supplyRequest' => $request->id]), ['location_id' => $this->warehouse->id, 'given' => [$lines[$this->paper->id] => '11', $lines[$this->marker->id] => '0']])
        ->assertSessionHasErrorsIn('fulfill', ["given.{$lines[$this->paper->id]}"]);
    $this->post(route('inventory.requests.fulfill', ['supplyRequest' => $request->id]), ['location_id' => $this->warehouse->id, 'given' => [$lines[$this->paper->id] => '0', $lines[$this->marker->id] => '0']])
        ->assertSessionHasErrorsIn('fulfill');

    $this->post(route('inventory.requests.fulfill', ['supplyRequest' => $request->id]), ['location_id' => $this->warehouse->id, 'given' => [$lines[$this->paper->id] => '6', $lines[$this->marker->id] => '0']])
        ->assertRedirect()->assertSessionHasNoErrors();
    $issue = StockIssue::query()->withoutGlobalScope('tenant')->where('request_id', $request->id)->firstOrFail();
    expect($request->fresh()->status->value)->toBe('DISERAHKAN')
        ->and(ivkBalance($this, $this->paper))->toBe(14)
        ->and(ivkBalance($this, $this->marker))->toBe(5)
        ->and($issue->recipient_id)->toBe($this->rina[1])
        ->and(DB::table('inv_stock_movements')->where('issue_id', $issue->id)->pluck('type')->all())->toBe(['DISERAHKAN']);

    // Penyerahan sekali saja.
    $this->post(route('inventory.requests.fulfill', ['supplyRequest' => $request->id]), ['location_id' => $this->warehouse->id, 'given' => [$lines[$this->paper->id] => '1', $lines[$this->marker->id] => '0']])
        ->assertSessionHasErrorsIn('fulfill');

    ivkActAs($this, $this->rina[0]);
    $this->get(route('inventory.my-requests.show', ['supplyRequest' => $request->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('request.status', 'DISERAHKAN')
        ->where('lines.0.quantity', 10)
        ->where('lines.0.quantity_given', 6)
        ->where('lines.1.quantity_given', 0));

    // Batal barang keluar dari permintaan → stok kembali, permintaan kembali Diajukan.
    ivkActAs($this, $this->admin);
    $this->post(route('inventory.issues.void', ['issue' => $issue->id]), ['reason' => 'Salah gudang serah'])->assertSessionHasNoErrors();
    $fresh = $request->fresh();
    expect($fresh->status->value)->toBe('DIAJUKAN')
        ->and($fresh->decided_by)->toBeNull()
        ->and(ivkBalance($this, $this->paper))->toBe(20)
        ->and(DB::table('inv_supply_request_lines')->where('request_id', $request->id)->whereNotNull('quantity_given')->count())->toBe(0);
});

test('IV4-7: tolak tanpa alasan ditolak; tolak dengan alasan; batal oleh pengaju hanya saat Diajukan', function () {
    ivkActAs($this, $this->rina[0]);
    $this->post(route('inventory.my-requests.store'), ['organization_id' => $this->mts->id, 'lines' => [['supply_id' => $this->paper->id, 'quantity' => '2']]])->assertSessionHasNoErrors();
    $this->post(route('inventory.my-requests.store'), ['organization_id' => $this->mts->id, 'lines' => [['supply_id' => $this->marker->id, 'quantity' => '1']]])->assertSessionHasNoErrors();
    [$first, $second] = SupplyRequest::query()->withoutGlobalScope('tenant')->orderBy('id')->get()->all();

    // Validasi pengajuan: lembaga bukan penempatan, tanpa baris.
    $this->post(route('inventory.my-requests.store'), ['organization_id' => $this->smk->id, 'lines' => [['supply_id' => $this->paper->id, 'quantity' => '2']]])
        ->assertSessionHasErrorsIn('request', ['organization_id']);
    $this->post(route('inventory.my-requests.store'), ['organization_id' => $this->mts->id, 'lines' => []])->assertSessionHasErrorsIn('request');

    ivkActAs($this, $this->admin);
    $this->post(route('inventory.requests.reject', ['supplyRequest' => $first->id]), ['reason' => ''])->assertSessionHasErrorsIn('reject', ['reason']);
    $this->post(route('inventory.requests.reject', ['supplyRequest' => $first->id]), ['reason' => 'Stok untuk ujian dulu'])->assertSessionHasNoErrors();
    expect($first->fresh()->status->value)->toBe('DITOLAK')->and($first->fresh()->reject_reason)->toBe('Stok untuk ujian dulu');

    $lineId = (string) DB::table('inv_supply_request_lines')->where('request_id', $second->id)->value('id');
    $this->post(route('inventory.requests.fulfill', ['supplyRequest' => $second->id]), ['location_id' => $this->warehouse->id, 'given' => [$lineId => '1']])->assertSessionHasNoErrors();

    ivkActAs($this, $this->rina[0]);
    $this->post(route('inventory.my-requests.cancel', ['supplyRequest' => $second->id]))->assertSessionHasErrorsIn('cancel');
    $this->post(route('inventory.my-requests.cancel', ['supplyRequest' => $first->id]))->assertSessionHasErrorsIn('cancel');
    expect($second->fresh()->status->value)->toBe('DISERAHKAN');

    $this->post(route('inventory.my-requests.store'), ['organization_id' => $this->mts->id, 'lines' => [['supply_id' => $this->paper->id, 'quantity' => '1']]])->assertSessionHasNoErrors();
    $third = SupplyRequest::query()->withoutGlobalScope('tenant')->where('status', 'DIAJUKAN')->firstOrFail();
    $this->post(route('inventory.my-requests.cancel', ['supplyRequest' => $third->id]))->assertSessionHasNoErrors();
    expect($third->fresh()->status->value)->toBe('DIBATALKAN')
        ->and(DB::table('audit_logs')->where('action', InventoryAuditAction::REQUEST_CANCELLED)->count())->toBe(1);
});

test('IV4-8: pegawai/petugas lembaga lain 404; akun tanpa data pegawai 403', function () {
    ivkActAs($this, $this->rina[0]);
    $this->post(route('inventory.my-requests.store'), ['organization_id' => $this->mts->id, 'lines' => [['supply_id' => $this->paper->id, 'quantity' => '2']]])->assertSessionHasNoErrors();
    $request = SupplyRequest::query()->withoutGlobalScope('tenant')->firstOrFail();
    $lineId = (string) DB::table('inv_supply_request_lines')->where('request_id', $request->id)->value('id');

    // Pegawai lain melihat permintaan Rina lewat menu miliknya → 404; membuka antrean petugas tanpa izin → 404.
    ivkActAs($this, $this->dodi[0]);
    $this->get(route('inventory.my-requests.show', ['supplyRequest' => $request->id]))->assertNotFound();
    $this->post(route('inventory.my-requests.cancel', ['supplyRequest' => $request->id]))->assertNotFound();
    $this->get(route('inventory.requests.show', ['supplyRequest' => $request->id]))->assertNotFound();

    // Admin Sarpras SMK Unit 3: di luar cakupan lembaga permintaan → 404, tidak melihat di antrean.
    $sarprasSmk = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($sarprasSmk, $this->tenant), $this->smk), InventoryAccess::ROLE_ADMIN_SARPRAS);
    ivkActAs($this, $sarprasSmk);
    $this->get(route('inventory.requests.show', ['supplyRequest' => $request->id]))->assertNotFound();
    $this->post(route('inventory.requests.fulfill', ['supplyRequest' => $request->id]), ['location_id' => $this->warehouse->id, 'given' => [$lineId => '1']])->assertNotFound();
    $this->get(route('inventory.stock.index'))->assertInertia(fn (Assert $page) => $page->has('requests', 0)->where('pendingRequests', 0));

    // Kepala Unit 1 (izin lihat saja): permintaan di cakupannya tetapi tanpa izin kelola → 403; antrean tidak tampil.
    ivkActAs($this, DevAccounts::user('kepala.unit1'));
    $this->get(route('inventory.requests.show', ['supplyRequest' => $request->id]))->assertForbidden();
    $this->get(route('inventory.stock.index'))->assertInertia(fn (Assert $page) => $page->has('requests', 0));

    // Akun tanpa data pegawai.
    ivkActAs($this, DevAccounts::user('kepala.unit1'));
    $this->get(route('inventory.my-requests.index'))->assertForbidden();
    $this->get(route('inventory.my-requests.create'))->assertForbidden();
    $this->post(route('inventory.my-requests.store'), ['organization_id' => $this->mts->id, 'lines' => [['supply_id' => $this->paper->id, 'quantity' => '1']]])
        ->assertSessionHasErrorsIn('request');
    expect(SupplyRequest::query()->withoutGlobalScope('tenant')->count())->toBe(1);
});

test('calon penerima: pencari nama pegawai aktif untuk petugas', function () {
    $this->get(route('inventory.issues.recipients', ['q' => 'Rin']))->assertOk()->assertJsonPath('candidates.0.name', 'Rina Kartika');
    $this->get(route('inventory.issues.recipients', ['q' => 'R']))->assertOk()->assertJsonCount(0, 'candidates');
    $this->get(route('inventory.issues.create'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/issues/create')
        ->where("stock.{$this->mts->id}|{$this->warehouse->id}.{$this->paper->id}", 20));
});
