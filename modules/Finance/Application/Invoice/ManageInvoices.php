<?php

namespace Modules\Finance\Application\Invoice;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Finance\Application\Audit\FinanceAuditAction;
use Modules\Finance\Application\Fee\AudienceInvoices;
use Modules\Finance\Application\Ledger\LedgerLock;
use Modules\Finance\Domain\Fee\Exceptions\FinanceException;
use Modules\Finance\Domain\Invoice\InvoiceStatus;
use stdClass;

/**
 * Batalkan tagihan (PRD-003 §4, FN-2a). Hak akses (finance.invoices.manage di lembaga tagihan) dicek
 * pemanggil. Tagihan tidak pernah dihapus. Batal massal (FN-7b, §24.3) memakai aturan yang sama.
 *
 * Aturan [ASUMSI disetujui 2026-10-29]: hanya tagihan yang **belum ada pembayaran sah** (pembayaran dicatat
 * di FN-3; batalkan pembayarannya dulu); alasan wajib 1–200 karakter; tercatat di audit beserta alasannya.
 */
final class ManageInvoices
{
    public const REASON_MAX_LENGTH = 200;

    /** Batas batal massal sekali jalan = satu halaman daftar (OD-FN-22). */
    public const MAX_BATCH = InvoiceList::PER_PAGE;

    private const COLUMNS = ['id', 'organization_id', 'enrollment_id', 'description', 'status', 'paid_amount', 'amount', 'period', 'billed_on', 'created_at'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly LedgerLock $lock,
        private readonly AudienceInvoices $audienceInvoices,
    ) {}

    /**
     * Lembaga pemilik tagihan (untuk cek hak akses), atau null bila tidak ada di yayasan ini.
     */
    public function organizationOf(string $tenantId, string $invoiceId): ?string
    {
        if (! Str::isUuid($invoiceId)) {
            return null;
        }

        $organizationId = DB::table('fn_invoices')->where('tenant_id', $tenantId)->where('id', $invoiceId)->value('organization_id');

        return $organizationId === null ? null : (string) $organizationId;
    }

    /**
     * @throws FinanceException
     */
    public function void(string $tenantId, string $invoiceId, string $reason, ?string $membershipId): void
    {
        $reason = $this->cleanReason($reason);

        DB::transaction(function () use ($tenantId, $invoiceId, $reason, $membershipId): void {
            $invoice = Str::isUuid($invoiceId)
                ? DB::table('fn_invoices')->where('tenant_id', $tenantId)->where('id', $invoiceId)->lockForUpdate()->first(self::COLUMNS)
                : null;

            if ($invoice === null) {
                throw FinanceException::make('form', 'Tagihan tidak ditemukan di yayasan ini.');
            }

            if ((string) $invoice->status === InvoiceStatus::Void->value) {
                throw FinanceException::make('form', 'Tagihan ini sudah dibatalkan.');
            }

            if ((int) $invoice->paid_amount > 0) {
                throw FinanceException::make('form', 'Tagihan ini sudah ada pembayarannya. Batalkan pembayarannya dulu.');
            }

            $this->lock->assertChangeable($tenantId, $this->dateOf($invoice));
            $this->markVoid($tenantId, $invoice, $reason, $membershipId);
        });
    }

    /**
     * Batal massal (PRD-003 §24.3, FN-7b): tagihan terpilih di satu lembaga, satu alasan untuk semuanya,
     * maks. {@see MAX_BATCH}. Tagihan yang sudah berubah sejak halaman dibuka (sudah batal, sudah ada
     * pembayaran, bulan tutup buku, atau bukan milik lembaga ini) dilewati; sisanya tetap dibatalkan.
     * Audit `finance.invoice_voided` per tagihan, sama seperti batal satuan.
     *
     * @param  list<string>  $invoiceIds
     * @return array{voided: int, skipped: int}
     *
     * @throws FinanceException bila tidak ada satu pun yang bisa dibatalkan
     */
    public function voidMany(string $tenantId, string $organizationId, array $invoiceIds, string $reason, ?string $membershipId): array
    {
        $reason = $this->cleanReason($reason);
        $invoiceIds = array_values(array_unique(array_filter($invoiceIds, fn (string $id): bool => Str::isUuid($id))));

        if ($invoiceIds === [] || count($invoiceIds) > self::MAX_BATCH) {
            throw FinanceException::make('form', 'Pilih 1–'.self::MAX_BATCH.' tagihan.');
        }

        return DB::transaction(function () use ($tenantId, $organizationId, $invoiceIds, $reason, $membershipId): array {
            $invoices = DB::table('fn_invoices')
                ->where('tenant_id', $tenantId)
                ->where('organization_id', $organizationId)
                ->whereIn('id', $invoiceIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(self::COLUMNS);

            $lockedThrough = $this->lock->lockedThrough($tenantId);
            $voided = 0;

            foreach ($invoices as $invoice) {
                $locked = $lockedThrough !== null && $this->dateOf($invoice) <= $lockedThrough;

                if ((string) $invoice->status === InvoiceStatus::Void->value || (int) $invoice->paid_amount > 0 || $locked) {
                    continue;
                }

                $this->markVoid($tenantId, $invoice, $reason, $membershipId);
                $voided++;
            }

            if ($voided === 0) {
                throw FinanceException::make('form', 'Tidak ada tagihan terpilih yang masih bisa dibatalkan (sudah dibatalkan, sudah ada pembayaran, atau bulannya sudah tutup buku). Muat ulang halaman.');
            }

            return ['voided' => $voided, 'skipped' => count($invoiceIds) - $voided];
        });
    }

    /**
     * @throws FinanceException
     */
    private function cleanReason(string $reason): string
    {
        $reason = (string) preg_replace('/\s+/u', ' ', trim($reason));

        if ($reason === '' || mb_strlen($reason) > self::REASON_MAX_LENGTH) {
            throw FinanceException::make('reason', 'Alasan pembatalan wajib diisi, maksimal '.self::REASON_MAX_LENGTH.' karakter.');
        }

        return $reason;
    }

    /**
     * Tanggal pembukuan tagihan (Y-m-d), untuk cek tutup buku.
     */
    private function dateOf(stdClass $invoice): string
    {
        return substr(LedgerLock::invoiceDate(
            $invoice->period === null ? null : (string) $invoice->period,
            (string) $invoice->created_at,
            $invoice->billed_on === null ? null : (string) $invoice->billed_on,
        ), 0, 10);
    }

    private function markVoid(string $tenantId, stdClass $invoice, string $reason, ?string $membershipId): void
    {
        DB::table('fn_invoices')->where('id', $invoice->id)->update([
            'status' => InvoiceStatus::Void->value,
            'void_reason' => $reason,
            'voided_at' => now(),
            'voided_by_membership_id' => $membershipId,
            'updated_at' => now(),
        ]);

        // Tagihan Rp 0 khusus peserta (potongan penuh) sudah menimbulkan hak mitra; ditarik di sini.
        $this->audienceInvoices->changed($tenantId, [(string) $invoice->id]);
        $this->audit->record(
            FinanceAuditAction::INVOICE_VOIDED,
            FinanceAuditAction::SUBJECT_INVOICE,
            (string) $invoice->id,
            ['tagihan' => (string) $invoice->description, 'nominal' => (int) $invoice->amount, 'alasan' => $reason],
            organizationId: (string) $invoice->organization_id,
            tenantId: $tenantId,
        );
    }
}
