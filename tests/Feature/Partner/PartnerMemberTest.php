<?php

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Support\SessionKey;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Application\Guardian\GuardianAccounts;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\Membership;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Finance\Application\Invoice\GenerateOnceInvoices;
use Modules\Partner\Application\Audit\PartnerAuditAction;
use Modules\Partner\Domain\Member\PartnerMember;
use Modules\Partner\Domain\Partner\Partner;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Akun mitra, pegawai mitra, Usaha saya, dan isolasi MT-1b (PRD-015 §6, §11: MT-U1 s.d. MT-U6, MT-U10).
 */

beforeEach(function () {
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->a = mtbPartner($this->tenant, 'Laundry A');
    $this->b = mtbPartner($this->tenant, 'Laundry B');
});

function mtbPartner(Tenant $tenant, string $name): Partner
{
    $partner = new Partner;
    $partner->fill([
        'tenant_id' => $tenant->id, 'name' => $name, 'contact_name' => 'PJ '.$name, 'phone' => '081234567890',
        'bank_name' => 'BJB', 'account_number' => '001234567890', 'account_holder' => 'PJ '.$name,
    ])->save();

    return $partner;
}

function mtbAs(mixed $test, User $user): void
{
    $test->flushSession();
    $test->actingAs($user);
}

/** @return array{login: string, password: string} */
function mtbIssued(TestResponse $response): array
{
    $response->assertRedirect()->assertSessionHasNoErrors();

    return session(SessionKey::FLASH_DATA)['issuedPassword'];
}

/** Buat akun lalu anggap sandinya sudah diganti pemiliknya. */
function mtbUser(string $username): User
{
    $user = User::query()->where('username', $username)->sole();
    $user->forceFill(['must_change_password' => false])->save();

    return $user;
}

function mtbManager(mixed $test, Partner $partner, string $username): User
{
    mtbAs($test, DevAccounts::user('admin.yayasan'));
    mtbIssued($test->post(route('partner.members.store', ['partner' => $partner->id]), ['name' => "PJ {$username}", 'username' => $username]));

    return mtbUser($username);
}

function mtbEmployee(mixed $test, User $manager, string $username): User
{
    mtbAs($test, $manager);
    mtbIssued($test->post(route('partner.my-business.employees.store'), ['name' => "Pegawai {$username}", 'username' => $username]));

    return mtbUser($username);
}

function mtbMember(User $user): PartnerMember
{
    return PartnerMember::query()->withoutGlobalScope('tenant')
        ->where('membership_id', Membership::query()->where('person_id', $user->person_id)->sole()->id)->latest('id')->firstOrFail();
}

test('Admin Yayasan membuat akun penanggung jawab: sandi sementara tampil sekali & wajib diganti; bukan pegawai HR (MT-U10)', function () {
    mtbAs($this, DevAccounts::user('admin.yayasan'));
    $issued = mtbIssued($this->post(route('partner.members.store', ['partner' => $this->a->id]), ['name' => '  Siti   Aminah ', 'username' => 'Siti.Laundry']));
    $user = User::query()->where('username', 'siti.laundry')->with('person')->sole();

    expect($issued['login'])->toBe('siti.laundry')
        ->and(Hash::check($issued['password'], $user->password))->toBeTrue()
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->person->name)->toBe('Siti Aminah');

    $member = mtbMember($user);
    expect(DB::table('hr_employees')->where('membership_id', $member->membership_id)->exists())->toBeFalse()
        ->and(DB::table('membership_roles')->where('membership_id', $member->membership_id)->exists())->toBeFalse()
        ->and(DB::table('organizational_assignments')->where('membership_id', $member->membership_id)->exists())->toBeFalse()
        ->and((string) DB::table('audit_logs')->pluck('changes')->implode(' '))->not->toContain($issued['password']);
    $this->assertDatabaseHas('audit_logs', ['action' => PartnerAuditAction::MEMBER_ADDED, 'subject_id' => $this->a->id]);

    // Isian salah: tidak ada orang atau keanggotaan yang tertinggal (satu transaksi).
    $persons = DB::table('persons')->count();
    $this->post(route('partner.members.store', ['partner' => $this->a->id]), ['name' => 'X', 'username' => 'siti.laundry'])->assertSessionHasErrorsIn('member-create', ['username']);
    $this->post(route('partner.members.store', ['partner' => $this->a->id]), ['name' => 'X', 'username' => 'a b'])->assertSessionHasErrorsIn('member-create', ['username']);
    $this->post(route('partner.members.store', ['partner' => $this->a->id]), ['name' => ' ', 'username' => 'kosong'])->assertSessionHasErrorsIn('member-create', ['name']);
    expect(DB::table('persons')->count())->toBe($persons);
});

