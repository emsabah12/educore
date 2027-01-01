<?php

use Illuminate\Support\Facades\DB;
use Modules\Academic\Domain\Classroom\ClassSubject;
use Modules\Academic\Domain\Classroom\ScheduleEntry;
use Modules\Academic\Domain\Classroom\SchedulePeriod;
use Modules\Academic\Domain\Classroom\SchoolClass;
use Modules\Core\Domain\Person\Gender;
use Modules\Core\Domain\Tenancy\Tenant;
use Modules\HR\Application\Employee\CreateEmployee;
use Modules\HR\Application\Employee\NewEmployeeData;
use Modules\HR\Domain\Catalog\CatalogKind;
use Modules\HR\Domain\Employee\Employee;
use Tests\Support\CoreFixtures;

/*
 * Pembantu test jadwal & periode khusus (PRD-002 §27), dipakai SchedulePeriodTest dan SlotScheduleTest.
 */

function prdEmployee(Tenant $tenant, string $name, string $organizationCode): Employee
{
    $catalog = fn (CatalogKind $kind, string $code): string => (string) $kind->query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->where('code', $code)->value('id');

    return app(CreateEmployee::class)->handle(new NewEmployeeData(
        tenantId: $tenant->id,
        membershipId: null,
        name: $name,
        gender: Gender::Female,
        birthPlace: null,
        birthDate: null,
        phone: null,
        address: null,
        employeeNumber: null,
        nuptk: null,
        educationLevel: null,
        educationMajor: null,
        employmentTypeId: $catalog(CatalogKind::EmploymentType, 'TETAP'),
        classificationId: null,
        startDate: '2020-07-01',
        organizationId: CoreFixtures::node($tenant, $organizationCode)->id,
        positionId: $catalog(CatalogKind::Position, 'GURU'),
    ));
}

function prdClass(string $name): SchoolClass
{
    return SchoolClass::query()->withoutGlobalScope('tenant')->where('name', $name)->sole();
}

function prdClassSubject(string $class, string $subject): ClassSubject
{
    $classId = prdClass($class)->id;
    $subjectId = DB::table('ac_class_subjects as cs')->join('ac_subjects as s', 's.id', '=', 'cs.subject_id')->where('cs.class_id', $classId)->where('s.name', $subject)->value('cs.subject_id');

    return ClassSubject::query()->withoutGlobalScope('tenant')->where('class_id', $classId)->where('subject_id', $subjectId)->sole();
}

function prdPeriod(Tenant $tenant, string $organizationId, string $yearId, string $start = '2027-02-08', string $end = '2027-03-09', string $status = SchedulePeriod::ACTIVE): SchedulePeriod
{
    return SchedulePeriod::query()->create([
        'tenant_id' => $tenant->id, 'organization_id' => $organizationId, 'academic_year_id' => $yearId,
        'name' => 'Ramadan', 'start_date' => $start, 'end_date' => $end, 'status' => $status,
    ]);
}

/** Baris langsung ke database: pengisian periode lewat halaman baru ada di AC-14c-1b. */
function prdRow(string $class, string $subject, int $day, string $start, string $end, ?string $periodId = null): ScheduleEntry
{
    $target = prdClass($class);

    return ScheduleEntry::query()->create([
        'tenant_id' => $target->tenant_id, 'organization_id' => $target->organization_id, 'academic_year_id' => $target->academic_year_id,
        'class_id' => $target->id, 'class_subject_id' => prdClassSubject($class, $subject)->id, 'schedule_period_id' => $periodId,
        'day_of_week' => $day, 'start_time' => $start, 'end_time' => $end,
    ]);
}
