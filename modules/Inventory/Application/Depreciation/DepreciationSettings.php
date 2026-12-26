<?php

namespace Modules\Inventory\Application\Depreciation;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Finance\Contracts\LedgerPostings;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Category\CategoryKind;
use Modules\Inventory\Domain\Depreciation\DepreciationMethod;
use Modules\Inventory\Domain\InventoryException;

/**
 * Pengaturan penyusutan per kategori aset tetap & per aset (PRD-013 IV-14a §18.2, OD-IV-61, OD-IV-62). Hak akses dicek
 * pemanggil (`inventory.categories.manage` untuk kategori, `inventory.items.manage` untuk aset).
 */
final class DepreciationSettings
{
    public const LIFE_MIN_YEARS = 1;

    public const LIFE_MAX_YEARS = 50;

    public function __construct(
        private readonly LedgerPostings $ledger,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $input  method, life_years, asset_account_id, accumulated_account_id, expense_account_id
     *
     * @throws InventoryException
     */
    public function setCategory(Category $category, array $input): void
    {
        if ($category->kind !== CategoryKind::Asset) {
            throw InventoryException::make('method', 'Penyusutan hanya untuk kategori aset tetap.');
        }

        $method = DepreciationMethod::tryFrom((string) ($input['method'] ?? ''))
            ?? throw InventoryException::make('method', 'Pilih metode penyusutan.');
        $life = $method === DepreciationMethod::None ? null : self::life($input['life_years'] ?? null, 'life_years', required: true);
        $assets = $this->ledger->accountOptions($category->tenant_id, 'ASET');
        $expenses = $this->ledger->accountOptions($category->tenant_id, 'BEBAN');
        $values = [
            'depreciation_method' => $method->value,
            'useful_life_months' => $life,
            'asset_account_id' => self::account($input['asset_account_id'] ?? null, array_filter($assets, fn (array $item): bool => ! $item['contra']), 'asset_account_id', 'Pilih akun aset tetap yang aktif.'),
            'accumulated_account_id' => self::account($input['accumulated_account_id'] ?? null, array_filter($assets, fn (array $item): bool => $item['contra']), 'accumulated_account_id', 'Pilih akun akumulasi penyusutan (akun kontra aset) yang aktif.'),
            'expense_account_id' => self::account($input['expense_account_id'] ?? null, $expenses, 'expense_account_id', 'Pilih akun beban yang aktif.'),
        ];

        DB::transaction(function () use ($category, $values): void {
            $before = array_intersect_key($category->getAttributes(), $values);
            $category->forceFill($values)->save();
            $this->audit->record(InventoryAuditAction::DEPRECIATION_SETTINGS_SET, InventoryAuditAction::SUBJECT_CATEGORY, $category->id, [
                'kategori' => $category->code, 'sebelum' => $before, 'sesudah' => $values,
            ], tenantId: $category->tenant_id);
        });
    }

    /**
     * Kosong = ikut kategori. Residu dalam rupiah per satuan, tidak boleh ≥ nilai satuan.
     *
     * @param  array<string, mixed>  $input  method, life_years, residual_value
     *
     * @throws InventoryException
     */
    public function setAsset(Asset $asset, array $input): void
    {
        $methodText = trim((string) ($input['method'] ?? ''));
        $method = $methodText === '' ? null : (DepreciationMethod::tryFrom($methodText) ?? throw InventoryException::make('method', 'Pilih metode penyusutan.'));
        $life = $method === DepreciationMethod::None ? null : self::life($input['life_years'] ?? null, 'life_years', required: false);
        $residualText = preg_replace('/[.\s]/', '', trim((string) ($input['residual_value'] ?? ''))) ?? '';

        if ($residualText !== '' && ! ctype_digit($residualText)) {
            throw InventoryException::make('residual_value', 'Nilai residu berupa rupiah bulat (0 atau lebih).');
        }

        $residual = $residualText === '' ? null : (int) $residualText;

        if ($residual !== null && $asset->unit_value !== null && $residual >= $asset->unit_value && $residual > 0) {
            throw InventoryException::make('residual_value', 'Nilai residu harus lebih kecil dari nilai satuan.');
        }

        $values = ['depreciation_method' => $method?->value, 'useful_life_months' => $life, 'residual_value' => $residual];

        DB::transaction(function () use ($asset, $values): void {
            $before = array_intersect_key($asset->getAttributes(), $values);
            $asset->forceFill($values)->save();
            $this->audit->record(InventoryAuditAction::DEPRECIATION_SETTINGS_SET, InventoryAuditAction::SUBJECT_ASSET, $asset->id, [
                'aset' => $asset->code, 'sebelum' => $before, 'sesudah' => $values,
            ], organizationId: $asset->organization_id, tenantId: $asset->tenant_id);
        });
    }

    /**
     * @throws InventoryException
     */
    private static function life(mixed $value, string $field, bool $required): ?int
    {
        $text = trim((string) $value);

        if ($text === '') {
            if ($required) {
                throw InventoryException::make($field, 'Isi masa manfaat '.self::LIFE_MIN_YEARS.'–'.self::LIFE_MAX_YEARS.' tahun.');
            }

            return null;
        }

        if (! ctype_digit($text) || (int) $text < self::LIFE_MIN_YEARS || (int) $text > self::LIFE_MAX_YEARS) {
            throw InventoryException::make($field, 'Masa manfaat '.self::LIFE_MIN_YEARS.'–'.self::LIFE_MAX_YEARS.' tahun (bilangan bulat).');
        }

        return (int) $text * 12;
    }

    /**
     * Kosong = bawaan COA.
     *
     * @param  array<int, array{id: string, code: string, name: string, contra: bool}>  $options
     *
     * @throws InventoryException
     */
    private static function account(mixed $value, array $options, string $field, string $message): ?string
    {
        $id = trim((string) $value);

        if ($id === '') {
            return null;
        }

        foreach ($options as $option) {
            if ($option['id'] === $id) {
                return $id;
            }
        }

        throw InventoryException::make($field, $message);
    }
}
