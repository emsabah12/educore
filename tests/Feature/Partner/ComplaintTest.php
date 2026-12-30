<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Application\Guardian\GuardianAccounts;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Partner\Application\Partner\ManagePartners;
use Modules\Partner\Application\Partner\PartnerInput;
use Modules\Partner\Domain\Complaint\Complaint;
use Modules\Partner\Domain\Partner\BusinessKind;
use Modules\Partner\Domain\Partner\Partner;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;
use Tests\Support\NoticeFixtures;

/*
 * Komplain kinerja mitra MT-3 (PRD-015 §8a, §11: MT-U12, MT-U13, MT-U14). "Hari ini" 30 Desember 2026.
 * SMP Unit 3: Ahmad (ibunya Siti Aminah, punya akun) dilayani mitra A; Citra (anak orang lain) dilayani mitra B.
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

    foreach ([['Ahmad', ['relation' => 'IBU', 'name' => 'Siti Aminah', 'gender' => 'P', 'phone' => '081311112222']], ['Citra', ['relation' => 'AYAH', 'name' => 'Joko']]] as [$name, $guardian]) {
        $this->post(route('academic.students.store'), [
            'name' => $name, 'gender' => 'L', 'organization_id' => $this->smp->id, 'start_date' => '2026-07-13', 'entry_type' => 'BARU', 'guardians' => [$guardian], 'primary_guardian' => 0,
        ])->assertSessionHasNoErrors();
    }

    $this->a = ptcPartner($this->tenant, 'Laundry A', $this->smp);
    $this->b = ptcPartner($this->tenant, 'Laundry B', $this->smp);

    foreach ([['Ahmad', $this->a], ['Citra', $this->b]] as [$name, $partner]) {
        $this->post(route('laundry.participants.store'), [
            'organization_id' => $this->smp->id, 'enrollment_id' => ptcStudent($name)->enrollment_id, 'partner_id' => $partner->id, 'start_on' => '2026-12-01',
        ])->assertSessionHasNoErrors();
    }

    $ahmad = ptcStudent('Ahmad');
    app(GuardianAccounts::class)->provision($this->tenant->id, $ahmad->id, (string) DB::table('ac_student_guardians')->where('student_id', $ahmad->id)->value('id'));
    $this->siti = User::query()->where('username', '081311112222')->sole();
    $this->siti->forceFill(['must_change_password' => false])->save();
    CoreFixtures::syncAccess();
});

function ptcPartner(Tenant $tenant, string $name, Organization $organization): Partner
{
    $manage = app(ManagePartners::class);
    $partner = $manage->create($tenant->id, PartnerInput::from([
        'name' => $name, 'contact_name' => 'PJ', 'phone' => '081234567890', 'bank_name' => 'BJB', 'account_number' => '123456789', 'account_holder' => 'PJ',
    ]));
    $manage->addUnit($partner, $organization->id, BusinessKind::Laundry);

    return $partner;
}

function ptcStudent(string $name): object
{
    return DB::table('ac_students as s')->join('memberships as m', 'm.id', '=', 's.membership_id')->join('persons as p', 'p.id', '=', 'm.person_id')
        ->join('ac_enrollments as e', 'e.student_id', '=', 's.id')->where('p.name', $name)->first(['s.id', 's.membership_id', 'e.id as enrollment_id']);
}

function ptcUnit(Partner $partner): string
{
    return (string) DB::table('pt_partner_units')->where('partner_id', $partner->id)->value('id');
}

function ptcLogin(mixed $test, User $user): void
{
    $test->flushSession();
    $test->actingAs($user);
}

function ptcStaff(mixed $test, string $role, Organization $organization): User
{
    $user = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($user, $test->tenant), $organization), $role);
    ptcLogin($test, $user);

    return $user;
}

/** Akun orang mitra; mengembalikan pengguna yang siap login. */
function ptcPartnerUser(mixed $test, Partner $partner, string $username): User
{
    ptcLogin($test, $test->admin);
    $test->post(route('partner.members.store', ['partner' => $partner->id]), ['name' => $username, 'username' => $username])->assertSessionHasNoErrors();
    $user = User::query()->where('username', $username)->sole();
    $user->forceFill(['must_change_password' => false])->save();

    return $user;
}

