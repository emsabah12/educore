<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Laundry\Application\Authorization\LaundryAccess;
use Modules\Laundry\Domain\Participant\Participant;
use Modules\Partner\Application\Partner\ManagePartners;
use Modules\Partner\Application\Partner\PartnerInput;
use Modules\Partner\Domain\Partner\BusinessKind;
use Modules\Partner\Domain\Partner\Partner;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Peserta laundry LD-1 (PRD-014 §5, §9, §12: LD-U7, LD-U8, LD-U9; PRD-015 §5 butir 1). "Hari ini" = 30 Desember 2026.
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-30 09:00:00', BusinessClock::timezone()));
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP');
    $this->mts = CoreFixtures::node($this->tenant, 'U1-MTS');
    $this->actingAs($this->admin);

    foreach ([['Ahmad Fauzi', $this->smp, 'SMP-001'], ['Citra Lestari', $this->smp, 'SMP-002'], ['Budi Santoso', $this->mts, 'MTS-001']] as [$name, $organization, $number]) {
        $this->post(route('academic.students.store'), [
            'name' => $name, 'gender' => 'L', 'organization_id' => $organization->id, 'start_date' => '2026-07-13', 'entry_type' => 'BARU',
            'student_number' => $number,
        ])->assertSessionHasNoErrors();
    }

    $this->a = ldpPartner($this->tenant, 'Laundry A', $this->smp, $this->mts);
    $this->b = ldpPartner($this->tenant, 'Laundry B', $this->smp);
    CoreFixtures::syncAccess();
});

function ldpPartner(Tenant $tenant, string $name, Organization ...$organizations): Partner
{
    $manage = app(ManagePartners::class);
    $partner = $manage->create($tenant->id, PartnerInput::from([
        'name' => $name, 'contact_name' => 'PJ', 'phone' => '081234567890', 'bank_name' => 'BJB', 'account_number' => '123456789', 'account_holder' => 'PJ',
    ]));

    foreach ($organizations as $organization) {
        $manage->addUnit($partner, $organization->id, BusinessKind::Laundry);
    }

    return $partner;
}

function ldpEnrollment(string $name): string
{
    return (string) DB::table('ac_enrollments as e')->join('ac_students as s', 's.id', '=', 'e.student_id')
        ->join('memberships as m', 'm.id', '=', 's.membership_id')->join('persons as p', 'p.id', '=', 'm.person_id')
        ->where('p.name', $name)->value('e.id');
}

function ldpAdd(mixed $test, string $student, Partner $partner, string $start = '2026-12-01', ?Organization $organization = null): Participant
{
    $test->post(route('laundry.participants.store'), [
        'organization_id' => ($organization ?? $test->smp)->id, 'enrollment_id' => ldpEnrollment($student), 'partner_id' => $partner->id, 'start_on' => $start,
    ])->assertRedirect()->assertSessionHasNoErrors();

    return Participant::query()->withoutGlobalScope('tenant')->where('enrollment_id', ldpEnrollment($student))->latest('id')->firstOrFail();
}

function ldpOfficer(mixed $test, Organization $organization, string $role = LaundryAccess::ROLE_PENGURUS_LAUNDRY): void
{
    $user = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($user, $test->tenant), $organization), $role);
    $test->flushSession();
    $test->actingAs($user);
}

/** Masuk sebagai penanggung jawab mitra. */
function ldpAsPartner(mixed $test, Partner $partner, string $username): void
{
    $test->flushSession();
    $test->actingAs($test->admin);
    $test->post(route('partner.members.store', ['partner' => $partner->id]), ['name' => $username, 'username' => $username])->assertRedirect()->assertSessionHasNoErrors();
    $user = User::query()->where('username', $username)->sole();
    $user->forceFill(['must_change_password' => false])->save();
    $test->flushSession();
    $test->actingAs($user);
}

