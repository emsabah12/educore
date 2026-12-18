<?php

namespace Modules\Finance\Application\Import;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\UploadedFile;
use Modules\Core\Support\Import\PendingImportFiles;
use Modules\Finance\Application\Import\Mutation\MutationImporter;

/**
 * File impor pembayaran yang sudah diunggah tetapi belum disimpan (PRD-003 §22.1–22.2), beserta lembaga, jenis file
 * (template FN-8a / mutasi FN-8b), jenis biaya tujuan (mutasi), dan pilihan bendahara per baris (mutasi). Disimpan di
 * storage/app/private/finance-imports; sisa lebih dari 24 jam disapu `finance:prune-imports`.
 *
 * @phpstan-import-type Decision from MutationImporter
 */
final class PendingPaymentImport
{
    public const DIRECTORY = 'finance-imports';

    public const KIND_TEMPLATE = 'TEMPLATE';

    public const KIND_MUTATION = 'MUTASI';

    private const SESSION_KEY = 'finance.import.pending';

    private const DECISIONS_KEY = 'finance.import.decisions';

    /** Batas jumlah pilihan yang disimpan di session (sama dengan batas baris file mutasi). */
    private const MAX_DECISIONS = 2000;

    public function __construct(
        private readonly PendingImportFiles $files,
    ) {}

    public function put(Session $session, UploadedFile $file, string $tenantId, string $organizationId, string $kind = self::KIND_TEMPLATE, ?string $feeType = null): void
    {
        $meta = ['organization_id' => $organizationId, 'kind' => $kind];

        if ($feeType !== null) {
            $meta['fee_type'] = $feeType;
        }

        $this->files->put($session, self::DIRECTORY, self::SESSION_KEY, $file, $tenantId, $meta);
        // Pilihan untuk file sebelumnya tidak berlaku lagi.
        $session->forget(self::DECISIONS_KEY);
    }

    /**
     * @return array{path: string, extension: 'xlsx'|'csv', name: string, organization_id: string, kind: self::KIND_*, fee_type: string|null}|null
     */
    public function current(Session $session, string $tenantId): ?array
    {
        $pending = $this->files->current($session, self::DIRECTORY, self::SESSION_KEY, $tenantId);
        $organizationId = $pending['meta']['organization_id'] ?? null;

        if ($pending === null || $organizationId === null) {
            return null;
        }

        return [
            'path' => $pending['path'],
            'extension' => $pending['extension'],
            'name' => $pending['name'],
            'organization_id' => $organizationId,
            'kind' => ($pending['meta']['kind'] ?? null) === self::KIND_MUTATION ? self::KIND_MUTATION : self::KIND_TEMPLATE,
            'fee_type' => $pending['meta']['fee_type'] ?? null,
        ];
    }

    /**
     * Pilihan bendahara untuk file mutasi yang sedang diunggah.
     *
     * @return array<string, Decision>
     */
    public function decisions(Session $session): array
    {
        return MutationImporter::sanitizeDecisions($session->get(self::DECISIONS_KEY, []));
    }

    /**
     * @param  array<string, Decision|null>  $changes  kunci baris → pilihan baru (null = kembalikan ke otomatis)
     */
    public function decide(Session $session, array $changes): void
    {
        $decisions = $this->decisions($session);

        foreach ($changes as $key => $decision) {
            if ($decision === null) {
                unset($decisions[$key]);
            } else {
                $decisions[$key] = $decision;
            }
        }

        $session->put(self::DECISIONS_KEY, array_slice($decisions, 0, self::MAX_DECISIONS, true));
    }

    public function forget(Session $session): void
    {
        $this->files->forget($session, self::DIRECTORY, self::SESSION_KEY);
        $session->forget(self::DECISIONS_KEY);
    }

    public function prune(): int
    {
        return $this->files->prune(self::DIRECTORY);
    }
}
