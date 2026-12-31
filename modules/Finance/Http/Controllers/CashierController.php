<?php

namespace Modules\Finance\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Application\Authorization\FinanceAccess;
use Modules\Finance\Application\Cashier\CashierDrawer;
use Modules\Finance\Application\Fee\FeeSettingsOverview;
use Modules\Finance\Application\Fee\Rupiah;
use Modules\Finance\Application\Invoice\CohortResolver;
use Modules\Finance\Application\Invoice\ManageCohortOverrides;
use Modules\Finance\Application\Invoice\ManageOpeningInvoices;
use Modules\Finance\Application\Online\OnlinePaymentList;
use Modules\Finance\Application\Payment\CashierOverview;
use Modules\Finance\Application\Payment\ManagePayments;
use Modules\Finance\Application\Payment\Receipts;
use Modules\Finance\Application\Savings\ManageSavings;
use Modules\Finance\Application\Savings\SavingsOverview;
use Modules\Finance\Domain\Payment\PaymentMethod;
use Modules\Finance\Http\Controllers\Concerns\WorksPerOrganization;

/**
 * Kasir & kuitansi (PRD-003 §4, §6, FN-3): cari siswa → tagihan belum lunas → catat pembayaran →
 * kuitansi; riwayat & batal pembayaran.
 *
 * - Lihat (layar kasir hanya-baca, kuitansi): `finance.billing.view` di lembaga itu.
 * - Catat & batalkan pembayaran: `finance.payments.manage` di lembaga itu (Bendahara, Admin Keuangan,
 *   Admin Yayasan). Lembaga di luar cakupan → 404; tanpa izin → 403.
 */
final class CashierController
{
    use WorksPerOrganization;

