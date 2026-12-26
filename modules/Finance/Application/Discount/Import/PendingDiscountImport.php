<?php

namespace Modules\Finance\Application\Discount\Import;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\UploadedFile;
use Modules\Core\Support\Import\PendingImportFiles;
use Modules\Finance\Application\Import\PendingPaymentImport;

/**
 * File impor potongan yang sudah diunggah tetapi belum disimpan (PRD-003 §27, FN-12), beserta lembaga & tahun ajaran.
 * Disimpan di folder impor Finance, sehingga sisa lebih dari 24 jam ikut disapu `finance:prune-imports`.
 */
final class PendingDiscountImport
{
    private const SESSION_KEY = 'finance.discount-import.pending';

    public function __construct(
        private readonly PendingImportFiles $files,
    ) {}

    public function put(Session $session, UploadedFile $file, string $tenantId, string $organizationId, string $yearId): void
    {
        $this->files->put($session, PendingPaymentImport::DIRECTORY, self::SESSION_KEY, $file, $tenantId, ['organization_id' => $organizationId, 'academic_year_id' => $yearId]);
    }

    /**
     * @return array{path: string, extension: 'xlsx'|'csv', name: string, organization_id: string, academic_year_id: string}|null
     */
    public function current(Session $session, string $tenantId): ?array
    {
        $pending = $this->files->current($session, PendingPaymentImport::DIRECTORY, self::SESSION_KEY, $tenantId);
        $organizationId = $pending['meta']['organization_id'] ?? null;
        $yearId = $pending['meta']['academic_year_id'] ?? null;

        if ($pending === null || $organizationId === null || $yearId === null) {
            return null;
        }

        return ['path' => $pending['path'], 'extension' => $pending['extension'], 'name' => $pending['name'], 'organization_id' => $organizationId, 'academic_year_id' => $yearId];
    }

    public function forget(Session $session): void
    {
        $this->files->forget($session, PendingPaymentImport::DIRECTORY, self::SESSION_KEY);
    }
}
