<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Application\Authorization\AcademicAccess;
use Modules\Core\Application\Authorization\AccessCatalog;
use Modules\Core\Application\Authorization\CoreAccess;
use Modules\Core\Application\Authorization\ManageRoles;
use Modules\Core\Application\Authorization\SyncAccessCatalog;
use Modules\Core\Domain\Authorization\Exceptions\AccessException;
use Modules\Core\Domain\Authorization\Permission;
use Modules\Core\Domain\Authorization\Role;
use Modules\Core\Domain\Identity\User;
use Modules\Core\Domain\Tenancy\MembershipStatus;
use Modules\Dormitory\Application\Authorization\DormitoryAccess;
use Modules\Finance\Application\Authorization\FinanceAccess;
use Modules\HR\Application\Authorization\HrAccess;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Laundry\Application\Authorization\LaundryAccess;
use Modules\Partner\Application\Authorization\PartnerAccess;
use Tests\Support\CoreFixtures;

/*
 * Katalog role & permission dari kode (OD-11) dan pemasangan role (PRD-000 §5).
 */

test('sinkronisasi mengisi katalog bawaan Core, HR, dan Academic dan aman diulang', function () {
    $this->artisan('educore:sync-access')->assertSuccessful();
    $this->artisan('educore:sync-access')->assertSuccessful();

    // Core: 6 permission, 5 role. HR (PRD-001 §5, §13): 6 permission, role Admin SDM, dan perluasan role Core.
    // Academic (PRD-002 §5, §20): 6 permission, role Operator Akademik, dan perluasan role Core.
    // HR-3 cuti (PRD-001 §13): +2 permission HR (setujui & kelola cuti).
    // HR-4b (PRD-001 §14.3): +1 permission (kelola presensi pegawai) untuk Admin Yayasan, Kepala Lembaga,
    // Admin SDM, dan role baru Petugas Presensi.
    // HR-5a (PRD-001 §16): +1 permission (kelola komponen & rekap gaji) untuk Admin Yayasan & Admin SDM.
    // role_permission: Admin Yayasan 6+6+6, Pimpinan 2+3+2, Kepala Lembaga 3+3+3, Koordinator 3+1+1, Staf 1,
    // Admin SDM 6, Operator Akademik 5.
    // Finance (PRD-003 §5, FN-1a): 4 permission, role Bendahara (3) & Admin Keuangan (4), Admin Yayasan +4,
    // Pimpinan & Kepala Lembaga +1 (lihat tagihan).
    // Kas umum (PRD-004 §5, KS-1): +2 permission (lihat & kelola kas) — Bendahara +2, Admin Keuangan +2,
    // Admin Yayasan +2, Pimpinan & Kepala Lembaga +1 (lihat kas).
    // Pengeluaran (PRD-004 §5, KS-3): +1 permission (setujui pengeluaran) — Admin Yayasan, Admin Keuangan, Pimpinan,
    // Kepala Lembaga +1.
    // Tabungan siswa (PRD-005 §5, TB-1): +2 permission (lihat & kelola tabungan) — Bendahara, Admin Keuangan, Admin Yayasan
    // +2, Pimpinan & Kepala Lembaga +1 (lihat tabungan).
    // Pembukuan (PRD-007 §8, PB-1): +2 permission (lihat & kelola pembukuan) — Admin Keuangan, Admin Yayasan +2,
    // Pimpinan & Kepala Lembaga +1 (lihat).
    // Disiplin pegawai (PRD-001 §18.1, HR-7a): +2 permission (lihat & kelola disiplin) — Admin SDM, Admin Yayasan +2,
    // Kepala Lembaga +1 (lihat).
    // Penilaian kinerja (PRD-001 §19.2, HR-8b): +2 permission (nilai & kelola) — Admin SDM, Admin Yayasan +2,
    // Kepala Lembaga +1 (nilai).
    // Rekrutmen (PRD-001 §20, HR-9a): +2 permission (lihat & kelola) — Admin SDM, Admin Yayasan +2, Kepala Lembaga +1.
    // Asrama (PRD-008 §7, DM-1): +8 permission, +2 role (Pengurus Asrama 7, Kepala Asrama 3) — Admin Yayasan +8,
    // Pimpinan, Kepala Lembaga, Koordinator +2 (lihat fasilitas & penghuni).
    // Perizinan santri (PRD-010 DM-9): +2 permission — Admin Yayasan +2, Pengurus Asrama +1 (catat), Kepala Asrama +1 (setujui).
    // Kunjungan wali santri (PRD-010 DM-10): +1 permission — Admin Yayasan +1, Pengurus Asrama +1.
    // Pelanggaran asrama (PRD-010 DM-11): +2 permission — Admin Yayasan +2, Pengurus Asrama +2, Kepala Asrama +1 (batal).
    // Kelebihan muatan darurat (PRD-010 DM-13): +1 permission — Admin Yayasan +1, Kepala Asrama +1.
    // Agenda akademik (PRD-002 §24 AC-11): +1 permission — Admin Yayasan +1, Operator Akademik +1.
    // Sarpras (PRD-013 §4, IV-1): +4 permission, +1 role (Admin Sarpras 2) — Admin Yayasan +4, Pimpinan & Kepala Lembaga +2.
    // Tagihan santri lembaga/asrama saya (PRD-003 §25.5, FN-10c): +1 permission — Admin Yayasan, Admin Keuangan, Kepala Lembaga,
    // Koordinator, Kepala Asrama, Pengurus Asrama +1.
    // Mitra (PRD-015 §9, MT-1a): +2 permission — Admin Yayasan & Admin Keuangan +2, Bendahara, Pimpinan & Kepala Lembaga +1 (lihat).
    // Laundry (PRD-014 §9, LD-1): +2 permission, role Pengurus Laundry (+2) — Admin Yayasan & Admin Keuangan +2, tiga role lihat +1. LD-2: +1 permission tarif (Admin Yayasan & Admin Keuangan).
    // MT-2: +1 permission settlement (Admin Yayasan, Admin Keuangan, Bendahara).
    // MT-3: +2 permission komplain — Admin Yayasan & Kepala Lembaga +2, Pengurus Asrama +1 (catat).
    // Sesi kasir (PRD-017 §8, TK-1): +2 permission, role Kasir (+5) — Admin Yayasan & Admin Keuangan +2, Bendahara +1 (periksa).
    // MT-5: +2 permission penarikan mitra — periksa (Kasir) & setujui (Bendahara), keduanya juga Admin Yayasan & Admin Keuangan.
    // AC-16a-2: +1 permission penghasilan orang tua/wali (Operator Akademik, Admin Yayasan).
    // AC-16a-3: +1 kesehatan siswa (Operator Akademik, Admin Yayasan), +1 catatan kesehatan penghuni (Pengurus Asrama, Admin Yayasan).
    expect(Permission::query()->count())->toBe(72)
        ->and(Role::query()->count())->toBe(15)
        ->and(DB::table('role_permission')->count())->toBe(20 + 7 + 10 + 5 + 1 + 8 + 5 + 1 + 3 + 4 + 4 + 1 + 1 + 2 + 2 + 2 + 1 + 1 + 4 + 8 + 2 + 2 + 1 + 1 + 5 + 5 + 5 + 7 + 3 + 8 + 2 + 2 + 2 + 4 + 2 + 5 + 2 + 2 + 2 + 4 + 2 + 2 + 6 + 7 + 9 + 2 + 3 + 5 + 10 + 6 + 2 + 4);

    $kepala = Role::query()->where('key', CoreAccess::ROLE_KEPALA_LEMBAGA)->with('permissions')->sole();

    expect($kepala->name)->toBe('Kepala Lembaga')
        ->and($kepala->permissions->pluck('key')->sort()->values()->all())->toBe([
            AcademicAccess::STUDENTS_VIEW,
            AcademicAccess::STUDENTS_VIEW_PERSONAL,
            AcademicAccess::TEACHING_MANAGE,
            CoreAccess::ORGANIZATIONS_VIEW,
            CoreAccess::SETTINGS_MANAGE,
            CoreAccess::SETTINGS_VIEW,
            DormitoryAccess::FACILITIES_VIEW,
            DormitoryAccess::RESIDENTS_VIEW,
            FinanceAccess::BILLING_VIEW,
            FinanceAccess::CASH_VIEW,
            FinanceAccess::EXPENSES_APPROVE,
            FinanceAccess::LEDGER_VIEW,
            FinanceAccess::SAVINGS_VIEW,
            FinanceAccess::STUDENT_BILLING_VIEW,
            HrAccess::ATTENDANCE_MANAGE,
            HrAccess::DISCIPLINE_VIEW,
            HrAccess::EMPLOYEES_VIEW,
            HrAccess::EMPLOYEES_VIEW_PERSONAL,
            HrAccess::LEAVE_APPROVE,
            HrAccess::PERFORMANCE_ASSESS,
            HrAccess::RECRUITMENT_VIEW,
            InventoryAccess::VIEW,
            InventoryAccess::WRITEOFF_APPROVE,
            LaundryAccess::VIEW,
            PartnerAccess::COMPLAINTS_CREATE,
            PartnerAccess::COMPLAINTS_MANAGE,
            PartnerAccess::VIEW,
        ]);
});

