<?php

namespace Modules\Academic\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Academic\Application\Authorization\AcademicAccess;
use Modules\Academic\Application\Classroom\ManageLessonSlots;
use Modules\Academic\Application\Classroom\MatchScheduleSlots;
use Modules\Academic\Application\Classroom\ScheduleData;
use Modules\Academic\Application\Classroom\ScheduleModeSetting;
use Modules\Academic\Domain\Classroom\Exceptions\ClassException;
use Modules\Academic\Domain\Classroom\LessonSlotSet;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Core\Domain\Tenancy\TenantContext;

/**
 * Jam pelajaran: paket jam & slot per hari (PRD-002 §27.3, AC-14a). Semua aksi: `academic.classes.manage` di
 * lembaga paket; lembaga di luar cakupan 404. Aturan dicek ulang di ManageLessonSlots.
 */
final class LessonSlotController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuthorizationService $authorization,
    ) {}

    public function index(Request $request, ManageLessonSlots $slots, ScheduleModeSetting $mode, MatchScheduleSlots $matcher): Response
    {
        Gate::authorize(AcademicAccess::CLASSES_MANAGE);
        $organizations = $this->organizations();
        $ids = array_column($organizations, 'value');
        $selected = $request->string('lembaga')->value();

        if ($selected !== '' && ! in_array($selected, $ids, true)) {
            abort(404);
        }

        $selected = $selected !== '' ? $selected : ($ids[0] ?? null);

        return Inertia::render('academic/lesson-slots', [
            'organizations' => $organizations,
            'selected' => $selected,
            'sets' => $selected === null ? [] : $slots->list($selected),
            'usesSlots' => $selected !== null && $mode->isSlot($this->tenantId(), $selected),
            // Cocokkan jadwal lama (AC-14b-2); null = metode jam bebas.
            'match' => $selected === null ? null : $matcher->preview($this->tenantId(), $selected),
            'limits' => ['name' => ManageLessonSlots::NAME_MAX_LENGTH, 'slots' => ManageLessonSlots::MAX_PER_DAY],
        ]);
    }

    public function store(Request $request, ManageLessonSlots $slots): RedirectResponse
    {
        Gate::authorize(AcademicAccess::CLASSES_MANAGE);
        $request->validate([
            'organization_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:'.ManageLessonSlots::NAME_MAX_LENGTH],
            'copy_from' => ['nullable', 'uuid'],
        ], [], ['organization_id' => 'lembaga', 'name' => 'nama paket', 'copy_from' => 'paket yang disalin']);

        $organizationId = $request->string('organization_id')->value();

        if (! in_array($organizationId, array_column($this->organizations(), 'value'), true)) {
            abort(404);
        }

        $set = $this->attempt(fn (): LessonSlotSet => $slots->create(
            $this->tenantId(),
            $organizationId,
            $request->string('name')->value(),
            $request->filled('copy_from') ? $request->string('copy_from')->value() : null,
        ));

        return $this->done("Paket {$set->name} dibuat.");
    }

    public function update(Request $request, string $set, ManageLessonSlots $slots): RedirectResponse
    {
        $target = $this->find($set);
        $request->validate([
            'name' => ['required', 'string', 'max:'.ManageLessonSlots::NAME_MAX_LENGTH],
            'is_regular' => ['nullable', 'boolean'],
        ], [], ['name' => 'nama paket']);

        $changed = $this->attempt(fn (): bool => $slots->update($target->tenant_id, $target->id, $request->string('name')->value(), $request->boolean('is_regular')));

        return $this->done($changed ? 'Paket jam disimpan.' : 'Tidak ada yang berubah.');
    }

    public function destroy(string $set, ManageLessonSlots $slots): RedirectResponse
    {
        $target = $this->find($set);
        $name = $this->attempt(fn (): string => $slots->delete($target->tenant_id, $target->id));

        return $this->done("Paket {$name} dihapus.");
    }

    public function saveSlots(Request $request, string $set, ManageLessonSlots $slots): RedirectResponse
    {
        $target = $this->find($set);
        $request->validate([
            'days' => ['required', 'array', 'max:7'],
            'days.*' => ['integer', 'between:1,7'],
            'slots' => ['nullable', 'array', 'max:'.ManageLessonSlots::MAX_PER_DAY],
            'slots.*.start' => ['nullable', 'string', 'max:8'],
            'slots.*.end' => ['nullable', 'string', 'max:8'],
        ], ['days.required' => 'Pilih hari.', 'slots.max' => 'Paling banyak '.ManageLessonSlots::MAX_PER_DAY.' jam pelajaran dalam sehari.']);

        $rows = [];

        foreach (array_values((array) $request->input('slots', [])) as $index => $row) {
            $start = ScheduleData::cleanTime(((array) $row)['start'] ?? null);
            $end = ScheduleData::cleanTime(((array) $row)['end'] ?? null);

            if ($start === null || $end === null) {
                throw ValidationException::withMessages(['slots' => 'Lengkapi jam mulai dan selesai untuk jam ke-'.($index + 1).'.']);
            }

            $rows[] = ['start' => $start, 'end' => $end];
        }

        /** @var list<int> $days */
        $days = array_values(array_map('intval', (array) $request->input('days')));

        $this->attempt(function () use ($slots, $target, $days, $rows): bool {
            $slots->saveDays($target->tenant_id, $target->id, $days, $rows);

            return true;
        });

        return $this->done('Jam pelajaran disimpan.');
    }

    /**
     * Isi JP jadwal lama yang jamnya tepat satu blok slot, sesudah pratinjau (AC-14b-2).
     */
    public function matchSchedules(Request $request, MatchScheduleSlots $matcher): RedirectResponse
    {
        Gate::authorize(AcademicAccess::CLASSES_MANAGE);
        $request->validate(['organization_id' => ['required', 'uuid'], 'signature' => ['required', 'string', 'size:64']]);
        $organizationId = $request->string('organization_id')->value();

        if (! in_array($organizationId, array_column($this->organizations(), 'value'), true)) {
            abort(404);
        }

        $count = $this->attempt(fn (): int => $matcher->apply($this->tenantId(), $organizationId, $request->string('signature')->value()));

        return $this->done("JP {$count} jadwal diisi.");
    }

    // ── Bantuan ───────────────────────────────────────────────────────────────

    private function find(string $setId): LessonSlotSet
    {
        $set = Str::isUuid($setId) ? LessonSlotSet::query()->find($setId) : null;

        if (! $set instanceof LessonSlotSet) {
            abort(404);
        }

        Gate::authorize(AcademicAccess::CLASSES_MANAGE, $set);

        return $set;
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

    private function tenantId(): string
    {
        return $this->tenantContext->require()->tenantId;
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

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
