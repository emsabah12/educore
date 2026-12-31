<?php

namespace Modules\Finance\Application\Notification;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\GuardianChildren;
use Modules\Core\Application\Notification\EmailMessage;
use Modules\Core\Application\Notification\EmailNotificationKinds;
use Modules\Core\Application\Notification\EmailRecipients;
use Modules\Core\Application\Notification\SendEmailNotification;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Application\Authorization\FinanceAccess;
use Modules\Finance\Application\Fee\Rupiah;
use Modules\Finance\Application\Ledger\LedgerDate;
use Modules\Finance\Contracts\LinkedExpenseApprovers;
use Modules\Finance\Domain\Cash\ExpenseStatus;
use Modules\Finance\Domain\Invoice\InvoiceStatus;
use Modules\Finance\Domain\Payment\PaymentMethod;
use Modules\Finance\Domain\Payment\PaymentStatus;

/**
 * Notifikasi Keuangan (PRD-016 §6, NT-2): lonceng, push, dan email lewat pengirim bersama Core.
 *
 * Petugas:
 * - pengeluaran diajukan → pemegang `expenses.approve` di kas itu; naik ke Yayasan (KS-5) → pemegang tingkat Yayasan
 *   selain penyetuju pertama;
 * - pengeluaran disetujui (final) / ditolak → pengaju dan pemegang `cash.manage` kas itu (bendahara).
 * Orang tua/wali (lewat kontrak Academic):
 * - tagihan baru: SATU notifikasi per orang tua per pembuatan tagihan, berapa pun bulan dan anaknya. Tagihan Rp 0
 *   dan tunggakan awal (data lama) tidak diberitahukan;
 * - pembayaran diterima: satu per kuitansi. Dari impor hanya bila tanggal bayarnya ≤ 7 hari lalu, supaya impor data
 *   lama tidak mengirim ratusan kabar.
 *
 * Pelaku aksi tidak diberi tahu tentang aksinya sendiri. Alasan & catatan keputusan tidak ikut; dibuka di aplikasi.
 */
final class FinanceNotifications
{
    public const EXPENSE_PENDING = 'finance.expense_pending';

    public const EXPENSE_APPROVED = 'finance.expense_approved';

    public const EXPENSE_REJECTED = 'finance.expense_rejected';

    public const CHILD_INVOICE = 'finance.child_invoice';

    public const CHILD_PAYMENT = 'finance.child_payment';

    public const IMPORT_MAX_AGE_DAYS = 7;

    /** Penerima per job, supaya satu job selesai jauh sebelum batas waktu antrean. */
    private const GUARDIANS_PER_JOB = 50;

    public function __construct(
        private readonly SendEmailNotification $sender,
        private readonly EmailRecipients $recipients,
        private readonly GuardianChildren $guardians,
        private readonly LinkedExpenseApprovers $approvers,
    ) {}

