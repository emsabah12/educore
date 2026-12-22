<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Academic\Domain\Classroom\SchoolClass;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Organization\Jenjang;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Domain\Facility\Dormitory;
use Modules\Dormitory\Domain\Facility\Room;
use Modules\Finance\Application\Fee\ManageFeeRates;
use Modules\Finance\Application\Fee\ManageFeeTypes;
use Modules\Finance\Domain\Fee\FeeKind;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * FN-10b-1 lingkup tagihan (PRD-003 §25.4, OD-FN-25). Hari ini 5 Nov 2026; tahun ajaran 2026/2027 mulai 1 Juli.
 * Tagihan Syahriah di lembaga Pondok Pesantren (PONPES).
 *   Ahmad  pondok, SMP & MDA sejak 1 Jul; kelas VII-A sejak 1 Jul, pindah VII-B 15 Okt; asrama A-101 sejak 15 Jul
 *   Budi   diterima 16 Sep (pondok & SMP); kelas VII-A & asrama A-101 sejak 16 Sep
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-05 09:00:00', BusinessClock::timezone()));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->ponpes = CoreFixtures::node($this->tenant, 'PONPES');
    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP');
    $this->year = AcademicYear::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('is_current', true)->sole();
    $this->actingAs(DevAccounts::user('admin.yayasan'));

    foreach (['VII-A', 'VII-B'] as $name) {
        $this->post(route('academic.classes.store'), ['organization_id' => $this->smp->id, 'academic_year_id' => $this->year->id, 'grade' => 7, 'name' => $name])
            ->assertSessionHasNoErrors();
    }

    $this->post(route('dormitory.dormitories.store'), ['organization_id' => CoreFixtures::node($this->tenant, 'PONPES-U3')->id, 'code' => 'ASR-PA', 'name' => 'Asrama Putra'])
        ->assertSessionHasNoErrors();
    $dormitoryId = Dormitory::query()->where('code', 'ASR-PA')->sole()->id;
    $this->post(route('dormitory.buildings.store', ['dormitory' => $dormitoryId]), ['code' => 'GA', 'name' => 'Gedung A', 'gender' => 'L'])->assertSessionHasNoErrors();
    $buildingId = (string) DB::table('dm_buildings')->where('dormitory_id', $dormitoryId)->value('id');
    $this->post(route('dormitory.rooms.store', ['building' => $buildingId]), ['code' => 'A-101', 'capacity_basis' => 'BED', 'composition' => 'KHUSUS_SANTRI'])
        ->assertSessionHasNoErrors();
    $room = Room::query()->where('code', 'A-101')->sole();
    $this->post(route('dormitory.resources.store', ['room' => $room->id]), ['kind' => 'bed', 'prefix' => 'A-101-', 'start' => 1, 'count' => 4])->assertSessionHasNoErrors();

    $this->enrollments = [];

    foreach ([
        'Ahmad' => ['2026-07-01', [['U3-SMP', 'VII-A'], ['U3-MDA', null]], '2026-07-15'],
        'Budi' => ['2026-09-16', [['U3-SMP', 'VII-A']], '2026-09-16'],
    ] as $name => [$since, $schools, $checkIn]) {
        $this->post(route('academic.students.store'), [
            'name' => "{$name} Santri", 'gender' => 'L', 'organization_id' => $this->ponpes->id, 'start_date' => $since, 'entry_type' => 'BARU',
        ])->assertSessionHasNoErrors();
        $studentId = fisStudent($name);

        foreach ($schools as [$code, $class]) {
            $organizationId = CoreFixtures::node($this->tenant, $code)->id;
            $this->post(route('academic.enrollments.store', ['student' => $studentId]), ['organization_id' => $organizationId, 'start_date' => $since, 'entry_type' => 'BARU'])
                ->assertSessionHasNoErrors();

            if ($class !== null) {
                $this->post(route('academic.class-members.store', ['class' => fisClass($class)->id]), [
                    'enrollment_ids' => [fisEnrollment($studentId, $organizationId)], 'start_date' => $since,
                ])->assertSessionHasNoErrors();
            }
        }

        $this->post(route('dormitory.placements.store', ['room' => $room->id]), [
            'membership_id' => (string) DB::table('ac_students')->where('id', $studentId)->value('membership_id'), 'category' => 'PENGHUNI', 'mode' => 'langsung', 'date' => $checkIn,
        ])->assertSessionHasNoErrors();

        $this->enrollments[$name] = fisEnrollment($studentId, $this->ponpes->id);
    }

    // Ahmad pindah ke VII-B mulai 15 Oktober.
    $member = DB::table('ac_class_members')->where('enrollment_id', fisEnrollment(fisStudent('Ahmad'), $this->smp->id))->whereNull('end_date')->value('id');
    $this->post(route('academic.class-members.move', ['member' => $member]), ['target_class_id' => fisClass('VII-B')->id, 'date' => '2026-10-15'])
        ->assertSessionHasNoErrors();

    $this->syahriah = app(ManageFeeTypes::class)->create($this->tenant->id, 'SYAH', 'Syahriah', FeeKind::Monthly)->id;
    $this->kitab = app(ManageFeeTypes::class)->create($this->tenant->id, 'KITAB', 'Kitab', FeeKind::Once)->id;

    foreach ([[$this->syahriah, '500000'], [$this->kitab, '250000']] as [$type, $amount]) {
        app(ManageFeeRates::class)->set($this->tenant->id, $type, $this->ponpes->id, $this->year->id, null, $amount, null);
    }
});

