<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Domain\Category\Category;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Kategori barang IV-1 (PRD-013 §5.1): milik yayasan, dikelola dari lembaga kerja Seluruh Yayasan.
 */

beforeEach(function () {
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->actingAs($this->admin);
});

function ivcAdminSarpras(mixed $test): User
{
    $user = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($user, $test->tenant), CoreFixtures::node($test->tenant, 'PONPES-U1')), InventoryAccess::ROLE_ADMIN_SARPRAS);
    $test->flushSession();

    return $user;
}

test('kategori: tambah, ubah, nonaktifkan, aktifkan; kode & nama ganda ditolak (IV1-1)', function () {
    $this->get(route('inventory.categories.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('inventory/categories')
        ->has('categories', 0)
        ->has('kinds', 2));

    $this->post(route('inventory.categories.store'), ['code' => ' elk ', 'name' => 'Elektronik', 'kind' => 'ASET'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $category = Category::query()->sole();
    expect($category->code)->toBe('ELK')->and($category->kind->value)->toBe('ASET');

    $this->post(route('inventory.categories.store'), ['code' => 'ELK', 'name' => 'Lain', 'kind' => 'ASET'])
        ->assertSessionHasErrorsIn('create', ['code']);
    $this->post(route('inventory.categories.store'), ['code' => 'ELX', 'name' => 'elektronik', 'kind' => 'ASET'])
        ->assertSessionHasErrorsIn('create', ['name']);
    $this->post(route('inventory.categories.store'), ['code' => 'E', 'name' => 'Satu huruf', 'kind' => 'ASET'])
        ->assertSessionHasErrorsIn('create', ['code']);
    $this->post(route('inventory.categories.store'), ['code' => 'E-1', 'name' => 'Pakai tanda', 'kind' => 'ASET'])
        ->assertSessionHasErrorsIn('create', ['code']);

    $this->patch(route('inventory.categories.update', ['category' => $category->id]), ['name' => 'Elektronik & listrik', 'kind' => 'ASET'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($category->refresh()->name)->toBe('Elektronik & listrik')->and($category->code)->toBe('ELK');

    $this->post(route('inventory.categories.deactivate', ['category' => $category->id]))->assertRedirect();
    expect($category->refresh()->is_active)->toBeFalse();
    $this->post(route('inventory.categories.activate', ['category' => $category->id]))->assertRedirect();
    expect($category->refresh()->is_active)->toBeTrue();

    expect(DB::table('audit_logs')->where('action', InventoryAuditAction::CATEGORY_CREATED)->count())->toBe(1)
        ->and(DB::table('audit_logs')->where('action', InventoryAuditAction::CATEGORY_UPDATED)->count())->toBe(1);
});

test('kategori: isi contoh hanya menambah yang belum ada', function () {
    $this->post(route('inventory.categories.store'), ['code' => 'ATK', 'name' => 'Alat tulis', 'kind' => 'HABIS_PAKAI'])->assertSessionHasNoErrors();

    $this->post(route('inventory.categories.defaults'))->assertRedirect()->assertSessionHasNoErrors();
    $count = Category::query()->count();
    expect($count)->toBe(14)
        ->and(Category::query()->where('code', 'ATK')->value('name'))->toBe('Alat tulis');

    $this->post(route('inventory.categories.defaults'))->assertRedirect();
    expect(Category::query()->count())->toBe($count);
});

test('kategori: database menolak kode tidak sah dan jenis asing', function () {
    $insert = fn (array $row) => DB::table('inv_categories')->insert(array_merge([
        'id' => (string) Str::uuid7(), 'tenant_id' => $this->tenant->id, 'code' => 'OK1', 'name' => 'Nama', 'kind' => 'ASET', 'is_active' => true,
    ], $row));

    expect(fn () => DB::transaction(fn () => $insert(['code' => 'kecil'])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => $insert(['kind' => 'LAIN'])))->toThrow(QueryException::class);
});

test('kategori: hanya dari tingkat Yayasan; Admin Sarpras lembaga ditolak 403 (IV1-2)', function () {
    $this->actingAs(ivcAdminSarpras($this));

    $this->get(route('inventory.categories.index'))->assertForbidden();
    $this->post(route('inventory.categories.store'), ['code' => 'ELK', 'name' => 'Elektronik', 'kind' => 'ASET'])->assertForbidden();
});
