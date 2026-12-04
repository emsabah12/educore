<?php

use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Core\Application\Notification\EmailNotice;
use Modules\Core\Application\Notification\KapsoWhatsAppGateway;
use Modules\Core\Application\Notification\SendWhatsAppMessage;
use Modules\Core\Application\Notification\WhatsAppException;
use Modules\Core\Application\Notification\WhatsAppGateway;
use Modules\Core\Application\Notification\WhatsAppTemplate;
use Modules\Core\Application\Notification\WhatsAppTemplates;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Domain\Tenancy\Membership;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Domain\Attendance\AttendanceKind;
use Modules\Dormitory\Domain\Facility\Dormitory;
use Modules\Dormitory\Domain\Facility\Room;
use Modules\Dormitory\Domain\Placement\Placement;
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;
use Tests\Support\FakeWhatsAppGateway;

/*
 * Notifikasi WhatsApp lewat Kapso (PRD-010 DM-16a), dengan penyedia tiruan. Selasa 1 Des 2026 09.00; asrama Unit 1 seperti PermitTest. Pengurus mencatat,
 * Kepala Asrama & Admin Yayasan menyetujui, guru = wali kamar A-101. Ahmad punya dua orang tua: ayah (berakun email)
 * dan ibu (akun tanpa email).
 */

beforeEach(function () {
    dwaAt($this, '2026-12-01 09:00');
    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->actingAs($this->admin);
    $ponpes = CoreFixtures::node($this->tenant, 'PONPES-U1');

    $this->post(route('dormitory.dormitories.store'), ['organization_id' => $ponpes->id, 'code' => 'ASR-U1', 'name' => 'Asrama Putra Unit 1'])->assertSessionHasNoErrors();
    $dorm = Dormitory::query()->sole();
    $this->post(route('dormitory.buildings.store', ['dormitory' => $dorm->id]), ['code' => 'A', 'name' => 'Gedung A', 'gender' => 'L'])->assertSessionHasNoErrors();
    $this->room = [];

    foreach ([['A-101', 'SANTRI_PENGAWAS'], ['A-102', 'KHUSUS_SANTRI']] as [$code, $composition]) {
        $this->post(route('dormitory.rooms.store', ['building' => (string) DB::table('dm_buildings')->value('id')]), array_filter([
            'code' => $code, 'capacity_basis' => 'BED', 'composition' => $composition, 'supervisor_slots' => $composition === 'SANTRI_PENGAWAS' ? '1' : null,
        ]))->assertSessionHasNoErrors();
        $room = Room::query()->where('code', $code)->sole();
        $this->post(route('dormitory.resources.store', ['room' => $room->id]), ['kind' => 'bed', 'prefix' => 'B', 'start' => 1, 'count' => 4])->assertSessionHasNoErrors();
        $this->room[$code] = $room->id;
    }

    $this->member = [];

    foreach (['Ahmad', 'Budi', 'Eko'] as $name) {
        $this->post(route('academic.students.store'), [
            'name' => $name, 'gender' => 'L', 'organization_id' => CoreFixtures::node($this->tenant, 'U1-MA')->id, 'start_date' => '2025-07-14', 'entry_type' => 'BARU',
        ])->assertSessionHasNoErrors();
        $this->member[$name] = (string) DB::table('ac_students as s')->join('memberships as m', 'm.id', '=', 's.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', $name)->value('s.membership_id');
    }

    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('code', $code)->value('id');
    $employee = fn (string $name, ?string $membershipId) => app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $this->tenant->id, membershipId: $membershipId, name: $name, gender: Gender::Male, birthPlace: null, birthDate: null, phone: null,
        address: null, employeeNumber: null, nuptk: null, educationLevel: null, educationMajor: null,
        employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'), classificationId: null, startDate: '2020-07-01',
        organizationId: CoreFixtures::node($this->tenant, 'U1-MA')->id, positionId: $catalog(CatalogKind::Position, 'GURU'),
    ));
    $this->member['Hasan'] = $employee('Ustadz Hasan', null)->membership_id;
    $this->guru = DevAccounts::user('guru');
    $guruMembership = (string) Membership::query()->where('tenant_id', $this->tenant->id)->where('person_id', $this->guru->person_id)->value('id');
    $employee('Wali', $guruMembership);

    foreach ([['Ahmad', 'A-101', 'PENGHUNI'], ['Budi', 'A-101', 'PENGHUNI'], ['Hasan', 'A-101', 'PENGAWAS'], ['Eko', 'A-102', 'PENGHUNI']] as [$name, $room, $category]) {
        $this->post(route('dormitory.placements.store', ['room' => $this->room[$room]]), [
            'membership_id' => $this->member[$name], 'category' => $category, 'mode' => 'langsung', 'date' => '2026-11-20',
        ])->assertSessionHasNoErrors();
    }

    $this->post(route('dormitory.supervisors.store', ['room' => $this->room['A-101']]), ['membership_id' => $guruMembership, 'date' => '2026-11-20'])->assertSessionHasNoErrors();
    $this->post(route('dormitory.attendance-kinds.store', ['dormitory' => $dorm->id]), ['name' => 'Subuh', 'open_from' => '04:00', 'open_until' => '05:30'])->assertSessionHasNoErrors();
    $this->subuh = (string) AttendanceKind::query()->value('id');

    foreach (['pengurus' => 'pengurus-asrama', 'kepala' => 'kepala-asrama'] as $key => $role) {
        $this->{$key} = User::factory()->create();
        CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($this->{$key}, $this->tenant), $ponpes), $role);
    }

    // Orang tua Ahmad: satu berakun email, satu hanya username (tanpa email).
    $this->ayah = dwaGuardian($this, 'Pak Ahmad', 'ayah@contoh.test');
    $this->ibu = dwaGuardian($this, 'Bu Ahmad', null);
    $this->u1 = $ponpes->id;
    Notification::fake();
    DB::table('persons')->where('id', $this->ayah->person_id)->update(['phone' => '081234560001']);
    DB::table('persons')->where('id', $this->kepala->person_id)->update(['phone' => '081234560009']);
    $this->wa = new FakeWhatsAppGateway;
    app()->instance(WhatsAppGateway::class, $this->wa);
    $this->studentId = (string) DB::table('ac_students')->where('membership_id', $this->member['Ahmad'])->value('id');
    $this->link = fn (User $guardian): string => (string) DB::table('ac_student_guardians as g')->join('memberships as m', 'm.id', '=', 'g.guardian_membership_id')
        ->where('m.person_id', $guardian->person_id)->value('g.id');

    $this->flushSession();
});

