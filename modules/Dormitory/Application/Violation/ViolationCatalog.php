<?php

namespace Modules\Dormitory\Application\Violation;

use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Dormitory\Application\Audit\DormitoryAuditAction;
use Modules\Dormitory\Domain\Violation\ViolationCategory;
use Modules\Dormitory\Domain\Violation\ViolationException;

/**
 * Katalog jenis pelanggaran & batas sanksi per lembaga pemilik asrama (PRD-010 DM-11, OD-DA-03, OD-DA-13). Hak
 * mengatur (`dormitory.facilities.manage` di lembaga itu) diperiksa controller.
 *
 * @phpstan-type ViolationType array{id: string, name: string, category: string, category_label: string, points: int, is_active: bool, used: bool}
 * @phpstan-type SanctionLevel array{id: string, min_points: int, name: string}
 */
final class ViolationCatalog
{
    public const NAME_MAX = 100;

    public const LEVEL_NAME_MAX = 60;

    public const MAX_LEVELS = 5;

    /** Contoh awal (bisa diubah): nama, kategori, poin. */
    private const SAMPLES = [
        ['Terlambat kembali ke asrama', 'RINGAN', 5],
        ['Tidak mengikuti kegiatan wajib asrama', 'RINGAN', 5],
        ['Tidak menjaga kebersihan kamar', 'RINGAN', 3],
        ['Keluar asrama tanpa izin', 'SEDANG', 15],
        ['Membawa barang terlarang (HP, rokok, dll.)', 'SEDANG', 20],
        ['Berkelahi', 'BERAT', 40],
        ['Mencuri', 'BERAT', 50],
    ];

    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return list<ViolationType>
     */
    public function types(string $tenantId, string $organizationId, bool $activeOnly = false): array
    {
        $used = array_flip(array_map('strval', DB::table('dm_violations')->where('tenant_id', $tenantId)->where('organization_id', $organizationId)->distinct()->pluck('type_id')->all()));
        $rows = DB::table('dm_violation_types')->where('tenant_id', $tenantId)->where('organization_id', $organizationId)
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->orderByRaw("CASE category WHEN 'RINGAN' THEN 1 WHEN 'SEDANG' THEN 2 ELSE 3 END")
            ->orderBy('name')
            ->get();
        $result = [];

        foreach ($rows as $row) {
            $category = ViolationCategory::from((string) $row->category);
            $result[] = [
                'id' => (string) $row->id,
                'name' => (string) $row->name,
                'category' => $category->value,
                'category_label' => $category->label(),
                'points' => (int) $row->points,
                'is_active' => (bool) $row->is_active,
                'used' => isset($used[(string) $row->id]),
            ];
        }

        return $result;
    }

    /**
     * Tambah ($typeId null) atau ubah jenis pelanggaran. Ubah poin tidak mengubah catatan lama (poin disalin).
     *
     * @throws ViolationException
     */
    public function saveType(string $tenantId, string $organizationId, ?string $typeId, string $name, string $category, string $points, bool $active = true): void
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        if (mb_strlen($name) < 2 || mb_strlen($name) > self::NAME_MAX) {
            throw ViolationException::make('name', 'Nama jenis pelanggaran 2–'.self::NAME_MAX.' karakter.');
        }

        $categoryValue = ViolationCategory::tryFrom($category) ?? throw ViolationException::make('category', 'Pilih kategori.');
        $pointValue = filter_var($points, FILTER_VALIDATE_INT);

        if ($pointValue === false || $pointValue < 1 || $pointValue > 100) {
            throw ViolationException::make('points', 'Poin 1–100.');
        }

        $taken = DB::table('dm_violation_types')->where('tenant_id', $tenantId)->where('organization_id', $organizationId)
            ->whereRaw('lower(name) = lower(?)', [$name])
            ->when($typeId !== null, fn ($q) => $q->where('id', '<>', $typeId))
            ->exists();

        if ($taken) {
            throw ViolationException::make('name', 'Nama jenis pelanggaran ini sudah ada.');
        }