test('tambah peserta: mitra aktif di lembaga itu, tidak ganda, tanggal masuk akal', function () {
    ldpOfficer($this, $this->smp);
    $this->getJson(route('laundry.participants.search', ['lembaga' => $this->smp->id, 'q' => 'ahm']))->assertOk()->assertJsonPath('results.0.name', 'Ahmad Fauzi');
    ldpAdd($this, 'Ahmad Fauzi', $this->a);

    $input = ['organization_id' => $this->smp->id, 'enrollment_id' => ldpEnrollment('Citra Lestari'), 'partner_id' => $this->a->id, 'start_on' => '2026-12-01'];
    $c = ldpPartner($this->tenant, 'Laundry C', $this->mts);

    foreach ([
        [['enrollment_id' => ldpEnrollment('Ahmad Fauzi')], 'enrollment_id'],
        [['enrollment_id' => ldpEnrollment('Budi Santoso')], 'enrollment_id'],
        [['enrollment_id' => ''], 'enrollment_id'],
        [['partner_id' => $c->id], 'partner_id'],
        [['partner_id' => 'x'], 'partner_id'],
        [['start_on' => '2026-07-01'], 'start_on'],
        [['start_on' => '2062-01-01'], 'start_on'],
        [['start_on' => '2026-02-30'], 'start_on'],
        [['start_on' => null], 'start_on'],
    ] as [$override, $field]) {
        $this->post(route('laundry.participants.store'), [...$input, ...$override])->assertSessionHasErrorsIn('create', [$field]);
    }

    expect(Participant::query()->withoutGlobalScope('tenant')->count())->toBe(1);
    $this->get(route('laundry.participants.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('laundry/participants')->has('participants.rows', 1)
        ->where('participants.rows.0.name', 'Ahmad Fauzi')->where('participants.rows.0.partner', 'Laundry A')
        ->where('participants.rows.0.status', 'AKTIF')->where('canManage', true)->has('partners', 2));
    $this->get(route('laundry.participants.index', ['mitra' => $this->a->id, 'cari' => 'citra']))->assertInertia(fn (Assert $page) => $page->has('participants.rows', 0));
});

test('ganti mitra: yang lama selesai sehari sebelumnya; tepat di tanggal mulai = tidak pernah berlaku', function () {
    $first = ldpAdd($this, 'Ahmad Fauzi', $this->a);
    $url = fn (Participant $row): string => route('laundry.participants.switch', ['participant' => $row->id]);

    $this->post($url($first), ['partner_id' => $this->a->id, 'effective_on' => '2027-01-15'])->assertSessionHasErrorsIn('switch', ['partner_id']);
    $this->post($url($first), ['partner_id' => $this->b->id, 'effective_on' => '2026-11-30'])->assertSessionHasErrorsIn('switch', ['effective_on']);
    $this->post($url($first), ['partner_id' => $this->b->id, 'effective_on' => '2027-01-15'])->assertRedirect()->assertSessionHasNoErrors();

    $second = Participant::query()->withoutGlobalScope('tenant')->whereNull('end_on')->sole();
    expect($first->refresh()->end_on?->toDateString())->toBe('2027-01-14')
        ->and($second->partner_id)->toBe($this->b->id)
        ->and($second->start_on->toDateString())->toBe('2027-01-15');
    $this->post($url($first), ['partner_id' => $this->b->id, 'effective_on' => '2027-01-10'])->assertSessionHasErrorsIn('switch', ['form']);

    // Salah pilih mitra: diganti tepat di tanggal mulai, baris lama menjadi "Batal".
    $wrong = ldpAdd($this, 'Citra Lestari', $this->a);
    $this->post($url($wrong), ['partner_id' => $this->b->id, 'effective_on' => '2026-12-01'])->assertRedirect()->assertSessionHasNoErrors();
    $this->get(route('laundry.participants.index', ['lembaga' => $this->smp->id, 'status' => 'SELESAI']))->assertInertia(fn (Assert $page) => $page
        ->has('participants.rows', 1)->where('participants.rows.0.name', 'Citra Lestari')->where('participants.rows.0.status', 'BATAL'));
    // Hari ini Ahmad masih dilayani A; B baru mulai 15 Januari.
    $this->get(route('laundry.participants.index', ['lembaga' => $this->smp->id, 'cari' => 'ahmad']))->assertInertia(fn (Assert $page) => $page
        ->has('participants.rows', 2)->where('participants.people', 1)->where('participants.rows.0.status', 'AKAN_MULAI')->where('participants.rows.1.status', 'AKTIF'));
});

test('berhenti & batalkan: alasan wajib, isinya tidak masuk audit; bisa ikut lagi sesudahnya', function () {
    $row = ldpAdd($this, 'Ahmad Fauzi', $this->a);
    $stop = route('laundry.participants.stop', ['participant' => $row->id]);

    $this->post($stop, ['last_on' => '2026-12-31', 'reason' => 'ya'])->assertSessionHasErrorsIn('stop', ['reason']);
    $this->post($stop, ['last_on' => '2026-11-01', 'reason' => 'Cuci sendiri'])->assertSessionHasErrorsIn('stop', ['last_on']);
    $this->post($stop, ['last_on' => '2027-01-31', 'reason' => 'Cuci sendiri'])->assertRedirect()->assertSessionHasNoErrors();
    // Belum lewat: masih bisa digeser.
    $this->post($stop, ['last_on' => '2026-12-31', 'reason' => 'Cuci sendiri'])->assertRedirect()->assertSessionHasNoErrors();
    expect($row->refresh()->end_on?->toDateString())->toBe('2026-12-31')
        ->and((string) DB::table('audit_logs')->pluck('changes')->implode(' '))->not->toContain('Cuci sendiri');

    // Periode tidak boleh bertumpuk; sesudah hari terakhir boleh ikut lagi.
    $this->post(route('laundry.participants.store'), ['organization_id' => $this->smp->id, 'enrollment_id' => $row->enrollment_id, 'partner_id' => $this->b->id, 'start_on' => '2026-12-31'])
        ->assertSessionHasErrorsIn('create', ['start_on']);
    $next = ldpAdd($this, 'Ahmad Fauzi', $this->b, '2027-01-01');
    // Menggeser yang lama sampai menabrak yang baru ditolak database.
    $this->post($stop, ['last_on' => '2027-01-05', 'reason' => 'Cuci sendiri'])->assertSessionHasErrorsIn('stop', ['form']);

    $this->post(route('laundry.participants.cancel', ['participant' => $next->id]), ['reason' => 'Salah input'])->assertRedirect()->assertSessionHasNoErrors();
    expect($next->refresh()->end_on?->toDateString())->toBe('2026-12-31');

    // Yang sudah berjalan tidak bisa dibatalkan, dan yang sudah lewat tidak bisa diubah.
    $running = ldpAdd($this, 'Citra Lestari', $this->a);
    $this->post(route('laundry.participants.cancel', ['participant' => $running->id]), ['reason' => 'Salah input'])->assertSessionHasErrorsIn('cancel', ['form']);
    $this->travelTo(CarbonImmutable::parse('2027-01-02 09:00:00', BusinessClock::timezone()));
    $this->post($stop, ['last_on' => '2027-01-03', 'reason' => 'Cuci sendiri'])->assertSessionHasErrorsIn('stop', ['form']);
});

test('database menolak periode tumpang tindih & kepesertaan lintas lembaga', function () {
    $row = ldpAdd($this, 'Ahmad Fauzi', $this->a);
    $insert = fn (array $override) => DB::transaction(fn () => DB::table('ld_participants')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $this->tenant->id, 'organization_id' => $this->smp->id, 'enrollment_id' => $row->enrollment_id,
        'partner_id' => $this->b->id, 'start_on' => '2026-11-01', 'end_on' => '2026-12-01', 'end_kind' => 'BERHENTI', 'end_reason' => 'Alasan', ...$override,
    ]));

    expect(fn () => $insert([]))->toThrow(QueryException::class, 'tumpang tindih')
        ->and(fn () => $insert(['organization_id' => $this->mts->id, 'end_on' => '2026-11-30']))->toThrow(QueryException::class)
        ->and(fn () => $insert(['end_reason' => null, 'end_on' => '2026-11-30']))->toThrow(QueryException::class);
    $insert(['end_on' => '2026-11-30']);
    expect(DB::table('ld_participants')->count())->toBe(2);
});

