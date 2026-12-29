<?php

namespace Modules\Finance\Http\Controllers;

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
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Application\Authorization\FinanceAccess;
use Modules\Finance\Application\Fee\Rupiah;
use Modules\Finance\Application\Invoice\GenerateMonthlyInvoices;
use Modules\Finance\Application\Invoice\GenerateOnceInvoices;
use Modules\Finance\Application\Invoice\InvoiceList;
use Modules\Finance\Application\Invoice\ManageInvoices;
use Modules\Finance\Application\Invoice\ScopeFilter;
use Modules\Finance\Application\Invoice\StudentBillingAccess;
use Modules\Finance\Contracts\FeeAudiences;
use Modules\Finance\Domain\Fee\FeeKind;
use Modules\Finance\Domain\Fee\FeeType;
use Modules\Finance\Domain\Invoice\InvoiceStatus;
use Modules\Finance\Http\Controllers\Concerns\WorksPerOrganization;

/**
 * Tagihan siswa (PRD-003 §4, §6, FN-2a/FN-2b): daftar per lembaga × tahun ajaran, buat tagihan bulanan
 * dan sekali bayar (pratinjau lalu buat), batalkan tagihan.
 *
 * - Lihat: `finance.billing.view` di lembaga itu.
 * - Buat & batalkan: `finance.invoices.manage` di lembaga itu (Bendahara lembaganya, Admin Keuangan,
 *   Admin Yayasan). Lembaga di luar cakupan → 404; tanpa izin kelola → 403.
 */
