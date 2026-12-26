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
use Modules\Finance\Contracts\ExpenseLinks;
use Modules\Finance\Contracts\ExpenseLinkUnavailable;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Category\ManageCategories;
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Domain\Asset\Receipt;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Tautan penerimaan barang ke pengeluaran Keuangan IV-13 (PRD-013 §17). Hari ini 26 Des 2026. Pengeluaran
 * direalisasi: kas MTs Rp15.000.000 (laptop), kas MTs Rp500.000 (masih Disetujui), kas SMK Rp3.000.000, kas Yayasan
 * Rp2.000.000. Sari = Admin Sarpras MTs tanpa izin Keuangan; Dodi = Admin Sarpras SMK.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-26 09:00:00', BusinessClock::timezone()));
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $unit1 = CoreFixtures::node($this->tenant, 'PONPES-U1');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    $this->smk = CoreFixtures::node($this->tenant, 'U3-SMK');
    app(ManageCategories::class)->fillDefaults($this->tenant->id);
    $this->category = (string) Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', 'KOM')->value('id');

    $locations = app(ManageLocations::class);
    $building = $locations->create($this->tenant->id, $unit1->id, null, LocationLevel::Building, 'GA', 'Gedung A', null);
    $this->room = $locations->create($this->tenant->id, $unit1->id, $building->id, LocationLevel::Room, 'LAB', 'Lab Komputer', RoomType::Lab);

    $this->admin = DevAccounts::user('admin.yayasan');
    $this->actingAs($this->admin);

    foreach ([$this->mts->id, $this->smk->id, 'yayasan'] as $kas) {
        $this->get(route('finance.cash.index', ['kas' => $kas]))->assertOk();
    }

    $this->laptopExpense = ivfExpense($this, $this->mts->id, 15000000, 'Beli 2 laptop guru');
    $this->approvedOnly = ivfExpense($this, $this->mts->id, 500000, 'Mouse cadangan', realized: false);
    $this->smkExpense = ivfExpense($this, $this->smk->id, 3000000, 'Proyektor SMK');
    $this->yayasanExpense = ivfExpense($this, null, 2000000, 'Printer pusat untuk MTs');

    $officer = function (mixed $organization): User {
        $user = User::factory()->create();
        CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($user, $this->tenant), $organization), InventoryAccess::ROLE_ADMIN_SARPRAS);

        return $user;
    };
    $this->sari = $officer($this->mts);
    $this->dodi = $officer($this->smk);
    $this->kepala = DevAccounts::user('kepala.unit1');
});

