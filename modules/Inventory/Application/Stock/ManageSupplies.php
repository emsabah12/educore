<?php

namespace Modules\Inventory\Application\Stock;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Category\CategoryKind;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Stock\Supply;

/**
 * Katalog barang habis pakai (PRD-013 §8.1, IV-4a): berlaku seluruh yayasan; ditambah/diubah pemegang
 * `inventory.items.manage` di lembaga mana pun (diperiksa controller). Nama unik tanpa membedakan huruf besar/kecil;
 * kategori aktif berjenis Habis pakai; satu satuan per barang. Tidak ada hapus, hanya nonaktif.
 */
final class ManageSupplies
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @throws InventoryException
     */
    public function create(string $tenantId, mixed $categoryId, mixed $name, mixed $unit): Supply
    {
        $category = $this->category($tenantId, $categoryId, null);
        $name = self::clean($name, 100, 'name', 'Nama barang');
        $unit = self::clean($unit, 20, 'unit', 'Satuan');
        $this->assertNameFree($tenantId, $name, null);

        try {
            return DB::transaction(function () use ($tenantId, $category, $name, $unit): Supply {
                $supply = new Supply;
                $supply->fill(['tenant_id' => $tenantId, 'category_id' => $category->id, 'name' => $name, 'unit' => $unit]);
                $supply->save();
                $this->record(InventoryAuditAction::SUPPLY_CREATED, $supply, ['kategori' => $category->code]);

                return $supply;
            });
        } catch (UniqueConstraintViolationException) {
            throw InventoryException::make('name', 'Nama sudah dipakai barang lain.');
        }
    }

    /**
     * @throws InventoryException
     */
    public function update(Supply $supply, mixed $categoryId, mixed $name, mixed $unit): Supply
    {
        $category = $this->category($supply->tenant_id, $categoryId, $supply->category_id);
        $name = self::clean($name, 100, 'name', 'Nama barang');
        $unit = self::clean($unit, 20, 'unit', 'Satuan');
        $this->assertNameFree($supply->tenant_id, $name, $supply->id);

        $changed = array_keys(array_filter([
            'kategori' => $category->id !== $supply->category_id,
            'nama' => $name !== $supply->name,
            'satuan' => $unit !== $supply->unit,
        ]));

        if ($changed === []) {
            return $supply;
        }

        try {
            return DB::transaction(function () use ($supply, $category, $name, $unit, $changed): Supply {
                $supply->fill(['category_id' => $category->id, 'name' => $name, 'unit' => $unit]);
                $supply->save();
                $this->record(InventoryAuditAction::SUPPLY_UPDATED, $supply, ['isian' => $changed]);

                return $supply;
            });
        } catch (UniqueConstraintViolationException) {
            throw InventoryException::make('name', 'Nama sudah dipakai barang lain.');
        }
    }

    public function setActive(Supply $supply, bool $active): Supply
    {
        if ($supply->is_active === $active) {
            return $supply;
        }

        return DB::transaction(function () use ($supply, $active): Supply {
            $supply->is_active = $active;
            $supply->save();
            $this->record($active ? InventoryAuditAction::SUPPLY_REACTIVATED : InventoryAuditAction::SUPPLY_DEACTIVATED, $supply, []);

            return $supply;
        });
    }

    /**
     * Kategori berjenis Habis pakai yang aktif; kategori lama barang ini tetap boleh walau sudah nonaktif.
     *
     * @throws InventoryException
     */
    private function category(string $tenantId, mixed $categoryId, ?string $currentId): Category
    {
        $category = is_string($categoryId) && Str::isUuid($categoryId)
            ? Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereKey($categoryId)->first()
            : null;

        if (! $category instanceof Category) {
            throw InventoryException::make('category_id', 'Pilih kategori.');
        }

        if ($category->kind !== CategoryKind::Consumable) {
            throw InventoryException::make('category_id', "{$category->name} kategori aset tetap. Pilih kategori habis pakai.");
        }

        if (! $category->is_active && $category->id !== $currentId) {
            throw InventoryException::make('category_id', "Kategori {$category->name} nonaktif.");
        }

        return $category;
    }

    /**
     * @throws InventoryException
     */
    private function assertNameFree(string $tenantId, string $name, ?string $exceptId): void
    {
        $taken = Supply::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();

        if ($taken) {
            throw InventoryException::make('name', "{$name} sudah ada di katalog.");
        }
    }

    /**
     * @throws InventoryException
     */
    private static function clean(mixed $value, int $max, string $field, string $label): string
    {
        $text = is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : '';

        if ($text === '') {
            throw InventoryException::make($field, "{$label} wajib diisi.");
        }

        if (mb_strlen($text) > $max) {
            throw InventoryException::make($field, "{$label} paling panjang {$max} karakter.");
        }

        return $text;
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function record(string $action, Supply $supply, array $changes): void
    {
        $this->audit->record($action, InventoryAuditAction::SUBJECT_SUPPLY, $supply->id, ['nama' => $supply->name] + $changes, tenantId: $supply->tenant_id);
    }
}
