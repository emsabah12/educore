<?php

namespace Modules\Finance\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Academic\Contracts\AcademicYears;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Finance\Application\Authorization\FinanceAccess;
use Modules\Finance\Application\Discount\DiscountOverview;
use Modules\Finance\Application\Discount\ManageDiscounts;
use Modules\Finance\Domain\Fee\Exceptions\FinanceException;
use Modules\Finance\Domain\Fee\FeeKind;
use Modules\Finance\Domain\Fee\FeeType;
use Modules\Finance\Http\Controllers\Concerns\WorksPerOrganization;

/**
 * Potongan/beasiswa siswa (PRD-003 §4, FN-1b): daftar per lembaga × tahun ajaran, tambah/ubah, hapus. FN-7a (§24.2):
 * bulan mulai berlaku dan "terapkan juga ke tagihan yang sudah dibuat" (dengan pratinjau JSON).
 *
 * - Lihat: `finance.billing.view` di lembaga itu (Bendahara, Admin Keuangan, Admin Yayasan, Pimpinan,
 *   Kepala Lembaga).
 * - Kelola: `finance.invoices.manage` di lembaga itu (Bendahara lembaganya, Admin Keuangan, Admin Yayasan).
 * - Lembaga di luar cakupan → tidak muncul di pilihan; aksi ke lembaga di luar cakupan → 404, tanpa izin kelola → 403.
 */
final class DiscountController
{
    use WorksPerOrganization;

    public const SEARCH_LIMIT = 10;

