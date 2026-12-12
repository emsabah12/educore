<?php

namespace Modules\Inventory\Application\Import;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Organization\OrganizationTree;
use Modules\Inventory\Domain\Location\LocationLevel;

/**
 * Lokasi yang dikenal impor aset satu lembaga pemilik (PRD-013 §6.6): semua simpul pohon lokasi milik lembaga itu
 * atau induknya (aturan sama dengan AssetPlacement), dengan jalur kode dari gedung, mis. "GA/L2/8A".
 */
final class ImportLocations
{
    public function __construct(private readonly OrganizationTree $tree) {}

    /**
     * Jalur huruf besar → simpul. Nonaktif & bukan ruangan ikut agar pesan salahnya jelas.
     *
     * @return array<string, array{id: string, path: string, name: string, level: LocationLevel, active: bool, organization: string}>
     */
    public function paths(string $tenantId, string $ownerOrganizationId): array
    {
        $owners = array_values(array_map('strval', $this->tree->ancestorIds($tenantId, $ownerOrganizationId)));

        if ($owners === []) {
            return [];
        }

        $rows = DB::table('inv_locations as l')
            ->join('organizations as o', 'o.id', '=', 'l.organization_id')
            ->where('l.tenant_id', $tenantId)
            ->whereIn('l.organization_id', $owners)
            ->get(['l.id', 'l.parent_id', 'l.code', 'l.name', 'l.level', 'l.is_active', 'o.name as organization'])
            ->keyBy('id');
        $paths = [];

        foreach ($rows as $row) {
            $codes = [(string) $row->code];
            $parent = $row->parent_id === null ? null : $rows->get($row->parent_id);

            while ($parent !== null) {
                array_unshift($codes, (string) $parent->code);
                $parent = $parent->parent_id === null ? null : $rows->get($parent->parent_id);
            }

            $path = implode('/', $codes);
            $paths[mb_strtoupper($path)] = [
                'id' => (string) $row->id,
                'path' => $path,
                'name' => (string) $row->name,
                'level' => LocationLevel::from((string) $row->level),
                'active' => (bool) $row->is_active,
                'organization' => (string) $row->organization,
            ];
        }

        ksort($paths);

        return $paths;
    }

    /** "ga / l2/ 8a" → "GA/L2/8A". */
    public static function normalize(string $path): string
    {
        $parts = array_filter(array_map('trim', explode('/', mb_strtoupper($path))), fn (string $part): bool => $part !== '');

        return implode('/', $parts);
    }
}
