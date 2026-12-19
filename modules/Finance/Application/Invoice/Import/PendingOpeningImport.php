<?php

namespace Modules\Finance\Application\Invoice\Import;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\UploadedFile;
use Modules\Core\Support\Import\PendingImportFiles;
use Modules\Finance\Application\Import\PendingPaymentImport;

/**
 * File impor tunggakan awal yang sudah diunggah tetapi belum disimpan (PRD-003 §23, FN-9b), beserta lembaganya.
 * Disimpan di folder yang sama dengan impor pembayaran, sehingga sisa lebih dari 24 jam ikut disapu
 * `finance:prune-imports`.
 */
final class PendingOpeningImport
{
    private const SESSION_KEY = 'finance.opening-import.pending';

    public function __construct(
        private readonly PendingImportFiles $files,
    ) {}

    public function put(Session $session, UploadedFile $file, string $tenantId, string $organizationId): void
    {
        $this->files->put($session, PendingPaymentImport::DIRECTORY, self::SESSION_KEY, $file, $tenantId, ['organization_id' => $organizationId]);
    }

    /**
     * @return array{path: string, extension: 'xlsx'|'csv', name: string, organization_id: string}|null
     */
    public function current(Session $session, string $tenantId): ?array
    {
        $pending = $this->files->current($session, PendingPaymentImport::DIRECTORY, self::SESSION_KEY, $tenantId);
        $organizationId = $pending['meta']['organization_id'] ?? null;

        if ($pending === null || $organizationId === null) {
            return null;
        }

        return ['path' => $pending['path'], 'extension' => $pending['extension'], 'name' => $pending['name'], 'organization_id' => $organizationId];
    }

    public function forget(Session $session): void
    {
        $this->files->forget($session, PendingPaymentImport::DIRECTORY, self::SESSION_KEY);
    }
}