function dwaAt(mixed $test, string $moment): void
{
    $test->travelTo(CarbonImmutable::parse($moment, BusinessClock::timezone()));
}

function dwaGuardian(mixed $test, string $name, ?string $email): User
{
    $user = User::factory()->create(['email' => $email ?? 'tmp-'.Str::random(6).'@contoh.test']);

    if ($email === null) {
        DB::table('users')->where('id', $user->id)->update(['username' => 'ortu'.Str::lower(Str::random(6)), 'email' => null]);
    }

    DB::table('persons')->where('id', $user->person_id)->update(['name' => $name]);
    $membership = CoreFixtures::member($user, $test->tenant);
    DB::table('ac_student_guardians')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $test->tenant->id,
        'student_id' => (string) DB::table('ac_students')->where('membership_id', $test->member['Ahmad'])->value('id'),
        'guardian_membership_id' => $membership->id, 'relation' => $email === null ? 'IBU' : 'AYAH', 'is_primary_contact' => $email !== null,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return $user->fresh() ?? $user;
}

function dwaPermit(mixed $test, string $name, array $data = []): string
{
    $placement = (string) Placement::query()->where('membership_id', $test->member[$name])->where('status', 'AKTIF')->value('id');
    $test->actingAs($test->pengurus)->post(route('dormitory.permits.store'), array_merge([
        'placement_id' => $placement, 'kind' => 'KELUAR', 'purpose' => 'Berobat ke klinik rahasia', 'destination' => 'Klinik Sehat',
        'planned_out' => '2026-12-01T10:00', 'planned_return' => '2026-12-01T13:00',
    ], $data))->assertRedirect()->assertSessionHasNoErrors();

    return (string) DB::table('dm_permits')->where('membership_id', $test->member[$name])->latest('created_at')->value('id');
}

/**
 * @return list<array{0: string, 1: string}> [nomor, template]
 */
function dwaSent(FakeWhatsAppGateway $wa): array
{
    return array_map(fn (array $row): array => [$row['phone'], $row['template']], $wa->sent);
}

function dwaWebhook(mixed $test, string $event, array $payload, ?string $signature = null): mixed
{
    $raw = json_encode($payload, JSON_THROW_ON_ERROR);

    return $test->call('POST', route('core.kapso.webhook'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_WEBHOOK_EVENT' => $event,
        'HTTP_X_WEBHOOK_SIGNATURE' => $signature ?? FakeWhatsAppGateway::sign($raw),
    ], $raw);
}

