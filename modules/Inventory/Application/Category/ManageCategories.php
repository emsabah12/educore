<?php

namespace Modules\Inventory\Application\Category;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Category\CategoryKind;
use Modules\Inventory\Domain\Depreciation\DepreciationMethod;
use Modules\Inventory\Domain\InventoryException;

/**
 * Kategori barang milik yayasan (PRD-013 §5.1): tambah, ubah nama, nonaktif/aktif, isi contoh. Tidak ada hapus.
 * Kode tetap seumur hidup (dipakai di kode barang, OD-IV-05). Jenis bisa diubah selama kategori belum dipakai
 * barang (barang baru ada di IV-2, jadi untuk sekarang selalu bisa).
 */
final class ManageCategories
{
    public const NAME_MAX_LENGTH = 60;

    private const CODE_PATTERN = '/^[A-Z0-9]{2,10}$/';

    /**
     * Isi contoh (PRD-013 §5.1, [ASUMSI]): kode → [nama, jenis].
     *
     * @var array<string, array{0: string, 1: CategoryKind}>
     */
    private const DEFAULTS = [
        'ELK' => ['Elektronik', CategoryKind::Asset],
        'KOM' => ['Komputer', CategoryKind::Asset],
        'FUR' => ['Furnitur', CategoryKind::Asset],
        'LAB' => ['Alat lab', CategoryKind::Asset],
        'PRK' => ['Alat bengkel/praktik', CategoryKind::Asset],
        'OLR' => ['Olahraga', CategoryKind::Asset],
        'AUD' => ['Audio', CategoryKind::Asset],
        'KND' => ['Kendaraan', CategoryKind::Asset],
        'BUK' => ['Buku & perpustakaan', CategoryKind::Asset],
        'ATK' => ['ATK', CategoryKind::Consumable],
        'BHN' => ['Bahan praktik/lab', CategoryKind::Consumable],
        'KBR' => ['Kebersihan', CategoryKind::Consumable],
        'KES' => ['Kesehatan/P3K', CategoryKind::Consumable],
        'LOG' => ['Konsumsi & logistik', CategoryKind::Consumable],
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @throws InventoryException
     */
    public function create(string $tenantId, mixed $code, mixed $name, CategoryKind $kind): Category
    {
        $code = self::cleanCode($code);
        $name = self::cleanName($name);

        if ($this->codeTaken($tenantId, $code)) {
            throw InventoryException::make('code', "Kode {$code} sudah dipakai kategori lain.");
        }

        $this->assertNameFree($tenantId, $name, null);

        try {
            return DB::transaction(function () use ($tenantId, $code, $name, $kind): Category {
                $category = new Category;
                $category->fill(['tenant_id' => $tenantId, 'code' => $code, 'name' => $name, 'kind' => $kind]);
                $category->forceFill(self::depreciationDefaults($code, $kind));
                $category->save();

                $this->record(InventoryAuditAction::CATEGORY_CREATED, $category, ['jenis' => $kind->value]);

                return $category;
            });
        } catch (UniqueConstraintViolationException) {
            throw InventoryException::make('code', 'Kode atau nama sudah dipakai kategori lain.');
        }
    }

    /**
     * @throws InventoryException
     */
    public function update(Category $category, mixed $name, CategoryKind $kind): Category
    {
        $name = self::cleanName($name);
        $this->assertNameFree($category->tenant_id, $name, $category->id);

        $changed = [];

        if ($name !== $category->name) {
            $changed[] = 'nama';
        }

        if ($kind !== $category->kind) {
            // PRD-013 §5.1: jenis tetap sesudah kategori dipakai aset tetap (IV-2) atau barang habis pakai (IV-4).
            $used = DB::table('inv_assets')->where('category_id', $category->id)->exists()
                || DB::table('inv_supplies')->where('category_id', $category->id)->exists();

            if ($used) {
                throw InventoryException::make('kind', "Jenis {$category->name} tidak bisa diubah karena sudah dipakai barang.");
            }

            $changed[] = 'jenis';
        }

        if ($changed === []) {
            return $category;
        }

        try {
            return DB::transaction(function () use ($category, $name, $kind, $changed): Category {
                $category->fill(['name' => $name, 'kind' => $kind]);

                // IV-14: kategori habis pakai tidak punya pengaturan penyusutan (CHECK database); jadi aset → bawaan.
                if ($kind !== CategoryKind::Asset) {
                    $category->forceFill(['depreciation_method' => null, 'useful_life_months' => null, 'asset_account_id' => null, 'accumulated_account_id' => null, 'expense_account_id' => null]);
                } elseif ($category->depreciation_method === null) {
                    $category->forceFill(self::depreciationDefaults($category->code, $kind));
                }

                $category->save();

                $this->record(InventoryAuditAction::CATEGORY_UPDATED, $category, ['isian' => $changed]);

                return $category;
            });
        } catch (UniqueConstraintViolationException) {
            throw InventoryException::make('name', 'Nama sudah dipakai kategori lain.');
        }
    }

    public function setActive(Category $category, bool $active): Category
    {
        if ($category->is_active === $active) {
            return $category;
        }

        return DB::transaction(function () use ($category, $active): Category {
            $category->is_active = $active;
            $category->save();

            $this->record($active ? InventoryAuditAction::CATEGORY_REACTIVATED : InventoryAuditAction::CATEGORY_DEACTIVATED, $category, []);

            return $category;
        });
    }

    /**
     * Tambahkan kategori contoh yang kode & namanya belum ada. Mengembalikan jumlah yang ditambahkan.
     */
    public function fillDefaults(string $tenantId): int
    {
        return DB::transaction(function () use ($tenantId): int {
            $existing = Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->get(['code', 'name']);
            $codes = array_flip($existing->pluck('code')->all());
            $names = array_flip(array_map('mb_strtolower', $existing->pluck('name')->all()));
            $added = 0;

            foreach (self::DEFAULTS as $code => [$name, $kind]) {
                if (isset($codes[$code]) || isset($names[mb_strtolower($name)])) {
                    continue;
                }

                $category = new Category;
                $category->fill(['tenant_id' => $tenantId, 'code' => $code, 'name' => $name, 'kind' => $kind]);
                $category->forceFill(self::depreciationDefaults($code, $kind));
                $category->save();
                $this->record(InventoryAuditAction::CATEGORY_CREATED, $category, ['jenis' => $kind->value, 'contoh' => true]);
                $added++;
            }

            return $added;
        });
    }

    /**
     * Bawaan penyusutan kategori aset tetap (IV-14 §18.2): garis lurus; 8 tahun untuk furnitur, alat lab/bengkel,
     * kendaraan; 4 tahun lainnya. Habis pakai tanpa penyusutan.
     *
     * @return array{depreciation_method: string|null, useful_life_months: int|null}
     */
    public static function depreciationDefaults(string $code, CategoryKind $kind): array
    {
        if ($kind !== CategoryKind::Asset) {
            return ['depreciation_method' => null, 'useful_life_months' => null];
        }

        return ['depreciation_method' => DepreciationMethod::StraightLine->value, 'useful_life_months' => in_array($code, ['FUR', 'LAB', 'PRK', 'KND'], true) ? 96 : 48];
    }

    /**
     * Kode dirapikan: huruf besar, tanpa spasi.
     *
     * @throws InventoryException
     */
    public static function cleanCode(mixed $value): string
    {
        $code = is_string($value) ? (string) preg_replace('/\s+/u', '', mb_strtoupper(trim($value))) : '';

        if ($code === '') {
            throw InventoryException::make('code', 'Kode wajib diisi.');
        }

        if (preg_match(self::CODE_PATTERN, $code) !== 1) {
            throw InventoryException::make('code', 'Kode 2–10 huruf atau angka, tanpa spasi dan tanda baca (mis. ELK).');
        }

        return $code;
    }

    /**
     * @throws InventoryException
     */
    public static function cleanName(mixed $value): string
    {
        $name = is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : '';

        if ($name === '') {
            throw InventoryException::make('name', 'Nama wajib diisi.');
        }

        if (mb_strlen($name) > self::NAME_MAX_LENGTH) {
            throw InventoryException::make('name', 'Nama paling panjang '.self::NAME_MAX_LENGTH.' karakter.');
        }

        return $name;
    }

    private function codeTaken(string $tenantId, string $code): bool
    {
        return Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('code', $code)->exists();
    }

    /**
     * @throws InventoryException
     */
    private function assertNameFree(string $tenantId, string $name, ?string $exceptId): void
    {
        $taken = Category::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();

        if ($taken) {
            throw InventoryException::make('name', "Nama {$name} sudah dipakai kategori lain.");
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function record(string $action, Category $category, array $extra): void
    {
        $this->audit->record(
            $action,
            InventoryAuditAction::SUBJECT_CATEGORY,
            $category->id,
            array_merge(['kode' => $category->code], $extra),
            tenantId: $category->tenant_id,
        );
    }
}