    public static function register(EmailNotificationKinds $kinds): void
    {
        $holds = fn (string $permission): Closure => fn (string $tenantId, string $membershipId): bool => app(EmailRecipients::class)->holdsAnywhere($tenantId, $membershipId, $permission);
        // Kasir mengajukan penarikan mitra dan membayarnya dari sesinya (PRD-015 §7.2), tanpa membuka halaman Pengeluaran.
        $handles = fn (string $tenantId, string $membershipId): bool => $holds(FinanceAccess::CASH_MANAGE)($tenantId, $membershipId) || $holds(FinanceAccess::CASHIER_OPERATE)($tenantId, $membershipId);
        $kinds->register(self::EXPENSE_PENDING, 'Pengeluaran menunggu persetujuan', 'Saat pengajuan pengeluaran perlu Anda setujui (tahap lembaga atau Yayasan).', EmailNotificationKinds::GROUP_STAFF,
            fn (string $tenantId, string $membershipId): bool => array_filter([FinanceAccess::EXPENSES_APPROVE, ...array_values(app(LinkedExpenseApprovers::class)->all())], fn (string $permission): bool => $holds($permission)($tenantId, $membershipId)) !== []);
        $kinds->register(self::EXPENSE_APPROVED, 'Pengeluaran disetujui', 'Saat pengajuan pengeluaran di kas yang Anda kelola disetujui dan siap direalisasi.', EmailNotificationKinds::GROUP_STAFF, $handles);
        $kinds->register(self::EXPENSE_REJECTED, 'Pengeluaran ditolak', 'Saat pengajuan pengeluaran di kas yang Anda kelola ditolak.', EmailNotificationKinds::GROUP_STAFF, $handles);

        $isGuardian = fn (string $tenantId, string $membershipId): bool => app(GuardianChildren::class)->isGuardian($tenantId, $membershipId);
        $kinds->register(self::CHILD_INVOICE, 'Tagihan baru', 'Saat tagihan anak diterbitkan. Beberapa bulan sekaligus cukup satu pemberitahuan.', EmailNotificationKinds::GROUP_GUARDIAN, $isGuardian);
        $kinds->register(self::CHILD_PAYMENT, 'Pembayaran diterima', 'Saat pembayaran tagihan anak dicatat, termasuk pembayaran online.', EmailNotificationKinds::GROUP_GUARDIAN, $isGuardian);
    }

    // ── Pengeluaran ───────────────────────────────────────────────────────────

    /** Menunggu persetujuan tahap lembaga atau Yayasan, sesuai status saat ini. */
    public function expensePending(string $requestId, ?string $actorId): void
    {
        $request = $this->expense($requestId);

        if ($request === null) {
            return;
        }

        $foundation = $request['status'] === ExpenseStatus::AwaitingFoundation->value;
        $holders = $this->recipients->holders($request['tenant_id'], $this->approvers->permission($request['source']) ?? FinanceAccess::EXPENSES_APPROVE, $foundation ? null : $request['organization_id']);
        // Pengaju tidak menyetujui pengajuannya sendiri; penyetuju pertama = pelaku saat naik ke Yayasan.
        $holders = array_values(array_diff($holders, [$request['requested_by']]));

        $this->sender->send($request['tenant_id'], self::EXPENSE_PENDING, $holders, new EmailMessage(
            "Pengeluaran menunggu persetujuan: {$request['description']}",
            [
                "{$request['description']} sebesar ".Rupiah::format($request['amount'])." dari {$request['book']} menunggu persetujuan Anda.",
                ...($foundation ? ['Sudah disetujui di tingkat lembaga; perlu persetujuan kedua dari Yayasan.'] : []),
            ],
            'Buka Pengeluaran',
            '/keuangan/pengeluaran?status='.$request['status'],
        ), $actorId);
    }

    public function expenseDecided(string $requestId, ?string $actorId): void
    {
        $request = $this->expense($requestId);

        if ($request === null || ! in_array($request['status'], [ExpenseStatus::Approved->value, ExpenseStatus::Rejected->value], true)) {
            return;
        }

        $approved = $request['status'] === ExpenseStatus::Approved->value;
        $recipients = $this->recipients->holders($request['tenant_id'], FinanceAccess::CASH_MANAGE, $request['organization_id']);

        $requester = $request['requested_by'];
        // Pengajuan kasir (modul lain): ia tidak bisa membuka halaman Pengeluaran, jadi diarahkan ke halamannya sendiri.
        $separate = $requester !== null && $request['source_url'] !== null && ! in_array($requester, $recipients, true);

        if ($requester !== null && ! $separate) {
            $recipients[] = $requester;
        }

        $message = fn (string $label, string $path): EmailMessage => new EmailMessage(
            ($approved ? 'Pengeluaran disetujui: ' : 'Pengeluaran ditolak: ').$request['description'],
            [
                $approved
                    ? "{$request['description']} dari {$request['book']} disetujui sebesar ".Rupiah::format($request['approved_amount']).' dan siap direalisasi.'
                    : "{$request['description']} sebesar ".Rupiah::format($request['amount'])." dari {$request['book']} ditolak. Buka untuk membaca alasannya.",
            ],
            $label,
            $path,
        );
        $kind = $approved ? self::EXPENSE_APPROVED : self::EXPENSE_REJECTED;
        $this->sender->send($request['tenant_id'], $kind, $recipients, $message('Buka Pengeluaran', '/keuangan/pengeluaran?status='.$request['status']), $actorId);

        if ($separate) {
            $this->sender->send($request['tenant_id'], $kind, [$requester], $approved
                ? $message('Buka Sesi kasir', '/keuangan/sesi-kasir')
                : $message('Buka rincian', $request['source_url']), $actorId);
        }
    }