test('pendaftaran ditutup: kepesertaan ikut berakhir di tanggal keluar', function () {
    $running = ldpAdd($this, 'Ahmad Fauzi', $this->a);
    $planned = ldpAdd($this, 'Citra Lestari', $this->a, '2027-01-10');

    foreach (['Ahmad Fauzi', 'Citra Lestari'] as $name) {
        $this->post(route('academic.enrollments.close', ['student' => DB::table('ac_enrollments')->where('id', ldpEnrollment($name))->value('student_id'), 'enrollment' => ldpEnrollment($name)]), ['end_date' => '2026-12-29', 'end_reason' => 'PINDAH'])->assertRedirect()->assertSessionHasNoErrors();
    }

    expect($running->refresh()->end_on?->toDateString())->toBe('2026-12-29')
        ->and($running->end_kind?->value)->toBe('PENDAFTARAN_DITUTUP')
        ->and($planned->refresh()->end_on?->toDateString())->toBe('2027-01-09');
    $this->get(route('laundry.participants.index', ['lembaga' => $this->smp->id]))->assertInertia(fn (Assert $page) => $page->has('participants.rows', 0));
    $this->post(route('laundry.participants.store'), ['organization_id' => $this->smp->id, 'enrollment_id' => $running->enrollment_id, 'partner_id' => $this->a->id, 'start_on' => '2026-12-30'])
        ->assertSessionHasErrorsIn('create', ['enrollment_id']);
});

