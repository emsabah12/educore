<?php

namespace Modules\Academic\Application\Import\Setup;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\UploadedFile;
use Modules\Core\Support\Import\PendingImportFiles;

/**
 * File impor data awal akademik yang menunggu disimpan (satu per jenis impor per sesi).
 */
final class PendingSetupImport
{
    public const DIRECTORY = 'academic-setup-imports';

    public function __construct(
        private readonly PendingImportFiles $files,
    ) {}

    public function put(Session $session, string $kind, UploadedFile $file, string $tenantId, string $organizationId): void
    {
        $this->files->put($session, self::DIRECTORY, self::key($kind), $file, $tenantId, ['organization_id' => $organizationId]);
    }

    /**
     * @return array{path: string, extension: string, name: string, organization_id: string}|null
     */
    public function current(Session $session, string $kind, string $tenantId): ?array
    {
        $pending = $this->files->current($session, self::DIRECTORY, self::key($kind), $tenantId);
        $organizationId = $pending['meta']['organization_id'] ?? null;

        if ($pending === null || ! is_string($organizationId)) {
            if ($pending !== null) {
                $this->forget($session, $kind);
            }

            return null;
        }

        return [
            'path' => $pending['path'],
            'extension' => $pending['extension'],
            'name' => $pending['name'],
            'organization_id' => $organizationId,
        ];
    }

    public function forget(Session $session, string $kind): void
    {
        $this->files->forget($session, self::DIRECTORY, self::key($kind));
    }

    public function prune(): int
    {
        return $this->files->prune(self::DIRECTORY);
    }

    private static function key(string $kind): string
    {
        return 'academic.setup-import.'.$kind;
    }
}
