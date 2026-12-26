<?php

namespace Modules\Inventory\Application\Import;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\UploadedFile;
use Modules\Core\Support\Import\PendingImportFiles;

/**
 * File impor lokasi yang sudah diunggah tetapi belum disimpan (PRD-013 §19.2), beserta lembaga pemiliknya. Satu folder
 * dengan impor aset, sehingga sisa lebih dari 24 jam ikut disapu `inventory:prune-imports`.
 */
final class PendingLocationImport
{
    private const SESSION_KEY = 'inventory.location_import.pending';

    public function __construct(
        private readonly PendingImportFiles $files,
    ) {}

    public function put(Session $session, UploadedFile $file, string $tenantId, string $organizationId): void
    {
        $this->files->put($session, PendingAssetImport::DIRECTORY, self::SESSION_KEY, $file, $tenantId, ['organization_id' => $organizationId]);
    }

    /**
     * @return array{path: string, extension: 'xlsx'|'csv', name: string, organization_id: string}|null
     */
    public function current(Session $session, string $tenantId): ?array
    {
        $pending = $this->files->current($session, PendingAssetImport::DIRECTORY, self::SESSION_KEY, $tenantId);
        $organizationId = $pending['meta']['organization_id'] ?? null;

        if ($pending === null || $organizationId === null) {
            return null;
        }

        return [
            'path' => $pending['path'],
            'extension' => $pending['extension'],
            'name' => $pending['name'],
            'organization_id' => $organizationId,
        ];
    }

    public function forget(Session $session): void
    {
        $this->files->forget($session, PendingAssetImport::DIRECTORY, self::SESSION_KEY);
    }
}