test('mitra & tempat usaha yang masih punya peserta tidak bisa dinonaktifkan (PRD-015 §5)', function () {
    $row = ldpAdd($this, 'Ahmad Fauzi', $this->a);
    $units = DB::table('pt_partner_units')->where('partner_id', $this->a->id)->pluck('id', 'organization_id');
    $unit = fn (Organization $organization): string => route('partner.units.deactivate', ['partner' => $this->a->id, 'unit' => $units[$organization->id]]);

    $this->post(route('partner.partners.deactivate', ['partner' => $this->a->id]))->assertSessionHasErrorsIn('partner-status', ['form']);
    $this->post($unit($this->smp))->assertSessionHasErrorsIn('unit-status-'.$units[$this->smp->id], ['form']);
    // Di MTs mitra ini tidak punya peserta.
    $this->post($unit($this->mts))->assertRedirect()->assertSessionHasNoErrors();

    $this->post(route('laundry.participants.switch', ['participant' => $row->id]), ['partner_id' => $this->b->id, 'effective_on' => '2026-12-30'])->assertSessionHasNoErrors();
    $this->post(route('partner.partners.deactivate', ['partner' => $this->a->id]))->assertRedirect()->assertSessionHasNoErrors();
    expect($this->a->refresh()->is_active)->toBeFalse();
});