    /**
     * @return array{tenant_id: string, organization_id: string|null, book: string, description: string, amount: int, approved_amount: int, status: string, requested_by: string|null, source: string|null, source_url: string|null}|null
     */
    private function expense(string $requestId): ?array
    {
        $row = DB::table('fn_expense_requests as r')->leftJoin('organizations as o', 'o.id', '=', 'r.organization_id')->where('r.id', $requestId)
            ->first(['r.tenant_id', 'r.organization_id', 'r.description', 'r.amount', 'r.approved_amount', 'r.status', 'r.requested_by_membership_id', 'r.source', 'r.source_url', 'o.name']);

        return $row === null ? null : [
            'tenant_id' => (string) $row->tenant_id,
            'organization_id' => $row->organization_id === null ? null : (string) $row->organization_id,
            'book' => $row->name === null ? 'kas Yayasan' : 'kas '.$row->name,
            'description' => (string) $row->description,
            'amount' => (int) ($row->approved_amount ?? $row->amount),
            'approved_amount' => (int) $row->approved_amount,
            'status' => (string) $row->status,
            'requested_by' => $row->requested_by_membership_id === null ? null : (string) $row->requested_by_membership_id,
            'source' => $row->source === null ? null : (string) $row->source,
            'source_url' => $row->source_url === null ? null : (string) $row->source_url,
        ];
    }

    // ── Tagihan ───────────────────────────────────────────────────────────────

    /**
     * Tagihan baru satu lembaga: hanya mengantrekan, supaya halaman petugas tidak menunggu ratusan penerima.
     *
     * @param  list<string>  $invoiceIds
     */
    public function invoicesIssued(string $tenantId, array $invoiceIds, ?string $actorId): void
    {
        if ($invoiceIds !== []) {
            PrepareInvoiceNotices::dispatch($tenantId, $invoiceIds, $actorId);
        }
    }

    /**
     * Kelompokkan tagihan per orang tua, lalu bagi ke beberapa job (dipanggil PrepareInvoiceNotices).
     *
     * @param  list<string>  $invoiceIds
     */
    public function prepareInvoiceNotices(string $tenantId, array $invoiceIds, ?string $actorId): void
    {
        $byEnrollment = [];
        $type = '';

        foreach (array_chunk($invoiceIds, 1000) as $chunk) {
            // Yang sudah lunas, dibatalkan, atau Rp 0 sebelum gilirannya tidak perlu diberitahukan.
            $rows = DB::table('fn_invoices as i')->join('fn_fee_types as t', 't.id', '=', 'i.fee_type_id')
                ->where('i.tenant_id', $tenantId)->whereIn('i.id', $chunk)->where('i.status', InvoiceStatus::Open->value)
                ->groupBy('i.enrollment_id', 't.name')
                ->selectRaw('i.enrollment_id, t.name, count(*) as invoices, sum(i.amount - i.paid_amount) as total, min(i.due_date) as due')
                ->get();

            foreach ($rows as $row) {
                $type = (string) $row->name;
                $previous = $byEnrollment[(string) $row->enrollment_id] ?? null;
                $due = substr((string) $row->due, 0, 10);
                $byEnrollment[(string) $row->enrollment_id] = [
                    'count' => (int) $row->invoices + ($previous['count'] ?? 0),
                    'total' => (int) $row->total + ($previous['total'] ?? 0),
                    'due' => $previous === null ? $due : min($due, $previous['due']),
                ];
            }
        }

        $byGuardian = [];

        foreach ($this->guardians->guardiansOfEnrollments($tenantId, array_map(strval(...), array_keys($byEnrollment))) as $enrollmentId => $family) {
            foreach ($family['guardian_membership_ids'] as $guardian) {
                if ($guardian !== $actorId) {
                    $byGuardian[$guardian][] = ['student_id' => $family['student_id'], 'name' => $family['name']] + $byEnrollment[$enrollmentId];
                }
            }
        }

        DB::transaction(function () use ($tenantId, $type, $byGuardian): void {
            foreach (array_chunk($byGuardian, self::GUARDIANS_PER_JOB, true) as $chunk) {
                SendInvoiceNotices::dispatch($tenantId, $type, $chunk);
            }
        });
    }

