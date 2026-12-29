<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Application\Organization\DeactivateOrganization;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Partner\Application\Audit\PartnerAuditAction;
use Modules\Partner\Domain\Partner\Partner;
use Modules\Partner\Domain\Partner\PartnerUnit;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Data mitra & tempat usaha MT-1a (PRD-015 §4, §5, §9). Mitra milik yayasan; petugas lembaga hanya melihat mitra yang
 * punya usaha di lembaganya.
 */

beforeEach(function () {
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    $this->smk = CoreFixtures::node($this->tenant, 'U3-SMK');
    $this->actingAs(DevAccounts::user('admin.yayasan'));
});

/** @param array<string, mixed> $override */
function mtaInput(array $override = []): array
{
    return array_merge([
        'name' => 'Laundry Berkah', 'contact_name' => 'Siti Aminah', 'phone' => '0812-3456 7890',
        'bank_name' => 'Bank BJB', 'account_number' => '0012-3456-7890', 'account_holder' => 'Siti Aminah',
    ], $override);
}

function mtaPartner(mixed $test, string $name, Organization ...$organizations): Partner
{
    $test->post(route('partner.partners.store'), mtaInput(['name' => $name]))->assertRedirect()->assertSessionHasNoErrors();
    $partner = Partner::query()->withoutGlobalScope('tenant')->where('name', $name)->sole();

    foreach ($organizations as $organization) {
        $test->post(route('partner.units.store', ['partner' => $partner->id]), ['kind' => 'LAUNDRY', 'organization_id' => $organization->id])
            ->assertRedirect()->assertSessionHasNoErrors();
    }

    return $partner;
}

function mtaOfficer(mixed $test, Organization $organization, string $role = 'bendahara'): void
{
    $user = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($user, $test->tenant), $organization), $role);
    $test->flushSession();
    $test->actingAs($user);
}

test('mitra: tambah merapikan isian; nama ganda & isian salah ditolak', function () {
    $partner = mtaPartner($this, 'Laundry Berkah');
    expect($partner->phone)->toBe('081234567890')
        ->and($partner->account_number)->toBe('001234567890')
        ->and($partner->is_active)->toBeTrue();

    foreach ([
        'name' => ['name' => 'laundry  berkah'],
        'contact_name' => ['contact_name' => '  '],
        'phone' => ['phone' => '08ab'],
        'bank_name' => ['bank_name' => null],
        'account_number' => ['account_number' => 'BJB 12345'],
        'account_holder' => ['account_holder' => str_repeat('a', 101)],
        'email' => ['email' => 'bukan-email'],
    ] as $field => $override) {
        $this->post(route('partner.partners.store'), mtaInput(['name' => 'Laundry Lain', ...$override]))
            ->assertSessionHasErrorsIn('create', [$field]);
    }

    expect(Partner::query()->withoutGlobalScope('tenant')->count())->toBe(1);
});

test('mitra: ubah rekening tercatat di audit tanpa nomornya', function () {
    $partner = mtaPartner($this, 'Laundry Berkah');

    $this->patch(route('partner.partners.update', ['partner' => $partner->id]), mtaInput(['account_number' => '9988776655']))
        ->assertRedirect()->assertSessionHasNoErrors();
    expect($partner->refresh()->account_number)->toBe('9988776655');

    $audits = DB::table('audit_logs')->where('subject_type', 'partner')->pluck('changes', 'action');
    expect(json_decode((string) $audits[PartnerAuditAction::PARTNER_UPDATED], true))
        ->toEqual(['mitra' => 'Laundry Berkah', 'isian' => ['nomor rekening']])
        ->and($audits->implode(' '))->not->toContain('9988776655')->not->toContain('001234567890')->not->toContain('081234567890');

    // Simpan tanpa perubahan tidak menambah audit.
    $this->patch(route('partner.partners.update', ['partner' => $partner->id]), mtaInput(['account_number' => '9988776655']))->assertRedirect();
    expect(DB::table('audit_logs')->where('action', PartnerAuditAction::PARTNER_UPDATED)->count())->toBe(1);
});