test('permission yang dihapus dari kode ikut hilang dari database dan dari role', function () {
    app(AccessCatalog::class)
        ->permission('uji.laporan.lama', 'Laporan lama')
        ->grant(CoreAccess::ROLE_STAF, ['uji.laporan.lama']);
    app(SyncAccessCatalog::class)->handle();

    expect(Permission::query()->where('key', 'uji.laporan.lama')->exists())->toBeTrue();

    // Katalog baru (mis. setelah deploy) tanpa permission tersebut.
    $catalogBaru = new AccessCatalog;
    CoreAccess::register($catalogBaru);
    HrAccess::register($catalogBaru);
    AcademicAccess::register($catalogBaru);
    FinanceAccess::register($catalogBaru);
    DormitoryAccess::register($catalogBaru);
    InventoryAccess::register($catalogBaru);
    PartnerAccess::register($catalogBaru);
    LaundryAccess::register($catalogBaru);
    $this->app->instance(AccessCatalog::class, $catalogBaru);

    $result = app(SyncAccessCatalog::class)->handle();

    expect($result['removed_permissions'])->toBe(1)
        ->and(Permission::query()->where('key', 'uji.laporan.lama')->exists())->toBeFalse()
        ->and(Role::query()->where('key', CoreAccess::ROLE_STAF)->sole()->permissions()->count())->toBe(1);
});

