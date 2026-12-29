<?php

namespace Modules\Laundry\Application\Import;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\UploadedFile;
use Modules\Core\Support\Import\PendingImportFiles;

/**
 * File impor peserta yang sudah diunggah tetapi belum disimpan (PRD-014 §5 butir 5), beserta lembaganya. Disimpan di
 * storage/app/private/laundry-imports; sisa lebih dari 24 jam disapu `laundry:prune-imports`.
 */
final class PendingParticipantImport
{
    public const DIRECTORY = 'laundry-imports';

    private const SESSION_KEY = 'laundry.import.pending';

    public function __construct(
        private readonly PendingImportFiles $files,
    ) {}

    public function put(Session $session, UploadedFile $file, string $tenantId, string $organizationId): void
    {
        $this->files->put($session, self::DIRECTORY, self::SESSION_KEY, $file, $tenantId, ['organization_id' => $organizationId]);
    }

    /**
     * File milik lembaga ini; file lembaga lain di session tidak ditampilkan di sini.
     *
     * @return array{path: string, extension: 'xlsx'|'csv', name: string}|null
     */
    public function current(Session $session, string $tenantId, string $organizationId): ?array
    {
        $pending = $this->files->current($session, self::DIRECTORY, self::SESSION_KEY, $tenantId);

        if ($pending === null || ($pending['meta']['organization_id'] ?? null) !== $organizationId) {
            return null;
        }

        return ['path' => $pending['path'], 'extension' => $pending['extension'], 'name' => $pending['name']];
    }

    public function forget(Session $session): void
    {
        $this->files->forget($session, self::DIRECTORY, self::SESSION_KEY);
    }

    public function prune(): int
    {
        return $this->files->prune(self::DIRECTORY);
    }
}