    /** Nama bulan (pola repo: konstanta, bukan locale Carbon). */
    private const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request, DiscountOverview $overview, AcademicYears $years): Response
    {
        $organizations = $this->organizations();

        if ($organizations === []) {
            abort(403);
        }

        $organizationId = $this->pick(array_column($organizations, 'value'), $request->query('lembaga'));
        [$yearOptions, $yearId] = $this->yearOptions($years, $organizationId, $request->query('tahun'));

        return Inertia::render('finance/discounts', [
            'organizations' => $organizations,
            'organizationId' => $organizationId,
            'years' => array_map(fn (array $year): array => ['value' => $year['value'], 'label' => $year['label']], $yearOptions),
            // Pilihan bulan mulai berlaku (FN-7a) untuk tahun ajaran terpilih.
            'months' => $this->months($yearOptions, $yearId),
            'yearId' => $yearId,
            'discounts' => $organizationId === null || $yearId === null ? [] : $overview->list($this->tenantId(), $organizationId, $yearId),
            'canManage' => $organizationId !== null && $this->authorization->allows(FinanceAccess::INVOICES_MANAGE, $organizationId),
            'feeTypes' => FeeType::query()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (FeeType $type): array => ['value' => $type->id, 'label' => "{$type->name} ({$type->kind->label()})", 'monthly' => $type->kind === FeeKind::Monthly])->values()->all(),
            'reasonMax' => ManageDiscounts::REASON_MAX_LENGTH,
        ]);
    }

    /**
     * Cari siswa aktif di lembaga (JSON) untuk form potongan. Dibatasi throttle di route.
     */
    public function searchStudents(Request $request, EnrolledStudents $students): JsonResponse
    {
        $organizationId = $request->string('lembaga')->value();
        $this->authorizeAt($organizationId, FinanceAccess::INVOICES_MANAGE);

        $query = trim($request->string('q')->value());

        if (mb_strlen($query) < 2) {
            return response()->json(['message' => 'Ketik minimal 2 huruf nama, atau awal NISN / nomor induk.', 'results' => []], 422);
        }

        return response()->json(['results' => $students->search($this->tenantId(), $organizationId, mb_substr($query, 0, 100), self::SEARCH_LIMIT)]);
    }

    public function store(Request $request, ManageDiscounts $discounts): RedirectResponse
    {
        $request->validate([
            'organization_id' => ['required', 'uuid'],
            'academic_year_id' => ['required', 'uuid'],
            'enrollment_id' => ['required', 'uuid'],
            'fee_type_id' => ['required', 'uuid'],
            'kind' => ['required', Rule::in([ManageDiscounts::KIND_PERCENT, ManageDiscounts::KIND_AMOUNT])],
            'value' => ['required', 'string', 'max:30'],
            'reason' => ['required', 'string', 'max:'.ManageDiscounts::REASON_MAX_LENGTH],
            'starts_month' => ['nullable', 'string', 'max:7'],
        ], [
            'enrollment_id.required' => 'Cari lalu pilih siswanya.',
            'fee_type_id.required' => 'Pilih jenis biaya.',
            'kind.required' => 'Pilih jenis potongan: persen atau nominal.',
            'value.required' => 'Isi besar potongan.',
            'reason.required' => 'Alasan potongan wajib diisi.',
        ], ['reason' => 'alasan', 'value' => 'besar potongan']);

        $organizationId = $request->string('organization_id')->value();
        $this->authorizeAt($organizationId, FinanceAccess::INVOICES_MANAGE);

        /** @var array{created: bool, applied: int, skipped: int} $result */
        $result = $this->attempt(fn (): array => $discounts->set(
            $this->tenantId(),
            $organizationId,
            $request->string('enrollment_id')->value(),
            $request->string('fee_type_id')->value(),
            $request->string('academic_year_id')->value(),
            $request->string('kind')->value(),
            $request->input('value'),
            $request->string('reason')->value(),
            $this->tenantContext->require()->membershipId,
            $request->filled('starts_month') ? $request->string('starts_month')->value() : null,
            $request->boolean('apply'),
        ));

        $message = $result['created'] ? 'Potongan ditambahkan.' : 'Potongan diubah.';

        return $this->done($message.' '.($request->boolean('apply') ? self::appliedMessage($result['applied'], $result['skipped']) : 'Berlaku untuk tagihan yang dibuat sesudah ini; tagihan yang sudah dibuat tidak berubah.'));
    }

    public function destroy(Request $request, string $discount, ManageDiscounts $discounts): RedirectResponse
    {
        $organizationId = $discounts->organizationOf($this->tenantId(), $discount);

        if ($organizationId === null) {
            abort(404);
        }

        $this->authorizeAt($organizationId, FinanceAccess::INVOICES_MANAGE);
        $apply = $request->boolean('apply');
        /** @var array{applied: int, skipped: int} $result */
        $result = $this->attempt(fn (): array => $discounts->remove($this->tenantId(), $discount, $apply));

        return $this->done('Potongan dihapus. '.($apply ? self::appliedMessage($result['applied'], $result['skipped']) : 'Tagihan yang sudah dibuat tidak berubah.'));
    }

    /**
     * Pratinjau "Terapkan juga ke tagihan yang sudah dibuat" (JSON, FN-7a): untuk isian form potongan, atau untuk
     * menghapus potongan (`discount_id`). Tidak menulis apa pun.
     */
    public function preview(Request $request, ManageDiscounts $discounts): JsonResponse
    {
        if ($request->filled('discount_id')) {
            $discountId = $request->string('discount_id')->value();
            $organizationId = $discounts->organizationOf($this->tenantId(), $discountId);

            if ($organizationId === null) {
                abort(404);
            }

            $this->authorizeAt($organizationId, FinanceAccess::INVOICES_MANAGE);

            try {
                return response()->json(['plan' => $discounts->previewRemove($this->tenantId(), $discountId)]);
            } catch (FinanceException $exception) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }
        }

        $organizationId = $request->string('organization_id')->value();
        $this->authorizeAt($organizationId, FinanceAccess::INVOICES_MANAGE);

        try {
            return response()->json(['plan' => $discounts->previewSet(
                $this->tenantId(),
                $organizationId,
                $request->string('enrollment_id')->value(),
                $request->string('fee_type_id')->value(),
                $request->string('academic_year_id')->value(),
                $request->string('kind')->value(),
                mb_substr($request->string('value')->value(), 0, 30),
                $request->filled('starts_month') ? mb_substr($request->string('starts_month')->value(), 0, 7) : null,
            )]);
        } catch (FinanceException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    private static function appliedMessage(int $applied, int $skipped): string
    {
        return "{$applied} tagihan yang sudah dibuat disesuaikan".($skipped > 0 ? ", {$skipped} dilewati." : '.');
    }

    /**
     * Bulan-bulan tahun ajaran terpilih, untuk pilihan bulan mulai berlaku.
     *
     * @param  list<array{value: string, label: string, start: string, end: string}>  $years
     * @return list<array{value: string, label: string}>
     */
    private function months(array $years, ?string $yearId): array
    {
        foreach ($years as $year) {
            if ($year['value'] !== $yearId) {
                continue;
            }

            $months = [];
            $cursor = CarbonImmutable::parse($year['start'])->startOfMonth();
            $end = CarbonImmutable::parse($year['end']);

            while ($cursor <= $end && count($months) < 24) {
                $months[] = ['value' => $cursor->format('Y-m'), 'label' => self::MONTHS[$cursor->month - 1].' '.$cursor->year];
                $cursor = $cursor->addMonth();
            }

            return $months;
        }

        return [];
    }
}
