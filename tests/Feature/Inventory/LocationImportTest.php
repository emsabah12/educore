<?php

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
use Modules\Inventory\Application\Location\ManageLocations;
use Modules\Inventory\Application\Location\ManageRoomPics;
use Modules\Inventory\Domain\Location\Location;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomPic;
use Modules\Inventory\Domain\Location\RoomType;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Impor lokasi & PIC ruangan IV-15 (PRD-013 §19, OD-IV-65 s.d. OD-IV-68). Data (hari ini 27 Des 2026): pohon Unit 1
 * berisi Gedung A (GA) → Lantai 2 (L2) → Kelas 8A (8A, PIC Rina sejak 1 Des); gedung asrama Mantiqoh (MTQ) tertaut asrama
 * dengan kamar K01. Pegawai aktif: Rina (YYS-001), Hendra (YYS-002), dua "Siti Aminah" (tanpa nomor induk), Budi
 * (YYS-009, sudah berhenti).
 */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-27 09:00:00', BusinessClock::timezone()));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(HrCatalogSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->unit1 = CoreFixtures::node($this->tenant, 'PONPES-U1');
    $this->admin = DevAccounts::user('admin.yayasan');

    $locations = app(ManageLocations::class);
    $this->building = $locations->create($this->tenant->id, $this->unit1->id, null, LocationLevel::Building, 'GA', 'Gedung A', null);
    $this->floor = $locations->create($this->tenant->id, $this->unit1->id, $this->building->id, LocationLevel::Floor, 'L2', 'Lantai 2', null);
    $this->room = $locations->create($this->tenant->id, $this->unit1->id, $this->floor->id, LocationLevel::Room, '8A', 'Kelas 8A', RoomType::Classroom);
    $this->dorm = $locations->create($this->tenant->id, $this->unit1->id, null, LocationLevel::Building, 'MTQ', 'Mantiqoh', null);
    $this->dormRoom = $locations->create($this->tenant->id, $this->unit1->id, $this->dorm->id, LocationLevel::Room, 'K01', 'Kamar 01', RoomType::Bedroom);
    DB::table('inv_locations')->where('id', $this->dorm->id)->update(['dormitory_building_id' => (string) Str::uuid7()]);

    $this->rina = ivliEmployee($this, 'Rina Kartika', 'YYS-001', 'U1-MA');
    $this->hendra = ivliEmployee($this, 'Hendra Wijaya', 'YYS-002', 'U1-MA');
    ivliEmployee($this, 'Siti Aminah', null, 'U1-MA');
    ivliEmployee($this, 'Siti  aminah', null, 'U1-MTS');
    $budi = ivliEmployee($this, 'Budi Santoso', 'YYS-009', 'U1-MA');
    DB::table('hr_employees')->where('membership_id', $budi)->update(['status' => 'BERHENTI']);

    $adminMembership = (string) DB::table('memberships')->where('tenant_id', $this->tenant->id)->where('person_id', $this->admin->person_id)->value('id');
    app(ManageRoomPics::class)->assign($this->tenant->id, $this->room->id, $this->rina, '2026-12-01', null, $adminMembership);

    $this->actingAs($this->admin);
});

function ivliEmployee(mixed $test, string $name, ?string $number, string $node): string
{
    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $test->tenant->id)->where('code', $code)->value('id');

    return app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $test->tenant->id, membershipId: null, name: $name, gender: Gender::Female, birthPlace: null, birthDate: null, phone: null,
        address: null, employeeNumber: $number, nuptk: null, educationLevel: null, educationMajor: null,
        employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'), classificationId: null, startDate: '2020-07-01',
        organizationId: CoreFixtures::node($test->tenant, $node)->id, positionId: $catalog(CatalogKind::Position, 'GURU'), confirmDuplicate: true,
    ))->membership_id;
}

/**
 * @param  list<array<string, string>>  $rows
 */
function ivliUpload(mixed $test, array $rows, ?string $organizationId = null): mixed
{
    $columns = ['kode_gedung', 'nama_gedung', 'kode_lantai', 'nama_lantai', 'kode_ruangan', 'nama_ruangan', 'jenis_ruang', 'pic', 'pic_mulai'];
    $lines = [implode(';', $columns)];

    foreach ($rows as $row) {
        $lines[] = implode(';', array_map(fn (string $column): string => $row[$column] ?? '', $columns));
    }

    return $test->post(route('inventory.location-import.upload'), [
        'organization_id' => $organizationId ?? $test->unit1->id,
        'file' => UploadedFile::fake()->createWithContent('lokasi.csv', implode("\r\n", $lines)."\r\n"),
    ]);
}