/** Pengeluaran langsung di tabel Finance (alur KS-3 sudah diuji di Finance). */
function ivfExpense(mixed $test, ?string $organizationId, int $amount, string $description, bool $realized = true): string
{
    $tenantId = $test->tenant->id;
    $account = (string) DB::table('fn_cash_accounts')->where('tenant_id', $tenantId)->where('organization_id', $organizationId)->value('id');
    $category = (string) DB::table('fn_cash_categories')->where('tenant_id', $tenantId)->where('code', 'ATK')->value('id');
    $id = (string) Str::uuid7();
    $entry = null;

    if ($realized) {
        $entry = (string) Str::uuid7();
        DB::table('fn_cash_entries')->insert([
            'id' => $entry, 'tenant_id' => $tenantId, 'organization_id' => $organizationId, 'account_id' => $account, 'category_id' => $category,
            'entry_date' => '2026-12-20', 'direction' => 'KELUAR', 'amount' => $amount, 'description' => "Pengeluaran — {$description}",
            'source' => 'PENGELUARAN', 'source_id' => $id, 'status' => 'SAH', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    DB::table('fn_expense_requests')->insert([
        'id' => $id, 'tenant_id' => $tenantId, 'organization_id' => $organizationId, 'category_id' => $category, 'description' => $description,
        'amount' => $amount, 'approved_amount' => $amount, 'status' => $realized ? 'DIREALISASI' : 'DISETUJUI', 'realized_entry_id' => $entry,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return $id;
}

function ivfAs(mixed $test, User $user): void
{
    $test->flushSession();
    $test->actingAs($user);
}

/**
 * Penerimaan Pembelian laptop (per unit) untuk MTs.
 *
 * @param  array<string, string>  $overrides
 */
function ivfReceive(mixed $test, int $quantity, int $unitValue, array $overrides = []): mixed
{
    return $test->post(route('inventory.receipts.store'), array_merge([
        'organization_id' => $test->mts->id, 'location_id' => $test->room->id, 'received_on' => '2026-12-22', 'source' => 'PEMBELIAN',
        'document_number' => 'INV/2026/'.random_int(100, 999),
        'lines' => [['category_id' => $test->category, 'name' => 'Laptop guru', 'tracking' => 'UNIT', 'quantity' => (string) $quantity, 'unit_value' => (string) $unitValue]],
    ], $overrides));
}

function ivfLatest(): Receipt
{
    return Receipt::query()->withoutGlobalScope('tenant')->latest('created_at')->orderByDesc('id')->firstOrFail();
}

function ivfLinked(string $expenseId): int
{
    return (int) DB::table('fn_expense_links')->where('expense_request_id', $expenseId)->sum('value');
}

test('IV13-1 & IV13-8: penerimaan 2 laptop ditautkan di form oleh petugas tanpa izin Keuangan; sisa Rp1.000.000; tampil di Keuangan', function () {
    ivfAs($this, $this->sari);
    $this->get(route('inventory.receipts.expense-candidates', ['lembaga' => $this->mts->id]))->assertOk()
        ->assertJsonCount(2, 'expenses')
        ->assertJsonPath('expenses.0.cash', fn ($cash) => in_array($cash, ['Kas Yayasan', 'Kas '.$this->mts->name], true))
        ->assertJsonMissingPath('expenses.0.proof_name')
        ->assertJsonMissingPath('expenses.0.requested_by');

    ivfReceive($this, 2, 7000000, ['expense_id' => $this->laptopExpense])->assertSessionHasNoErrors();
    $receipt = ivfLatest();

    expect($receipt->expense_id)->toBe($this->laptopExpense)
        ->and(ivfLinked($this->laptopExpense))->toBe(14000000)
        ->and(DB::table('fn_expense_links')->where('reference_id', $receipt->id)->value('url'))->toBe("/sarpras/penerimaan/{$receipt->id}")
        ->and(DB::table('audit_logs')->where('action', InventoryAuditAction::RECEIPT_EXPENSE_LINKED)->count())->toBe(1);

    $this->get(route('inventory.receipts.show', ['receipt' => $receipt->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('expense.remaining', 1000000)->where('expense.description', 'Beli 2 laptop guru')
        ->where('expenseFinanceUrl', null)->where('canLinkExpense', true)->where('receiptValue', 14000000));

    ivfAs($this, $this->admin);
    $this->get(route('finance.expenses.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('expenses.rows', fn ($rows) => collect($rows)->firstWhere('id', $this->laptopExpense)['links'][0]['value'] === 14000000));
    $this->get(route('inventory.receipts.show', ['receipt' => $receipt->id]))->assertInertia(fn (Assert $page) => $page->where('expenseFinanceUrl', '/keuangan/pengeluaran'));
});

test('IV13-2: penerimaan bertahap ke pengeluaran yang sama sampai sisa 0; berikutnya ditolak', function () {
    ivfAs($this, $this->sari);
    ivfReceive($this, 2, 7000000, ['expense_id' => $this->laptopExpense])->assertSessionHasNoErrors();
    ivfReceive($this, 1, 1000000, ['expense_id' => $this->laptopExpense])->assertSessionHasNoErrors();
    expect(ivfLinked($this->laptopExpense))->toBe(15000000);

    $before = Receipt::query()->withoutGlobalScope('tenant')->count();
    ivfReceive($this, 1, 500000, ['expense_id' => $this->laptopExpense])->assertSessionHasErrors(['expense_id']);
    expect(Receipt::query()->withoutGlobalScope('tenant')->count())->toBe($before)
        ->and(session('errors')->first('expense_id'))->toContain('sisa pengeluaran Rp 0');

    // Tanpa tautan tetap boleh (opsional, OD-IV-58) → ditandai Belum bertaut & kartu Beranda.
    ivfReceive($this, 1, 500000)->assertSessionHasNoErrors();
    $this->get(route('inventory.receipts.index', ['tautan' => 'belum']))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('receipts', 1)->where('receipts.0.linked', false));
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards) => (collect($cards)->firstWhere('key', 'inventory.receipts_unlinked')['value'] ?? 0) === 1));
});

test('IV13-3, IV13-4, IV13-5: pengeluaran Disetujui/kas SMK ditolak; kas Yayasan boleh; penerimaan Hibah ditolak', function () {
    ivfAs($this, $this->sari);
    ivfReceive($this, 1, 400000, ['expense_id' => $this->approvedOnly])->assertSessionHasErrors(['expense_id']);
    ivfReceive($this, 1, 400000, ['expense_id' => $this->smkExpense])->assertSessionHasErrors(['expense_id']);
    expect(Receipt::query()->withoutGlobalScope('tenant')->count())->toBe(0);

    ivfReceive($this, 1, 1500000, ['expense_id' => $this->yayasanExpense])->assertSessionHasNoErrors();
    expect(ivfLatest()->expense_id)->toBe($this->yayasanExpense);

    ivfReceive($this, 1, 400000, ['source' => 'HIBAH', 'expense_id' => $this->laptopExpense])->assertSessionHasErrors(['expense_id']);
    ivfReceive($this, 1, 400000, ['source' => 'HIBAH'])->assertSessionHasNoErrors();
    $grant = ivfLatest();
    $this->post(route('inventory.receipts.link-expense', ['receipt' => $grant->id]), ['expense_id' => $this->laptopExpense])->assertSessionHasErrorsIn('expense', ['expense_id']);
    $this->get(route('inventory.receipts.show', ['receipt' => $grant->id]))->assertInertia(fn (Assert $page) => $page->where('canLinkExpense', false));
});

test('IV13-6 & IV13-7: batal realisasi ditolak selama bertaut; lepas → boleh; batal penerimaan melepas tautan', function () {
    ivfAs($this, $this->sari);
    ivfReceive($this, 2, 7000000)->assertSessionHasNoErrors();
    $receipt = ivfLatest();
    $this->post(route('inventory.receipts.link-expense', ['receipt' => $receipt->id]), ['expense_id' => $this->laptopExpense])->assertSessionHasNoErrors();

    ivfAs($this, $this->admin);
    $this->post(route('finance.expenses.void-realization', ['expense' => $this->laptopExpense]), ['reason' => 'Salah rekening'])->assertSessionHasErrors(['reason']);
    expect(DB::table('fn_expense_requests')->where('id', $this->laptopExpense)->value('status'))->toBe('DIREALISASI')
        ->and(session('errors')->first('reason'))->toContain('Penerimaan barang 22 Des 2026');

    ivfAs($this, $this->sari);
    $this->post(route('inventory.receipts.unlink-expense', ['receipt' => $receipt->id]))->assertSessionHasNoErrors();
    expect(ivfLinked($this->laptopExpense))->toBe(0)->and(ivfLatest()->expense_id)->toBeNull()
        ->and(DB::table('audit_logs')->where('action', InventoryAuditAction::RECEIPT_EXPENSE_UNLINKED)->count())->toBe(1);

    // Tautkan lagi, lalu batalkan penerimaan → tautan lepas, sisa kembali.
    $this->post(route('inventory.receipts.link-expense', ['receipt' => $receipt->id]), ['expense_id' => $this->laptopExpense])->assertSessionHasNoErrors();
    $this->post(route('inventory.receipts.void', ['receipt' => $receipt->id]), ['reason' => 'Salah pilih lembaga'])->assertSessionHasNoErrors();
    expect(ivfLinked($this->laptopExpense))->toBe(0)->and(ivfLatest()->expense_id)->toBeNull();

    ivfAs($this, $this->admin);
    $this->post(route('finance.expenses.void-realization', ['expense' => $this->laptopExpense]), ['reason' => 'Salah rekening'])->assertSessionHasNoErrors();
});

test('IV13-9: petugas SMK menautkan penerimaan MTs → 404; kepala (izin lihat) → 403; cari pengeluaran lembaga lain → 404', function () {
    ivfAs($this, $this->sari);
    ivfReceive($this, 1, 1000000)->assertSessionHasNoErrors();
    $receipt = ivfLatest();

    ivfAs($this, $this->dodi);
    $this->post(route('inventory.receipts.link-expense', ['receipt' => $receipt->id]), ['expense_id' => $this->laptopExpense])->assertNotFound();
    $this->get(route('inventory.receipts.expense-candidates', ['lembaga' => $this->mts->id]))->assertNotFound();

    ivfAs($this, $this->kepala);
    $this->post(route('inventory.receipts.link-expense', ['receipt' => $receipt->id]), ['expense_id' => $this->laptopExpense])->assertForbidden();
    $this->post(route('inventory.receipts.unlink-expense', ['receipt' => $receipt->id]))->assertForbidden();
});

test('IV13-10: tautan kedua yang melebihi sisa ditolak kontrak (baris pengeluaran dikunci); ganti pengeluaran memindahkan nilai', function () {
    ivfAs($this, $this->sari);
    ivfReceive($this, 1, 1500000)->assertSessionHasNoErrors();
    $first = ivfLatest();
    ivfReceive($this, 1, 1500000)->assertSessionHasNoErrors();
    $second = ivfLatest();

    $links = app(ExpenseLinks::class);
    DB::transaction(fn () => $links->link($this->tenant->id, $this->yayasanExpense, $this->mts->id, ExpenseLinks::SOURCE_SARPRAS, $first->id, 'A', '/a', 1500000, null));
    expect(fn () => DB::transaction(fn () => $links->link($this->tenant->id, $this->yayasanExpense, $this->mts->id, ExpenseLinks::SOURCE_SARPRAS, $second->id, 'B', '/b', 1500000, null)))
        ->toThrow(ExpenseLinkUnavailable::class);
    expect(ivfLinked($this->yayasanExpense))->toBe(1500000);

    // Ganti: penerimaan pertama dipindah ke pengeluaran laptop; sisa Yayasan kembali penuh.
    $this->post(route('inventory.receipts.link-expense', ['receipt' => $first->id]), ['expense_id' => $this->laptopExpense])->assertSessionHasNoErrors();
    expect(ivfLinked($this->yayasanExpense))->toBe(0)->and(ivfLinked($this->laptopExpense))->toBe(1500000);
});
