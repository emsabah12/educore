<?php

namespace Modules\Inventory\Application\Import;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Support\Import\ImportCell;
use Modules\Core\Support\Import\ImportFileException;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Stock\ManageSupplies;
use Modules\Inventory\Application\Stock\StockLedger;
use Modules\Inventory\Application\Stock\Warehouses;
use Modules\Inventory\Domain\Asset\AcquisitionSource;
use Modules\Inventory\Domain\Asset\Receipt;
use Modules\Inventory\Domain\Asset\ReceiptKind;
use Modules\Inventory\Domain\Category\CategoryKind;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomType;
use Modules\Inventory\Domain\Stock\StockMovementType;

/**
 * Impor stok awal barang habis pakai (PRD-013 §20, OD-IV-69 s.d. OD-IV-72). Satu baris = satu barang di satu gudang.
 * Barang yang belum ada di katalog dibuat dari kolom kategori & satuan (Peringatan); barang yang sudah pernah punya
 * riwayat di gudang itu ditolak, karena stok awal harus menjadi catatan pertama.
 *
 * Pratinjau tidak menulis apa pun. Simpan memeriksa ulang, lalu dalam satu transaksi membuat barang baru dan satu
 * penerimaan habis pakai bersumber Inventarisasi awal per gudang (gerakan Masuk) — hanya bila tidak ada baris Salah.
 *
 * @phpstan-type RawRow array{line: int, values: array<string, bool|DateTimeImmutable|float|int|string|null>}
 * @phpstan-type ResultRow array{line: int, warehouse: string, name: string, unit: string, quantity: int|null, status: 'ready'|'warning'|'error', notes: list<string>}
 * @phpstan-type WarehouseSummary array{path: string, name: string, lines: int, quantity: int}
 * @phpstan-type ImportResult array{rows: list<ResultRow>, ready: int, warnings: int, errors: int, new_supplies: int, warehouses: list<WarehouseSummary>}
 * @phpstan-type Line array{warehouse_id: string, supply_key: string, quantity: int, unit_price: int|null, line: int}
 * @phpstan-type NewSupply array{key: string, category_id: string, name: string, unit: string}
 */
final class SupplyImporter
{
    public const MAX_QUANTITY = 1_000_000;

    public const EARLIEST_DATE = '2000-01-01';

    private const NOTE = 'Impor stok awal';

    public function __construct(
        private readonly ImportLocations $locations,
        private readonly Warehouses $warehouses,
        private readonly ManageSupplies $supplies,
        private readonly StockLedger $ledger,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Tanggal stok awal (OD-IV-72): YYYY-MM-DD, tidak di masa depan, paling awal 1 Januari 2000. Pesan salah bila tidak.
     */
    public static function dateError(string $date, string $today): ?string
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date);

        if (! $day instanceof CarbonImmutable || $day->format('Y-m-d') !== $date) {
            return 'Tanggal stok awal tidak valid.';
        }

        if ($date > $today) {
            return 'Tanggal stok awal tidak boleh di masa depan.';
        }

        if ($date < self::EARLIEST_DATE) {
            return 'Tanggal stok awal paling awal 1 Januari 2000.';
        }

