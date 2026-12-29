<?php

namespace Modules\Laundry\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Support\BusinessClock;
use Modules\Laundry\Application\Authorization\LaundryAccess;
use Modules\Laundry\Application\Participant\ManageParticipants;
use Modules\Laundry\Application\Participant\ParticipantDirectory;
use Modules\Laundry\Domain\Participant\Participant;
use Modules\Laundry\Http\Controllers\Concerns\WorksWithLaundry;
use Modules\Partner\Contracts\PartnerUnits;

/**
 * Laundry → Peserta (PRD-014 §5, §9, §10; LD-1): daftar per lembaga, tambah, ganti mitra, berhenti, batalkan.
 *
 * @phpstan-import-type Row from ParticipantDirectory
 */
final class ParticipantController
{
    use WorksWithLaundry;

    private const SEARCH_LIMIT = 10;

    public function __construct(
        private readonly ManageParticipants $participants,
    ) {}

    public function index(Request $request, ParticipantDirectory $directory, PartnerUnits $partners, AuthorizationService $authorization): Response
    {
        Gate::authorize(LaundryAccess::VIEW);
        $organizations = $this->organizations();
        $organizationId = $this->pick(array_column($organizations, 'value'), $request->query('lembaga'), $organizations[0]['value'] ?? null);
        $status = $this->pick(ParticipantDirectory::STATUSES, $request->query('status'), ParticipantDirectory::STATUS_CURRENT) ?? ParticipantDirectory::STATUS_CURRENT;
        $rows = $organizationId === null ? [] : $directory->forOrganization($this->tenantId(), $organizationId, $status);

        // Pilihan saringan diambil dari baris yang ada, supaya tidak ada pilihan yang pasti kosong.
        $partnerOptions = self::options($rows, fn (array $row): array => [$row['partner_id'] => $row['partner']]);
        $schoolOptions = self::options($rows, fn (array $row): array => array_column($row['schools'], 'name', 'organization_id'));
        $partnerId = $this->pick(array_column($partnerOptions, 'value'), $request->query('mitra'));
        $schoolId = $this->pick(array_column($schoolOptions, 'value'), $request->query('sekolah'));
        $classOptions = $schoolId === null ? [] : self::options($rows, fn (array $row): array => array_column(
            array_filter($row['schools'], fn (array $school): bool => $school['organization_id'] === $schoolId && $school['class_id'] !== null), 'class', 'class_id',
        ));
        $classId = $this->pick(array_column($classOptions, 'value'), $request->query('kelas'));
        $search = $request->query('cari');
        $search = is_string($search) ? mb_substr(trim($search), 0, 100) : '';

        $filtered = array_values(array_filter($rows, fn (array $row): bool => ($partnerId === null || $row['partner_id'] === $partnerId)
            && ($schoolId === null || in_array($schoolId, array_column($row['schools'], 'organization_id'), true))
            && ($classId === null || in_array($classId, array_column($row['schools'], 'class_id'), true))));

        return Inertia::render('laundry/participants', [
            'organizations' => $organizations,
            'filters' => ['organization' => $organizationId, 'status' => $status, 'partner' => $partnerId, 'school' => $schoolId, 'class' => $classId, 'search' => $search],
            'options' => ['partners' => $partnerOptions, 'schools' => $schoolOptions, 'classes' => $classOptions],
            'participants' => ParticipantDirectory::page(ParticipantDirectory::search($filtered, $search), (int) $request->integer('halaman', 1)),
            'canManage' => $organizationId !== null && $authorization->allows(LaundryAccess::MANAGE, $organizationId),
            // Mitra yang boleh dipilih di form Tambah & Ganti mitra.
            'partners' => $organizationId === null ? [] : $partners->selectable($this->tenantId(), $organizationId, PartnerUnits::LAUNDRY),
            'today' => BusinessClock::todayString(),
        ]);
    }

