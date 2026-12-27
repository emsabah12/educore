<?php

namespace Modules\Inventory\Application\Asset;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\FundSource\ManageFundSources;
use Modules\Inventory\Domain\Asset\AcquisitionSource;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetCondition;
use Modules\Inventory\Domain\Asset\AssetEventType;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Asset\AssetTracking;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Category\CategoryKind;
use Modules\Inventory\Domain\InventoryException;

/**
 * Ubah data aset & koreksi kondisi (PRD-013 §6.4). Kode, cara catat (per unit/kolektif), lokasi, dan lembaga pemilik
 * tidak berubah di sini. Koreksi kondisi hanya untuk salah catat; kerusakan sungguhan lewat laporan kerusakan (IV-6).
 */
final class ManageAssets
{
    public const REASON_MIN = 5;

    public const REASON_MAX = 300;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AssetHistory $history,
        private readonly ManageFundSources $fundSources,
    ) {}

    /**
     * @param  array<string, mixed>  $data  name, brand_model, serial_number, specification, size, material, fund_source_id, category_id, acquisition_source, unit_value
     *
     * @throws InventoryException
     */
    public function update(Asset $asset, array $data, string $actorId): Asset
    {
        $this->assertActive($asset);

        $name = self::text($data['name'] ?? null);

        if ($name === null) {
            throw InventoryException::make('name', 'Nama barang wajib diisi.');
        }

        $values = [
            'name' => self::limit($name, 150, 'name', 'Nama barang'),
            'brand_model' => self::limit(self::text($data['brand_model'] ?? null), 100, 'brand_model', 'Merek/tipe'),
            'serial_number' => $asset->tracking === AssetTracking::Unit
                ? self::limit(self::text($data['serial_number'] ?? null), 100, 'serial_number', 'Nomor seri')
                : null,
            'specification' => self::limit(self::text($data['specification'] ?? null), 1000, 'specification', 'Spesifikasi'),
            // IV-17a §21.2: ukuran, bahan, sumber dana (sumber dana nonaktif yang sudah terpasang boleh tetap).
            'size' => self::limit(self::text($data['size'] ?? null), 50, 'size', 'Ukuran'),
            'material' => self::limit(self::text($data['material'] ?? null), 50, 'material', 'Bahan'),
            'fund_source_id' => $this->fundSources->resolve($asset->tenant_id, self::text($data['fund_source_id'] ?? null), 'fund_source_id', $asset->fund_source_id)?->id,
            'category_id' => $this->category($asset->tenant_id, self::text($data['category_id'] ?? null), $asset->category_id)->id,
            'acquisition_source' => AcquisitionSource::tryFrom(self::text($data['acquisition_source'] ?? null) ?? '')
                ?? throw InventoryException::make('acquisition_source', 'Pilih sumber perolehan.'),
            'unit_value' => self::money(self::text($data['unit_value'] ?? null)),
        ];

        $labels = [
            'name' => 'nama', 'brand_model' => 'merek_tipe', 'serial_number' => 'nomor_seri', 'specification' => 'spesifikasi',
            'size' => 'ukuran', 'material' => 'bahan', 'fund_source_id' => 'sumber_dana',
            'category_id' => 'kategori', 'acquisition_source' => 'sumber', 'unit_value' => 'nilai',
        ];
        $changed = [];

        foreach ($values as $key => $value) {
            if ($asset->getAttribute($key) !== $value) {
                $changed[] = $labels[$key];
            }
        }

        if ($changed === []) {
            return $asset;
        }

        return DB::transaction(function () use ($asset, $values, $changed, $actorId): Asset {
            $asset->fill($values);
            $asset->save();

            $this->history->record($asset->tenant_id, $asset->id, AssetEventType::Updated, self::today(), ['isian' => $changed], $actorId);
            $this->audit->record(InventoryAuditAction::ASSET_UPDATED, InventoryAuditAction::SUBJECT_ASSET, $asset->id, [
                'kode' => $asset->code, 'isian' => $changed,
            ], organizationId: $asset->organization_id, tenantId: $asset->tenant_id);

            return $asset;
        });
    }

    /**
     * Per unit: `$condition`. Kolektif: jumlah rusak ringan & berat; sisanya Baik (jumlah total tetap).
     *
     * @throws InventoryException
     */
    public function correctCondition(Asset $asset, ?string $condition, mixed $minor, mixed $major, ?string $reason, string $actorId): Asset
    {
        $this->assertActive($asset);

        // Barang kolektif yang sebagian dipinjam dikunci kondisinya sampai kembali (PRD-013 §9.2 butir 6).
        if ($asset->isOnLoan()) {
            throw InventoryException::make('form', "{$asset->code} sedang dipinjam ({$asset->qty_loaned} buah); kondisinya dicatat saat dikembalikan.");
        }

        // Barang yang sedang dirawat: kondisinya dicatat saat perawatan selesai (§10.2 butir 1).
        if ($asset->isInRepair()) {
            throw InventoryException::make('form', "{$asset->code} sedang dirawat; kondisinya dicatat saat perawatan selesai.");
        }

        // Sedang diajukan dihapus (§11.2 butir 4).
        if ($asset->isPendingWriteoff()) {
            throw InventoryException::make('form', "{$asset->code} sedang diajukan dihapus; tunggu keputusan penghapusannya.");
        }

        // Sedang diajukan pindah kepemilikan (§16.2 butir 2).
        if ($asset->isPendingTransfer()) {
            throw InventoryException::make('form', "{$asset->code} sedang diajukan pindah kepemilikan; tunggu keputusan lembaga tujuan.");
        }
        $reason = trim((string) preg_replace('/\s+/u', ' ', (string) $reason));

        if (mb_strlen($reason) < self::REASON_MIN || mb_strlen($reason) > self::REASON_MAX) {
            throw InventoryException::make('reason', 'Tulis alasan koreksi '.self::REASON_MIN.'–'.self::REASON_MAX.' karakter.');
        }

        if ($asset->tracking === AssetTracking::Unit) {
            $picked = AssetCondition::tryFrom((string) $condition) ?? throw InventoryException::make('condition', 'Pilih kondisi.');
            $qty = ['qty_good' => 0, 'qty_minor' => 0, 'qty_major' => 0];
            $qty[$picked->column()] = 1;
        } else {
            $total = $asset->quantity();
            $minorQty = self::count($minor, 'qty_minor');
            $majorQty = self::count($major, 'qty_major');

            if ($minorQty + $majorQty > $total) {
                throw InventoryException::make('qty_minor', "Jumlah rusak tidak boleh melebihi {$total}.");
            }

            $qty = ['qty_good' => $total - $minorQty - $majorQty, 'qty_minor' => $minorQty, 'qty_major' => $majorQty];
        }

        $before = ['baik' => $asset->qty_good, 'rusak_ringan' => $asset->qty_minor, 'rusak_berat' => $asset->qty_major];
        $after = ['baik' => $qty['qty_good'], 'rusak_ringan' => $qty['qty_minor'], 'rusak_berat' => $qty['qty_major']];

        if ($before === $after) {
            throw InventoryException::make('condition', 'Kondisi sama dengan yang tercatat.');
        }

        return DB::transaction(function () use ($asset, $qty, $before, $after, $actorId): Asset {
            $asset->fill($qty);
            $asset->save();

            $this->history->record($asset->tenant_id, $asset->id, AssetEventType::ConditionCorrected, self::today(), [
                'sebelum' => $before, 'sesudah' => $after,
            ], $actorId);
            $this->audit->record(InventoryAuditAction::ASSET_CONDITION_CORRECTED, InventoryAuditAction::SUBJECT_ASSET, $asset->id, [
                'kode' => $asset->code, 'sebelum' => $before, 'sesudah' => $after,
            ], organizationId: $asset->organization_id, tenantId: $asset->tenant_id);

            return $asset;
        });
    }

    /**
     * @throws InventoryException
     */
    private function assertActive(Asset $asset): void
    {
        if ($asset->status !== AssetStatus::Active) {
            throw InventoryException::make('form', "Barang berstatus {$asset->status->label()} tidak bisa diubah.");
        }
    }

    /**
     * @throws InventoryException
     */
    private function category(string $tenantId, ?string $id, string $currentId): Category
    {
        $category = $id === null ? null : Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->find($id);

        if (! $category instanceof Category || $category->kind !== CategoryKind::Asset) {
            throw InventoryException::make('category_id', 'Pilih kategori aset tetap.');
        }

        if (! $category->is_active && $category->id !== $currentId) {
            throw InventoryException::make('category_id', "Kategori {$category->name} nonaktif.");
        }

        return $category;
    }

    private static function today(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today();
    }

    /**
     * @throws InventoryException
     */
    private static function money(?string $value): ?int
    {
        if ($value === null) {
            return null;
        }

        $digits = str_replace(['.', ' '], '', $value);

        if (preg_match('/^\d{1,12}$/', $digits) !== 1) {
            throw InventoryException::make('unit_value', 'Nilai satuan harus berupa angka bulat (rupiah).');
        }

        return (int) $digits;
    }

    /**
     * @throws InventoryException
     */
    private static function count(mixed $value, string $field): int
    {
        $text = is_int($value) ? (string) $value : trim((string) (is_string($value) ? $value : ''));

        if ($text === '') {
            return 0;
        }

        if (preg_match('/^\d{1,7}$/', $text) !== 1) {
            throw InventoryException::make($field, 'Isi dengan angka bulat.');
        }

        return (int) $text;
    }

    /**
     * @throws InventoryException
     */
    private static function limit(?string $value, int $max, string $field, string $label): ?string
    {
        if ($value !== null && mb_strlen($value) > $max) {
            throw InventoryException::make($field, "{$label} paling panjang {$max} karakter.");
        }

        return $value;
    }

    private static function text(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
