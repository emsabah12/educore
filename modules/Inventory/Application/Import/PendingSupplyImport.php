<?php

namespace Modules\Inventory\Application\Import;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\UploadedFile;
use Modules\Core\Support\Import\PendingImportFiles;

/**
 * File impor stok awal yang sudah diunggah tetapi belum disimpan (PRD-013 §20.2), beserta lembaga pemilik dan tanggal
 * stok awal. Satu folder dengan impor aset, sehingga sisa lebih dari 24 jam ikut disapu `inventory:prune-imports`.
 */
final class PendingSupplyImport
{
    private const SESSION_KEY = 'inventory.supply_import.pending';

    public function __construct(
        private readonly PendingImportFiles $files,
    ) {}

    public function put(Session $session, UploadedFile $file, string $tenantId, string $organizationId, string $date): void
    {
        $this->files->put($session, PendingAssetImport::DIRECTORY, self::SESSION_KEY, $file, $tenantId, ['organization_id' => $organizationId, 'date' => $date]);
    }

    /**
     * @return array{path: string, extension: 'xlsx'|'csv', name: string, organization_id: string, date: string}|null
     */
    public function current(Session $session, string $tenantId): ?array
    {
        $pending = $this->files->current($session, PendingAssetImport::DIRECTORY, self::SESSION_KEY, $tenantId);
        $organizationId = $pending['meta']['organization_id'] ?? null;
        $date = $pending['meta']['date'] ?? null;

        if ($pending === null || $organizationId === null || $date === null) {
            return null;
        }

        return [
            'path' => $pending['path'],
            'extension' => $pending['extension'],
            'name' => $pending['name'],
            'organization_id' => $organizationId,
            'date' => $date,
        ];
    }

    public function forget(Session $session): void
    {
        $this->files->forget($session, PendingAssetImport::DIRECTORY, self::SESSION_KEY);
    }
}
