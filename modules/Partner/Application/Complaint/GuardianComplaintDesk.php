<?php

namespace Modules\Partner\Application\Complaint;

use Modules\Partner\Contracts\ComplaintRejected;
use Modules\Partner\Contracts\GuardianComplaints;
use Modules\Partner\Domain\Complaint\ComplaintSource;
use Modules\Partner\Domain\Partner\PartnerUnit;
use Modules\Partner\Domain\PartnerException;

/**
 * Isi kontrak GuardianComplaints (PRD-015 §8a, MT-3).
 */
final class GuardianComplaintDesk implements GuardianComplaints
{
    public function __construct(
        private readonly ManageComplaints $complaints,
        private readonly ComplaintDirectory $directory,
    ) {}

    public function submit(string $tenantId, string $reporterId, string $partnerId, string $organizationId, string $kind, string $studentMembershipId, string $body): void
    {
        $unit = PartnerUnit::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('partner_id', $partnerId)
            ->where('organization_id', $organizationId)->where('kind', $kind)->first()
            ?? throw new ComplaintRejected('partner', 'Mitra ini sudah tidak aktif di lembaga itu.');

        try {
            $this->complaints->submit($unit, ComplaintSource::Guardian, $reporterId, $studentMembershipId, $body);
        } catch (PartnerException $exception) {
            throw new ComplaintRejected($exception->field === 'unit' ? 'partner' : $exception->field, $exception->getMessage());
        }
    }

    public function of(string $tenantId, string $reporterId, string $kind, string $studentMembershipId): array
    {
        return array_map(fn (array $row): array => [
            'id' => $row['id'], 'partner' => $row['partner'], 'body' => $row['body'], 'status' => $row['status'], 'status_label' => $row['status_label'],
            'created_on' => $row['created_on'], 'response' => $row['response'], 'reject_reason' => $row['reject_reason'],
        ], $this->directory->ofReporter($tenantId, $reporterId, $kind, $studentMembershipId));
    }
}
