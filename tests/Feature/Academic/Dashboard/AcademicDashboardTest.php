<?php

use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Academic\Database\Seeders\AcademicDevSeeder;
use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Academic\Domain\Classroom\SchoolClass;
use Modules\Academic\Domain\Grading\GradeSheet;
use Modules\Academic\Domain\Subject\Subject;
use Modules\Core\Database\Seeders\DevAccountsSeeder;
use Modules\Core\Database\Seeders\FirstTenantSeeder;
use Modules\Core\Domain\Organization\Jenjang;
use Modules\Core\Domain\Tenancy\Membership;
use Modules\Core\Domain\Tenancy\Tenant;
use Tests\Support\CoreFixtures;
use Tests\Support\DevAccounts;

/*
 * Dashboard Akademik (PRD-002 §23 AC-10a): kartu angka & tabel per lembaga sesuai cakupan.
 *
 * Data uji (hari ini 8 Des 2026, tahun ajaran 2026/2027, Semester Ganjil):
 *   Ahmad — SMP Unit 3 (masuk 14 Jul 2026) + MDA Unit 3 (masuk 14 Jul 2025)
 *   Budi  — MTs Unit 1 (masuk 14 Jul 2025)
 *   SMP Unit 3: kelas VII-A tanpa wali kelas, 2 mapel (1 lembar Final).
 */

