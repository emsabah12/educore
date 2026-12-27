<?php

namespace Modules\Inventory\Application\Asset;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Finance\Contracts\ExpenseLinks;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Depreciation\AssetBookValues;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetCondition;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Asset\AssetTracking;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Location\RoomPic;

/**
 * Daftar & detail aset (PRD-013 §6.4). Siapa melihat apa (§6.4 "Hak lihat"): pemilik `inventory.items.view` di
 * lembaga pemilik barang, **atau** PIC aktif untuk barang di ruangannya (OD-IV-09). Saringan dijalankan di SQL
 * sebelum paginasi.
 *
 * @phpstan-type AssetRow array{id: string, code: string, name: string, brand_model: string|null, serial_number: string|null, category: string, tracking: string, quantity: int, qty: array{good: int, minor: int, major: int}, loaned: int, available: int, status: string, status_label: string, source_label: string, location: string, organization_id: string, organization: string, pic: string|null, unit_value: int|null, accumulated?: int|null, book_value?: int|null}
 *
 * @phpstan-import-type ExportAsset from \Modules\Inventory\Application\Report\AssetListExport
 */
final class AssetDirectory
{
    public const PER_PAGE = 25;

    /** @var array<string, object{id: string, parent_id: string|null, name: string}>|null */
    private ?array $locations = null;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly TenantContext $context,
    ) {}

    /**
     * Query aset yang boleh dilihat pengguna yang login.
     *
     * @return Builder<Asset>
     */
    public function visible(): Builder
    {
        $organizations = $this->authorization->visibleNodeIds(InventoryAccess::VIEW);
        $rooms = $this->picRoomIds();

        return Asset::query()->where(function (Builder $query) use ($organizations, $rooms): void {
            $query->whereIn('organization_id', $organizations === [] ? ['00000000-0000-0000-0000-000000000000'] : $organizations);

            if ($rooms !== []) {
                $query->orWhereIn('location_id', $rooms);
            }
        });
    }

    public function canView(Asset $asset): bool
    {
        return $this->authorization->allows(InventoryAccess::VIEW, $asset->organization_id)
            || in_array($asset->location_id, $this->picRoomIds(), true);
    }

    /**
     * @param  array{q: string, kategori: string|null, lokasi: string|null, kondisi: string|null, status: string, sumber: string|null, lembaga: string|null}  $filters
     * @return array{rows: list<AssetRow>, page: array{current: int, last: int, total: int, from: int|null, to: int|null}, summary: array{count: int, value: int}}
     */
    public function list(array $filters, int $page): array
    {
        $query = $this->filtered($filters);

        /** @var object{count: int|string, value: int|string|null} $summary */
        $summary = (clone $query)->toBase()
            ->selectRaw('count(*) as count, coalesce(sum(coalesce(unit_value, 0) * (qty_good + qty_minor + qty_major)), 0) as value')
            ->first();

        /** @var LengthAwarePaginator<int, Asset> $paginator */
        $paginator = $query->orderByDesc('acquired_on')->orderByDesc('code')->paginate(self::PER_PAGE, ['*'], 'page', max(1, $page));

        return [
            'rows' => $this->withBookValues($this->rows($items = array_values($paginator->items())), $items),
            'page' => [
                'current' => $paginator->currentPage(),
                'last' => $paginator->lastPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'summary' => ['count' => (int) $summary->count, 'value' => (int) $summary->value],
        ];
    }

    /**
     * Jumlah aset yang akan diunduh dengan saringan halaman Aset (PRD-013 §13.4).
     *
     * @param  array{q: string, kategori: string|null, lokasi: string|null, kondisi: string|null, status: string, sumber: string|null, lembaga: string|null}  $filters
     */
    public function exportCount(array $filters): int
    {
        return $this->filtered($filters)->count();
    }

    /**
     * Baris unduhan daftar aset (PRD-013 §13.4), dibaca bertahap agar ribuan aset tidak memenuhi memori.
     *
     * @param  array{q: string, kategori: string|null, lokasi: string|null, kondisi: string|null, status: string, sumber: string|null, lembaga: string|null}  $filters
     * @return \Generator<int, ExportAsset>
     */
    public function exportRows(array $filters): \Generator
    {
        $categories = DB::table('inv_categories')->pluck('name', 'id')->all();
        $organizations = [];
        $pics = [];
        $expenses = [];
        $links = app(ExpenseLinks::class);
        $bookValues = app(AssetBookValues::class);
        /** @var array<string, Category|null> $categoryModels */
        $categoryModels = [];
        /** @var array<string, string> $fundSources IV-17a */
        $fundSources = [];

        foreach ($this->filtered($filters)->orderBy('code')->lazy(500) as $asset) {
            /** @var Asset $asset */
            $organizations[$asset->organization_id] ??= (string) DB::table('organizations')->where('id', $asset->organization_id)->value('name');

            if (! array_key_exists($asset->location_id, $pics)) {
                $pics[$asset->location_id] = $this->activePics([$asset->location_id])[$asset->location_id] ?? null;
            }

            // IV-13 §17.4: pengeluaran Keuangan dari penerimaan asal (tanggal realisasi · uraian), bila bertaut.
            $expenseText = null;

            if ($asset->receipt_id !== null) {
                if (! array_key_exists($asset->receipt_id, $expenses)) {
                    $expenseId = DB::table('inv_receipts')->where('id', $asset->receipt_id)->value('expense_id');
                    $expense = $expenseId === null ? null : $links->find($asset->tenant_id, (string) $expenseId);
                    $expenses[$asset->receipt_id] = $expense === null ? null
                        : CarbonImmutable::parse($expense['realized_on'])->format('d/m/Y').' · '.$expense['description'];
                }

                $expenseText = $expenses[$asset->receipt_id];
            }

            $book = $bookValues->forAsset($asset, $categoryModels[$asset->category_id] ??= Category::query()->find($asset->category_id));

            yield [
                'code' => $asset->code,
                'name' => $asset->name,
                'category' => (string) ($categories[$asset->category_id] ?? '—'),
                'brand_model' => $asset->brand_model,
                'serial_number' => $asset->serial_number,
                'specification' => $asset->specification,
                'size' => $asset->size,
                'material' => $asset->material,
                'fund_source' => $asset->fund_source_id === null ? null : ($fundSources[$asset->fund_source_id] ??= (string) DB::table('inv_fund_sources')->where('id', $asset->fund_source_id)->value('name')),
                'tracking' => self::trackingLabel($asset->tracking->value),
                'quantity' => $asset->quantity(),
                'good' => $asset->qty_good,
                'minor' => $asset->qty_minor,
                'major' => $asset->qty_major,
                'loaned' => $asset->status === AssetStatus::Loaned ? 1 : $asset->qty_loaned,
                'in_repair' => $asset->repairQuantity(),
                'status' => $asset->status->label(),
                'organization' => $organizations[$asset->organization_id],
                'location' => $this->path($asset->location_id),
                'pic' => $pics[$asset->location_id],
                'source' => $asset->acquisition_source->label(),
                'acquired_on' => $asset->acquired_on->toDateString(),
                'unit_value' => $asset->unit_value,
                'document_number' => $asset->document_number,
                'expense' => $expenseText,
                'accumulated' => $book['accumulated'] ?? null,
                'book_value' => $book['book'] ?? null,
            ];
        }
    }

    /**
     * Pilihan saringan lokasi: gedung & ruangan yang menampung barang yang boleh dilihat.
     *
     * @return list<array{value: string, label: string}>
     */
    public function locationOptions(): array
    {
        $roomIds = array_values(array_unique(array_map('strval', $this->visible()->toBase()->distinct()->pluck('location_id')->all())));
        $locations = $this->locations();
        $ids = [];

        foreach ($roomIds as $roomId) {
            $current = $locations[$roomId] ?? null;

            while ($current !== null) {
                $ids[$current->id] = true;
                $current = $current->parent_id === null ? null : ($locations[$current->parent_id] ?? null);
            }
        }

        $options = [];

        foreach (array_keys($ids) as $id) {
            $options[] = ['value' => (string) $id, 'label' => $this->path((string) $id)];
        }

        usort($options, fn (array $a, array $b): int => strcmp($a['label'], $b['label']));

        return $options;
    }

    /**
     * IV-14a §18.7: akumulasi penyusutan & nilai buku per baris daftar (null = tanpa nilai / tidak disusutkan).
     *
     * @param  list<AssetRow>  $rows
     * @param  list<Asset>  $assets
     * @return list<AssetRow>
     */
    public function withBookValues(array $rows, array $assets): array
    {
        $categories = Category::query()->whereIn('id', array_unique(array_map(fn (Asset $asset): string => $asset->category_id, $assets)))->get()->keyBy('id');
        $values = app(AssetBookValues::class);
        $values->prime(array_map(fn (Asset $asset): string => $asset->id, $assets));

        $result = [];

        foreach ($rows as $index => $row) {
            $book = isset($assets[$index]) ? $values->forAsset($assets[$index], $categories->get($assets[$index]->category_id)) : null;
            $row['accumulated'] = $book['accumulated'] ?? null;
            $row['book_value'] = $book['book'] ?? null;
            $result[] = $row;
        }

        return $result;
    }

    /**
     * @param  list<Asset>  $assets
     * @return list<AssetRow>
     */
    public function rows(array $assets): array
    {
        if ($assets === []) {
            return [];
        }

        $categories = DB::table('inv_categories')->whereIn('id', array_map(fn (Asset $asset): string => $asset->category_id, $assets))->pluck('name', 'id')->all();
        $organizations = DB::table('organizations')->whereIn('id', array_map(fn (Asset $asset): string => $asset->organization_id, $assets))->pluck('name', 'id')->all();
        $pics = $this->activePics(array_map(fn (Asset $asset): string => $asset->location_id, $assets));
        $rows = [];

        foreach ($assets as $asset) {
            $rows[] = [
                'id' => $asset->id,
                'code' => $asset->code,
                'name' => $asset->name,
                'brand_model' => $asset->brand_model,
                'serial_number' => $asset->serial_number,
                'category' => (string) ($categories[$asset->category_id] ?? '—'),
                'tracking' => $asset->tracking->value,
                'quantity' => $asset->quantity(),
                'qty' => ['good' => $asset->qty_good, 'minor' => $asset->qty_minor, 'major' => $asset->qty_major],
                // IV-5: kolektif yang sedang dipinjam & jumlah yang bisa dipinjam sekarang.
                'loaned' => $asset->qty_loaned,
                'available' => $asset->availableToLend(),
                // IV-6b: jumlah yang sedang dirawat (kolektif: "n diperbaiki").
                'in_repair' => $asset->repairQuantity(),
                // IV-7a: jumlah yang sedang diajukan dihapus (kolektif).
                'in_writeoff' => $asset->writeoffQuantity(),
                // IV-12a: jumlah yang sedang diajukan pindah kepemilikan (kolektif).
                'in_transfer' => $asset->transferQuantity(),
                'status' => $asset->status->value,
                'status_label' => $asset->status->label(),
                'source_label' => $asset->acquisition_source->label(),
                'location' => $this->path($asset->location_id),
                'organization_id' => $asset->organization_id,
                'organization' => (string) ($organizations[$asset->organization_id] ?? '—'),
                'pic' => $pics[$asset->location_id] ?? null,
                'unit_value' => $asset->unit_value,
            ];
        }

        return $rows;
    }

    /** Jalur lokasi "Gedung A › Lantai 2 › Kelas 8A". */
    public function path(string $locationId): string
    {
        $locations = $this->locations();
        $names = [];
        $current = $locations[$locationId] ?? null;

        while ($current !== null) {
            array_unshift($names, $current->name);
            $current = $current->parent_id === null ? null : ($locations[$current->parent_id] ?? null);
        }

        return $names === [] ? '—' : implode(' › ', $names);
    }

    /**
     * Nama PIC aktif per ruangan.
     *
     * @param  list<string>  $roomIds
     * @return array<string, string>
     */
    public function activePics(array $roomIds): array
    {
        if ($roomIds === []) {
            return [];
        }

        return array_map('strval', DB::table('inv_room_pics as r')
            ->join('memberships as m', 'm.id', '=', 'r.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->whereIn('r.location_id', array_values(array_unique($roomIds)))
            ->whereNull('r.end_on')
            ->pluck('p.name', 'r.location_id')
            ->all());
    }

    /**
     * @param  array{q: string, kategori: string|null, lokasi: string|null, kondisi: string|null, status: string, sumber: string|null, lembaga: string|null}  $filters
     * @return Builder<Asset>
     */
    private function filtered(array $filters): Builder
    {
        $query = $this->visible();

        // Bawaan "Aktif" termasuk barang yang sedang dipinjam (masih milik lembaga); "Dipinjam" = per unit yang dipinjam
        // atau kolektif yang sebagian dipinjam (IV-5).
        if ($filters['status'] === AssetStatus::Loaned->value) {
            $query->where(fn (Builder $inner) => $inner->where('status', AssetStatus::Loaned->value)->orWhere('qty_loaned', '>', 0));
        } elseif ($filters['status'] !== 'semua') {
            $status = AssetStatus::tryFrom($filters['status']) ?? AssetStatus::Active;
            // IV-6b: "Dalam perbaikan" = per unit yang dirawat atau kolektif yang sebagian dirawat; "Aktif" mencakupnya.
            if ($status === AssetStatus::PendingWriteoff) {
                // IV-7a: per unit yang diajukan dihapus atau kolektif yang sebagian diajukan.
                $query->where(fn (Builder $inner) => $inner->where('status', AssetStatus::PendingWriteoff->value)
                    ->orWhereRaw('qty_writeoff_good + qty_writeoff_minor + qty_writeoff_major > 0'));
            } elseif ($status === AssetStatus::PendingTransfer) {
                // IV-12a: per unit yang diajukan pindah atau kolektif yang sebagian diajukan pindah.
                $query->where(fn (Builder $inner) => $inner->where('status', AssetStatus::PendingTransfer->value)
                    ->orWhereRaw('qty_transfer_good + qty_transfer_minor + qty_transfer_major > 0'));
            } elseif ($status === AssetStatus::InRepair) {
                $query->where(fn (Builder $inner) => $inner->where('status', AssetStatus::InRepair->value)
                    ->orWhereRaw('qty_repair_good + qty_repair_minor + qty_repair_major > 0'));
            } else {
                $query->whereIn('status', $status === AssetStatus::Active ? [AssetStatus::Active->value, AssetStatus::Loaned->value, AssetStatus::InRepair->value, AssetStatus::PendingWriteoff->value, AssetStatus::PendingTransfer->value] : [$status->value]);
            }
        }

        if ($filters['q'] !== '') {
            $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($filters['q'])).'%';
            $query->where(fn (Builder $inner) => $inner
                ->whereRaw('lower(code) like ?', [$term])
                ->orWhereRaw('lower(name) like ?', [$term])
                ->orWhereRaw('lower(coalesce(serial_number, \'\')) like ?', [$term])
                ->orWhereRaw('lower(coalesce(brand_model, \'\')) like ?', [$term]));
        }

        if ($filters['kategori'] !== null) {
            $query->where('category_id', $filters['kategori']);
        }

        if ($filters['lembaga'] !== null) {
            $query->where('organization_id', $filters['lembaga']);
        }

        if ($filters['sumber'] !== null) {
            $query->where('acquisition_source', $filters['sumber']);
        }

        if ($filters['lokasi'] !== null) {
            $query->whereIn('location_id', $this->subtree($filters['lokasi']));
        }

        $condition = AssetCondition::tryFrom((string) $filters['kondisi']);

        if ($condition !== null) {
            $query->where($condition->column(), '>', 0);
        }

        return $query;
    }

    /**
     * Lokasi itu sendiri + semua turunannya.
     *
     * @return list<string>
     */
    private function subtree(string $locationId): array
    {
        $children = [];

        foreach ($this->locations() as $location) {
            if ($location->parent_id !== null) {
                $children[$location->parent_id][] = $location->id;
            }
        }

        $result = [];
        $stack = [$locationId];

        while ($stack !== []) {
            $id = array_pop($stack);
            $result[] = $id;

            foreach ($children[$id] ?? [] as $child) {
                $stack[] = $child;
            }
        }

        return $result;
    }

    /** Petunjuk menu: pengguna yang login adalah PIC aktif minimal satu ruangan (PRD-013 §6.4). */
    public function isRoomPic(): bool
    {
        return $this->picRoomIds() !== [];
    }

    /**
     * Ruangan tempat pengguna yang login menjadi PIC aktif.
     *
     * @return list<string>
     */
    public function picRoomIds(): array
    {
        $context = $this->context->get();

        if ($context === null) {
            return [];
        }

        return array_values(array_map('strval', RoomPic::query()
            ->where('membership_id', $context->membershipId)
            ->whereNull('end_on')
            ->pluck('location_id')
            ->all()));
    }

    /**
     * Semua lokasi yayasan (untuk jalur nama & turunan), dimuat sekali per permintaan.
     *
     * @return array<string, object{id: string, parent_id: string|null, name: string}>
     */
    private function locations(): array
    {
        if ($this->locations === null) {
            $this->locations = [];
            $tenantId = $this->context->require()->tenantId;

            foreach (DB::table('inv_locations')->where('tenant_id', $tenantId)->get(['id', 'parent_id', 'name']) as $row) {
                $this->locations[(string) $row->id] = (object) [
                    'id' => (string) $row->id,
                    'parent_id' => $row->parent_id === null ? null : (string) $row->parent_id,
                    'name' => (string) $row->name,
                ];
            }
        }

        return $this->locations;
    }

    /** Label cara catat untuk tampilan. */
    public static function trackingLabel(string $value): string
    {
        return AssetTracking::tryFrom($value)?->label() ?? $value;
    }
}