function fisStudent(string $firstName): string
{
    return (string) DB::table('ac_students as s')->join('memberships as m', 'm.id', '=', 's.membership_id')
        ->join('persons as p', 'p.id', '=', 'm.person_id')->where('p.name', "{$firstName} Santri")->value('s.id');
}

function fisEnrollment(string $studentId, string $organizationId): string
{
    return (string) DB::table('ac_enrollments')->where('student_id', $studentId)->where('organization_id', $organizationId)->value('id');
}

function fisClass(string $name): SchoolClass
{
    return SchoolClass::query()->withoutGlobalScope('tenant')->where('name', $name)->sole();
}

/**
 * Lingkup tagihan sebagai teks yang mudah dibandingkan: "SEKOLAH U3-SMP VII-A", "ASRAMA Asrama Putra/Gedung A/A-101".
 *
 * @return list<string>
 */
function fisScopes(string $invoiceId): array
{
    return DB::table('fn_invoice_scopes as s')->join('organizations as o', 'o.id', '=', 's.organization_id')
        ->where('s.invoice_id', $invoiceId)->get(['s.kind', 'o.code', 's.class_name', 's.dormitory_name', 's.building_name', 's.room_name'])
        ->map(fn ($row): string => $row->kind === 'SEKOLAH'
            ? "SEKOLAH {$row->code} ".($row->class_name ?? '-')
            : "ASRAMA {$row->dormitory_name}/{$row->building_name}/{$row->room_name}")
        ->sort()->values()->all();
}

function fisInvoice(string $enrollmentId, ?string $period, bool $opening = false): string
{
    return (string) DB::table('fn_invoices')->where('enrollment_id', $enrollmentId)
        ->when($period !== null, fn ($query) => $query->where('period', $period), fn ($query) => $query->whereNull('period'))
        ->where('is_opening', $opening)->value('id');
}