test('format key dan rujukan katalog divalidasi di kode', function () {
    $catalog = new AccessCatalog;

    expect(fn () => $catalog->permission('HR.Employees', 'Salah'))->toThrow(AccessException::class)
        ->and(fn () => $catalog->role('Kepala Lembaga', 'Salah'))->toThrow(AccessException::class)
        ->and(fn () => $catalog->role('kepala', 'Kepala', ['hr.employees.view']))->toThrow(AccessException::class, 'Hak akses hr.employees.view belum terdaftar di katalog.')
        ->and(fn () => $catalog->grant('tidak-ada', []))->toThrow(AccessException::class, 'Role tidak-ada belum terdaftar di katalog.');
});

test('database menolak key permission dan role yang formatnya salah', function () {
    // DB::transaction di dalam transaksi test = savepoint, sehingga gagal pertama tidak merusak percobaan kedua.
    expect(fn () => DB::transaction(fn () => DB::table('permissions')->insert(['id' => (string) Str::uuid7(), 'key' => 'Salah Format', 'name' => 'x'])))
        ->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('roles')->insert(['id' => (string) Str::uuid7(), 'key' => 'Role Salah', 'name' => 'x'])))
        ->toThrow(QueryException::class);
});

test('memasang role dua kali tidak membuat baris ganda', function () {
    CoreFixtures::syncAccess();
    $tenant = CoreFixtures::tenant();
    $membership = CoreFixtures::member(User::factory()->create(), $tenant);
    $assignment = CoreFixtures::assign($membership, CoreFixtures::unit($tenant, 'UNIT-1'));

    CoreFixtures::tenantRole($membership, CoreAccess::ROLE_ADMIN_YAYASAN);
    CoreFixtures::tenantRole($membership, CoreAccess::ROLE_ADMIN_YAYASAN);
    CoreFixtures::assignmentRole($assignment, CoreAccess::ROLE_STAF);
    CoreFixtures::assignmentRole($assignment, CoreAccess::ROLE_STAF);

    expect(DB::table('membership_roles')->count())->toBe(1)
        ->and(DB::table('organizational_assignment_roles')->count())->toBe(1);

    app(ManageRoles::class)->revokeTenantRole($membership, CoreAccess::ROLE_ADMIN_YAYASAN);

    expect(DB::table('membership_roles')->count())->toBe(0);
});