/**
 * @return array<string, mixed>
 */
function ivliPreview(mixed $test): array
{
    $preview = null;
    $test->get(route('inventory.location-import.index'))->assertOk()->assertInertia(function (Assert $page) use (&$preview) {
        $page->component('inventory/location-import');
        $preview = $page->toArray()['props']['preview'];
    });

    return $preview;
}

test('IV15-1/2/10: gedung, lantai & ruangan baru dibuat; gedung yang ada dipakai apa adanya; impor ulang tanpa perubahan', function () {
    $rows = [
        ['kode_gedung' => 'gb', 'nama_gedung' => 'Gedung B', 'kode_lantai' => 'L1', 'nama_lantai' => 'Lantai 1', 'kode_ruangan' => 'lab ipa', 'nama_ruangan' => 'Lab IPA', 'jenis_ruang' => 'Laboratorium', 'pic' => 'YYS-002', 'pic_mulai' => '2026-12-20'],
        ['kode_gedung' => 'GB', 'kode_lantai' => 'L1', 'kode_ruangan' => 'GDG', 'nama_ruangan' => 'Gudang ATK', 'jenis_ruang' => 'gudang'],
        ['kode_gedung' => 'GB', 'kode_ruangan' => 'MSJ', 'nama_ruangan' => 'Masjid', 'jenis_ruang' => 'Masjid', 'pic' => 'hendra  wijaya'],
        ['kode_gedung' => 'GA', 'nama_gedung' => 'Gedung Utama', 'kode_lantai' => 'L2', 'kode_ruangan' => '8B', 'nama_ruangan' => 'Kelas 8B', 'jenis_ruang' => 'KELAS'],
    ];
    ivliUpload($this, $rows)->assertRedirect(route('inventory.location-import.index', ['lembaga' => $this->unit1->id]))->assertSessionHasNoErrors();

    $preview = ivliPreview($this);
    expect([$preview['ready'], $preview['warnings'], $preview['errors']])->toBe([3, 1, 0])
        ->and($preview['summary'])->toBe(['buildings' => 1, 'floors' => 1, 'rooms' => 4, 'pics_assigned' => 2, 'pics_replaced' => 0, 'unchanged' => 0])
        ->and($preview['rows'][0]['path'])->toBe('GB/L1/LAB-IPA')
        ->and($preview['rows'][3]['status'])->toBe('warning')
        ->and($preview['rows'][3]['notes'][0])->toContain('"Gedung A"');
    expect(Location::query()->withoutGlobalScope('tenant')->count())->toBe(5);

    $createdAudits = DB::table('audit_logs')->where('action', InventoryAuditAction::LOCATION_CREATED)->count();
    $this->post(route('inventory.location-import.save'))->assertRedirect(route('inventory.locations.index', ['lembaga' => $this->unit1->id]))->assertSessionHasNoErrors();

    $gb = Location::query()->withoutGlobalScope('tenant')->where('code', 'GB')->firstOrFail();
    $mosque = Location::query()->withoutGlobalScope('tenant')->where('code', 'MSJ')->firstOrFail();
    expect($gb->organization_id)->toBe($this->unit1->id)
        ->and($mosque->parent_id)->toBe($gb->id)
        ->and($mosque->room_type)->toBe(RoomType::Worship)
        ->and(Location::query()->withoutGlobalScope('tenant')->where('code', 'LAB-IPA')->value('room_type'))->toBe(RoomType::Lab)
        ->and(Location::query()->withoutGlobalScope('tenant')->where('code', '8B')->value('parent_id'))->toBe($this->floor->id)
        ->and($this->building->fresh()->name)->toBe('Gedung A');

    $pics = RoomPic::query()->withoutGlobalScope('tenant')->whereNull('end_on')->get()->keyBy('location_id');
    expect($pics[$mosque->id]->membership_id)->toBe($this->hendra)
        ->and($pics[$mosque->id]->start_on->toDateString())->toBe('2026-12-27')
        ->and($pics[Location::query()->withoutGlobalScope('tenant')->where('code', 'LAB-IPA')->value('id')]->start_on->toDateString())->toBe('2026-12-20');

    // Satu audit ringkas untuk lokasi (bukan per lokasi), PIC tetap per penugasan.
    $audit = DB::table('audit_logs')->where('action', InventoryAuditAction::LOCATIONS_IMPORTED)->get();
    expect($audit)->toHaveCount(1)
        ->and(json_decode((string) $audit[0]->changes, true))->toMatchArray(['gedung_baru' => 1, 'lantai_baru' => 1, 'ruangan_baru' => 4, 'pic_ditugaskan' => 2, 'pic_diganti' => 0])
        ->and(DB::table('audit_logs')->where('action', InventoryAuditAction::LOCATION_CREATED)->count())->toBe($createdAudits)
        ->and(DB::table('audit_logs')->where('action', InventoryAuditAction::PIC_ASSIGNED)->count())->toBe(3);

    // IV15-10: file yang sama diunggah lagi → semua tanpa perubahan.
    ivliUpload($this, $rows);
    $again = ivliPreview($this);
    expect($again['errors'])->toBe(0)
        ->and($again['summary'])->toBe(['buildings' => 0, 'floors' => 0, 'rooms' => 0, 'pics_assigned' => 0, 'pics_replaced' => 0, 'unchanged' => 4]);
});