        return null;
    }

    /**
     * @param  list<RawRow>  $rows
     * @return ImportResult
     */
    public function preview(string $tenantId, Organization $owner, array $rows): array
    {
        return $this->check($tenantId, $owner, $rows)['result'];
    }

    /**
     * @param  list<RawRow>  $rows
     * @return ImportResult
     *
     * @throws ImportFileException data berubah sejak pratinjau sehingga satu baris ditolak saat disimpan
     */
    public function save(string $tenantId, Organization $owner, array $rows, string $date, string $actorId): array
    {
        ['result' => $result, 'supplies' => $newSupplies, 'lines' => $lines] = $this->check($tenantId, $owner, $rows);

        if ($result['errors'] > 0 || $lines === []) {
            return $result;
        }

        $receivedOn = CarbonImmutable::createFromFormat('!Y-m-d', $date) ?: CarbonImmutable::today();
        $line = 0;

        try {
            DB::transaction(function () use ($tenantId, $owner, $newSupplies, $lines, $receivedOn, $date, $actorId, &$line): void {
                /** @var array<string, array{id: string, name: string, unit: string}> $created */
                $created = [];

                foreach ($newSupplies as $supply) {
                    $model = $this->supplies->create($tenantId, $supply['category_id'], $supply['name'], $supply['unit']);
                    $created[$supply['key']] = ['id' => $model->id, 'name' => $model->name, 'unit' => $model->unit];
                }

                $catalog = $this->catalogById($tenantId);
                /** @var array<string, list<Line>> $byWarehouse */
                $byWarehouse = [];

                foreach ($lines as $item) {
                    $byWarehouse[$item['warehouse_id']][] = $item;
                }

                foreach ($byWarehouse as $warehouseId => $items) {
                    $line = $items[0]['line'];
                    $warehouse = $this->warehouses->assertWarehouse($tenantId, $warehouseId, $owner->id);

                    $receipt = new Receipt;
                    $receipt->fill([
                        'tenant_id' => $tenantId,
                        'organization_id' => $owner->id,
                        'location_id' => $warehouse->id,
                        'kind' => ReceiptKind::Supply,
                        'received_on' => $receivedOn,
                        'source' => AcquisitionSource::Initial,
                        'document_number' => null,
                        'supplier' => null,
                        'note' => self::NOTE,
                        'created_by' => $actorId,
                    ]);
                    $receipt->save();
                    $total = 0;

                    foreach ($items as $item) {
                        $line = $item['line'];
                        $supply = $created[$item['supply_key']] ?? $catalog[$item['supply_key']] ?? null;

                        if ($supply === null) {
                            throw InventoryException::make('supply', 'Barang tidak ditemukan di katalog.');
                        }

                        // Stok awal harus catatan pertama barang ini di gudang ini (§20.4 butir 7).
                        $used = DB::table('inv_stock_movements')
                            ->where('organization_id', $owner->id)
                            ->where('location_id', $warehouse->id)
                            ->where('supply_id', $supply['id'])
                            ->exists();

                        if ($used) {
                            throw InventoryException::make('supply', "{$supply['name']} sudah punya riwayat stok di {$warehouse->name}.");
                        }

                        $this->ledger->apply(
                            $tenantId,
                            $owner->id,
                            $warehouse->id,
                            $supply['id'],
                            StockMovementType::In,
                            $item['quantity'],
                            $receivedOn,
                            $actorId,
                            receiptId: $receipt->id,
                            unitPrice: $item['unit_price'],
                            label: $supply['name'],
                            unit: $supply['unit'],
                        );
                        $total += $item['quantity'];
                    }

                    $this->audit->record(
                        InventoryAuditAction::SUPPLY_RECEIPT_CREATED,
                        InventoryAuditAction::SUBJECT_RECEIPT,
                        $receipt->id,
                        ['nota' => null, 'sumber' => AcquisitionSource::Initial->value, 'baris' => count($items), 'jumlah' => $total, 'gudang' => $warehouse->name],
                        organizationId: $owner->id,
                        tenantId: $tenantId,
                    );
                }

                $this->audit->record(
                    InventoryAuditAction::STOCK_IMPORTED,
                    InventoryAuditAction::SUBJECT_RECEIPT,
                    null,
                    ['tanggal' => $date, 'baris' => count($lines), 'gudang' => count($byWarehouse), 'barang_baru' => count($newSupplies)],
                    organizationId: $owner->id,
                    tenantId: $tenantId,
                );
            });
        } catch (InventoryException $exception) {
            throw new ImportFileException("Baris {$line}: {$exception->getMessage()} Tidak ada yang disimpan; data mungkin berubah sejak pratinjau. Muat ulang halaman lalu coba lagi.");
        }

        return $result;
    }

    /**
     * @param  list<RawRow>  $rows
     * @return array{result: ImportResult, supplies: list<NewSupply>, lines: list<Line>}
     */
    private function check(string $tenantId, Organization $owner, array $rows): array
    {
        $paths = $this->locations->paths($tenantId, $owner->id);
        $roomTypes = DB::table('inv_locations')->where('tenant_id', $tenantId)->whereIn('id', array_column($paths, 'id'))->pluck('room_type', 'id')->all();
        $categories = $this->categories($tenantId);
        $catalog = $this->catalogByName($tenantId);
        $history = $this->history($owner->id);

        $result = ['rows' => [], 'ready' => 0, 'warnings' => 0, 'errors' => 0, 'new_supplies' => 0, 'warehouses' => []];
        /** @var array<string, NewSupply> $newSupplies kunci nama → barang baru */
        $newSupplies = [];
        /** @var array<string, array{category: string, unit: string, line: int}> $newSeen isian barang baru per nama (seluruh baris) */
        $newSeen = [];
        /** @var array<string, int> $pairs "gudang|nama" → baris pertama */
        $pairs = [];
        /** @var array<string, WarehouseSummary> $warehouses */
        $warehouses = [];
        $lines = [];

        foreach ($rows as $row) {
            $text = fn (string $key): ?string => ImportCell::text($row['values'][$key] ?? null);
            $errors = [];
            $notes = [];
            $warehousePath = ImportLocations::normalize((string) ($text(SupplyImportColumns::WAREHOUSE) ?? ''));
            $name = trim((string) preg_replace('/\s+/u', ' ', (string) ($text(SupplyImportColumns::NAME) ?? '')));
            $nameKey = mb_strtolower($name);
            $unitText = $text(SupplyImportColumns::UNIT);
            $unitText = $unitText === null ? null : trim((string) preg_replace('/\s+/u', ' ', $unitText));
            $display = ['line' => $row['line'], 'warehouse' => $warehousePath, 'name' => $name, 'unit' => (string) $unitText, 'quantity' => null];

            // --- gudang ---
            $warehouse = null;

            if ($warehousePath === '') {
                $errors[] = 'gudang wajib diisi.';
            } else {
                $node = $paths[$warehousePath] ?? null;

                if ($node === null) {
                    $errors[] = "Gudang {$warehousePath} tidak ditemukan di lokasi yang boleh menampung barang {$owner->name}.";
                } elseif ($node['level'] !== LocationLevel::Room || ($roomTypes[$node['id']] ?? null) !== RoomType::Warehouse->value) {
                    $errors[] = "{$node['path']} ({$node['name']}) bukan ruangan berjenis Gudang.";
                } elseif (! $node['active']) {
                    $errors[] = "Gudang {$node['path']} ({$node['name']}) nonaktif.";
                } else {
                    $warehouse = $node;
                    $display['warehouse'] = $node['path'];
                }
            }

            // --- jumlah & harga ---
            $quantity = AssetImporter::integer($row['values'][SupplyImportColumns::QUANTITY] ?? null);

            if ($quantity === null) {
                $errors[] = 'jumlah wajib diisi.';
            } elseif (is_string($quantity)) {
                $errors[] = $quantity;
            } elseif ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
                $errors[] = 'Jumlah 1–1.000.000.';
            } else {
                $display['quantity'] = $quantity;
            }

            $price = AssetImporter::integer($row['values'][SupplyImportColumns::UNIT_PRICE] ?? null);

            if (is_string($price)) {
                $errors[] = 'harga_satuan harus angka bulat (Rupiah) dan tidak negatif.';
                $price = null;
            }

            // --- barang ---
            $supply = null;
            $supplyKey = null;

            if ($name === '') {
                $errors[] = 'nama_barang wajib diisi.';
            } elseif (mb_strlen($name) > 100) {
                $errors[] = 'nama_barang paling panjang 100 karakter.';
            } else {
                $supply = $catalog[$nameKey] ?? null;
                $categoryText = $text(SupplyImportColumns::CATEGORY);
                $category = $categoryText === null ? null : ($categories[mb_strtoupper($categoryText)] ?? null);

                if ($supply !== null) {
                    $supplyKey = $supply['id'];
                    $display['name'] = $supply['name'];
                    $display['unit'] = $supply['unit'];

                    if (! $supply['active']) {
                        $errors[] = "{$supply['name']} nonaktif di katalog. Aktifkan dulu di tab Katalog.";
                    }

                    if ($unitText !== null && mb_strtolower($unitText) !== mb_strtolower($supply['unit'])) {
                        $errors[] = "Satuan {$supply['name']} di katalog \"{$supply['unit']}\", bukan \"{$unitText}\". Samakan satuan atau ubah jumlahnya.";
                    }

                    if ($category !== null && $category['id'] !== $supply['category_id']) {
                        $notes[] = "Kategori {$supply['name']} di katalog tetap {$supply['category']}; kategori di file tidak dipakai.";
                    }
                } else {
                    $supplyKey = 'new:'.$nameKey;

                    if ($categoryText === null) {
                        $errors[] = "kategori wajib diisi karena {$name} belum ada di katalog.";
                    } elseif ($category === null) {
                        $errors[] = "Kategori {$categoryText} tidak dikenal.";
                    } elseif ($category['kind'] !== CategoryKind::Consumable->value) {
                        $errors[] = "{$category['name']} kategori aset tetap. Pilih kategori habis pakai.";
                    } elseif (! $category['active']) {
                        $errors[] = "Kategori {$category['name']} nonaktif.";
                    }

                    if ($unitText === null) {
                        $errors[] = "satuan wajib diisi karena {$name} belum ada di katalog.";
                    } elseif (mb_strlen($unitText) > 20) {
                        $errors[] = 'satuan paling panjang 20 karakter.';
                    }

                    if ($category !== null && $unitText !== null) {
                        $seen = $newSeen[$nameKey] ?? null;

                        if ($seen === null) {
                            $newSeen[$nameKey] = ['category' => $category['id'], 'unit' => mb_strtolower($unitText), 'line' => $row['line']];
                        } elseif ($seen['category'] !== $category['id'] || $seen['unit'] !== mb_strtolower($unitText)) {
                            $errors[] = "{$name} ditulis dengan kategori/satuan berbeda di baris {$seen['line']}. Samakan.";
                        }
                    }

                    $notes[] = "{$name} belum ada di katalog; akan dibuat.";
                }
            }

            // --- pasangan gudang × barang ---
            if ($warehouse !== null && $supplyKey !== null) {
                $pairKey = $warehouse['id'].'|'.$nameKey;

                if (isset($pairs[$pairKey])) {
                    $errors[] = "{$display['name']} di gudang {$warehouse['path']} sudah ada di baris {$pairs[$pairKey]}.";
                } else {
                    $pairs[$pairKey] = $row['line'];
                }

                if ($supply !== null && isset($history[$warehouse['id'].'|'.$supply['id']])) {
                    $balance = $history[$warehouse['id'].'|'.$supply['id']];
                    $errors[] = $balance > 0
                        ? "{$supply['name']} sudah bersaldo {$balance} {$supply['unit']} di gudang ini. Penyesuaian stok yang sudah ada lewat Hitung stok."
                        : "{$supply['name']} sudah pernah punya riwayat stok di gudang ini. Stok awal hanya untuk barang yang belum pernah tercatat; pakai Terima barang atau Hitung stok.";
                }
            }

            if ($errors !== []) {
                $this->push($result, $display, 'error', $errors);

                continue;
            }

            /** @var array{id: string, path: string, name: string} $warehouse */
            /** @var string $supplyKey */
            /** @var int $quantity */
            if ($supply === null && ! isset($newSupplies[$nameKey])) {
                $newSupplies[$nameKey] = ['key' => $supplyKey, 'category_id' => $newSeen[$nameKey]['category'], 'name' => $name, 'unit' => (string) $unitText];
            }

            $lines[] = ['warehouse_id' => $warehouse['id'], 'supply_key' => $supplyKey, 'quantity' => $quantity, 'unit_price' => $price, 'line' => $row['line']];
            $warehouses[$warehouse['id']] ??= ['path' => $warehouse['path'], 'name' => $warehouse['name'], 'lines' => 0, 'quantity' => 0];
            $warehouses[$warehouse['id']]['lines']++;
            $warehouses[$warehouse['id']]['quantity'] += $quantity;

            $this->push($result, $display, $notes !== [] ? 'warning' : 'ready', $notes);
        }

        $result['new_supplies'] = count($newSupplies);
        $result['warehouses'] = array_values($warehouses);

        return ['result' => $result, 'supplies' => array_values($newSupplies), 'lines' => $lines];
    }

    /**
     * @param  ImportResult  $result
     * @param  array{line: int, warehouse: string, name: string, unit: string, quantity: int|null}  $display
     * @param  'ready'|'warning'|'error'  $status
     * @param  list<string>  $notes
     */
    private function push(array &$result, array $display, string $status, array $notes): void
    {
        $result['rows'][] = $display + ['status' => $status, 'notes' => $notes];
        $result[match ($status) {
            'error' => 'errors',
            'warning' => 'warnings',
            'ready' => 'ready',
        }]++;
    }

    /**
     * @return array<string, array{id: string, name: string, kind: string, active: bool}>
     */
    private function categories(string $tenantId): array
    {
        $categories = [];

        foreach (DB::table('inv_categories')->where('tenant_id', $tenantId)->get(['id', 'code', 'name', 'kind', 'is_active']) as $row) {
            $categories[mb_strtoupper((string) $row->code)] = ['id' => (string) $row->id, 'name' => (string) $row->name, 'kind' => (string) $row->kind, 'active' => (bool) $row->is_active];
        }

        return $categories;
    }

    /**
     * Katalog per nama (huruf kecil).
     *
     * @return array<string, array{id: string, name: string, unit: string, category_id: string, category: string, active: bool}>
     */
    private function catalogByName(string $tenantId): array
    {
        $catalog = [];

        foreach (DB::table('inv_supplies as s')
            ->join('inv_categories as c', 'c.id', '=', 's.category_id')
            ->where('s.tenant_id', $tenantId)
            ->get(['s.id', 's.name', 's.unit', 's.category_id', 'c.name as category', 's.is_active']) as $row) {
            $catalog[mb_strtolower((string) $row->name)] = [
                'id' => (string) $row->id,
                'name' => (string) $row->name,
                'unit' => (string) $row->unit,
                'category_id' => (string) $row->category_id,
                'category' => (string) $row->category,
                'active' => (bool) $row->is_active,
            ];
        }

        return $catalog;
    }

    /**
     * @return array<string, array{id: string, name: string, unit: string}>
     */
    private function catalogById(string $tenantId): array
    {
        $catalog = [];

        foreach ($this->catalogByName($tenantId) as $supply) {
            $catalog[$supply['id']] = ['id' => $supply['id'], 'name' => $supply['name'], 'unit' => $supply['unit']];
        }

        return $catalog;
    }

    /**
     * Pasangan gudang × barang yang sudah punya riwayat di lembaga ini → saldo sekarang (0 bila sudah habis).
     *
     * @return array<string, int>
     */
    private function history(string $organizationId): array
    {
        $history = [];

        foreach (DB::table('inv_stock_movements')->where('organization_id', $organizationId)->distinct()->get(['location_id', 'supply_id']) as $row) {
            $history[$row->location_id.'|'.$row->supply_id] = 0;
        }

        foreach (DB::table('inv_stock_balances')->where('organization_id', $organizationId)->get(['location_id', 'supply_id', 'quantity']) as $row) {
            $history[$row->location_id.'|'.$row->supply_id] = (int) $row->quantity;
        }

        return $history;
    }
}