test('tempat usaha: hanya lembaga aktif, tidak ganda; nonaktif & aktif kembali', function () {
    $partner = mtaPartner($this, 'Laundry Berkah', $this->mts, $this->smk);
    $url = route('partner.units.store', ['partner' => $partner->id]);
    $inactive = CoreFixtures::node($this->tenant, 'U2-MA');
    app(DeactivateOrganization::class)->handle($this->tenant->id, $inactive->id);

    foreach ([$this->mts->id, CoreFixtures::node($this->tenant, 'PONPES-U1')->id, $inactive->id, (string) Str::uuid7(), 'x', null] as $organizationId) {
        $this->post($url, ['kind' => 'LAUNDRY', 'organization_id' => $organizationId])->assertSessionHasErrorsIn('unit', ['organization_id']);
    }

    $this->post($url, ['kind' => 'KANTIN', 'organization_id' => CoreFixtures::node($this->tenant, 'U1-MA')->id])->assertSessionHasErrorsIn('unit', ['kind']);
    expect(PartnerUnit::query()->withoutGlobalScope('tenant')->count())->toBe(2);

    $unit = PartnerUnit::query()->withoutGlobalScope('tenant')->where('organization_id', $this->mts->id)->sole();
    $params = ['partner' => $partner->id, 'unit' => $unit->id];
    $this->post(route('partner.units.deactivate', $params))->assertRedirect()->assertSessionHasNoErrors();
    expect($unit->refresh()->is_active)->toBeFalse();

    // Mitra nonaktif: tempat usahanya tidak bisa diaktifkan atau ditambah.
    $this->post(route('partner.partners.deactivate', ['partner' => $partner->id]))->assertRedirect();
    expect($partner->refresh()->is_active)->toBeFalse();
    $this->post(route('partner.units.activate', $params))->assertSessionHasErrorsIn("unit-status-{$unit->id}", ['form']);
    $this->post($url, ['kind' => 'LAUNDRY', 'organization_id' => CoreFixtures::node($this->tenant, 'U1-MA')->id])->assertSessionHasErrorsIn('unit', ['organization_id']);

    $this->post(route('partner.partners.activate', ['partner' => $partner->id]))->assertRedirect();
    $this->post(route('partner.units.activate', $params))->assertRedirect()->assertSessionHasNoErrors();
    expect($unit->refresh()->is_active)->toBeTrue();

    // Tempat usaha milik mitra lain tidak bisa diubah lewat alamat mitra ini.
    $other = mtaPartner($this, 'Laundry Lain');
    $this->post(route('partner.units.deactivate', ['partner' => $other->id, 'unit' => $unit->id]))->assertNotFound();
});

test('bendahara hanya melihat mitra & tempat usaha di lembaganya, rekening tersamar (MT-U15, MT-U16)', function () {
    $both = mtaPartner($this, 'Laundry Berkah', $this->mts, $this->smk);
    $smkOnly = mtaPartner($this, 'Laundry SMK', $this->smk);
    $noUnit = mtaPartner($this, 'Laundry Baru');

    // Admin Yayasan melihat semuanya, dengan rekening lengkap untuk form Ubah.
    $this->get(route('partner.partners.index'))->assertInertia(fn (Assert $page) => $page
        ->component('partner/index')->has('partners', 3)->where('canManage', true));
    $this->get(route('partner.partners.show', ['partner' => $both->id]))->assertInertia(fn (Assert $page) => $page
        ->component('partner/show')->has('units', 2)->where('partner.account_number', '001234567890')
        ->where('myBusiness', ['mine' => false, 'manager' => false, 'kinds' => []]));

    mtaOfficer($this, $this->mts);
    $this->get(route('partner.partners.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('partners', 1)->where('partners.0.id', $both->id)->has('partners.0.units', 1)->where('canManage', false));
    $this->get(route('partner.partners.show', ['partner' => $both->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('units', 1)
        ->where('units.0.organization', "{$this->mts->code} — {$this->mts->name}")
        ->where('partner.account_number', '****7890')
        ->has('organizations', 0));
    $this->get(route('partner.partners.show', ['partner' => $smkOnly->id]))->assertNotFound();
    $this->get(route('partner.partners.show', ['partner' => $noUnit->id]))->assertNotFound();

    // Hanya lihat: semua aksi kelola ditolak.
    $this->post(route('partner.partners.store'), mtaInput(['name' => 'X']))->assertForbidden();
    $this->patch(route('partner.partners.update', ['partner' => $both->id]), mtaInput())->assertForbidden();
    $this->post(route('partner.partners.deactivate', ['partner' => $both->id]))->assertForbidden();
    $this->post(route('partner.units.store', ['partner' => $both->id]), ['kind' => 'LAUNDRY', 'organization_id' => $this->mts->id])->assertForbidden();
});

test('tanpa izin ditolak; kepala unit melihat mitra di lembaga turunannya', function () {
    $partner = mtaPartner($this, 'Laundry Berkah', $this->mts);

    mtaOfficer($this, CoreFixtures::node($this->tenant, 'PONPES-U1'), 'kepala-lembaga');
    $this->get(route('partner.partners.show', ['partner' => $partner->id]))->assertOk();

    mtaOfficer($this, $this->mts, 'operator-akademik');
    $this->get(route('partner.partners.index'))->assertForbidden();
});

test('mitra yayasan lain tidak terlihat; database menolak tempat usaha lintas yayasan', function () {
    $other = CoreFixtures::tenant('YYS-LAIN');
    $foreign = new Partner;
    $foreign->fill(['tenant_id' => $other->id, ...mtaInput(['phone' => '081234567890', 'account_number' => '001234567890'])])->save();

    $this->get(route('partner.partners.index'))->assertInertia(fn (Assert $page) => $page->has('partners', 0));
    $this->get(route('partner.partners.show', ['partner' => $foreign->id]))->assertNotFound();

    expect(fn () => DB::transaction(fn () => DB::table('pt_partner_units')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $other->id, 'partner_id' => $foreign->id,
        'organization_id' => $this->mts->id, 'kind' => 'LAUNDRY',
    ])))->toThrow(QueryException::class);
});