test('IV15-4: ruangan ber-PIC lain → Peringatan lalu diganti; tanggal sebelum PIC lama mulai → Salah', function () {
    ivliUpload($this, [['kode_gedung' => 'GA', 'kode_lantai' => 'L2', 'kode_ruangan' => '8A', 'pic' => 'YYS-002', 'pic_mulai' => '2026-11-30']]);
    $preview = ivliPreview($this);
    expect($preview['errors'])->toBe(1)->and($preview['rows'][0]['notes'][0])->toContain('01/12/2026');

    ivliUpload($this, [['kode_gedung' => 'GA', 'kode_lantai' => 'L2', 'kode_ruangan' => '8A', 'pic' => 'YYS-002', 'pic_mulai' => '2026-12-15']]);
    $preview = ivliPreview($this);
    expect([$preview['warnings'], $preview['summary']['pics_replaced']])->toBe([1, 1])
        ->and($preview['rows'][0]['notes'][0])->toContain('Rina Kartika');

    $this->post(route('inventory.location-import.save'))->assertSessionHasNoErrors();

    $pics = RoomPic::query()->withoutGlobalScope('tenant')->where('location_id', $this->room->id)->orderBy('start_on')->get();
    expect($pics)->toHaveCount(2)
        ->and([$pics[0]->membership_id, $pics[0]->end_on?->toDateString()])->toBe([$this->rina, '2026-12-15'])
        ->and([$pics[1]->membership_id, $pics[1]->end_on])->toBe([$this->hendra, null]);
});

test('IV15-3/5/6/7 + lain: baris salah menahan seluruh impor', function () {
    $rows = [
        ['kode_gedung' => 'GA', 'kode_lantai' => 'L2', 'kode_ruangan' => '8C', 'nama_ruangan' => 'Kelas 8C', 'jenis_ruang' => 'Kelas'],
        ['kode_gedung' => 'GA', 'kode_lantai' => 'L2', 'kode_ruangan' => '8c', 'nama_ruangan' => 'Kelas 8C lagi', 'jenis_ruang' => 'Kelas'],
        ['kode_gedung' => 'GA', 'kode_lantai' => 'L2', 'kode_ruangan' => '8D', 'nama_ruangan' => 'Kelas 8D', 'jenis_ruang' => 'Kelas', 'pic' => 'Siti Aminah'],
        ['kode_gedung' => 'GA', 'kode_lantai' => 'L2', 'kode_ruangan' => '8E', 'nama_ruangan' => 'Kelas 8E', 'jenis_ruang' => 'Kelas', 'pic' => 'YYS-009'],
        ['kode_gedung' => 'MTQ', 'kode_ruangan' => 'K02', 'nama_ruangan' => 'Kamar 02', 'jenis_ruang' => 'Kamar'],
        ['kode_gedung' => 'GA', 'kode_ruangan' => 'L2', 'nama_ruangan' => 'Ruang L2', 'jenis_ruang' => 'Kantor'],
        ['kode_gedung' => 'GC', 'kode_ruangan' => 'R1', 'nama_ruangan' => 'Ruang 1', 'jenis_ruang' => 'Kantor'],
        ['kode_gedung' => 'GD', 'nama_gedung' => 'Gedung D', 'kode_ruangan' => 'R1', 'nama_ruangan' => 'Ruang 1', 'jenis_ruang' => 'Dapur'],
        ['kode_gedung' => 'GE', 'nama_gedung' => 'Gedung E', 'kode_ruangan' => 'R1', 'nama_ruangan' => 'Ruang 1', 'jenis_ruang' => 'Kantor'],
        ['kode_gedung' => 'GE', 'nama_gedung' => 'Gedung Timur', 'kode_ruangan' => 'R2', 'nama_ruangan' => 'Ruang 2', 'jenis_ruang' => 'Kantor'],
        ['kode_gedung' => 'MTQ', 'kode_ruangan' => 'K01', 'pic' => 'Rina Kartika', 'pic_mulai' => '2027-01-02'],
    ];
    ivliUpload($this, $rows);
    $preview = ivliPreview($this);
    $status = array_column($preview['rows'], 'status');

    expect($status)->toBe(['ready', 'error', 'error', 'error', 'error', 'error', 'error', 'error', 'ready', 'error', 'error'])
        ->and($preview['rows'][1]['notes'][0])->toContain('baris 2')
        ->and($preview['rows'][2]['notes'][0])->toContain('lebih dari satu')
        ->and($preview['rows'][3]['notes'][0])->toContain('tidak ditemukan')
        ->and($preview['rows'][4]['notes'][0])->toContain('Dari asrama')
        ->and($preview['rows'][5]['notes'][0])->toContain('Lantai')
        ->and($preview['rows'][6]['notes'][0])->toContain('nama_gedung')
        ->and($preview['rows'][7]['notes'][0])->toContain('Dapur')
        ->and($preview['rows'][9]['notes'][0])->toContain('Samakan')
        ->and($preview['rows'][10]['notes'][0])->toContain('masa depan');

    $before = Location::query()->withoutGlobalScope('tenant')->count();
    $this->post(route('inventory.location-import.save'))->assertSessionHasErrors('save');
    expect(Location::query()->withoutGlobalScope('tenant')->count())->toBe($before);

    // Kamar asrama yang sudah ada boleh diberi PIC (§19.4 butir 6).
    ivliUpload($this, [['kode_gedung' => 'MTQ', 'kode_ruangan' => 'K01', 'pic' => 'Rina Kartika']]);
    expect(ivliPreview($this)['summary']['pics_assigned'])->toBe(1);
    $this->post(route('inventory.location-import.save'))->assertSessionHasNoErrors();
    expect(RoomPic::query()->withoutGlobalScope('tenant')->where('location_id', $this->dormRoom->id)->whereNull('end_on')->value('membership_id'))->toBe($this->rina);
});