test('pengurus lembaga lain 404; bendahara hanya melihat (LD-U9)', function () {
    $row = ldpAdd($this, 'Ahmad Fauzi', $this->a);
    $stop = route('laundry.participants.stop', ['participant' => $row->id]);
    $payload = ['last_on' => '2026-12-31', 'reason' => 'Cuci sendiri'];

    ldpOfficer($this, $this->mts);
    $this->get(route('laundry.participants.index', ['lembaga' => $this->smp->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('filters.organization', $this->mts->id)->has('organizations', 1)->has('participants.rows', 0));
    $this->post($stop, $payload)->assertNotFound();
    $this->get(route('laundry.import.index', ['organization' => $this->smp->id]))->assertNotFound();
    $this->getJson(route('laundry.participants.search', ['lembaga' => $this->smp->id, 'q' => 'ahmad']))->assertNotFound();

    ldpOfficer($this, $this->smp, 'bendahara');
    $this->get(route('laundry.participants.index'))->assertInertia(fn (Assert $page) => $page->has('participants.rows', 1)->where('canManage', false));
    $this->post($stop, $payload)->assertForbidden();
    $this->get(route('laundry.import.index', ['organization' => $this->smp->id]))->assertForbidden();

    ldpOfficer($this, $this->smp, 'operator-akademik');
    $this->get(route('laundry.participants.index'))->assertForbidden();
    expect($row->refresh()->end_on)->toBeNull();
});

test('mitra hanya melihat pesertanya sendiri dan tidak bisa mengubah (LD-U7, LD-U8)', function () {
    $mine = ldpAdd($this, 'Ahmad Fauzi', $this->a);
    ldpAdd($this, 'Citra Lestari', $this->b);
    ldpAdd($this, 'Budi Santoso', $this->a, '2026-12-01', $this->mts);

    $this->get(route('laundry.my-participants'))->assertNotFound();
    ldpAsPartner($this, $this->a, 'pj.a');
    $this->get(route('laundry.my-participants'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('laundry/my-participants')->has('participants.rows', 2)
        ->where('participants.rows.0.name', 'Ahmad Fauzi')->where('participants.rows.1.name', 'Budi Santoso')
        ->missing('participants.rows.0.nisn')->missing('participants.rows.0.end_reason')->missing('participants.rows.0.partner')
        ->where('myBusiness.kinds', ['LAUNDRY']));
    $this->get(route('laundry.my-participants', ['cari' => 'citra']))->assertInertia(fn (Assert $page) => $page->has('participants.rows', 0));

    $this->get(route('laundry.participants.index'))->assertForbidden();
    $this->post(route('laundry.participants.store'), ['organization_id' => $this->smp->id, 'enrollment_id' => $mine->enrollment_id, 'partner_id' => $this->a->id, 'start_on' => '2026-12-30'])->assertNotFound();
    $this->post(route('laundry.participants.stop', ['participant' => $mine->id]), ['last_on' => '2026-12-31', 'reason' => 'Cuci sendiri'])->assertNotFound();
});

test('impor: pratinjau tidak menyimpan; satu baris salah = tidak ada yang disimpan; template bisa diunduh', function () {
    ldpOfficer($this, $this->smp);
    $params = ['organization' => $this->smp->id];
    $upload = fn (array $lines) => $this->post(route('laundry.import.upload', $params), [
        'file' => UploadedFile::fake()->createWithContent('peserta.csv', implode("\r\n", ['nisn_atau_nis;mitra;tanggal_mulai', ...$lines])."\r\n"),
    ]);

    $upload(['SMP-001;laundry  a;2026-12-01', 'SMP-001;Laundry B;2026-12-05', 'MTS-001;Laundry A;2026-12-01', 'SMP-002;Laundry X;2026-12-01', 'SMP-002;Laundry A;kemarin'])->assertRedirect()->assertSessionHasNoErrors();
    $this->get(route('laundry.import.index', $params))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('laundry/import')->where('preview.ready', 1)->where('preview.errors', 4)->where('preview.rows.0.error', null)
        ->where('preview.rows.1.error', fn (string $error): bool => str_contains($error, 'sudah menjadi peserta Laundry A')));
    $this->post(route('laundry.import.save', $params))->assertSessionHasErrors('save');
    expect(DB::table('ld_participants')->count())->toBe(0);

    $upload(['SMP-001;Laundry A;2026-12-01', 'SMP-002;Laundry B;2027-01-01'])->assertSessionHasNoErrors();
    $this->post(route('laundry.import.save', $params))->assertRedirect(route('laundry.participants.index', ['lembaga' => $this->smp->id]))->assertSessionHasNoErrors();
    expect(DB::table('ld_participants')->count())->toBe(2)
        ->and(DB::table('audit_logs')->where('action', 'laundry.participants_imported')->count())->toBe(1);
    $this->post(route('laundry.import.save', $params))->assertSessionHasErrors('save');

    $this->post(route('laundry.import.upload', $params), ['file' => UploadedFile::fake()->createWithContent('a.csv', "nis;mitra\r\n1;A\r\n")])->assertSessionHasErrors('file');
    $this->get(route('laundry.import.template', $params))->assertOk()->assertDownload('template-impor-peserta-laundry-u3-smp.xlsx');
});