    /** Cari santri aktif di lembaga (JSON) untuk form Tambah. Dibatasi throttle di route. */
    public function searchStudents(Request $request, EnrolledStudents $students): JsonResponse
    {
        $organizationId = $request->string('lembaga')->value();
        $this->authorizeManageAt($organizationId);
        $query = trim($request->string('q')->value());

        if (mb_strlen($query) < 2) {
            return response()->json(['message' => 'Ketik minimal 2 huruf nama, atau awal NISN / nomor induk.', 'results' => []], 422);
        }

        return response()->json(['results' => $students->search($this->tenantId(), $organizationId, mb_substr($query, 0, 100), self::SEARCH_LIMIT)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organizationId = $this->text($request, 'organization_id');
        $this->authorizeManageAt($organizationId);
        $this->attempt(fn (): Participant => $this->participants->add(
            $this->tenantId(), $organizationId, $this->text($request, 'enrollment_id'), $this->text($request, 'partner_id'), $this->text($request, 'start_on'), $this->actorId(),
        ), 'create');

        return $this->done('Peserta ditambahkan.');
    }

    public function switchPartner(Request $request, string $participant): RedirectResponse
    {
        $target = $this->find($participant);
        $this->attempt(fn (): Participant => $this->participants->switchPartner($target, $this->text($request, 'partner_id'), $this->text($request, 'effective_on'), $this->actorId()), 'switch');

        return $this->done('Mitra laundry diganti.');
    }

    public function stop(Request $request, string $participant): RedirectResponse
    {
        $target = $this->find($participant);
        $invoices = $this->attempt(fn (): array => $this->participants->stop($target, $this->text($request, 'last_on'), $this->text($request, 'reason'), $this->actorId()), 'stop');

        return $this->done('Tanggal berhenti disimpan.'.self::invoiceNote($invoices));
    }

    public function cancel(Request $request, string $participant): RedirectResponse
    {
        $target = $this->find($participant);
        $invoices = $this->attempt(fn (): array => $this->participants->cancel($target, $this->text($request, 'reason'), $this->actorId()), 'cancel');

        return $this->done('Kepesertaan dibatalkan.'.self::invoiceNote($invoices));
    }

    /**
     * @param  array{voided: int, held: int}  $invoices
     */
    private static function invoiceNote(array $invoices): string
    {
        return ($invoices['voided'] === 0 ? '' : " {$invoices['voided']} tagihan laundry yang belum dibayar ikut dibatalkan.")
            .($invoices['held'] === 0 ? '' : " {$invoices['held']} tagihan bulan sesudahnya sudah dibayar: hak mitranya ditahan. Batalkan kuitansinya bila uangnya dikembalikan.");
    }

    /** Yayasan lain atau di luar cakupan → 404; tanpa izin kelola → 403. */
    private function find(string $id): Participant
    {
        $participant = Participant::query()->whereKey($id)->first() ?? abort(404);
        $this->authorizeManageAt($participant->organization_id);

        return $participant;
    }

    private function text(Request $request, string $field): string
    {
        $value = $request->input($field);

        // Id yang bukan UUID dijadikan kosong agar ditolak sebagai "tidak ditemukan", bukan error database.
        return ! is_string($value) || (str_ends_with($field, '_id') && ! Str::isUuid($value)) ? '' : $value;
    }

    /**
     * @param  list<string>  $allowed
     */
    private function pick(array $allowed, mixed $requested, ?string $fallback = null): ?string
    {
        return is_string($requested) && in_array($requested, $allowed, true) ? $requested : $fallback;
    }

    /**
     * @param  list<Row>  $rows
     * @param  callable(Row): array<string, string|null>  $values  id → nama
     * @return list<array{value: string, label: string}>
     */
    private static function options(array $rows, callable $values): array
    {
        $names = [];

        foreach ($rows as $row) {
            foreach ($values($row) as $id => $name) {
                $names[$id] = (string) $name;
            }
        }

        asort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return array_map(fn (string $id, string $name): array => ['value' => $id, 'label' => $name], array_keys($names), array_values($names));
    }
}