test('lokasi nonaktif → Salah; PIC dari lembaga lain → Peringatan', function () {
    app(ManageLocations::class)->setActive($this->room, false);

    ivliUpload($this, [
        ['kode_gedung' => 'GA', 'kode_lantai' => 'L2', 'kode_ruangan' => '8A', 'pic' => 'YYS-002'],
    ]);
    expect(ivliPreview($this)['rows'][0]['notes'][0])->toContain('nonaktif');

    $unit3 = CoreFixtures::node($this->tenant, 'PONPES-U3');
    ivliUpload($this, [
        ['kode_gedung' => 'GS', 'nama_gedung' => 'Gedung SMK', 'kode_ruangan' => 'BKL', 'nama_ruangan' => 'Bengkel', 'jenis_ruang' => 'Bengkel', 'pic' => 'YYS-002'],
    ], $unit3->id);
    $preview = ivliPreview($this);
    expect($preview['rows'][0]['status'])->toBe('warning')
        ->and($preview['rows'][0]['notes'][0])->toContain('tidak ditempatkan');
});

test('IV15-9: lembaga di luar cakupan 404, tanpa izin kelola 403; template berisi lokasi yang ada', function () {
    $sarpras = User::factory()->create();
    CoreFixtures::assignmentRole(CoreFixtures::assign(CoreFixtures::member($sarpras, $this->tenant), CoreFixtures::node($this->tenant, 'PONPES-U1')), InventoryAccess::ROLE_ADMIN_SARPRAS);
    $this->flushSession();
    $this->actingAs($sarpras);

    $unit3 = CoreFixtures::node($this->tenant, 'PONPES-U3');
    $this->get(route('inventory.location-import.index', ['lembaga' => $unit3->id]))->assertNotFound();
    $this->get(route('inventory.location-import.template', ['lembaga' => $unit3->id]))->assertNotFound();
    ivliUpload($this, [['kode_gedung' => 'X', 'kode_ruangan' => 'Y']], $unit3->id)->assertNotFound();
    $this->get(route('inventory.location-import.index', ['lembaga' => $this->unit1->id]))->assertOk();

    $response = $this->get(route('inventory.location-import.template', ['lembaga' => $this->unit1->id]))->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('template-impor-lokasi-ponpes-u1.xlsx');

    $guest = User::factory()->create();
    CoreFixtures::member($guest, $this->tenant);
    $this->flushSession();
    $this->actingAs($guest);
    $this->get(route('inventory.location-import.index'))->assertForbidden();
});