function ptcFromGuardian(mixed $test, string $body = 'Seragam putih kembali dalam keadaan luntur.'): Complaint
{
    ptcLogin($test, $test->siti);
    $test->post(route('laundry.child-complaints.store', ['student' => ptcStudent('Ahmad')->id]), ['partner' => "{$test->a->id}:{$test->smp->id}", 'body' => $body])->assertRedirect()->assertSessionHasNoErrors();

    return Complaint::query()->withoutGlobalScope('tenant')->latest('id')->firstOrFail();
}

test('orang tua: tombol muncul, hanya mitra anaknya, anak orang lain 404 (MT-U14); melihat status dan tanggapan', function () {
    $ahmad = ptcStudent('Ahmad')->id;
    ptcLogin($this, $this->siti);
    $this->get(route('academic.my-children.show', ['student' => $ahmad]))->assertInertia(fn (Assert $page) => $page->where('links', fn ($links): bool => collect($links)->contains('suffix', 'komplain-laundry')));
    $this->get(route('laundry.child-complaints.index', ['student' => $ahmad]))->assertOk()->assertInertia(fn (Assert $page) => $page->component('laundry/child-complaints')
        ->has('partners', 1)->where('partners.0.label', 'Laundry A')->has('complaints', 0));

    $url = route('laundry.child-complaints.store', ['student' => $ahmad]);
    $this->post($url, ['partner' => "{$this->b->id}:{$this->smp->id}", 'body' => 'Mitra yang bukan melayani.'])->assertSessionHasErrorsIn('complaint', ['partner']);
    $this->post($url, ['partner' => "{$this->a->id}:{$this->smp->id}", 'body' => 'pendek'])->assertSessionHasErrorsIn('complaint', ['body']);
    $this->post($url, ['partner' => "{$this->a->id}:{$this->smp->id}", 'body' => str_repeat('a', 501)])->assertSessionHasErrorsIn('complaint', ['body']);
    $other = ['student' => ptcStudent('Citra')->id];
    $this->get(route('laundry.child-complaints.index', $other))->assertNotFound();
    $this->post(route('laundry.child-complaints.store', $other), ['partner' => "{$this->b->id}:{$this->smp->id}", 'body' => 'Bukan anak saya ini.'])->assertNotFound();
    expect(DB::table('pt_complaints')->count())->toBe(0);

    $this->post($url, ['partner' => "{$this->a->id}:{$this->smp->id}", 'body' => "Seragam luntur.\r\nSudah dua kali."])->assertSessionHasNoErrors();
    $this->get(route('laundry.child-complaints.index', ['student' => $ahmad]))->assertInertia(fn (Assert $page) => $page->has('complaints', 1)
        ->where('complaints.0.status', 'BARU')->where('complaints.0.body', "Seragam luntur.\nSudah dua kali.")->missing('complaints.0.reporter'));
});