beforeEach(function () {
    $this->travelTo(new DateTimeImmutable('2026-12-08 08:00:00', new DateTimeZone('Asia/Jakarta')));

    $this->seed(FirstTenantSeeder::class);
    $this->seed(DevAccountsSeeder::class);
    $this->seed(AcademicDevSeeder::class);

    $this->tenant = Tenant::query()->where('code', FirstTenantSeeder::TENANT_CODE)->firstOrFail();
    $this->admin = DevAccounts::user('admin.yayasan');
    $this->smp = CoreFixtures::node($this->tenant, 'U3-SMP')->id;
    $node = fn (string $code): string => CoreFixtures::node($this->tenant, $code)->id;

    $this->actingAs($this->admin)->post(route('academic.students.store'), adbIsian('Ahmad Fauzi', $this->smp, '2026-07-14'))->assertSessionHasNoErrors();
    $ahmad = Membership::query()->withoutGlobalScope('tenant')
        ->whereHas('person', fn ($query) => $query->where('name', 'Ahmad Fauzi'))
        ->sole();
    $this->actingAs($this->admin)->post(route('academic.students.store'), adbIsian('Ahmad Fauzi', $node('U3-MDA'), '2025-07-14', [
        'existing_membership_id' => $ahmad->id,
    ]))->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->post(route('academic.students.store'), adbIsian('Budi Santoso', $node('U1-MTS'), '2025-07-14'))->assertSessionHasNoErrors();

    // Kelas VII-A SMP Unit 3 (tanpa wali kelas) dengan dua mapel; satu lembar nilai Final.
    $year = AcademicYear::query()->withoutGlobalScope('tenant')->where('tenant_id', $this->tenant->id)->where('is_current', true)->sole();
    $this->actingAs($this->admin)->post(route('academic.classes.store'), [
        'organization_id' => $this->smp, 'academic_year_id' => $year->id, 'grade' => 7, 'name' => 'VII-A',
    ])->assertSessionHasNoErrors();
    $class = SchoolClass::query()->withoutGlobalScope('tenant')->where('name', 'VII-A')->sole();

    foreach (['Matematika', 'Bahasa Indonesia'] as $name) {
        $this->actingAs($this->admin)->post(route('academic.subjects.store'), [
            'organization_id' => $this->smp, 'name' => $name,
        ])->assertSessionHasNoErrors();
    }

    $this->actingAs($this->admin)->post(route('academic.class-subjects.store', ['class' => $class->id]), [
        'subject_ids' => Subject::query()->withoutGlobalScope('tenant')->where('organization_id', $this->smp)->pluck('id')->all(),
    ])->assertSessionHasNoErrors();

    $classSubject = DB::table('ac_class_subjects')->where('class_id', $class->id)->orderBy('id')->first();
    $term = DB::table('ac_terms')->where('academic_year_id', $year->id)->orderBy('start_date')->first();
    DB::table('ac_grade_sheets')->insert([
        'id' => (string) str()->uuid7(),
        'tenant_id' => $this->tenant->id,
        'organization_id' => $this->smp,
        'academic_year_id' => $year->id,
        'class_id' => $class->id,
        'class_subject_id' => $classSubject->id,
        'term_id' => $term->id,
        'status' => GradeSheet::FINAL,
        'rules' => json_encode(['kkm' => 75, 'predicates' => [], 'aspects' => []]),
        'grade_type' => 'NUMBER',
        'finalized_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function adbIsian(string $name, string $organizationId, string $startDate, array $overrides = []): array
{
    return array_merge([
        'name' => $name,
        'gender' => 'L',
        'organization_id' => $organizationId,
        'start_date' => $startDate,
        'entry_type' => 'BARU',
    ], $overrides);
}

/**
 * @param  list<array{name: string}>  $rows
 * @return array<string, array<string, mixed>>
 */
function adbByName(array $rows): array
{
    return array_column($rows, null, 'name');
}

test('Admin Yayasan melihat kartu angka & baris per lembaga; siswa di dua lembaga dihitung sekali', function () {
    $this->actingAs($this->admin)
        ->get(route('academic.dashboard'))
        ->assertOk()
        ->assertInertia(function (Assert $page) {
            $page->component('academic/dashboard')
                ->where('filters.lembaga', null)
                ->where('summary.students', 2)
                ->where('summary.new_students', 1)
                ->where('summary.classes', 1)
                ->where('summary.classes_without_homeroom', 1)
                ->where('summary.grades.final', 1)
                ->where('summary.grades.total', 2)
                ->where('canCreate', true);

            $rows = adbByName($page->toArray()['props']['rows']);

            expect($rows['SMP Unit 3'])->toMatchArray([
                'year' => '2026/2027',
                'term' => 'Semester Ganjil',
                'students' => 1,
                'new_students' => 1,
                'classes' => 1,
                'classes_without_homeroom' => 1,
                'grades' => ['final' => 1, 'total' => 2],
            ])
                ->and($rows['MDA Unit 3']['students'])->toBe(1)
                ->and($rows['MDA Unit 3']['new_students'])->toBe(0)
                ->and($rows['MTs Unit 1']['students'])->toBe(1)
                ->and($rows['MTs Unit 1']['grades'])->toBe(['final' => 0, 'total' => 0]);
        });
});

test('saringan satu lembaga hanya menghitung lembaga itu; nilai asal-asalan diabaikan', function () {
    $this->actingAs($this->admin)
        ->get(route('academic.dashboard', ['lembaga' => $this->smp]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.lembaga', $this->smp)
            ->has('rows', 1)
            ->where('rows.0.name', 'SMP Unit 3')
            ->where('summary.students', 1),
        );

    $this->actingAs($this->admin)
        ->get(route('academic.dashboard', ['lembaga' => 'bukan-uuid']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.lembaga', null)
            ->where('summary.students', 2),
        );
});

test('Koordinator MDA hanya melihat lembaga MDA, tanpa tombol Tambah siswa', function () {
    $koordinator = DevAccounts::user('koordinator.mda');
    DevAccounts::chooseWorkspace($this, $koordinator, null, Jenjang::Mda);

    $this->actingAs($koordinator)
        ->get(route('academic.dashboard'))
        ->assertOk()
        ->assertInertia(function (Assert $page) {
            $props = $page->toArray()['props'];
            $names = array_column($props['options']['organizations'], 'label');

            expect($names)->not->toBeEmpty()
                ->and(array_filter($names, fn (string $name): bool => ! str_starts_with($name, 'MDA')))->toBe([])
                ->and($props['summary']['students'])->toBe(1)
                ->and($props['canCreate'])->toBeFalse();

            // Lembaga SMP tidak boleh dipilih lewat alamat.
        });

    $this->actingAs($koordinator)
        ->get(route('academic.dashboard', ['lembaga' => $this->smp]))
        ->assertInertia(fn (Assert $page) => $page->where('filters.lembaga', null));
});

// ── Perlu tindak lanjut (AC-10b) ─────────────────────────────────────────────

test('Perlu tindak lanjut: kelas tanpa wali, nilai belum Final menjelang akhir semester, siswa belum masuk kelas', function () {
    $this->actingAs($this->admin)
        ->get(route('academic.dashboard'))
        ->assertInertia(function (Assert $page) {
            $items = $page->toArray()['props']['followUps'];
            $titles = array_column($items, 'title');
            $class = SchoolClass::query()->withoutGlobalScope('tenant')->where('name', 'VII-A')->sole();

            // Urutan jenis tetap: wali kelas → nilai → pengganti → belum masuk kelas.
            expect(array_column($items, 'kind'))->toBe(['WALI_KELAS', 'NILAI', 'BELUM_KELAS', 'BELUM_KELAS', 'BELUM_KELAS'])
                ->and($items[0]['title'])->toBe('Kelas VII-A belum punya wali kelas aktif')
                ->and($items[0]['href'])->toBe("/kelas/{$class->id}")
                // Semester Ganjil berakhir 31 Des: 23 hari lagi (≤ 30) → ditandai, belum mendesak.
                ->and($items[1]['title'])->toBe('Kelas VII-A: 1 mapel belum Final')
                ->and($items[1]['detail'])->toBe('SMP Unit 3 · Semester Ganjil berakhir 23 hari lagi.')
                ->and($items[1]['urgent'])->toBeFalse()
                ->and($titles)->toContain('SMP Unit 3: 1 siswa aktif belum masuk kelas', 'MTs Unit 1: 1 siswa aktif belum masuk kelas');
        });
});

test('nilai belum Final tidak ditandai lebih dari 30 hari sebelum akhir semester; siswa yang sudah masuk kelas tidak dihitung', function () {
    $this->travelTo(new DateTimeImmutable('2026-11-20 08:00:00', new DateTimeZone('Asia/Jakarta')));

    $class = SchoolClass::query()->withoutGlobalScope('tenant')->where('name', 'VII-A')->sole();
    $enrollment = DB::table('ac_enrollments')->where('organization_id', $this->smp)->sole();
    $this->actingAs($this->admin)->post(route('academic.class-members.store', ['class' => $class->id]), [
        'enrollment_ids' => [$enrollment->id],
        'start_date' => '2026-11-20',
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->admin)
        ->get(route('academic.dashboard', ['lembaga' => $this->smp]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('followUps', 1)
            ->where('followUps.0.kind', 'WALI_KELAS'),
        );
});
