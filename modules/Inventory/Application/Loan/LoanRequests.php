<?php

namespace Modules\Inventory\Application\Loan;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Notification\InventoryEmails;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Loan\Loan;
use Modules\Inventory\Domain\Loan\LoanStatus;

/**
 * Tolak (petugas, alasan 5–300) & batalkan (PIC pengaju) pengajuan pinjam selama masih Diajukan
 * (PRD-013 §9.2 butir 3, IV-5b). Hak akses petugas dicek pemanggil; pengaju dicek di sini.
 */
final class LoanRequests
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly InventoryEmails $emails,
    ) {}

    /**
     * @throws InventoryException
     */
    public function reject(Loan $loan, mixed $reason, string $actorId): Loan
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', is_string($reason) ? $reason : ''));

        if (mb_strlen($text) < 5 || mb_strlen($text) > 300) {
            throw InventoryException::make('reason', 'Tulis alasan penolakan, 5–300 karakter.');
        }

        return DB::transaction(function () use ($loan, $text, $actorId): Loan {
            $target = $this->lockRequested($loan, 'reason');
            $target->forceFill([
                'status' => LoanStatus::Rejected,
                'reject_reason' => $text,
                'decided_by' => $actorId,
                'decided_at' => now(),
            ])->save();
            $this->audit->record(InventoryAuditAction::LOAN_REJECTED, InventoryAuditAction::SUBJECT_LOAN, $target->id, [], organizationId: $target->organization_id, tenantId: $target->tenant_id);
            $this->emails->loanDecided($target->id, $actorId);

            return $target;
        });
    }

    /**
     * @throws InventoryException
     */
    public function cancel(Loan $loan, string $actorId): Loan
    {
        return DB::transaction(function () use ($loan, $actorId): Loan {
            $target = $this->lockRequested($loan, 'form');

            if ($target->requested_by !== $actorId) {
                throw InventoryException::make('form', 'Hanya pengaju yang bisa membatalkan pengajuan ini.');
            }

            $target->forceFill(['status' => LoanStatus::Cancelled, 'decided_by' => $actorId, 'decided_at' => now()])->save();
            $this->audit->record(InventoryAuditAction::LOAN_CANCELLED, InventoryAuditAction::SUBJECT_LOAN, $target->id, [], organizationId: $target->organization_id, tenantId: $target->tenant_id);

            return $target;
        });
    }

    /**
     * @throws InventoryException
     */
    private function lockRequested(Loan $loan, string $field): Loan
    {
        $target = Loan::query()->withoutGlobalScope('tenant')->whereKey($loan->id)->lockForUpdate()->firstOrFail();

        if ($target->status !== LoanStatus::Requested) {
            throw InventoryException::make($field, "Pengajuan sudah berstatus {$target->status->label()}.");
        }

        return $target;
    }
}