    public const SEARCH_LIMIT = 10;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Request $request, CashierOverview $overview, SavingsOverview $savings, OnlinePaymentList $online, ManageOpeningInvoices $openings, CohortResolver $cohorts, FeeSettingsOverview $fees, CashierDrawer $drawer): Response
    {
        $organizations = $this->organizations();

        if ($organizations === []) {
            abort(403);
        }

        $organizationId = $this->pick(array_column($organizations, 'value'), $request->query('lembaga'));
        $enrollmentId = $request->query('siswa');
        $student = $organizationId !== null && is_string($enrollmentId) && Str::isUuid($enrollmentId)
            ? $overview->forStudent($this->tenantId(), $organizationId, $enrollmentId, BusinessClock::todayString())
            : null;

        // Tab Tabungan (PRD-005 §4, TB-1): hanya untuk pemilik finance.savings.view di lembaga ini.
        $canViewSavings = $organizationId !== null && $this->authorization->allows(FinanceAccess::SAVINGS_VIEW, $organizationId);

        return Inertia::render('finance/cashier', [
            'organizations' => $organizations,
            'organizationId' => $organizationId,
            'student' => $student,
            'savings' => $student !== null && $canViewSavings
                ? $savings->forStudent($this->tenantId(), (string) $organizationId, $student['student']['student_id'])
                : null,
            // PRD-006 MG-3: peringatan bila siswa punya pesanan bayar online yang menunggu (hindari kelebihan bayar).
            'onlinePending' => $student === null ? null : $online->pendingFor($this->tenantId(), $student['student']['enrollment_id']),
            'canSave' => $canViewSavings && $this->authorization->allows(FinanceAccess::SAVINGS_MANAGE, (string) $organizationId),
            'savingsLimits' => [
                'note' => ManageSavings::NOTE_MAX_LENGTH,
                'takenBy' => ManageSavings::TAKEN_BY_MAX_LENGTH,
                'reason' => ManageSavings::REASON_MAX_LENGTH,
            ],
            'canPay' => $organizationId !== null && $this->authorization->allows(FinanceAccess::PAYMENTS_MANAGE, $organizationId),
            // Impor bisa bertanggal mundur, jadi bukan untuk role Kasir (PRD-017 §6).
            'canImport' => $organizationId !== null && $this->authorization->allows(FinanceAccess::PAYMENTS_MANAGE, $organizationId) && ! $this->cashierOnly($organizationId),
            // Sesi kasir (PRD-017 TK-1); null bagi yang tidak mencatat pembayaran.
            'drawer' => $organizationId !== null && $this->authorization->allows(FinanceAccess::PAYMENTS_MANAGE, $organizationId)
                ? $drawer->state($this->tenantId(), $organizationId, $this->tenantContext->require()->membershipId, $this->cashierOnly($organizationId))
                : null,
            // Tunggakan awal (PRD-003 §23, FN-9a): bagi pemilik finance.invoices.manage di lembaga ini.
            'opening' => $student !== null && $this->authorization->allows(FinanceAccess::INVOICES_MANAGE, (string) $organizationId)
                ? [
                    'feeTypes' => $openings->feeTypeOptions($this->tenantId()),
                    'defaultBilledOn' => $openings->defaultBilledOn($this->tenantId()),
                    'descriptionMax' => ManageOpeningInvoices::DESCRIPTION_MAX_LENGTH,
                ]
                : null,
            // Angkatan tarif (PRD-003 §25.3, FN-10a): hanya bila lembaga ini punya tarif per angkatan.
            'cohort' => $student === null ? null : $this->cohort($cohorts, $fees, (string) $organizationId, $student['student']['enrollment_id']),
            'today' => BusinessClock::todayString(),
            'methods' => array_map(fn (PaymentMethod $method): array => ['value' => $method->value, 'label' => $method->label()], PaymentMethod::cashier()),
            'noteMax' => ManagePayments::NOTE_MAX_LENGTH,
            'voidReasonMax' => ManagePayments::REASON_MAX_LENGTH,
        ]);
    }

    /**
     * @return array{label: string|null, manual: bool, reason: string|null, canManage: bool, options: list<array{value: string, label: string}>, reasonMax: int}|null
     */
    private function cohort(CohortResolver $cohorts, FeeSettingsOverview $fees, string $organizationId, string $enrollmentId): ?array
    {
        if (! $cohorts->usedAt($this->tenantId(), $organizationId)) {
            return null;
        }

        $cohort = $cohorts->one($this->tenantId(), $organizationId, $enrollmentId);
        $canManage = $this->authorization->allows(FinanceAccess::INVOICES_MANAGE, $organizationId);

        return [
            // FN-11 (§26.4): "2025/2026 · MTS-KRW" — sekolah selalu otomatis.
            'label' => $cohort->label() === null ? null : $cohort->label().($cohort->schoolCode === null || $cohort->schoolCode === '' ? '' : ' · '.$cohort->schoolCode),
            'manual' => $cohort->manual,
            // Alasan hanya untuk petugas yang boleh mengubahnya.
            'reason' => $canManage ? $cohort->reason : null,
            'canManage' => $canManage,
            'options' => $canManage ? $fees->cohortOptions($this->tenantId(), $organizationId) : [],
            'reasonMax' => ManageCohortOverrides::REASON_MAX_LENGTH,
        ];
    }

    /**
     * Cari siswa di lembaga untuk kasir (JSON), termasuk yang sudah keluar (bisa masih punya tunggakan).
     * Dibatasi throttle di route.
     */
    public function searchStudents(Request $request, EnrolledStudents $students): JsonResponse
    {
        $organizationId = $request->string('lembaga')->value();
        $this->authorizeAt($organizationId, FinanceAccess::BILLING_VIEW);

        $query = trim($request->string('q')->value());

        if (mb_strlen($query) < 2) {
            return response()->json(['message' => 'Ketik minimal 2 huruf nama, atau awal NISN / nomor induk.', 'results' => []], 422);
        }

        return response()->json(['results' => $students->search($this->tenantId(), $organizationId, mb_substr($query, 0, 100), self::SEARCH_LIMIT, includeClosed: true)]);
    }

    public function store(Request $request, ManagePayments $payments): RedirectResponse
    {
        $request->validate([
            'organization_id' => ['required', 'uuid'],
            'enrollment_id' => ['required', 'uuid'],
            'amount' => ['required', 'string', 'max:30'],
            'paid_on' => ['required', 'date_format:Y-m-d'],
            // ONLINE hanya dibuat otomatis dari Midtrans (PRD-006), tidak bisa dipilih petugas.
            'method' => ['required', Rule::in(array_map(fn (PaymentMethod $method): string => $method->value, PaymentMethod::cashier()))],
            'note' => ['nullable', 'string', 'max:'.ManagePayments::NOTE_MAX_LENGTH],
            'invoice_ids' => ['nullable', 'array', 'max:200'],
            'invoice_ids.*' => ['uuid'],
        ], [
            'enrollment_id.required' => 'Pilih siswa.',
            'amount.required' => 'Isi jumlah bayar.',
            'paid_on.required' => 'Isi tanggal bayar.',
            'paid_on.date_format' => 'Isi tanggal bayar yang benar.',
            'method.required' => 'Pilih cara bayar.',
        ], ['note' => 'catatan']);

        $organizationId = $request->string('organization_id')->value();
        $this->authorizeAt($organizationId, FinanceAccess::PAYMENTS_MANAGE);

        // Bayar dari tabungan (PRD-005 §5, TB-3): juga butuh izin kelola tabungan.
        if ($request->string('method')->value() === PaymentMethod::Savings->value) {
            $this->authorizeAt($organizationId, FinanceAccess::SAVINGS_MANAGE);
        }

        /** @var list<string>|null $invoiceIds */
        $invoiceIds = $request->filled('invoice_ids') ? array_values(array_map('strval', (array) $request->input('invoice_ids'))) : null;

        $paymentId = $this->attempt(fn (): string => $payments->record(
            $this->tenantId(),
            $organizationId,
            $request->string('enrollment_id')->value(),
            $request->input('amount'),
            $request->string('paid_on')->value(),
            $request->string('method')->value(),
            $request->filled('note') ? $request->string('note')->value() : null,
            $invoiceIds,
            $this->tenantContext->require()->membershipId,
            cashierOnly: $this->cashierOnly($organizationId),
        ));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pembayaran dicatat. Cetak kuitansinya di halaman ini.']);

        return redirect()->route('finance.receipts.show', ['payment' => $paymentId]);
    }

    public function void(Request $request, string $payment, ManagePayments $payments): RedirectResponse
    {
        $owner = $payments->ownerOf($this->tenantId(), $payment);

        if ($owner === null) {
            abort(404);
        }

        $this->authorizeAt($owner['organization_id'], FinanceAccess::PAYMENTS_MANAGE);

        // Membatalkan kuitansi dari tabungan mengembalikan saldo tabungan: juga butuh izin kelola tabungan.
        if ($owner['method'] === PaymentMethod::Savings->value) {
            $this->authorizeAt($owner['organization_id'], FinanceAccess::SAVINGS_MANAGE);
        }

        $request->validate(['reason' => ['required', 'string', 'max:'.ManagePayments::REASON_MAX_LENGTH]], [
            'reason.required' => 'Alasan pembatalan wajib diisi.',
        ], ['reason' => 'alasan']);

        $this->attempt(function () use ($payments, $payment, $request, $owner): bool {
            $payments->void($this->tenantId(), $payment, $request->string('reason')->value(), $this->tenantContext->require()->membershipId, $this->cashierOnly($owner['organization_id']));

            return true;
        });

        return $this->done($owner['method'] === PaymentMethod::Savings->value
            ? 'Pembayaran dibatalkan; tagihannya terbuka kembali dan saldo tabungan dikembalikan.'
            : 'Pembayaran dibatalkan; tagihannya terbuka kembali.');
    }

    /**
     * Halaman cetak kuitansi. Di luar cakupan lihat tagihan → 404.
     */
    public function receipt(string $payment, Receipts $receipts): Response
    {
        $receipt = $receipts->find($this->tenantId(), $payment);

        if ($receipt === null || ! $this->authorization->allows(FinanceAccess::BILLING_VIEW, $receipt['organization_id'])) {
            abort(404);
        }

        return Inertia::render('print/receipt', [
            'receipt' => $receipt,
            'amountLabel' => Rupiah::format($receipt['amount']),
            'backUrl' => '/keuangan/kasir?'.http_build_query(['lembaga' => $receipt['organization_id'], 'siswa' => $receipt['enrollment_id']]),
        ]);
    }
}
