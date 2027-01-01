<?php

namespace Modules\Academic\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Academic\Application\Attendance\AttendanceModeSetting;
use Modules\Academic\Application\Authorization\AcademicAccess;
use Modules\Academic\Application\Classroom\ClassDirectory;
use Modules\Academic\Application\Classroom\LessonSlots;
use Modules\Academic\Application\Classroom\ManageSchedulePeriods;
use Modules\Academic\Application\Classroom\ScheduleData;
use Modules\Academic\Application\Classroom\SchedulePeriodQuery;
use Modules\Academic\Domain\Classroom\Exceptions\ClassException;
use Modules\Academic\Domain\Classroom\SchedulePeriod;
use Modules\Academic\Domain\Classroom\SchoolClass;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\BusinessClock;

/**
 * Jadwal khusus / periode Ramadan (PRD-002 §27.2, AC-14c-1b). Semua aksi: `academic.classes.manage` di lembaga
 * periode; lembaga di luar cakupan 404. Aturan dicek ulang di ManageSchedulePeriods.
 */
final class SchedulePeriodController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuthorizationService $authorization,
    ) {}

    public function index(SchedulePeriodQuery $query): Response
    {
        Gate::authorize(AcademicAccess::CLASSES_MANAGE);
        $organizations = $this->organizations();

        return Inertia::render('academic/schedule-periods/index', [
            'organizations' => $organizations,
            'periods' => $query->list($this->tenantContext->require()->tenantId, array_column($organizations, 'value')),
            'nameMax' => ManageSchedulePeriods::NAME_MAX_LENGTH,
            'today' => BusinessClock::todayString(),
        ]);
    }

    public function store(Request $request, ManageSchedulePeriods $periods): RedirectResponse
    {
        Gate::authorize(AcademicAccess::CLASSES_MANAGE);
        $request->validate(['organization_id' => ['required', 'uuid'], ...$this->rules()], [], ['organization_id' => 'lembaga', ...$this->labels()]);
        $organizationId = $request->string('organization_id')->value();

        if (! in_array($organizationId, array_column($this->organizations(), 'value'), true)) {
            abort(404);
        }

        $period = $this->attempt(fn (): SchedulePeriod => $periods->create(
            $this->tenantContext->require()->tenantId,
            $organizationId,
            $request->string('name')->value(),
            $request->string('start_date')->value(),
            $request->string('end_date')->value(),
        ));
        $this->toast("Periode {$period->name} dibuat sebagai draf. Isi jadwalnya, lalu aktifkan.");

        return redirect()->route('academic.schedule-periods.show', ['period' => $period->id]);
    }

    public function show(string $period, SchedulePeriodQuery $query, ManageSchedulePeriods $periods, AttendanceModeSetting $mode, LessonSlots $slots): Response
    {
        $target = $this->find($period);
        $start = $target->start_date->toDateString();
        $end = $target->end_date->toDateString();
        [$state, $label] = SchedulePeriodQuery::state($target->status, $start, $end);
        $draft = $target->status === SchedulePeriod::DRAFT;
        $plan = $draft ? $periods->slotPlan($target) : null;

        return Inertia::render('academic/schedule-periods/show', [
            'period' => [
                'id' => $target->id,
                'name' => $target->name,
                'organization' => (string) DB::table('organizations')->where('id', $target->organization_id)->value('name'),
                'start' => $start,
                'end' => $end,
                'status' => $target->status,
                'state' => $state,
                'state_label' => $label,
            ],
            'times' => $draft ? $query->times($target) : [],
            'slotCopy' => $plan === null ? null : ['ready' => count($plan['copies']), 'problems' => $plan['problems']],
            'classes' => $query->classes($target),
            // Pilihan paket jam, hanya untuk lembaga bermetode slot (AC-14b).
            'slotSets' => $slots->forForm($target->tenant_id, $target->organization_id, $target) === null ? null : [
                'selected' => $target->slot_set_id,
                'options' => DB::table('ac_lesson_slot_sets')->where('organization_id', $target->organization_id)->where('is_regular', false)
                    ->orderByRaw('lower(name)')->get(['id as value', 'name as label'])->all(),
            ],
            'warnings' => $draft ? $query->warnings($target) : [],
            // Presensi per pertemuan dibuka dari baris jadwal periode yang sedang berlaku.
            'lessonAttendance' => $state === 'berjalan' && $mode->isLesson($target->tenant_id, $target->organization_id),
            'nameMax' => ManageSchedulePeriods::NAME_MAX_LENGTH,
            'today' => BusinessClock::todayString(),
        ]);
    }

    /**
     * Jadwal satu kelas selama periode ini (AC-14c-2). Tambah/ubah/hapus lewat ScheduleController.
     */
    public function editClass(string $period, string $class, SchedulePeriodQuery $query, ClassDirectory $directory, AttendanceModeSetting $mode, LessonSlots $slots): Response
    {
        $target = $this->find($period);
        $schoolClass = SchoolClass::query()
            ->where('organization_id', $target->organization_id)
            ->where('academic_year_id', $target->academic_year_id)
            ->where('is_active', true)
            ->find($class);

        if (! $schoolClass instanceof SchoolClass) {
            abort(404);
        }

        $start = $target->start_date->toDateString();
        $end = $target->end_date->toDateString();
        [$state, $label] = SchedulePeriodQuery::state($target->status, $start, $end);
        $canManage = $state !== 'selesai';

        return Inertia::render('academic/schedule-periods/class', [
            'period' => ['id' => $target->id, 'name' => $target->name, 'start' => $start, 'end' => $end, 'state' => $state, 'state_label' => $label],
            'schoolClass' => ['id' => $schoolClass->id, 'name' => $schoolClass->name],
            'classes' => $query->classOptions($target),
            'schedule' => $directory->schedule($schoolClass, $target->id),
            'subjects' => $directory->subjects($schoolClass),
            'joinOptions' => $canManage ? $directory->scheduleJoinOptions($schoolClass) : (object) [],
            'lessonSlots' => $slots->forForm($target->tenant_id, $target->organization_id, $target),
            'warnings' => $target->status === SchedulePeriod::DRAFT ? $query->warnings($target, $schoolClass->name) : [],
            'canManage' => $canManage,
            'lessonAttendance' => $state === 'berjalan' && $mode->isLesson($target->tenant_id, $target->organization_id),
        ]);
    }

    public function update(Request $request, string $period, ManageSchedulePeriods $periods): RedirectResponse
    {
        $target = $this->find($period);
        $request->validate($this->rules(), [], $this->labels());

        $changed = $this->attempt(fn (): bool => $periods->update(
            $target->tenant_id,
            $target->id,
            $request->string('name')->value(),
            $request->string('start_date')->value(),
            $request->string('end_date')->value(),
        ));
        $this->toast($changed ? 'Periode disimpan.' : 'Tidak ada yang berubah.');

        return back();
    }

    /**
     * Paket jam yang dipakai saat mengisi jadwal periode ini (metode slot, AC-14b).
     */
    public function slotSet(Request $request, string $period, ManageSchedulePeriods $periods): RedirectResponse
    {
        $target = $this->find($period);
        $request->validate(['slot_set_id' => ['nullable', 'uuid']], [], ['slot_set_id' => 'paket jam']);

        $changed = $this->attempt(fn (): bool => $periods->useSlotSet(
            $target->tenant_id,
            $target->id,
            $request->filled('slot_set_id') ? $request->string('slot_set_id')->value() : null,
        ));
        $this->toast($changed ? 'Paket jam periode disimpan.' : 'Tidak ada yang berubah.');

        return back();
    }

    public function destroy(string $period, ManageSchedulePeriods $periods): RedirectResponse
    {
        $target = $this->find($period);
        $name = $this->attempt(fn (): string => $periods->delete($target->tenant_id, $target->id));
        $this->toast("Periode {$name} dihapus.");

        return redirect()->route('academic.schedule-periods.index');
    }

    public function copy(Request $request, string $period, ManageSchedulePeriods $periods): RedirectResponse
    {
        $target = $this->find($period);
        $request->validate([
            'times' => ['required', 'array', 'max:200'],
            'times.*.key' => ['required', 'string', 'regex:/^\d{2}:\d{2}-\d{2}:\d{2}$/'],
            'times.*.start' => ['nullable', 'string', 'max:8'],
            'times.*.end' => ['nullable', 'string', 'max:8'],
        ], ['times.required' => 'Belum ada jam yang diisi.']);

        $map = [];

        foreach ((array) $request->input('times') as $row) {
            $row = (array) $row;
            $key = is_string($row['key'] ?? null) ? $row['key'] : '';

            if (filter_var($row['skip'] ?? false, FILTER_VALIDATE_BOOL)) {
                $map[$key] = null;

                continue;
            }

            $start = ScheduleData::cleanTime($row['start'] ?? null);
            $end = ScheduleData::cleanTime($row['end'] ?? null);

            if ($start === null || $end === null) {
                throw ValidationException::withMessages(['times' => 'Isi jam baru untuk '.str_replace([':', '-'], ['.', '–'], $key).', atau centang Lewati.']);
            }

            $map[$key] = ['start' => $start, 'end' => $end];
        }

        $count = $this->attempt(fn (): int => $periods->copyRegular($target->tenant_id, $target->id, $map));
        $this->toast("{$count} jadwal disalin dengan jam baru. Periksa hasilnya sebelum mengaktifkan.");

        return back();
    }

    /**
     * Salin jadwal reguler menurut nomor jam pelajaran (metode slot, AC-14b-2).
     */
    public function copyBySlot(Request $request, string $period, ManageSchedulePeriods $periods): RedirectResponse
    {
        $target = $this->find($period);
        $request->validate(['skip_problems' => ['nullable', 'boolean']]);

        $count = $this->attempt(fn (): int => $periods->copyBySlot($target->tenant_id, $target->id, $request->boolean('skip_problems')));
        $this->toast("{$count} jadwal disalin menurut nomor jam. Periksa hasilnya sebelum mengaktifkan.");

        return back();
    }

    public function activate(Request $request, ManageSchedulePeriods $periods): RedirectResponse
    {
        Gate::authorize(AcademicAccess::CLASSES_MANAGE);
        $request->validate([
            'period_ids' => ['required', 'array', 'max:100'],
            'period_ids.*' => ['uuid'],
        ], ['period_ids.required' => 'Pilih periode yang akan diaktifkan.']);

        /** @var list<string> $ids */
        $ids = array_values(array_map('strval', (array) $request->input('period_ids')));

        foreach ($ids as $id) {
            $this->find($id);
        }

        $names = $this->attempt(fn (): array => $periods->activate($this->tenantContext->require()->tenantId, $ids));
        $this->toast(count($names) === 1 ? "Periode {$names[0]} aktif." : count($names).' periode aktif.');

        return back();
    }

    public function draft(string $period, ManageSchedulePeriods $periods): RedirectResponse
    {
        $target = $this->find($period);
        $name = $this->attempt(fn (): string => $periods->backToDraft($target->tenant_id, $target->id));
        $this->toast("Periode {$name} kembali menjadi draf.");

        return back();
    }

    // ── Bantuan ───────────────────────────────────────────────────────────────

    private function find(string $periodId): SchedulePeriod
    {
        $period = Str::isUuid($periodId) ? SchedulePeriod::query()->find($periodId) : null;

        if (! $period instanceof SchedulePeriod) {
            abort(404);
        }

        Gate::authorize(AcademicAccess::CLASSES_MANAGE, $period);

        return $period;
    }

    /**
     * Lembaga aktif yang kelasnya boleh dikelola, urut nama.
     *
     * @return list<array{value: string, label: string}>
     */
    private function organizations(): array
    {
        $options = [];

        foreach (Organization::query()
            ->whereIn('id', $this->authorization->visibleNodeIds(AcademicAccess::CLASSES_MANAGE))
            ->where('type', OrganizationType::Lembaga->value)
            ->where('status', OrganizationStatus::Active->value)
            ->orderBy('name')
            ->get() as $organization) {
            $options[] = ['value' => (string) $organization->id, 'label' => (string) $organization->name];
        }

        return $options;
    }

    /**
     * @return array<string, list<string>>
     */
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.ManageSchedulePeriods::NAME_MAX_LENGTH],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function labels(): array
    {
        return ['name' => 'nama periode', 'start_date' => 'tanggal mulai', 'end_date' => 'tanggal selesai'];
    }

    /**
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     */
    private function attempt(callable $action): mixed
    {
        try {
            return $action();
        } catch (ClassException $exception) {
            throw ValidationException::withMessages([$exception->field => $exception->getMessage()]);
        }
    }

    private function toast(string $message): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }
}