test('orang tua: tanpa persetujuan tidak ada WhatsApp; petugas mencatat persetujuan; izin anak terkirim tanpa keperluan', function () {
    $permit = dwaPermit($this, 'Ahmad');
    $this->actingAs($this->kepala)->post(route('dormitory.permits.approve', ['permit' => $permit]))->assertSessionHasNoErrors();
    expect(DB::table('whatsapp_messages')->where('kind', 'dormitory.child_permit')->exists())->toBeFalse();

    // Ibu tanpa nomor HP tidak bisa dicatat; ayah bisa. Hanya pengelola data siswa (bukan pengurus asrama).
    $consent = fn (User $guardian, string $on = '1') => route('academic.guardians.whatsapp', ['student' => $this->studentId, 'guardian' => ($this->link)($guardian)]);
    $this->actingAs($this->pengurus)->post($consent($this->ayah), ['aktif' => '1'])->assertNotFound();
    $this->actingAs($this->admin)->post($consent($this->ibu), ['aktif' => '1'])->assertSessionHasErrorsIn('whatsapp-'.($this->link)($this->ibu), ['whatsapp' => 'Isi nomor HP orang tua/wali ini dulu.']);
    $this->actingAs($this->admin)->post($consent($this->ayah), ['aktif' => '1'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->get(route('academic.students.show', ['student' => $this->studentId]))
        ->assertInertia(fn (Assert $page) => $page->where('student.guardians', fn ($rows) => collect($rows)->firstWhere('name', 'Pak Ahmad')['whatsapp_since'] !== null
            && collect($rows)->firstWhere('name', 'Bu Ahmad')['whatsapp_since'] === null));

    $this->actingAs($this->pengurus)->post(route('dormitory.permits.depart', ['permit' => $permit]))->assertSessionHasNoErrors();
    dwaAt($this, '2026-12-01 12:15');
    $this->actingAs($this->pengurus)->post(route('dormitory.permits.return', ['permit' => $permit]))->assertSessionHasNoErrors();

    expect(dwaSent($this->wa))->toBe([['6281234560001', 'educore_izin_anak_berangkat'], ['6281234560001', 'educore_izin_anak_kembali']])
        ->and($this->wa->sent[0]['parameters'])->toBe(['Ahmad', 'Asrama Putra Unit 1', '1 Desember 2026 09.00', 'izin keluar', '1 Desember 2026 13.00'])
        ->and(json_encode($this->wa->sent))->not->toContain('Berobat')->not->toContain('Klinik')
        ->and(DB::table('whatsapp_messages')->where('status', 'TERKIRIM')->count())->toBe(2);

    // Tanpa kredensial: dicatat NONAKTIF, aksi tetap berhasil. Dicabut petugas: tidak ada pesan lagi.
    $this->wa->configured = false;
    $this->actingAs($this->pengurus)->post(route('dormitory.violations.store'), [])->assertSessionHasErrors();
    $other = dwaPermit($this, 'Ahmad', ['planned_out' => '2026-12-01T14:00', 'planned_return' => '2026-12-01T16:00']);
    $this->actingAs($this->kepala)->post(route('dormitory.permits.approve', ['permit' => $other]))->assertSessionHasNoErrors();
    expect(DB::table('whatsapp_messages')->where('template', 'educore_izin_anak_disetujui')->value('status'))->toBe('NONAKTIF');

    $this->wa->configured = true;
    $this->actingAs($this->admin)->post($consent($this->ayah), ['aktif' => '0'])->assertSessionHasNoErrors();
    $this->actingAs($this->kepala)->post(route('dormitory.permits.cancel', ['permit' => $other]), ['reason' => 'Tidak jadi'])->assertSessionHasNoErrors();
    expect(count($this->wa->sent))->toBe(2)
        ->and(DB::table('whatsapp_consents')->whereNotNull('revoked_at')->value('revoke_source'))->toBe('PETUGAS')
        ->and(DB::table('audit_logs')->where('action', 'whatsapp.consent_granted')->exists())->toBeTrue();
});

test('petugas menyalakan sendiri, bisa mematikan per jenis; galat penyedia', function () {
    $this->actingAs($this->pengurus)->post(route('email-notifications.whatsapp'), ['aktif' => '1'])
        ->assertSessionHasErrors(['whatsapp' => 'Nomor HP Anda belum tercatat atau tidak sah. Minta petugas melengkapinya dulu.']);
    $this->actingAs($this->kepala)->post(route('email-notifications.whatsapp'), ['aktif' => '1'])->assertSessionHasNoErrors();
    $this->actingAs($this->kepala)->get(route('email-notifications.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('whatsapp.phone', '0812••••0009')->whereNot('whatsapp.since', null));

    dwaPermit($this, 'Ahmad');
    expect(dwaSent($this->wa))->toBe([['6281234560009', 'educore_izin_menunggu']])
        ->and($this->wa->sent[0]['parameters'])->toBe(['Izin keluar', 'Ahmad', 'Asrama Putra Unit 1', 'A-101', '1 Desember 2026 10.00', '1 Desember 2026 13.00']);

    // Matikan WhatsApp untuk izin menunggu saja (email tetap).
    $kinds = ['dormitory.permit_pending', 'dormitory.mutation_pending', 'dormitory.overflow_pending'];
    $this->actingAs($this->kepala)->post(route('email-notifications.update'), ['enabled' => $kinds, 'whatsapp' => ['dormitory.mutation_pending']])->assertSessionHasNoErrors();
    Notification::fake();
    dwaPermit($this, 'Budi', ['planned_out' => '2026-12-01T13:00', 'planned_return' => '2026-12-01T16:00']);
    expect(count($this->wa->sent))->toBe(1);
    Notification::assertSentOnDemand(EmailNotice::class, fn (EmailNotice $notice, array $channels, AnonymousNotifiable $to) => array_key_first($to->routes['mail']) === $this->kepala->email);

    // Galat tetap → GAGAL tanpa menggagalkan aksi; galat sementara di antrean sungguhan dilempar untuk dicoba ulang.
    $id = (string) Str::uuid7();
    DB::table('whatsapp_messages')->insert(['id' => $id, 'tenant_id' => $this->tenant->id, 'phone' => '6281234560009', 'kind' => 'dormitory.permit_pending',
        'template' => 'educore_izin_menunggu', 'parameters' => '[]', 'status' => 'ANTRE', 'created_at' => now(), 'updated_at' => now()]);
    $this->wa->failNext = new WhatsAppException('Kapso: Template tidak ditemukan', false);
    (new SendWhatsAppMessage($id))->handle($this->wa);
    expect(DB::table('whatsapp_messages')->where('id', $id)->first(['status', 'error']))->toEqual((object) ['status' => 'GAGAL', 'error' => 'Kapso: Template tidak ditemukan']);
});

test('webhook Kapso: tanda tangan, status berurutan, balasan BERHENTI mencabut persetujuan', function () {
    $this->actingAs($this->admin)->post(route('academic.guardians.whatsapp', ['student' => $this->studentId, 'guardian' => ($this->link)($this->ayah)]), ['aktif' => '1'])->assertSessionHasNoErrors();
    $permit = dwaPermit($this, 'Ahmad');
    $this->actingAs($this->kepala)->post(route('dormitory.permits.approve', ['permit' => $permit]))->assertSessionHasNoErrors();
    $status = fn (): string => (string) DB::table('whatsapp_messages')->where('provider_message_id', 'wamid.tiruan1')->value('status');
    expect($status())->toBe('TERKIRIM');

    $this->app['auth']->forgetGuards();
    dwaWebhook($this, 'whatsapp.message.delivered', ['message' => ['id' => 'wamid.tiruan1']], 'salah')->assertStatus(401);
    dwaWebhook($this, 'whatsapp.message.read', ['message' => ['id' => 'wamid.tiruan1']])->assertOk();
    dwaWebhook($this, 'whatsapp.message.delivered', ['message' => ['id' => 'wamid.tiruan1']])->assertOk();
    dwaWebhook($this, 'whatsapp.message.failed', ['message' => ['id' => 'wamid.tiruan1']])->assertOk();
    expect($status())->toBe('DIBACA');

    dwaWebhook($this, 'whatsapp.message.received', ['message' => ['from' => '6281234560001', 'type' => 'text', 'text' => ['body' => ' berhenti ']]])->assertOk();
    expect(DB::table('whatsapp_consents')->whereNull('revoked_at')->exists())->toBeFalse()
        ->and(DB::table('whatsapp_consents')->value('revoke_source'))->toBe('BALASAN');

    // Catatan lebih dari 180 hari dihapus.
    DB::table('whatsapp_messages')->update(['created_at' => now()->subDays(181)]);
    $this->artisan('notifications:prune-whatsapp')->expectsOutput('1 catatan pesan WhatsApp dihapus.');
});

test('penyedia Kapso: format permintaan Cloud API, galat tetap vs sementara, tanda tangan webhook', function () {
    config(['services.kapso.api_key' => 'kunci-uji', 'services.kapso.phone_number_id' => '123456', 'services.kapso.webhook_secret' => 'rahasia']);
    Http::preventStrayRequests();
    Http::fake([
        'api.kapso.ai/meta/whatsapp/v24.0/123456/messages' => Http::sequence()
            ->push(['messages' => [['id' => 'wamid.ASLI']]])
            ->push(['error' => ['message' => 'Template name does not exist']], 400)
            ->push('Server error', 503),
    ]);
    $gateway = new KapsoWhatsAppGateway;

    expect($gateway->isConfigured())->toBeTrue()
        ->and($gateway->sendTemplate('6281234560001', new WhatsAppTemplate('educore_izin_anak_kembali', ['Ahmad', 'Asrama', '1 Desember 2026 12.15'])))->toBe('wamid.ASLI');
    Http::assertSent(fn ($request) => $request->hasHeader('X-API-Key', 'kunci-uji')
        && $request['to'] === '6281234560001' && $request['type'] === 'template'
        && $request['template']['name'] === 'educore_izin_anak_kembali' && $request['template']['language']['code'] === 'id'
        && $request['template']['components'][0]['parameters'][2] === ['type' => 'text', 'text' => '1 Desember 2026 12.15']);

    try {
        $gateway->sendTemplate('6281234560001', new WhatsAppTemplate('x', []));
        $this->fail('Harus galat');
    } catch (WhatsAppException $exception) {
        expect($exception->retryable)->toBeFalse()->and($exception->getMessage())->toBe('Kapso: Template name does not exist');
    }

    try {
        $gateway->sendTemplate('6281234560001', new WhatsAppTemplate('x', []));
        $this->fail('Harus galat');
    } catch (WhatsAppException $exception) {
        expect($exception->retryable)->toBeTrue();
    }

    expect($gateway->verifyWebhook('{"a":1}', hash_hmac('sha256', '{"a":1}', 'rahasia')))->toBeTrue()
        ->and($gateway->verifyWebhook('{"a":1}', 'palsu'))->toBeFalse();
});

test('batas bulanan: lewat batas dicatat BATAS, kartu Beranda, kirim ulang setelah batas dinaikkan; hanya Admin Yayasan', function () {
    $this->actingAs($this->pengurus)->get(route('core.whatsapp.index'))->assertForbidden();
    $this->actingAs($this->admin)->post(route('core.whatsapp.limit'), ['limit' => '0'])->assertSessionHasErrors(['limit' => 'Batas minimal 1 pesan, atau kosongkan untuk tanpa batas.']);
    $this->actingAs($this->admin)->post(route('core.whatsapp.limit'), ['limit' => '1'])->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->post(route('academic.guardians.whatsapp', ['student' => $this->studentId, 'guardian' => ($this->link)($this->ayah)]), ['aktif' => '1'])->assertSessionHasNoErrors();
    $permit = dwaPermit($this, 'Ahmad');
    $this->actingAs($this->kepala)->post(route('dormitory.permits.approve', ['permit' => $permit]))->assertSessionHasNoErrors();
    $this->actingAs($this->pengurus)->post(route('dormitory.permits.depart', ['permit' => $permit]))->assertSessionHasNoErrors();

    expect(DB::table('whatsapp_messages')->orderBy('created_at')->orderBy('id')->pluck('status')->all())->toBe(['TERKIRIM', 'BATAS'])
        ->and(count($this->wa->sent))->toBe(1);
    $this->actingAs($this->admin)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards) => collect($cards)->firstWhere('key', 'core.whatsapp_quota')['tone'] === 'danger'));

    $this->actingAs($this->admin)->get(route('core.whatsapp.index'))
        ->assertInertia(fn (Assert $page) => $page->component('core/whatsapp-monitor')
            ->where('used', 1)->where('limit', 1)->where('billed', 1)->where('cost', 357)
            ->where('statuses.BATAS', 1)->where('byKind.0.label', 'Izin anak di asrama')
            ->where('problems.0.status', 'BATAS')->where('problems.0.phone', '0812••••0001')->where('problems.0.can_resend', true));

    $blocked = (string) DB::table('whatsapp_messages')->where('status', 'BATAS')->value('id');
    $this->actingAs($this->admin)->post(route('core.whatsapp.resend', ['message' => $blocked]))
        ->assertSessionHasErrorsIn("whatsapp-resend-{$blocked}", ['form' => 'Batas pesan WhatsApp bulan ini sudah tercapai. Naikkan batas dulu.']);
    $this->actingAs($this->admin)->post(route('core.whatsapp.limit'), ['limit' => '5'])->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('core.whatsapp.resend', ['message' => $blocked]))->assertSessionHasNoErrors();

    expect(DB::table('whatsapp_messages')->where('id', $blocked)->value('status'))->toBe('TERKIRIM')
        ->and($this->wa->sent[1]['template'])->toBe('educore_izin_anak_berangkat')
        ->and(DB::table('audit_logs')->where('action', 'whatsapp.limit_changed')->count())->toBe(2)
        ->and(DB::table('audit_logs')->where('action', 'whatsapp.resent')->exists())->toBeTrue();
    $this->actingAs($this->admin)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('cards', fn ($cards) => collect($cards)->firstWhere('key', 'core.whatsapp_quota') === null));
});