test('lingkup direkam saat tagihan terbit: sekolah/kelas & asrama pada tanggal acuan', function () {
    $this->post(route('finance.invoices.generate'), [
        'organization_id' => $this->ponpes->id, 'academic_year_id' => $this->year->id, 'fee_type_id' => $this->syahriah, 'from' => '2026-07', 'to' => '2026-11',
    ])->assertSessionHasNoErrors();
    $this->post(route('finance.invoices.generate-once'), [
        'organization_id' => $this->ponpes->id, 'academic_year_id' => $this->year->id, 'fee_type_id' => $this->kitab, 'due_date' => '2026-11-30', 'target' => 'lembaga',
    ])->assertSessionHasNoErrors();
    $this->post(route('finance.opening-invoices.store'), [
        'organization_id' => $this->ponpes->id, 'enrollment_id' => $this->enrollments['Ahmad'], 'fee_type_id' => $this->syahriah,
        'description' => 'Syahriah Agustus (catatan lama)', 'amount' => '500.000', 'billed_on' => '2026-08-20', 'due_date' => '',
    ])->assertSessionHasNoErrors();

    $ahmad = $this->enrollments['Ahmad'];
    $budi = $this->enrollments['Budi'];
    $dorm = 'ASRAMA Asrama Putra/Gedung A/A-101';

    // Lembaga penagih (PONPES) tidak pernah menjadi "sekolah"; MDA tanpa kelas.
    expect(fisScopes(fisInvoice($ahmad, '2026-07-01')))->toBe(['SEKOLAH U3-MDA -', 'SEKOLAH U3-SMP VII-A'])
        ->and(fisScopes(fisInvoice($ahmad, '2026-08-01')))->toBe([$dorm, 'SEKOLAH U3-MDA -', 'SEKOLAH U3-SMP VII-A'])
        ->and(fisScopes(fisInvoice($ahmad, '2026-10-01')))->toBe([$dorm, 'SEKOLAH U3-MDA -', 'SEKOLAH U3-SMP VII-A'])
        ->and(fisScopes(fisInvoice($ahmad, '2026-11-01')))->toBe([$dorm, 'SEKOLAH U3-MDA -', 'SEKOLAH U3-SMP VII-B'])
        // Budi diterima 16 September: tagihan September memakai posisinya pada tanggal diterima.
        ->and(fisScopes(fisInvoice($budi, '2026-09-01')))->toBe([$dorm, 'SEKOLAH U3-SMP VII-A'])
        // Sekali bayar: tanggal dibuat (hari ini); tunggakan awal: tanggal tagihan.
        ->and(fisScopes(fisInvoice($ahmad, null)))->toBe([$dorm, 'SEKOLAH U3-MDA -', 'SEKOLAH U3-SMP VII-B'])
        ->and(fisScopes(fisInvoice($ahmad, null, opening: true)))->toBe([$dorm, 'SEKOLAH U3-MDA -', 'SEKOLAH U3-SMP VII-A'])
        ->and(DB::table('fn_invoices')->whereNull('scopes_recorded_at')->count())->toBe(0);

    // Pindah kamar/kelas sesudahnya tidak mengubah lingkup yang sudah direkam.
    DB::table('ac_classes')->where('name', 'VII-A')->update(['name' => 'VII-A Baru']);
    expect(fisScopes(fisInvoice($ahmad, '2026-07-01')))->toBe(['SEKOLAH U3-MDA -', 'SEKOLAH U3-SMP VII-A']);

    // Tampil di daftar Tagihan.
    $this->get(route('finance.invoices.index', ['lembaga' => $this->ponpes->id, 'q' => 'ahmad', 'bulan' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('invoices.rows.0.scopes', [
                ['kind' => 'SEKOLAH', 'label' => 'U3-MDA · tanpa kelas'],
                ['kind' => 'SEKOLAH', 'label' => 'U3-SMP · VII-B'],
                ['kind' => 'ASRAMA', 'label' => 'Asrama Putra · Gedung A · Kamar A-101'],
            ]));
});

test('tagihan lama diisi lewat perintah sekali jalan dan aman diulang', function () {
    $this->post(route('finance.invoices.generate'), [
        'organization_id' => $this->ponpes->id, 'academic_year_id' => $this->year->id, 'fee_type_id' => $this->syahriah, 'from' => '2026-08', 'to' => '2026-11',
    ])->assertSessionHasNoErrors();

    // Seolah tagihan terbit sebelum FN-10b.
    DB::table('fn_invoice_scopes')->delete();
    DB::table('fn_invoices')->update(['scopes_recorded_at' => null]);

    $this->artisan('finance:record-invoice-scopes')->expectsOutputToContain('Lingkup tagihan direkam: 7 tagihan.')->assertSuccessful();

    // Mengikuti riwayat yang tercatat: kelas Oktober masih VII-A, November VII-B.
    expect(fisScopes(fisInvoice($this->enrollments['Ahmad'], '2026-10-01')))->toBe(['ASRAMA Asrama Putra/Gedung A/A-101', 'SEKOLAH U3-MDA -', 'SEKOLAH U3-SMP VII-A'])
        ->and(fisScopes(fisInvoice($this->enrollments['Ahmad'], '2026-11-01')))->toBe(['ASRAMA Asrama Putra/Gedung A/A-101', 'SEKOLAH U3-MDA -', 'SEKOLAH U3-SMP VII-B'])
        ->and(DB::table('fn_invoice_scopes')->count())->toBe(4 * 3 + 3 * 2);

    $this->artisan('finance:record-invoice-scopes')->expectsOutputToContain('Lingkup tagihan direkam: 0 tagihan.')->assertSuccessful();
    expect(DB::table('fn_invoice_scopes')->count())->toBe(18);
});

test('saringan Sekolah/Kelas & Asrama/Gedung/Kamar di Tagihan, Tunggakan, dan unduhan', function () {
    $this->post(route('finance.invoices.generate'), [
        'organization_id' => $this->ponpes->id, 'academic_year_id' => $this->year->id, 'fee_type_id' => $this->syahriah, 'from' => '2026-07', 'to' => '2026-11',
    ])->assertSessionHasNoErrors();

    $smp = $this->smp->id;
    $mda = CoreFixtures::node($this->tenant, 'U3-MDA')->id;
    $classA = fisClass('VII-A')->id;
    $classB = fisClass('VII-B')->id;
    $dormitory = (string) DB::table('dm_dormitories')->where('code', 'ASR-PA')->value('id');
    $building = (string) DB::table('dm_buildings')->where('code', 'GA')->value('id');
    $room = (string) DB::table('dm_rooms')->where('code', 'A-101')->value('id');
    $base = ['lembaga' => $this->ponpes->id, 'tahun' => $this->year->id];
    $invoices = fn (array $query): array => $this->get(route('finance.invoices.index', $base + $query))->assertOk()
        ->viewData('page')['props']['invoices']['rows'];
    $names = fn (array $rows): array => array_count_values(array_column($rows, 'name'));

    // Pilihan hanya dari lingkup yang ada; kelas & kamar di bawah induknya.
    $this->get(route('finance.invoices.index', $base))->assertInertia(fn (Assert $page) => $page
        ->where('scopeOptions.schools', [
            ['value' => $mda, 'label' => 'U3-MDA — '.CoreFixtures::node($this->tenant, 'U3-MDA')->name, 'classes' => [['value' => '-', 'label' => 'Tanpa kelas']]],
            ['value' => $smp, 'label' => 'U3-SMP — '.$this->smp->name, 'classes' => [['value' => $classA, 'label' => 'VII-A'], ['value' => $classB, 'label' => 'VII-B']]],
        ])
        ->where('scopeOptions.dormitories', [['value' => $dormitory, 'label' => 'Asrama Putra', 'buildings' => [
            ['value' => $building, 'label' => 'Gedung A', 'rooms' => [['value' => $room, 'label' => 'A-101']]],
        ]]])
        ->where('scope', ['school' => null, 'class' => null, 'dormitory' => null, 'building' => null, 'room' => null]));

    expect($names($invoices(['sekolah' => $mda])))->toBe(['Ahmad Santri' => 5])
        ->and($names($invoices(['sekolah' => $mda, 'kelas_sekolah' => '-'])))->toBe(['Ahmad Santri' => 5])
        ->and($names($invoices(['sekolah' => $smp, 'kelas_sekolah' => $classB])))->toBe(['Ahmad Santri' => 1])
        ->and($names($invoices(['sekolah' => $smp, 'kelas_sekolah' => $classA])))->toBe(['Ahmad Santri' => 4, 'Budi Santri' => 3])
        // Kelas tanpa sekolah diabaikan; asrama/gedung/kamar bertingkat; sekolah & asrama sekaligus.
        ->and($names($invoices(['kelas_sekolah' => $classB])))->toBe(['Ahmad Santri' => 5, 'Budi Santri' => 3])
        ->and($names($invoices(['asrama' => $dormitory, 'gedung' => $building, 'kamar' => $room])))->toBe(['Ahmad Santri' => 4, 'Budi Santri' => 3])
        ->and($names($invoices(['sekolah' => $mda, 'asrama' => $dormitory])))->toBe(['Ahmad Santri' => 4])
        ->and($invoices(['sekolah' => (string) Str::uuid7()]))->toHaveCount(8);

    // Tunggakan per 5 Nov (jatuh tempo tanggal 10): Juli–Oktober.
    $arrears = fn (array $query): array => $this->get(route('finance.arrears.index', ['lembaga' => $this->ponpes->id] + $query))->assertOk()
        ->viewData('page')['props']['arrears'];

    expect($arrears([])['invoice_count'])->toBe(6)
        ->and($arrears(['sekolah' => $mda]))->toMatchArray(['student_count' => 1, 'invoice_count' => 4])
        ->and($arrears(['sekolah' => $smp, 'kelas_sekolah' => $classA]))->toMatchArray(['student_count' => 2, 'invoice_count' => 6])
        ->and($arrears(['asrama' => $dormitory]))->toMatchArray(['student_count' => 2, 'invoice_count' => 5]);

    $this->get(route('finance.arrears.index', ['lembaga' => $this->ponpes->id, 'asrama' => $dormitory, 'gedung' => $building]))
        ->assertInertia(fn (Assert $page) => $page->where('scope.dormitory', $dormitory)->where('scope.building', $building)->where('scope.room', null));

    $download = $this->get(route('finance.arrears.export', ['lembaga' => $this->ponpes->id, 'sekolah' => $mda]))->assertOk();
    $reader = new XlsxReader;
    $reader->open($download->baseResponse->getFile()->getPathname());

    foreach ($reader->getSheetIterator() as $sheet) {
        $rows = iterator_to_array($sheet->getRowIterator(), false);
        expect($rows[0]->cells[0]->getValue())->toEndWith('— sekolah U3-MDA — '.CoreFixtures::node($this->tenant, 'U3-MDA')->name)
            ->and($rows[2]->cells[1]->getValue())->toBe('Ahmad Santri')
            ->and(count($rows))->toBe(4);

        break;
    }

    $reader->close();
});

test('hak lihat tagihan santri: koordinator, kepala lembaga lain, pengurus asrama (FN-10c)', function () {
    $this->post(route('finance.invoices.generate'), [
        'organization_id' => $this->ponpes->id, 'academic_year_id' => $this->year->id, 'fee_type_id' => $this->syahriah, 'from' => '2026-07', 'to' => '2026-11',
    ])->assertSessionHasNoErrors();

    $mda = CoreFixtures::node($this->tenant, 'U3-MDA');
    $base = ['lembaga' => $this->ponpes->id, 'tahun' => $this->year->id];

    // Koordinator MDA (tanpa izin lihat tagihan lembaga mana pun): hanya tagihan santri yang tercatat di MDA.
    $koordinator = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($koordinator, $this->tenant), null, Jenjang::Mda), 'koordinator');
    $this->actingAs($koordinator);
    $this->get(route('finance.invoices.index', $base))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('organizations', [['value' => $this->ponpes->id, 'label' => $this->ponpes->name]])
        ->where('restricted', true)
        ->where('canManage', false)
        ->where('scopeOptions.schools.0.value', $mda->id)
        ->has('scopeOptions.schools', 1)
        ->where('scopeOptions.dormitories', [])
        ->has('invoices.rows', 5)
        ->where('invoices.rows.0.name', 'Ahmad Santri'));
    $this->get(route('finance.arrears.index', ['lembaga' => $this->ponpes->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('restricted', true)
        ->where('arrears.student_count', 1)
        ->where('arrears.invoice_count', 4)
        ->where('summary', [['organization_id' => $this->ponpes->id, 'students' => 1, 'invoices' => 4, 'total' => 2000000, 'name' => $this->ponpes->name]]));

    $download = $this->get(route('finance.arrears.export', ['lembaga' => $this->ponpes->id]))->assertOk();
    $reader = new XlsxReader;
    $reader->open($download->baseResponse->getFile()->getPathname());

    foreach ($reader->getSheetIterator() as $sheet) {
        $rows = iterator_to_array($sheet->getRowIterator(), false);
        expect($rows[2]->cells[1]->getValue())->toBe('Ahmad Santri')->and(count($rows))->toBe(4);

        break;
    }

    $reader->close();

    // Tidak bisa membuka Kasir, kuitansi, rekap, atau membuat tagihan di lembaga penagih.
    $this->get(route('finance.cashier.index', ['lembaga' => $this->ponpes->id]))->assertForbidden();
    $this->get(route('finance.receipt-recap.index'))->assertForbidden();
    $this->post(route('finance.invoices.generate'), [
        'organization_id' => $this->ponpes->id, 'academic_year_id' => $this->year->id, 'fee_type_id' => $this->syahriah, 'from' => '2026-12', 'to' => '2026-12',
    ])->assertNotFound();

    // Kepala SMK: tidak ada santri SMK di tagihan PONPES, sehingga PONPES tidak muncul.
    $this->actingAs(DevAccounts::user('kepala.smk'));
    $this->get(route('finance.invoices.index', $base))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('organizations', [['value' => CoreFixtures::node($this->tenant, 'U3-SMK')->id, 'label' => CoreFixtures::node($this->tenant, 'U3-SMK')->name]])
        ->where('restricted', false));
    $this->get(route('finance.arrears.export', ['lembaga' => $this->ponpes->id]))->assertNotFound();

    // Pengurus Asrama di unit pemilik asrama: tagihan santri asramanya (dan sekolah di unit itu), hanya lihat.
    $pengurus = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($pengurus, $this->tenant), CoreFixtures::node($this->tenant, 'PONPES-U3')), 'pengurus-asrama');
    $this->actingAs($pengurus);
    $this->get(route('finance.invoices.index', $base + ['asrama' => (string) DB::table('dm_dormitories')->where('code', 'ASR-PA')->value('id')]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('restricted', true)->has('invoices.rows', 7)->has('scopeOptions.dormitories', 1));
    $this->get(route('finance.arrears.index', ['lembaga' => $this->ponpes->id]))->assertOk()->assertInertia(fn (Assert $page) => $page->where('restricted', true));

    // Anggota yayasan tanpa izin keuangan → 403.
    $staff = User::factory()->create();
    CoreFixtures::assign(CoreFixtures::member($staff, $this->tenant), $mda);
    $this->actingAs($staff);
    $this->get(route('finance.invoices.index'))->assertForbidden();
});