test('mitra: yang belum diteruskan atau milik mitra lain tidak terlihat dan 404 (MT-U12); diteruskan → uraian tampil tanpa pelapor (MT-U13)', function () {
    $complaint = ptcFromGuardian($this);
    $a = ptcPartnerUser($this, $this->a, 'pj.a');
    $b = ptcPartnerUser($this, $this->b, 'pj.b');
    $respond = route('partner.my-complaints.respond', ['complaint' => $complaint->id]);
    $answer = ['response' => 'Mohon maaf, akan kami ganti.'];

    ptcLogin($this, $a);
    $this->get(route('partner.my-complaints.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('complaints.rows', 0));
    $this->post($respond, $answer)->assertNotFound();

    ptcLogin($this, $this->admin);
    $this->post(route('partner.complaints.forward', ['complaint' => $complaint->id]))->assertSessionHasNoErrors();

    ptcLogin($this, $b);
    $this->get(route('partner.my-complaints.index'))->assertInertia(fn (Assert $page) => $page->has('complaints.rows', 0));
    $this->post($respond, $answer)->assertNotFound();

    ptcLogin($this, $a);
    $this->get(route('partner.my-complaints.index'))->assertOk()->assertDontSee('Siti Aminah')->assertDontSee('Orang tua')->assertInertia(fn (Assert $page) => $page
        ->component('partner/my-complaints')->has('complaints.rows', 1)->where('complaints.rows.0.body', $complaint->body)->where('complaints.rows.0.student', 'Ahmad')
        ->missing('complaints.rows.0.reporter')->missing('complaints.rows.0.source')->missing('complaints.rows.0.source_label'));
    $this->get(route('partner.complaints.index'))->assertForbidden();
    $this->post($respond, ['response' => 'ok'])->assertSessionHasErrorsIn("respond-{$complaint->id}", ['response']);
    $this->post($respond, $answer)->assertSessionHasNoErrors();
    $this->post($respond, ['response' => 'Tanggapan kedua ini.'])->assertSessionHasErrorsIn("respond-{$complaint->id}", ['form']);

    // Pegawai mitra tidak membuka komplain (§6.3).
    $this->post(route('partner.my-business.employees.store'), ['name' => 'Pegawai A', 'username' => 'pegawai.a'])->assertSessionHasNoErrors();
    $staff = User::query()->where('username', 'pegawai.a')->sole();
    $staff->forceFill(['must_change_password' => false])->save();
    ptcLogin($this, $staff);
    $this->get(route('partner.my-complaints.index'))->assertForbidden();
    $this->post($respond, $answer)->assertForbidden();

    ptcLogin($this, $this->admin);
    $this->post(route('partner.complaints.close', ['complaint' => $complaint->id]))->assertSessionHasNoErrors();
    ptcLogin($this, $this->siti);
    $this->get(route('laundry.child-complaints.index', ['student' => ptcStudent('Ahmad')->id]))->assertInertia(fn (Assert $page) => $page
        ->where('complaints.0.status', 'SELESAI')->where('complaints.0.response', 'Mohon maaf, akan kami ganti.'));

    expect((string) DB::table('audit_logs')->where('action', 'like', 'partner.complaint_%')->pluck('changes')->implode(' '))->not->toContain('luntur')->not->toContain('maaf')
        ->and(DB::table('audit_logs')->where('action', 'like', 'partner.complaint_%')->count())->toBe(4);
});

test('pengurus asrama mencatat, juga atas nama santri; hanya melihat miliknya dan tidak bisa meneruskan', function () {
    $guardian = ptcFromGuardian($this);
    ptcStaff($this, 'pengurus-asrama', $this->smp);
    $unit = ptcUnit($this->a);
    $this->getJson(route('partner.complaints.search', ['lembaga' => $unit, 'q' => 'ahm']))->assertOk()->assertJsonPath('results.0.name', 'Ahmad')->assertJsonPath('results.0.enrollment_id', ptcStudent('Ahmad')->membership_id);
    $this->getJson(route('partner.complaints.search', ['lembaga' => $unit, 'q' => 'cit']))->assertOk()->assertJsonCount(0, 'results');

    $store = fn (array $input) => $this->post(route('partner.complaints.store'), ['unit' => $unit, 'body' => 'Cucian sering terlambat kembali.', ...$input]);
    $store(['on_behalf' => '1'])->assertSessionHasErrorsIn('create', ['student']);
    $store(['student' => ptcStudent('Citra')->membership_id])->assertSessionHasErrorsIn('create', ['student']);
    $store(['student' => 'x'])->assertSessionHasErrorsIn('create', ['student']);
    $store(['unit' => ''])->assertSessionHasErrorsIn('create', ['unit']);
    $store([])->assertSessionHasNoErrors();
    $store(['on_behalf' => '1', 'student' => ptcStudent('Ahmad')->membership_id])->assertSessionHasNoErrors();
    expect(DB::table('pt_complaints')->orderBy('id')->pluck('source')->all())->toBe(['WALI', 'PENGURUS', 'SANTRI']);

    $this->get(route('partner.complaints.index'))->assertOk()->assertDontSee('Siti Aminah')->assertInertia(fn (Assert $page) => $page->component('partner/complaints')
        ->has('complaints.rows', 2)->where('complaints.rows.0.can_manage', false)->where('summary', null)->has('options.units', 2));
    $own = (string) DB::table('pt_complaints')->where('source', 'PENGURUS')->value('id');
    $this->post(route('partner.complaints.forward', ['complaint' => $own]))->assertForbidden();
    $this->post(route('partner.complaints.forward', ['complaint' => $guardian->id]))->assertNotFound();
});

test('penanganan: tolak wajib alasan, langkah tidak bisa diulang, tutup tanpa tanggapan boleh; lembaga lain 404', function () {
    $complaint = ptcFromGuardian($this);
    $url = fn (string $step): string => route("partner.complaints.{$step}", ['complaint' => $complaint->id]);

    ptcStaff($this, 'kepala-lembaga', $this->mts);
    $this->get(route('partner.complaints.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('complaints.rows', 0)->has('options.partners', 0)->has('summary.rows', 0));
    $this->post($url('forward'))->assertNotFound();
    $this->post(route('partner.complaints.store'), ['unit' => ptcUnit($this->a), 'body' => 'Dari lembaga yang salah.'])->assertNotFound();
    ptcStaff($this, 'bendahara', $this->smp);
    $this->get(route('partner.complaints.index'))->assertForbidden();

    ptcStaff($this, 'kepala-lembaga', $this->smp);
    $this->get(route('partner.complaints.index'))->assertInertia(fn (Assert $page) => $page->has('complaints.rows', 1)->where('complaints.rows.0.reporter', 'Siti Aminah')->where('complaints.rows.0.can_manage', true)
        ->where('summary.rows.0.partner', 'Laundry A')->where('summary.rows.0.counts', [0, 0, 0, 0, 0, 1]));
    $this->post($url('close'))->assertSessionHasErrorsIn("close-{$complaint->id}", ['form']);
    $this->post($url('reject'), ['reason' => 'x'])->assertSessionHasErrorsIn("reject-{$complaint->id}", ['reason']);
    $this->post($url('reject'), ['reason' => 'Bukan urusan laundry'])->assertSessionHasNoErrors();
    $this->post($url('forward'))->assertSessionHasErrorsIn("forward-{$complaint->id}", ['form']);
    $this->get(route('partner.complaints.index'))->assertInertia(fn (Assert $page) => $page->has('summary.rows', 0));

    $complaint = ptcFromGuardian($this, 'Kaos kaki hilang sebelah lagi.');
    ptcLogin($this, $this->admin);
    $this->post(route('partner.complaints.forward', ['complaint' => $complaint->id]))->assertSessionHasNoErrors();
    $this->post(route('partner.complaints.close', ['complaint' => $complaint->id]))->assertSessionHasNoErrors();
    expect($complaint->refresh()->status->value)->toBe('SELESAI')->and($complaint->response)->toBeNull();
});

test('sesudah berhenti masih bisa komplain 30 hari; database menjaga urutan langkah', function () {
    $participant = DB::table('ld_participants')->where('enrollment_id', ptcStudent('Ahmad')->enrollment_id)->value('id');
    $this->post(route('laundry.participants.stop', ['participant' => $participant]), ['last_on' => '2026-12-31', 'reason' => 'Cuci sendiri'])->assertSessionHasNoErrors();
    ptcLogin($this, $this->siti);
    $index = route('laundry.child-complaints.index', ['student' => ptcStudent('Ahmad')->id]);
    $this->travelTo(CarbonImmutable::parse('2027-01-30 09:00:00', BusinessClock::timezone()));
    $this->get($index)->assertInertia(fn (Assert $page) => $page->has('partners', 1));
    $complaint = ptcFromGuardian($this);
    $this->travelTo(CarbonImmutable::parse('2027-01-31 09:00:00', BusinessClock::timezone()));
    $this->get($index)->assertOk()->assertInertia(fn (Assert $page) => $page->has('partners', 0)->has('complaints', 1));

    $try = fn (array $values): Closure => fn () => DB::transaction(fn () => DB::table('pt_complaints')->where('id', $complaint->id)->update($values));
    expect($try(['status' => 'DITANGGAPI', 'reviewed_at' => now()]))->toThrow(QueryException::class)
        ->and($try(['status' => 'SELESAI', 'reviewed_at' => now()]))->toThrow(QueryException::class)
        ->and($try(['student_membership_id' => null]))->toThrow(QueryException::class);
});

test('kartu Beranda: jumlah komplain baru sesuai cakupan penangani; yang tidak menangani tidak melihatnya', function () {
    $complaint = ptcFromGuardian($this);
    $card = function (): ?array {
        $found = null;
        $this->get(route('dashboard'))->assertOk()->assertInertia(function (Assert $page) use (&$found): void {
            $found = collect($page->toArray()['props']['cards'])->firstWhere('key', 'partner.complaints_new');
        });

        return $found;
    };
    ptcStaff($this, 'kepala-lembaga', $this->smp);
    expect($card())->toMatchArray(['value' => 1, 'tone' => 'warning', 'href' => '/mitra/komplain?status=BARU']);
    $this->post(route('partner.complaints.forward', ['complaint' => $complaint->id]))->assertSessionHasNoErrors();
    expect($card())->toMatchArray(['value' => 0, 'tone' => 'default']);
    ptcFromGuardian($this, 'Kaos kaki hilang sebelah lagi.');
    ptcStaff($this, 'kepala-lembaga', $this->mts);
    expect($card()['value'] ?? null)->toBe(0);
    ptcStaff($this, 'pengurus-asrama', $this->smp);
    expect($card())->toBeNull();
});

test('notifikasi komplain: penangani, penanggung jawab mitra tanpa nama pelapor, lalu pelapor (PRD-016 NT-3)', function () {
    $a = ptcPartnerUser($this, $this->a, 'pj.a');
    $b = ptcPartnerUser($this, $this->b, 'pj.b');
    ptcLogin($this, $a);
    $this->post(route('partner.my-business.employees.store'), ['name' => 'Pegawai A', 'username' => 'pegawai.a'])->assertSessionHasNoErrors();
    $employee = User::query()->where('username', 'pegawai.a')->sole();
    $head = ptcStaff($this, 'kepala-lembaga', $this->smp);
    $other = ptcStaff($this, 'kepala-lembaga', $this->mts);
    $kinds = fn (User $user): array => array_column(NoticeFixtures::inbox($user, 'partner.'), 'kind');

    $complaint = ptcFromGuardian($this);
    expect($kinds($head))->toBe(['partner.complaint_new'])->and($kinds($this->admin))->toBe(['partner.complaint_new'])
        ->and($kinds($other))->toBe([])->and($kinds($a))->toBe([])->and($kinds($this->siti))->toBe([])
        ->and(NoticeFixtures::inbox($head, 'partner.')[0]->path)->toBe('/mitra/komplain?status=BARU');

    ptcLogin($this, $this->admin);
    $this->post(route('partner.complaints.forward', ['complaint' => $complaint->id]))->assertSessionHasNoErrors();
    expect($kinds($a))->toBe(['partner.complaint_forwarded'])->and($kinds($b))->toBe([])->and($kinds($employee))->toBe([]);
    $toPartner = NoticeFixtures::inbox($a, 'partner.')[0];
    expect($toPartner->title.$toPartner->body)->not->toContain('Siti')->not->toContain('Ahmad')->not->toContain('luntur')->not->toContain('Orang tua')
        ->and($toPartner->path)->toBe('/usaha-saya/komplain');

    ptcLogin($this, $a);
    $this->post(route('partner.my-complaints.respond', ['complaint' => $complaint->id]), ['response' => 'Mohon maaf, akan kami ganti.'])->assertSessionHasNoErrors();
    $answered = NoticeFixtures::inbox($this->siti, 'partner.');
    expect($answered)->toHaveCount(1)->and($answered[0]->kind)->toBe('partner.complaint_answered')->and($answered[0]->body)->not->toContain('maaf')
        ->and($answered[0]->path)->toBe('/anak-saya/'.ptcStudent('Ahmad')->id.'/komplain-laundry');
    ptcLogin($this, $this->siti);
    $this->get($answered[0]->path)->assertOk();

    // Ditutup tidak mengirim apa pun; ditolak → pelapor, alasannya dibaca di aplikasi.
    ptcLogin($this, $this->admin);
    $this->post(route('partner.complaints.close', ['complaint' => $complaint->id]))->assertSessionHasNoErrors();
    $second = ptcFromGuardian($this, 'Kaos kaki hilang sebelah lagi.');
    ptcLogin($this, $this->admin);
    $this->post(route('partner.complaints.reject', ['complaint' => $second->id]), ['reason' => 'Bukan urusan laundry'])->assertSessionHasNoErrors();
    expect($kinds($this->siti))->toBe(['partner.complaint_answered', 'partner.complaint_rejected'])
        ->and(NoticeFixtures::inbox($this->siti, 'partner.')[1]->body)->not->toContain('Bukan urusan');
});

test('petugas yang menangani sekaligus mencatat tidak menerima kabar dari aksinya sendiri', function () {
    $head = ptcStaff($this, 'kepala-lembaga', $this->smp);
    $this->post(route('partner.complaints.store'), ['unit' => ptcUnit($this->a), 'body' => 'Cucian sering terlambat kembali.'])->assertSessionHasNoErrors();
    expect(NoticeFixtures::inbox($head, 'partner.'))->toBe([]);

    ptcLogin($this, $this->admin);
    $this->post(route('partner.complaints.reject', ['complaint' => DB::table('pt_complaints')->value('id')]), ['reason' => 'Sudah selesai'])->assertSessionHasNoErrors();
    expect(NoticeFixtures::inbox($head, 'partner.'))->toHaveCount(1)->and(NoticeFixtures::inbox($head, 'partner.')[0]->path)->toBe('/mitra/komplain');
});
