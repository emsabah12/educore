<?php

namespace Modules\Inventory\Application\Stock;

use Illuminate\Support\Facades\DB;
use Modules\Inventory\Domain\Category\CategoryKind;

/**
 * Bacaan katalog barang habis pakai (PRD-013 §8.1): daftar lengkap untuk tab Katalog dan pilihan aktif untuk form.
 */
final class SupplyCatalog
{
    /**
     * @return list<array{id: string, name: string, unit: string, category_id: string, category: string, active: bool}>
     */
    public function all(string $tenantId): array
    {
        $rows = DB::table('inv_supplies as s')
            ->join('inv_categories as c', 'c.id', '=', 's.category_id')
            ->where('s.tenant_id', $tenantId)
            ->orderByDesc('s.is_active')
            ->orderBy('s.name')
            ->get(['s.id', 's.name', 's.unit', 's.category_id', 'c.name as category', 's.is_active']);

        $result = [];

        foreach ($rows as $row) {
            $result[] = [
                'id' => (string) $row->id,
                'name' => (string) $row->name,
                'unit' => (string) $row->unit,
                'category_id' => (string) $row->category_id,
                'category' => (string) $row->category,
                'active' => (bool) $row->is_active,
            ];
        }

        return $result;
    }

    /**
     * Barang aktif untuk form penerimaan & transaksi.
     *
     * @return list<array{value: string, label: string, unit: string}>
     */
    public function options(string $tenantId): array
    {
        $rows = DB::table('inv_supplies')->where('tenant_id', $tenantId)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'unit']);
        $result = [];

        foreach ($rows as $row) {
            $result[] = ['value' => (string) $row->id, 'label' => (string) $row->name, 'unit' => (string) $row->unit];
        }

        return $result;
    }

    /**
     * Kategori habis pakai aktif untuk form katalog.
     *
     * @return list<array{value: string, label: string}>
     */
    public function categoryOptions(string $tenantId): array
    {
        $rows = DB::table('inv_categories')->where('tenant_id', $tenantId)->where('kind', CategoryKind::Consumable->value)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']);
        $result = [];

        foreach ($rows as $row) {
            $result[] = ['value' => (string) $row->id, 'label' => "{$row->name} ({$row->code})"];
        }

        return $result;
    }
}
