<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Core\Application\Attendance\AttendanceCards as CoreCards;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Database\Seeders\HrCatalogSeeder;
use Modules\HR\Domain\Catalog\CatalogKind;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Kartu presensi pegawai (PRD-001 §22.1, HR-11a). "Hari ini" Selasa 1 Des 2026.
 * Budi, Citra (MA Unit 1), Dedi (SMK Unit 3). Admin Yayasan semua lembaga; Kepala Unit 1 hanya Unit 1.
 * Pembaca kartu mengetik nomor chip, mis. "04:A1:B2:C3:D4:E5:F6".
 */

function kprEmployee(mixed $test, string $name, string $organizationCode): string
{
    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $test->tenant->id)->where('code', $code)->value('id');

    return app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $test->tenant->id, membershipId: null, name: $name, gender: Gender::Male,
        birthPlace: null, birthDate: null, phone: null, address: null, employeeNumber: null, nuptk: null,
        educationLevel: null, educationMajor: null, employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'),
        classificationId: null, startDate: '2020-07-01', organizationId: CoreFixtures::node($test->tenant, $organizationCode)->id,
        positionId: $catalog(CatalogKind::Position, 'GURU'),
    ))->id;
}

function kprRegister(mixed $test, string $employeeId, string $uid, string $kind = 'EKTP'): mixed
{
    return $test->from('/pegawai/presensi/kartu')->post(route('hr.attendance-cards.store', $employeeId), ['card_uid' => $uid, 'kind' => $kind]);
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 08:00:00', BusinessClock::timezone()));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->ma = CoreFixtures::node($this->tenant, 'U1-MA')->id;
    $this->budi = kprEmployee($this, 'Budi', 'U1-MA');
    $this->citra = kprEmployee($this, 'Citra', 'U1-MA');
    $this->dedi = kprEmployee($this, 'Dedi', 'U3-SMK');

    $this->actingAs(DevAccounts::user('admin.yayasan'));
});

test('daftar e-KTP: hanya sidik digital + 4 karakter terakhir yang disimpan, nomor chip tidak masuk sesi/audit', function () {
    kprRegister($this, $this->budi, '04:A1:B2:C3:D4:E5:F6')
        ->assertRedirect('/pegawai/presensi/kartu')
        ->assertSessionHasNoErrors()
        ->assertSessionMissing('_old_input');

    $card = DB::table('attendance_cards')->sole();
    expect($card->membership_id)->toBe(DB::table('hr_employees')->where('id', $this->budi)->value('membership_id'))
        ->and($card->kind)->toBe('EKTP')
        ->and($card->hint)->toBe('E5F6')
        ->and($card->status)->toBe('AKTIF')
        ->and($card->fingerprint)->toBe(CoreCards::fingerprint('04A1B2C3D4E5F6'))
        ->and(json_encode($card))->not->toContain('04A1B2');

    $audit = DB::table('audit_logs')->where('action', AuditAction::CARD_REGISTERED)->sole();
    expect(json_decode((string) $audit->changes, true))->toEqual(['jenis' => 'e-KTP', 'akhiran' => 'E5F6'])
        ->and((string) $audit->changes)->not->toContain('04A1');

    // Pemilik kartu dikenali walau pembaca/pengetikan beda format (spasi, huruf kecil) — dipakai kios HR-11b.
    expect(app(CoreCards::class)->ownerOf($this->tenant->id, '04 a1 b2 c3 d4 e5 f6'))->toBe(DB::table('hr_employees')->where('id', $this->budi)->value('membership_id'))
        ->and(app(CoreCards::class)->ownerOf($this->tenant->id, '0499999999'))->toBeNull();
});