test('role tidak bisa dipasang ke membership nonaktif atau bila katalog belum disinkronkan', function () {
    $tenant = CoreFixtures::tenant();
    $membership = CoreFixtures::member(User::factory()->create(), $tenant);

    expect(fn () => CoreFixtures::tenantRole($membership, CoreAccess::ROLE_STAF))
        ->toThrow(AccessException::class, 'Role tidak ditemukan. Jalankan sinkronisasi katalog akses terlebih dahulu.');

    CoreFixtures::syncAccess();
    $membership->status = MembershipStatus::Inactive;
    $membership->save();

    expect(fn () => CoreFixtures::tenantRole($membership, CoreAccess::ROLE_STAF))
        ->toThrow(AccessException::class, 'Keanggotaan di yayasan ini sudah nonaktif.');
});

test('database menolak role penugasan lintas yayasan', function () {
    CoreFixtures::syncAccess();
    $tenantA = CoreFixtures::tenant('YYS-A');
    $tenantB = CoreFixtures::tenant('YYS-B');
    $assignment = CoreFixtures::assign(CoreFixtures::member(User::factory()->create(), $tenantA), CoreFixtures::unit($tenantA, 'UNIT-A'));

    expect(fn () => DB::table('organizational_assignment_roles')->insert([
        'tenant_id' => $tenantB->id,
        'organizational_assignment_id' => $assignment->id,
        'role_id' => Role::query()->where('key', CoreAccess::ROLE_STAF)->value('id'),
    ]))->toThrow(QueryException::class);
});

test('role yang masih dipasang tidak bisa dihapus dari katalog', function () {
    CoreFixtures::syncAccess();
    $tenant = CoreFixtures::tenant();
    CoreFixtures::tenantRole(CoreFixtures::member(User::factory()->create(), $tenant), CoreAccess::ROLE_PIMPINAN);

    expect(fn () => Role::query()->where('key', CoreAccess::ROLE_PIMPINAN)->delete())->toThrow(QueryException::class);
});

test('role yang dihapus dari kode dikosongkan sehingga tidak memberi hak apa pun', function () {
    app(AccessCatalog::class)->role('uji-role-lama', 'Role lama', [CoreAccess::SETTINGS_MANAGE]);
    app(SyncAccessCatalog::class)->handle();

    $catalogBaru = new AccessCatalog;
    CoreAccess::register($catalogBaru);
    HrAccess::register($catalogBaru);
    AcademicAccess::register($catalogBaru);
    FinanceAccess::register($catalogBaru);
    DormitoryAccess::register($catalogBaru);
    $this->app->instance(AccessCatalog::class, $catalogBaru);

    $result = app(SyncAccessCatalog::class)->handle();
    $roleLama = Role::query()->where('key', 'uji-role-lama')->sole();

    expect($result['emptied_roles'])->toBe(1)
        ->and($roleLama->permissions()->count())->toBe(0);
});