test('hanya Admin Yayasan yang mengatur akun mitra; Admin Keuangan tidak menerima daftarnya', function () {
    $manager = mtbManager($this, $this->a, 'pj.a');
    $this->get(route('partner.partners.show', ['partner' => $this->a->id]))->assertInertia(fn (Assert $page) => $page
        ->where('canManageAccounts', true)->has('members', 1)->where('members.0.login', 'pj.a')->where('members.0.can_reset', true));

    $finance = User::factory()->create();
    CoreFixtures::tenantRole(CoreFixtures::member($finance, $this->tenant), 'admin-keuangan');
    mtbAs($this, $finance);
    $this->get(route('partner.partners.show', ['partner' => $this->a->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('canManage', true)->where('canManageAccounts', false)->has('members', 0));
    $params = ['partner' => $this->a->id, 'member' => mtbMember($manager)->id];
    $this->post(route('partner.members.store', ['partner' => $this->a->id]), ['name' => 'X', 'username' => 'xxx'])->assertForbidden();
    $this->post(route('partner.members.link', ['partner' => $this->a->id]), ['login' => 'pj.a', 'role' => 'PEGAWAI'])->assertForbidden();
    $this->post(route('partner.members.reset-password', $params))->assertForbidden();
    $this->post(route('partner.members.end', $params))->assertForbidden();
});

test('penanggung jawab hanya melihat mitranya; pegawai tidak menerima data usaha (MT-U1, MT-U3, MT-U6)', function () {
    $managerA = mtbManager($this, $this->a, 'pj.a');
    $managerB = mtbManager($this, $this->b, 'pj.b');
    mtbEmployee($this, $managerB, 'pegawai.b');
    $employeeA = mtbEmployee($this, $managerA, 'pegawai.a');

    $this->get(route('partner.my-business.show'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('partner/my-business')
        ->where('businessName', 'Laundry A')->where('name', config('app.name'))
        ->where('business.account_number', '****7890')
        ->has('employees', 1)->where('employees.0.login', 'pegawai.a')->where('employees.0.can_reset', true)
        ->where('myBusiness.mine', true)
        ->where('permissions', []));

    // Halaman petugas, mitra sendiri maupun mitra lain: ditolak, termasuk mengubah rekening.
    foreach ([$this->a, $this->b] as $partner) {
        $this->get(route('partner.partners.show', ['partner' => $partner->id]))->assertForbidden();
        $this->patch(route('partner.partners.update', ['partner' => $partner->id]), ['account_number' => '99999999'])->assertForbidden();
    }

    expect($this->a->refresh()->account_number)->toBe('001234567890');

    mtbAs($this, $employeeA);
    $this->get(route('partner.my-business.show'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('businessName', 'Laundry A')->where('name', config('app.name'))->where('business', null)->has('employees', 0));
    $this->post(route('partner.my-business.employees.store'), ['name' => 'X', 'username' => 'xxx'])->assertForbidden();
    $this->post(route('partner.my-business.employees.end', ['member' => mtbMember($employeeA)->id]))->assertForbidden();
});

test('penanggung jawab tidak bisa menyentuh pegawai mitra lain atau sesama penanggung jawab (MT-U4)', function () {
    $managerA = mtbManager($this, $this->a, 'pj.a');
    $managerB = mtbManager($this, $this->b, 'pj.b');
    $employeeB = mtbEmployee($this, $managerB, 'pegawai.b');
    $secondA = mtbManager($this, $this->a, 'pj.a2');
    $password = $employeeB->refresh()->password;

    mtbAs($this, $managerA);

    foreach ([$employeeB, $managerB, $secondA, $managerA] as $target) {
        $member = ['member' => mtbMember($target)->id];
        $this->post(route('partner.my-business.employees.reset-password', $member))->assertNotFound();
        $this->post(route('partner.my-business.employees.end', $member))->assertNotFound();
    }

    expect($employeeB->refresh()->password)->toBe($password)
        ->and(mtbMember($employeeB)->end_on)->toBeNull();

    // Pegawai mitra B lewat alamat mitra A di halaman petugas juga 404.
    mtbAs($this, DevAccounts::user('admin.yayasan'));
    $this->post(route('partner.members.end', ['partner' => $this->a->id, 'member' => mtbMember($employeeB)->id]))->assertNotFound();
});

test('atur ulang sandi oleh penanggung jawab: hanya akun buatannya yang tidak punya peran lain', function () {
    $manager = mtbManager($this, $this->a, 'pj.a');
    $employee = mtbEmployee($this, $manager, 'pegawai.a');
    $params = ['member' => mtbMember($employee)->id];

    $issued = mtbIssued($this->post(route('partner.my-business.employees.reset-password', $params)));
    expect(Hash::check($issued['password'], $employee->refresh()->password))->toBeTrue()
        ->and($employee->must_change_password)->toBeTrue();

    // Pegawai mitra lalu mendapat role di yayasan: sandinya tidak boleh lagi diatur mitra.
    CoreFixtures::tenantRole(Membership::query()->where('person_id', $employee->person_id)->sole(), 'admin-keuangan');
    $before = $employee->refresh()->password;
    $this->post(route('partner.my-business.employees.reset-password', $params))->assertSessionHasErrorsIn("member-reset-{$params['member']}", ['form']);
    $this->get(route('partner.my-business.show'))->assertInertia(fn (Assert $page) => $page->where('employees.0.can_reset', false));

    // Akun lama yang ditautkan Admin Yayasan juga bukan buatan mitra.
    $existing = User::factory()->create(['username' => 'akun.lama']);
    CoreFixtures::member($existing, $this->tenant);
    mtbAs($this, DevAccounts::user('admin.yayasan'));
    $this->post(route('partner.members.link', ['partner' => $this->a->id]), ['login' => ' Akun.Lama ', 'role' => 'PEGAWAI'])->assertSessionHasNoErrors();
    mtbAs($this, $manager);
    $member = mtbMember($existing)->id;
    $this->post(route('partner.my-business.employees.reset-password', ['member' => $member]))->assertSessionHasErrorsIn("member-reset-{$member}", ['form']);
    expect($employee->refresh()->password)->toBe($before);
});

test('tautan diakhiri atau mitra nonaktif: akses hilang di permintaan berikutnya (MT-U5)', function () {
    $manager = mtbManager($this, $this->a, 'pj.a');
    $employee = mtbEmployee($this, $manager, 'pegawai.a');
    $member = mtbMember($employee);

    $this->post(route('partner.my-business.employees.end', ['member' => $member->id]))->assertSessionHasNoErrors();
    $this->post(route('partner.my-business.employees.end', ['member' => $member->id]))->assertSessionHasErrorsIn("member-end-{$member->id}", ['form']);
    $this->post(route('partner.my-business.employees.reset-password', ['member' => $member->id]))->assertSessionHasErrorsIn("member-reset-{$member->id}", ['form']);
    $this->assertDatabaseHas('audit_logs', ['action' => PartnerAuditAction::MEMBER_ENDED]);

    mtbAs($this, $employee);
    $this->get(route('partner.my-business.show'))->assertNotFound();
    $this->get(route('dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('myBusiness.mine', false));

    mtbAs($this, $manager);
    $this->get(route('partner.my-business.show'))->assertOk();
    $this->a->forceFill(['is_active' => false])->save();
    $this->get(route('partner.my-business.show'))->assertNotFound();
    $this->post(route('partner.my-business.employees.store'), ['name' => 'X', 'username' => 'xxx'])->assertNotFound();

    mtbAs($this, DevAccounts::user('admin.yayasan'));
    $this->post(route('partner.members.store', ['partner' => $this->a->id]), ['name' => 'X', 'username' => 'xxx'])->assertSessionHasErrorsIn('member-create', ['form']);
});

test('tautkan akun yang ada: satu orang satu mitra aktif; akun luar yayasan tidak ditemukan', function () {
    $user = User::factory()->create(['username' => 'orang.tua']);
    CoreFixtures::member($user, $this->tenant);
    $outsider = User::factory()->create(['username' => 'orang.luar']);
    CoreFixtures::member($outsider, CoreFixtures::tenant('YYS-LAIN'));
    mtbAs($this, DevAccounts::user('admin.yayasan'));
    $link = fn (Partner $partner, string $login, string $role = 'PEGAWAI') => $this->post(route('partner.members.link', ['partner' => $partner->id]), ['login' => $login, 'role' => $role]);

    foreach (['orang.luar', 'tidak.ada', ''] as $login) {
        $link($this->a, $login)->assertSessionHasErrorsIn('member-link', ['login']);
    }

    $link($this->a, 'orang.tua', 'BOS')->assertSessionHasErrorsIn('member-link', ['role']);
    $link($this->a, 'orang.tua')->assertSessionHasNoErrors();
    $link($this->b, 'orang.tua')->assertSessionHasErrorsIn('member-link', ['login']);

    $first = mtbMember($user);
    expect(fn () => DB::transaction(fn () => DB::table('pt_partner_members')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $this->tenant->id, 'partner_id' => $this->b->id,
        'membership_id' => $first->membership_id, 'role' => 'PEGAWAI', 'start_on' => '2026-12-29',
    ])))->toThrow(UniqueConstraintViolationException::class);

    // Diakhiri dulu, baru bisa pindah ke mitra lain.
    $this->post(route('partner.members.end', ['partner' => $this->a->id, 'member' => $first->id]))->assertSessionHasNoErrors();
    $link($this->b, 'orang.tua')->assertSessionHasNoErrors();
    expect(mtbMember($user)->partner_id)->toBe($this->b->id);
});

test('orang mitra yang juga orang tua: sandinya tidak bisa diatur dari halaman siswa', function () {
    $membershipId = mtbMember(mtbManager($this, $this->a, 'pj.a'))->membership_id;
    $plain = CoreFixtures::member(User::factory()->create(), $this->tenant)->id;
    $accounts = app(GuardianAccounts::class)->forMemberships($this->tenant->id, [$membershipId, $plain]);

    expect($accounts[$membershipId]['manageable'])->toBeFalse()
        ->and($accounts[$plain]['manageable'])->toBeTrue();
});

test('akun mitra ditolak di seluruh halaman Akademik, Keuangan, Asrama, HR, Sarpras, dan pengaturan (MT-U2)', function () {
    mtbAs($this, mtbManager($this, $this->a, 'pj.a'));
    $this->withoutMiddleware(ThrottleRequests::class);
    // Halaman pribadi yang terbuka untuk setiap anggota; isinya hanya data milik sendiri (di sini kosong).
    $personal = [
        '/', 'dashboard', 'usaha-saya', 'usaha-saya/settlement', 'usaha-saya/komplain', 'usaha-saya/peserta-laundry', 'usaha-saya/kartu-laundri', 'anak-saya', 'kelas-saya', 'cuti-saya', 'gaji-saya', 'presensi-saya', 'dokumen-saya',
        'pelatihan-saya', 'kinerja-saya', 'settings/notifikasi', 'notifikasi',
        // Pencarian calon butuh kamar nyata; tanpa kamar hanya menjawab "Pilih kamar tujuan", tanpa data.
        'asrama/kelebihan-muatan/calon',
    ];
    // Isian minimal agar pratinjau tagihan sampai ke pemeriksaan izin (isiannya diperiksa lebih dulu).
    $query = '?'.http_build_query([
        'organization_id' => CoreFixtures::node($this->tenant, 'U1-MTS')->id, 'academic_year_id' => (string) Str::uuid7(),
        'fee_type_id' => (string) Str::uuid7(), 'from' => '2026-12', 'to' => '2026-12', 'target' => GenerateOnceInvoices::TARGET_ORGANIZATION, 'due_date' => '2026-12-31',
    ]);
    $opened = [];
    $checked = 0;

    foreach (Route::getRoutes() as $route) {
        $middleware = $route->gatherMiddleware();

        if (! in_array('GET', $route->methods(), true) || str_contains($route->uri(), '{') || ! in_array('work.context', $middleware, true)) {
            continue;
        }

        $checked++;
        $status = $this->get('/'.ltrim($route->uri(), '/').$query)->getStatusCode();

        if (! in_array($status, [403, 404], true) && ! in_array($route->uri(), $personal, true)) {
            $opened[$route->uri()] = $status;
        }
    }

    expect($checked)->toBeGreaterThan(100)
        ->and($opened)->toBe([]);
});