        try {
            // Transaksi sendiri (savepoint bila di dalam transaksi lain): bentrok nama tidak merusak transaksi pemanggil.
            DB::transaction(function () use ($tenantId, $organizationId, &$typeId, $name, $categoryValue, $pointValue, $active): void {
                if ($typeId === null) {
                    $typeId = (string) Str::uuid7();
                    DB::table('dm_violation_types')->insert([
                        'id' => $typeId, 'tenant_id' => $tenantId, 'organization_id' => $organizationId, 'name' => $name,
                        'category' => $categoryValue->value, 'points' => $pointValue, 'is_active' => true,
                        'created_at' => CarbonImmutable::now(), 'updated_at' => CarbonImmutable::now(),
                    ]);
                } else {
                    $updated = Str::isUuid($typeId) ? DB::table('dm_violation_types')->where('tenant_id', $tenantId)->where('organization_id', $organizationId)->where('id', $typeId)
                        ->update(['name' => $name, 'category' => $categoryValue->value, 'points' => $pointValue, 'is_active' => $active, 'updated_at' => CarbonImmutable::now()]) : 0;

                    if ($updated === 0) {
                        throw ViolationException::make('form', 'Jenis pelanggaran tidak ditemukan. Muat ulang halaman.');
                    }
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ViolationException::make('name', 'Nama jenis pelanggaran ini sudah ada.');
        }

        $this->audit->record(DormitoryAuditAction::VIOLATION_TYPE_SAVED, DormitoryAuditAction::SUBJECT_VIOLATION_TYPE, $typeId, [
            'nama' => $name, 'kategori' => $categoryValue->value, 'poin' => $pointValue, 'aktif' => $active,
        ], organizationId: $organizationId, tenantId: $tenantId);
    }

    /**
     * Isi contoh jenis pelanggaran bila katalog lembaga itu masih kosong.
     *
     * @throws ViolationException
     */
    public function fillSamples(string $tenantId, string $organizationId): int
    {
        if (DB::table('dm_violation_types')->where('tenant_id', $tenantId)->where('organization_id', $organizationId)->exists()) {
            throw ViolationException::make('form', 'Contoh hanya bisa diisi bila katalog masih kosong.');
        }

        DB::transaction(function () use ($tenantId, $organizationId): void {
            foreach (self::SAMPLES as [$name, $category, $points]) {
                $this->saveType($tenantId, $organizationId, null, $name, $category, (string) $points);
            }
        });

        return count(self::SAMPLES);
    }

    /**
     * @return list<SanctionLevel> urut poin naik
     */
    public function levels(string $tenantId, string $organizationId): array
    {
        return $this->levelsMany($tenantId, [$organizationId])[$organizationId] ?? [];
    }

    /**
     * @param  list<string>  $organizationIds
     * @return array<string, list<SanctionLevel>>
     */
    public function levelsMany(string $tenantId, array $organizationIds): array
    {
        $result = [];

        foreach (DB::table('dm_sanction_levels')->where('tenant_id', $tenantId)->whereIn('organization_id', $organizationIds)->orderBy('min_points')->get() as $row) {
            $result[(string) $row->organization_id][] = ['id' => (string) $row->id, 'min_points' => (int) $row->min_points, 'name' => (string) $row->name];
        }

        return $result;
    }

    /**
     * Tanda sanksi untuk total poin: batas tertinggi yang sudah tercapai, null bila belum ada.
     *
     * @param  list<SanctionLevel>  $levels  urut poin naik
     * @return SanctionLevel|null
     */
    public static function sanctionFor(array $levels, int $points): ?array
    {
        $reached = null;

        foreach ($levels as $level) {
            if ($points >= $level['min_points']) {
                $reached = $level;
            }
        }

        return $reached;
    }

    /**
     * @throws ViolationException
     */
    public function addLevel(string $tenantId, string $organizationId, string $minPoints, string $name): void
    {
        $min = filter_var($minPoints, FILTER_VALIDATE_INT);

        if ($min === false || $min < 1 || $min > 1000) {
            throw ViolationException::make('min_points', 'Poin minimal 1–1.000.');
        }

        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        if (mb_strlen($name) < 2 || mb_strlen($name) > self::LEVEL_NAME_MAX) {
            throw ViolationException::make('name', 'Nama sanksi 2–'.self::LEVEL_NAME_MAX.' karakter.');
        }

        DB::transaction(function () use ($tenantId, $organizationId, $min, $name): void {
            // Kunci baris lembaga agar batas jumlah aman saat dua petugas menyimpan bersamaan.
            DB::table('organizations')->where('tenant_id', $tenantId)->where('id', $organizationId)->lockForUpdate()->first();
            $levels = $this->levels($tenantId, $organizationId);

            if (count($levels) >= self::MAX_LEVELS) {
                throw ViolationException::make('min_points', 'Batas sanksi paling banyak '.self::MAX_LEVELS.'.');
            }

            foreach ($levels as $level) {
                if ($level['min_points'] === $min) {
                    throw ViolationException::make('min_points', "Sudah ada batas sanksi untuk {$min} poin.");
                }
            }

            DB::table('dm_sanction_levels')->insert([
                'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'organization_id' => $organizationId,
                'min_points' => $min, 'name' => $name, 'created_at' => CarbonImmutable::now(), 'updated_at' => CarbonImmutable::now(),
            ]);
            $this->levelsChanged($tenantId, $organizationId, 'tambah', "≥ {$min}: {$name}");
        });
    }

    /**
     * @throws ViolationException
     */
    public function removeLevel(string $tenantId, string $organizationId, string $levelId): void
    {
        $row = Str::isUuid($levelId)
            ? DB::table('dm_sanction_levels')->where('tenant_id', $tenantId)->where('organization_id', $organizationId)->where('id', $levelId)->first()
            : null;

        if ($row === null) {
            throw ViolationException::make('form', 'Batas sanksi tidak ditemukan. Muat ulang halaman.');
        }

        DB::table('dm_sanction_levels')->where('id', $row->id)->delete();
        $this->levelsChanged($tenantId, $organizationId, 'hapus', '≥ '.$row->min_points.': '.$row->name);
    }

    private function levelsChanged(string $tenantId, string $organizationId, string $change, string $level): void
    {
        $this->audit->record(DormitoryAuditAction::SANCTION_LEVELS_CHANGED, 'organization', $organizationId, [
            'perubahan' => $change, 'batas' => $level,
        ], organizationId: $organizationId, tenantId: $tenantId);
    }
}
