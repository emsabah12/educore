<?php

namespace Modules\Inventory\Application\Asset;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Inventory\Domain\Asset\AssetEventType;

/**
 * Riwayat per barang (PRD-013 §6.3), append-only di `inv_asset_events` (trigger database menolak ubah/hapus).
 * `details` hanya berisi ringkasan untuk tampilan (mis. nama isian yang berubah, nomor penerimaan), tanpa alasan
 * panjang yang bersifat pribadi.
 */
final class AssetHistory
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function record(string $tenantId, string $assetId, AssetEventType $type, CarbonImmutable $happenedOn, array $details, ?string $actorId): void
    {
        DB::table('inv_asset_events')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $tenantId,
            'asset_id' => $assetId,
            'type' => $type->value,
            'happened_on' => $happenedOn->toDateString(),
            'details' => json_encode($details, JSON_THROW_ON_ERROR),
            'actor_id' => $actorId,
        ]);
    }

    /**
     * Riwayat satu barang, terbaru dulu.
     *
     * @return list<array{id: string, type: string, label: string, happened_on: string, details: array<string, mixed>, actor: string|null, created_at: string}>
     */
    public function forAsset(string $tenantId, string $assetId): array
    {
        $rows = DB::table('inv_asset_events as e')
            ->leftJoin('memberships as m', 'm.id', '=', 'e.actor_id')
            ->leftJoin('persons as p', 'p.id', '=', 'm.person_id')
            ->where('e.tenant_id', $tenantId)
            ->where('e.asset_id', $assetId)
            ->orderByDesc('e.created_at')
            ->orderByDesc('e.id')
            ->get(['e.id', 'e.type', 'e.happened_on', 'e.details', 'e.created_at', 'p.name as actor']);

        $result = [];

        foreach ($rows as $row) {
            $type = AssetEventType::tryFrom((string) $row->type);
            $details = json_decode((string) $row->details, true);

            $result[] = [
                'id' => (string) $row->id,
                'type' => (string) $row->type,
                'label' => $type?->label() ?? (string) $row->type,
                'happened_on' => (string) $row->happened_on,
                'details' => is_array($details) ? $details : [],
                'actor' => $row->actor === null ? null : (string) $row->actor,
                'created_at' => CarbonImmutable::parse((string) $row->created_at)->toIso8601String(),
            ];
        }

        return $result;
    }

    /**
     * Barang (di antara `$assetIds`) yang punya kejadian di luar `$allowed` — dipakai pemeriksaan batal penerimaan.
     *
     * @param  list<string>  $assetIds
     * @param  list<AssetEventType>  $allowed
     */
    public function hasOtherEvents(array $assetIds, array $allowed): bool
    {
        if ($assetIds === []) {
            return false;
        }

        return DB::table('inv_asset_events')
            ->whereIn('asset_id', $assetIds)
            ->whereNotIn('type', array_map(fn (AssetEventType $type): string => $type->value, $allowed))
            ->exists();
    }
}