final class InvoiceController
{
    use WorksPerOrganization;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request, AcademicYears $years, InvoiceList $list, EnrolledStudents $students, StudentBillingAccess $access): Response
    {
        // Lembaga dengan izin lihat tagihan, ditambah lembaga penagih tagihan santri lembaga/asrama saya (FN-10c).
        $organizations = $access->organizations($this->tenantId());

        if ($organizations === []) {
            abort(403);
        }

        $organizationId = $this->pick(array_column($organizations, 'value'), $request->query('lembaga'));
        [$yearOptions, $yearId] = $this->yearOptions($years, $organizationId, $request->query('tahun'));
        $year = null;

        foreach ($yearOptions as $option) {
            if ($option['value'] === $yearId) {
                $year = $option;
            }
        }

        $types = FeeType::query()->orderByDesc('is_active')->orderBy('name')->get();
        $typeIds = [];

        foreach ($types as $type) {
            $typeIds[] = $type->id;
        }

        $months = $year === null ? [] : GenerateMonthlyInvoices::monthOptions($year['start'], $year['end']);
        $filters = [
            'type' => $this->pick($typeIds, $request->query('jenis'), '') ?: null,
            'month' => $this->pick(array_column($months, 'value'), $request->query('bulan'), '') ?: null,
            'status' => $this->pick(array_column(InvoiceStatus::cases(), 'value'), $request->query('status'), '') ?: null,
            'q' => $this->query($request->query('q')),
        ];
        // Sekolah/Kelas & Asrama/Gedung/Kamar saat tagihan terbit (FN-10b-2, §25.4).
        $within = $organizationId === null ? null : $access->within($organizationId);
        $scopeOptions = $organizationId === null || $yearId === null ? ['schools' => [], 'dormitories' => []] : $list->scopeOptions($this->tenantId(), $organizationId, $yearId, $within);
        $scope = ScopeFilter::pick($scopeOptions, $request->query('sekolah'), $request->query('kelas_sekolah'), $request->query('asrama'), $request->query('gedung'), $request->query('kamar'), $within);

        return Inertia::render('finance/invoices', [
            'organizations' => $organizations,
            'organizationId' => $organizationId,
            'years' => array_map(fn (array $option): array => ['value' => $option['value'], 'label' => $option['label']], $yearOptions),
            'yearId' => $yearId,
            'filters' => $filters,
            'scope' => ['school' => $scope->school, 'class' => $scope->class, 'dormitory' => $scope->dormitory, 'building' => $scope->building, 'room' => $scope->room],
            'scopeOptions' => $scopeOptions,
            'invoices' => $organizationId === null || $yearId === null
                ? null
                : $list->list($this->tenantId(), $organizationId, $yearId, $filters + ['scope' => $scope], max(1, $request->integer('halaman', 1)), BusinessClock::todayString()),
            'options' => [
                'types' => $types->map(fn (FeeType $type): array => ['value' => $type->id, 'label' => $type->name.($type->is_active ? '' : ' (nonaktif)')])->values()->all(),
                // Biaya asrama (FN-6) diberi keterangan agar petugas tahu sasarannya hanya santri penghuni asrama.
                'monthlyTypes' => $types->filter(fn (FeeType $type): bool => $type->is_active && $type->kind === FeeKind::Monthly)
                    ->map(fn (FeeType $type): array => ['value' => $type->id, 'label' => $type->name.($type->dormitory_only ? ' (penghuni asrama)' : '').(($label = app(FeeAudiences::class)->find($type->audience)?->label()) === null ? '' : " ({$label})")])->values()->all(),
                'onceTypes' => $types->filter(fn (FeeType $type): bool => $type->is_active && $type->kind === FeeKind::Once)
                    ->map(fn (FeeType $type): array => ['value' => $type->id, 'label' => $type->name.($type->dormitory_only ? ' (penghuni asrama)' : '')])->values()->all(),
                // FN-2b: sasaran "satu kelas" tagihan sekali bayar.
                'classes' => $organizationId === null || $yearId === null ? [] : array_map(
                    fn (array $class): array => ['value' => $class['id'], 'label' => $class['name']],
                    $students->classes($this->tenantId(), $organizationId, $yearId),
                ),
                'months' => $months,
                'statuses' => array_map(fn (InvoiceStatus $status): array => ['value' => $status->value, 'label' => $status->label()], InvoiceStatus::cases()),
            ],
            'canManage' => $organizationId !== null && $this->authorization->allows(FinanceAccess::INVOICES_MANAGE, $organizationId),
            // Hanya tagihan santri lembaga/asrama pengguna yang tampil (FN-10c).
            'restricted' => $within !== null,
            'voidReasonMax' => ManageInvoices::REASON_MAX_LENGTH,
        ]);
    }

    /**
     * Pratinjau tagihan bulanan (JSON, tidak menyimpan apa pun). Dibatasi throttle di route.
     */
    public function preview(Request $request, GenerateMonthlyInvoices $generator): JsonResponse
    {
        $input = $this->generateInput($request);

        $summary = $this->attempt(fn (): array => $generator->plan($this->tenantId(), $input['organization_id'], $input['academic_year_id'], $input['fee_type_id'], $input['from'], $input['to']));

        return response()->json(['summary' => $summary + ['total_label' => Rupiah::format($summary['total'])]]);
    }

    public function generate(Request $request, GenerateMonthlyInvoices $generator): RedirectResponse
    {
        $input = $this->generateInput($request);

        $summary = $this->attempt(fn (): array => $generator->generate(
            $this->tenantId(),
            $input['organization_id'],
            $input['academic_year_id'],
            $input['fee_type_id'],
            $input['from'],
            $input['to'],
            $this->tenantContext->require()->membershipId,
        ));

        $message = $summary['created'] === 0
            ? 'Tidak ada tagihan baru: semua sudah dibuat sebelumnya atau belum ada tarifnya.'
            : "{$summary['created']} tagihan dibuat, total ".Rupiah::format($summary['total']).'.';

        if ($summary['missing_count'] > 0) {
            $message .= " {$summary['missing_count']} siswa dilewati karena belum ada tarif untuk tingkatnya.";
        }

        return $this->done($message);
    }

    /**
     * Pratinjau tagihan sekali bayar (JSON, tidak menyimpan apa pun; FN-2b). Dibatasi throttle di route.
     */
    public function previewOnce(Request $request, GenerateOnceInvoices $generator): JsonResponse
    {
        $input = $this->onceInput($request);

        $summary = $this->attempt(fn (): array => $generator->plan(
            $this->tenantId(), $input['organization_id'], $input['academic_year_id'], $input['fee_type_id'], $input['target'], $input['target_id'], $input['due_date'],
        ));

        return response()->json(['summary' => $summary + ['total_label' => Rupiah::format($summary['total'])]]);
    }

    public function generateOnce(Request $request, GenerateOnceInvoices $generator): RedirectResponse
    {
        $input = $this->onceInput($request);

        $summary = $this->attempt(fn (): array => $generator->generate(
            $this->tenantId(), $input['organization_id'], $input['academic_year_id'], $input['fee_type_id'], $input['target'], $input['target_id'], $input['due_date'],
            $this->tenantContext->require()->membershipId,
        ));

        $message = $summary['created'] === 0
            ? 'Tidak ada tagihan baru: semua sudah dibuat sebelumnya atau belum ada tarifnya.'
            : "{$summary['created']} tagihan dibuat, total ".Rupiah::format($summary['total']).'.';

        if ($summary['missing_count'] > 0) {
            $message .= " {$summary['missing_count']} siswa dilewati karena belum ada tarif untuk tingkatnya.";
        }

        return $this->done($message);
    }

    public function void(Request $request, string $invoice, ManageInvoices $invoices): RedirectResponse
    {
        $organizationId = $invoices->organizationOf($this->tenantId(), $invoice);

        if ($organizationId === null) {
            abort(404);
        }

        $this->authorizeAt($organizationId, FinanceAccess::INVOICES_MANAGE);

        $request->validate(['reason' => ['required', 'string', 'max:'.ManageInvoices::REASON_MAX_LENGTH]], [
            'reason.required' => 'Alasan pembatalan wajib diisi.',
        ], ['reason' => 'alasan']);

        $this->attempt(function () use ($invoices, $invoice, $request): bool {
            $invoices->void($this->tenantId(), $invoice, $request->string('reason')->value(), $this->tenantContext->require()->membershipId);

            return true;
        });

        return $this->done('Tagihan dibatalkan.');
    }

    /**
     * Batal massal (PRD-003 §24.3, FN-7b): tagihan terpilih di halaman daftar, satu alasan.
     */
    public function voidMany(Request $request, ManageInvoices $invoices): RedirectResponse
    {
        $request->validate([
            'organization_id' => ['required', 'uuid'],
            'invoice_ids' => ['required', 'array', 'min:1', 'max:'.ManageInvoices::MAX_BATCH],
            'invoice_ids.*' => ['required', 'uuid', 'distinct'],
            'reason' => ['required', 'string', 'max:'.ManageInvoices::REASON_MAX_LENGTH],
        ], [
            'invoice_ids.required' => 'Pilih tagihan yang akan dibatalkan.',
            'invoice_ids.max' => 'Paling banyak '.ManageInvoices::MAX_BATCH.' tagihan sekali jalan.',
            'reason.required' => 'Alasan pembatalan wajib diisi.',
        ], ['reason' => 'alasan', 'invoice_ids' => 'tagihan']);

        $organizationId = $request->string('organization_id')->value();
        $this->authorizeAt($organizationId, FinanceAccess::INVOICES_MANAGE);

        /** @var list<string> $ids */
        $ids = array_values(array_map(strval(...), (array) $request->input('invoice_ids', [])));

        /** @var array{voided: int, skipped: int} $result */
        $result = $this->attempt(fn (): array => $invoices->voidMany(
            $this->tenantId(), $organizationId, $ids, $request->string('reason')->value(), $this->tenantContext->require()->membershipId,
        ));

        $message = "{$result['voided']} tagihan dibatalkan.";

        if ($result['skipped'] > 0) {
            $message .= " {$result['skipped']} dilewati karena sudah berubah sejak halaman dibuka (sudah dibatalkan, ada pembayaran, atau tutup buku).";
        }

        return $this->done($message);
    }

    // ── Bantuan ───────────────────────────────────────────────────────────────

    /**
     * @return array{organization_id: string, academic_year_id: string, fee_type_id: string, from: string, to: string}
     */
    private function generateInput(Request $request): array
    {
        $request->validate([
            'organization_id' => ['required', 'uuid'],
            'academic_year_id' => ['required', 'uuid'],
            'fee_type_id' => ['required', 'uuid'],
            'from' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'to' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
        ], [
            'fee_type_id.required' => 'Pilih jenis biaya bulanan.',
            'from.required' => 'Pilih bulan awal.',
            'to.required' => 'Pilih bulan akhir.',
        ]);

        $organizationId = $request->string('organization_id')->value();
        $this->authorizeAt($organizationId, FinanceAccess::INVOICES_MANAGE);

        return [
            'organization_id' => $organizationId,
            'academic_year_id' => $request->string('academic_year_id')->value(),
            'fee_type_id' => $request->string('fee_type_id')->value(),
            'from' => $request->string('from')->value(),
            'to' => $request->string('to')->value(),
        ];
    }

    /**
     * @return array{organization_id: string, academic_year_id: string, fee_type_id: string, target: string, target_id: string|null, due_date: string}
     */
    private function onceInput(Request $request): array
    {
        $request->validate([
            'organization_id' => ['required', 'uuid'],
            'academic_year_id' => ['required', 'uuid'],
            'fee_type_id' => ['required', 'uuid'],
            'target' => ['required', Rule::in([GenerateOnceInvoices::TARGET_ORGANIZATION, GenerateOnceInvoices::TARGET_CLASS, GenerateOnceInvoices::TARGET_STUDENT])],
            'class_id' => ['nullable', 'required_if:target,'.GenerateOnceInvoices::TARGET_CLASS, 'uuid'],
            'enrollment_id' => ['nullable', 'required_if:target,'.GenerateOnceInvoices::TARGET_STUDENT, 'uuid'],
            'due_date' => ['required', 'date_format:Y-m-d'],
        ], [
            'fee_type_id.required' => 'Pilih jenis biaya sekali bayar.',
            'target.required' => 'Pilih sasaran tagihan.',
            'class_id.required_if' => 'Pilih kelas.',
            'enrollment_id.required_if' => 'Cari lalu pilih siswanya.',
            'due_date.required' => 'Isi tanggal jatuh tempo.',
            'due_date.date_format' => 'Isi tanggal jatuh tempo yang benar.',
        ]);

        $organizationId = $request->string('organization_id')->value();
        $this->authorizeAt($organizationId, FinanceAccess::INVOICES_MANAGE);
        $target = $request->string('target')->value();

        return [
            'organization_id' => $organizationId,
            'academic_year_id' => $request->string('academic_year_id')->value(),
            'fee_type_id' => $request->string('fee_type_id')->value(),
            'target' => $target,
            'target_id' => match ($target) {
                GenerateOnceInvoices::TARGET_CLASS => $request->string('class_id')->value(),
                GenerateOnceInvoices::TARGET_STUDENT => $request->string('enrollment_id')->value(),
                default => null,
            },
            'due_date' => $request->string('due_date')->value(),
        ];
    }

    private function query(mixed $value): ?string
    {
        $text = is_string($value) ? trim($value) : '';

        return mb_strlen($text) < 2 ? null : mb_substr($text, 0, 100);
    }
}