test('satu kartu satu pegawai, maks. 2 kartu aktif, nomor tak terbaca & pegawai berhenti ditolak', function () {
    kprRegister($this, $this->budi, '04A1B2C3D4E5F6')->assertSessionHasNoErrors();

    kprRegister($this, $this->budi, '04a1b2c3d4e5f6')
        ->assertSessionHasErrors(['card_uid' => 'Kartu ini sudah terdaftar untuk orang ini.'])
        ->assertSessionHas('_old_input.kind', 'EKTP')
        ->assertSessionMissing('_old_input.card_uid');
    kprRegister($this, $this->citra, '04-A1-B2-C3-D4-E5-F6')
        ->assertSessionHasErrors(['card_uid' => 'Kartu ini sudah terdaftar atas nama Budi. Cabut dulu di sana bila memang salah daftar.']);

    kprRegister($this, $this->budi, '3512345678', 'LAINNYA')->assertSessionHasNoErrors();
    kprRegister($this, $this->budi, '0011223344')
        ->assertSessionHasErrors(['card_uid' => 'Orang ini sudah punya 2 kartu aktif. Cabut salah satu dulu.']);

    kprRegister($this, $this->citra, 'kartu!')
        ->assertSessionHasErrors(['card_uid' => 'Nomor kartu tidak terbaca. Klik kotak isian lalu tempelkan kartu ke pembaca sekali lagi.']);
    kprRegister($this, $this->citra, '0011223344', 'SIM')->assertSessionHasErrors(['kind']);

    DB::table('hr_employees')->where('id', $this->dedi)->update(['status' => 'BERHENTI']);
    kprRegister($this, $this->dedi, '0011223344')->assertSessionHasErrors('card_uid');

    expect(DB::table('attendance_cards')->where('status', 'AKTIF')->count())->toBe(2);

    // Database menjaga: kartu aktif yang sama tidak bisa dimiliki dua pegawai.
    $card = DB::table('attendance_cards')->where('hint', 'E5F6')->sole();
    expect(fn () => DB::table('attendance_cards')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $this->tenant->id, 'membership_id' => DB::table('hr_employees')->where('id', $this->citra)->value('membership_id'), 'kind' => 'EKTP',
        'fingerprint' => $card->fingerprint, 'hint' => 'E5F6', 'status' => 'AKTIF', 'created_at' => now(), 'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

test('cabut kartu: tidak dikenali lagi, bisa didaftarkan ke pegawai lain; riwayat tetap', function () {
    kprRegister($this, $this->budi, '04A1B2C3D4E5F6')->assertSessionHasNoErrors();
    $card = DB::table('attendance_cards')->sole();

    $this->post(route('hr.attendance-cards.revoke', [$this->budi, $card->id]))->assertSessionHasNoErrors();
    $this->post(route('hr.attendance-cards.revoke', [$this->budi, $card->id]))->assertSessionHasErrors(['form' => 'Kartu ini sudah dicabut.']);
    $this->post(route('hr.attendance-cards.revoke', [$this->citra, $card->id]))->assertSessionHasErrors(['form' => 'Kartu tidak ditemukan.']);

    expect(app(CoreCards::class)->ownerOf($this->tenant->id, '04A1B2C3D4E5F6'))->toBeNull();
    kprRegister($this, $this->citra, '04A1B2C3D4E5F6')->assertSessionHasNoErrors();

    expect(DB::table('attendance_cards')->where('membership_id', DB::table('hr_employees')->where('id', $this->budi)->value('membership_id'))->value('status'))->toBe('DICABUT')
        ->and(DB::table('audit_logs')->where('action', AuditAction::CARD_REVOKED)->count())->toBe(1);

    $this->get(route('hr.employees.show', $this->budi).'?tab=cuti')
        ->assertInertia(fn (Assert $page) => $page
            ->where('attendanceCards.max', 2)
            ->where('attendanceCards.cards.0.status', 'DICABUT')
            ->where('attendanceCards.cards.0.hint', 'E5F6')
            ->missing('attendanceCards.cards.0.fingerprint'));
});

test('halaman Kartu presensi per lembaga & hak akses Kepala Lembaga', function () {
    kprRegister($this, $this->budi, '04A1B2C3D4E5F6')->assertSessionHasNoErrors();

    $this->flushSession();
    $this->actingAs(DevAccounts::user('kepala.unit1'));

    $this->get(route('hr.attendance-cards.index', ['lembaga' => $this->ma]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('hr/attendance/cards')
            ->where('counts', ['total' => 2, 'with' => 1, 'without' => 1])
            ->has('rows', 2)
            ->where('rows.0.name', 'Budi')
            ->where('rows.0.cards.0.hint', 'E5F6'));
    $this->get(route('hr.attendance-cards.index', ['lembaga' => $this->ma, 'tanpa' => 1]))
        ->assertInertia(fn (Assert $page) => $page->has('rows', 1)->where('rows.0.name', 'Citra'));

    // Kepala Unit 1 mendaftarkan kartu pegawainya; pegawai SMK Unit 3 di luar cakupan.
    kprRegister($this, $this->citra, '0011223344')->assertSessionHasNoErrors();
    kprRegister($this, $this->dedi, '0055667788')->assertNotFound();

    $this->flushSession();
    $guru = DevAccounts::user('guru');
    $this->actingAs($guru);
    DevAccounts::chooseWorkspace($this, $guru, 'U1-MA');
    $this->get(route('hr.attendance-cards.index'))->assertForbidden();
});
