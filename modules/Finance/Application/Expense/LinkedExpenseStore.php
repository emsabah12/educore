<?php

namespace Modules\Finance\Application\Expense;

use Modules\Finance\Application\Cash\ManageCashCategories;
use Modules\Finance\Application\Cash\ManageExpenses;
use Modules\Finance\Contracts\ExpenseRejected;
use Modules\Finance\Contracts\LinkedExpenses;
use Modules\Finance\Domain\Fee\Exceptions\FinanceException;

/**
 * Isi kontrak LinkedExpenses (PRD-004 §17, MT-2).
 */
final class LinkedExpenseStore implements LinkedExpenses
{
    /** Sumber → kategori kas sistemnya. */
    private const CATEGORIES = [self::SOURCE_PARTNER => ManageCashCategories::SYSTEM_PARTNER_PAYOUT];

    public function __construct(
        private readonly ManageExpenses $expenses,
        private readonly ManageCashCategories $categories,
    ) {}

    public function submit(string $tenantId, string $organizationId, string $source, string $sourceId, string $label, string $url, string $description, int $amount, ?string $actorId): string
    {
        $category = self::CATEGORIES[$source] ?? throw new ExpenseRejected('Sumber pengajuan tidak dikenal.');

        try {
            return $this->expenses->requestLinked(
                $tenantId, $organizationId, $this->categories->systemId($tenantId, $category), $description, $amount, $actorId,
                ['source' => $source, 'source_id' => $sourceId, 'source_label' => $label, 'source_url' => $url],
            );
        } catch (FinanceException $exception) {
            throw new ExpenseRejected($exception->getMessage());
        }
    }

    public function withdraw(string $tenantId, string $source, string $sourceId, string $reason): void
    {
        try {
            $this->expenses->withdrawLinked($tenantId, $source, $sourceId, $reason);
        } catch (FinanceException $exception) {
            throw new ExpenseRejected($exception->getMessage());
        }
    }

    public function payment(string $tenantId, string $source, string $sourceId): ?array
    {
        return $this->expenses->linkedPayment($tenantId, $source, $sourceId);
    }

    public function proof(string $tenantId, string $source, string $sourceId): ?array
    {
        return $this->expenses->linkedProof($tenantId, $source, $sourceId);
    }
}