    /**
     * @param  array<string, list<array{student_id: string, name: string, count: int, total: int, due: string}>>  $byGuardian
     */
    public function sendInvoiceNotices(string $tenantId, string $type, array $byGuardian): void
    {
        // Satu transaksi: job yang diulang antrean tidak mengirim ganda.
        DB::transaction(function () use ($tenantId, $type, $byGuardian): void {
            foreach ($byGuardian as $guardian => $children) {
                $lines = [];

                foreach ($children as $child) {
                    $lines[] = $child['count'] === 1
                        ? "{$child['name']}: ".Rupiah::format($child['total']).', jatuh tempo '.LedgerDate::long($child['due']).'.'
                        : "{$child['name']}: {$child['count']} tagihan, total ".Rupiah::format($child['total']).', jatuh tempo pertama '.LedgerDate::long($child['due']).'.';
                }

                $only = count(array_unique(array_column($children, 'student_id'))) === 1 ? $children[0] : null;

                $this->sender->send($tenantId, self::CHILD_INVOICE, [(string) $guardian], new EmailMessage(
                    "Tagihan {$type} baru".($only === null ? '' : " untuk {$only['name']}"),
                    $lines,
                    'Lihat tagihan',
                    $only === null ? '/anak-saya' : "/anak-saya/{$only['student_id']}/tagihan",
                ), bulk: true);
            }
        });
    }

    // ── Pembayaran ────────────────────────────────────────────────────────────

    public function paymentRecorded(string $paymentId, CarbonImmutable $paidOn, bool $imported, ?string $actorId): void
    {
        if ($imported && $paidOn->toDateString() < BusinessClock::today()->subDays(self::IMPORT_MAX_AGE_DAYS)->toDateString()) {
            return;
        }

        SendPaymentNotice::dispatch($paymentId, $imported, $actorId)->onQueue($imported ? SendEmailNotification::BULK_QUEUE : null);
    }

    public function sendPaymentNotice(string $paymentId, bool $imported, ?string $actorId): void
    {
        // Yang dibatalkan sebelum gilirannya tidak diberitahukan.
        $payment = DB::table('fn_payments')->where('id', $paymentId)->where('status', PaymentStatus::Valid->value)
            ->first(['tenant_id', 'enrollment_id', 'amount', 'paid_on', 'method', 'receipt_number']);

        if ($payment === null) {
            return;
        }

        $tenantId = (string) $payment->tenant_id;
        $family = $this->guardians->guardiansOfEnrollments($tenantId, [(string) $payment->enrollment_id])[(string) $payment->enrollment_id] ?? null;

        if ($family === null) {
            return;
        }

        $this->sender->send($tenantId, self::CHILD_PAYMENT, $family['guardian_membership_ids'], new EmailMessage(
            "Pembayaran diterima untuk {$family['name']}",
            [
                'Pembayaran '.Rupiah::format((int) $payment->amount)." untuk {$family['name']} ({$family['organization']}) diterima pada ".LedgerDate::long((string) $payment->paid_on).'.',
                'Cara bayar: '.PaymentMethod::from((string) $payment->method)->label().". Nomor kuitansi: {$payment->receipt_number}.",
            ],
            'Lihat kuitansi',
            "/anak-saya/{$family['student_id']}/tagihan",
        ), $actorId, bulk: $imported);
    }
}