test('perintah whatsapp:templates & whatsapp:test; penyedia Kapso menolak jelas bila kunci kosong', function () {
    $this->artisan('whatsapp:templates')
        ->expectsTable(['Template', 'Status'], collect(app(WhatsAppTemplates::class)->all())->map(fn ($t) => [$t['name'], 'BELUM ADA'])->all())
        ->expectsOutput('Ajukan yang belum ada: php artisan whatsapp:templates --ajukan')
        ->assertSuccessful();
    $this->artisan('whatsapp:templates --ajukan')->assertSuccessful();
    expect($this->wa->templates)->toHaveCount(8)->each->toBe('PENDING');

    $this->artisan('whatsapp:test 12')->expectsOutput('Nomor tidak sah. Contoh: 081234567890 atau 6281234567890.')->assertFailed();
    $this->artisan('whatsapp:test 081234560001 --template=tidak_ada')->assertFailed();
    $this->artisan('whatsapp:test 081234560001')->expectsOutput('Terkirim ke 6281234560001 (educore_izin_anak_kembali). Kode pesan: wamid.tiruan1')->assertSuccessful();
    expect($this->wa->sent[0]['parameters'])->toBe(['Ahmad', 'Asrama Putra Unit 1', '1 Desember 2026 12.15']);

    $this->wa->failNext = new WhatsAppException('Kapso: (#132001) Template name does not exist in the translation', false);
    $this->artisan('whatsapp:test 081234560001')
        ->expectsOutput('Template belum ada/belum disetujui dalam bahasa ini. Cek: php artisan whatsapp:templates')->assertFailed();

    config(['services.kapso.api_key' => '', 'services.kapso.phone_number_id' => '']);
    expect(fn () => (new KapsoWhatsAppGateway)->sendTemplate('6281234560001', new WhatsAppTemplate('x', [])))
        ->toThrow(WhatsAppException::class, 'KAPSO_API_KEY atau KAPSO_PHONE_NUMBER_ID belum diisi');

    config(['services.kapso.api_key' => 'kunci-uji', 'services.kapso.business_account_id' => '999']);
    Http::preventStrayRequests();
    Http::fake([
        'api.kapso.ai/meta/whatsapp/v24.0/999/message_templates?*' => Http::response(['data' => [
            ['name' => 'educore_izin_anak_kembali', 'language' => 'id', 'status' => 'APPROVED'],
            ['name' => 'educore_izin_anak_kembali', 'language' => 'en_US', 'status' => 'REJECTED'],
        ]]),
        'api.kapso.ai/meta/whatsapp/v24.0/999/message_templates' => Http::response(['id' => '1', 'status' => 'PENDING']),
    ]);
    $gateway = new KapsoWhatsAppGateway;
    expect($gateway->templateStatuses(['educore_izin_anak_kembali']))->toBe(['educore_izin_anak_kembali' => 'APPROVED'])
        ->and($gateway->createTemplate('educore_x', 'Teks {{1}} akhir.', ['A']))->toBe('PENDING');
    Http::assertSent(fn ($request) => $request->method() === 'POST' && $request['category'] === 'UTILITY' && $request['language'] === 'id'
        && $request['components'][0]['example']['body_text'] === [['A']] && $request->hasHeader('X-API-Key', 'kunci-uji'));
});
