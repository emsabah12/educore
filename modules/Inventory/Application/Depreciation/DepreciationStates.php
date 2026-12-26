<?php

namespace Modules\Inventory\Application\Depreciation;

use Illuminate\Support\Facades\DB;

/**
 * Keadaan penyusutan per satuan yang sudah dibekukan proses bulanan (PRD-013 IV-14b §18.4, §18.3 butir 8): baris
 * PENYUSUTAN terakhir tiap aset. Bagian aset yang dipecah saat pindah kepemilikan (IV-12) belum punya baris sendiri,
 * jadi melanjutkan keadaan aset asalnya (penyusutan per satuan sama untuk seluruh satuan kolektif).
 *
 * @phpstan-type UnitState array{index: int, accumulated: int, months_done: int, book_at_fiscal_start: int|null}
 */
final class DepreciationStates
{
    public const KIND_DEPRECIATION = 'PENYUSUTAN';

    public const KIND_DISPOSAL = 'PENGHAPUSAN';

    /**
     * @param  list<string>  $assetIds
     * @return array<string, UnitState>
     */
    public static function latest(array $assetIds): array
    {
        $states = [];
        $pending = array_values(array_unique($assetIds));
        // Rantai pecahan (aset → pecahan → pecahan lagi) diikuti beberapa tingkat saja.
        $origin = array_combine($pending, $pending);

        for ($depth = 0; $depth < 5 && $pending !== []; $depth++) {
            foreach (array_chunk($pending, 1000) as $chunk) {
                foreach (DB::table('inv_depreciation_lines')
                    ->selectRaw('DISTINCT ON (asset_id) asset_id, month, unit_accumulated, months_done, book_at_fiscal_start')
                    ->whereIn('asset_id', $chunk)->where('kind', self::KIND_DEPRECIATION)
                    ->orderBy('asset_id')->orderByDesc('month')
                    ->get() as $row) {
                    $found = DepreciationSchedule::parse(substr((string) $row->month, 0, 10));

                    if ($found === null) {
                        continue;
                    }

                    foreach (array_keys($origin, (string) $row->asset_id, true) as $assetId) {
                        $states[(string) $assetId] = [
                            'index' => $found,
                            'accumulated' => (int) $row->unit_accumulated,
                            'months_done' => (int) $row->months_done,
                            'book_at_fiscal_start' => $row->book_at_fiscal_start === null ? null : (int) $row->book_at_fiscal_start,
                        ];
                    }
                }
            }

            $missing = array_values(array_filter(array_keys($origin), fn (string $id): bool => ! isset($states[$id])));

            if ($missing === []) {
                break;
            }

            // Asal pecahan: aset yang sumbernya dipindah sebagian (new_asset_id ≠ asset_id).
            $current = array_values(array_unique(array_map(fn (string $id): string => $origin[$id], $missing)));
            $parents = DB::table('inv_ownership_transfer_items')->whereIn('new_asset_id', $current)
                ->whereColumn('new_asset_id', '!=', 'asset_id')->pluck('asset_id', 'new_asset_id')->all();
            $next = [];

            foreach ($missing as $id) {
                $parent = $parents[$origin[$id]] ?? null;

                if ($parent === null) {
                    unset($origin[$id]);

                    continue;
                }

                $origin[$id] = (string) $parent;
                $next[] = (string) $parent;
            }

            $pending = array_values(array_unique($next));
        }

        return $states;
    }
}
