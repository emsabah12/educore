<?php

namespace Modules\Inventory\Application\Receipt;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Inventory\Application\Asset\AssetPlacement;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Stock\StockLedger;
use Modules\Inventory\Domain\Asset\AcquisitionSource;
use Modules\Inventory\Domain\Asset\Receipt;
use Modules\Inventory\Domain\Asset\ReceiptKind;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Location\Location;
use Modules\Inventory\Domain\Location\RoomType;
use Modules\Inventory\Domain\Stock\StockMovementType;
use Modules\Inventory\Domain\Stock\Supply;
use Throwable;

/**
 * Penerimaan barang habis pakai (PRD-013 §8.3, IV-4a, OD-IV-17): isian dokumen sama dengan penerimaan aset
 * (§6.2), tujuannya **gudang** (ruangan berjenis Gudang yang boleh menampung barang lembaga itu, OD-IV-22).
 * Baris (1–50): barang katalog aktif, jumlah 1–1.000.000, harga satuan opsional sebagai catatan (OD-IV-24); barang
 * yang sama tidak boleh dua kali. Semua tersimpan atau tidak sama sekali; stok bertambah lewat StockLedger.
 */
final class ReceiveSupplies
{
    use ParsesReceiptInput;

    public const MAX_LINES = 50;

    public const MAX_QUANTITY = 1_000_000;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AssetPlacement $placement,
        private readonly ReceiptFileStore $files,
        private readonly StockLedger $ledger,
    ) {}

    /**
     * @param  array<string, mixed>  $data  isian dokumen (received_on, source, document_number, supplier, note, organization_id, location_id)
     * @param  array<mixed>  $lines
     *
     * @throws InventoryException
     */
    public function handle(string $tenantId, array $data, array $lines, ?UploadedFile $file, string $actorId): Receipt
    {
        $receivedOn = self::date($data['received_on'] ?? null, '');
        $source = AcquisitionSource::tryFrom(self::text($data['source'] ?? null) ?? '');

        if ($source === null || $source === AcquisitionSource::Initial) {
            throw InventoryException::make('source', 'Pilih sumber perolehan.');
        }

        $documentNumber = self::limited($data['document_number'] ?? null, 60, 'document_number', 'Nomor nota/dokumen');

        if ($source === AcquisitionSource::Purchase && $documentNumber === null) {
            throw InventoryException::make('document_number', 'Nomor nota wajib diisi untuk pembelian.');
        }

        $supplier = self::limited($data['supplier'] ?? null, 150, 'supplier', 'Pemasok/pemberi');
        $note = self::limited($data['note'] ?? null, 300, 'note', 'Catatan');
        $owner = $this->owner($tenantId, self::text($data['organization_id'] ?? null));
        $parsed = $this->lines($tenantId, $lines);
        $stored = $file === null ? null : $this->files->store($tenantId, $file, 'file');

        try {
            return DB::transaction(function () use ($tenantId, $data, $receivedOn, $source, $documentNumber, $supplier, $note, $owner, $parsed, $stored, $actorId): Receipt {
                $warehouse = $this->warehouse($tenantId, self::text($data['location_id'] ?? null), $owner->id);

                $receipt = new Receipt;
                $receipt->fill([
                    'tenant_id' => $tenantId,
                    'organization_id' => $owner->id,
                    'location_id' => $warehouse->id,
                    'kind' => ReceiptKind::Supply,
                    'received_on' => $receivedOn,
                    'source' => $source,
                    'document_number' => $documentNumber,
                    'supplier' => $supplier,
                    'note' => $note,
                    'file_path' => $stored['path'] ?? null,
                    'file_name' => $stored['name'] ?? null,
                    'created_by' => $actorId,
                ]);
                $receipt->save();

                $total = 0;

                foreach ($parsed as $index => $line) {
                    $this->ledger->apply(
                        $tenantId,
                        $owner->id,
                        $warehouse->id,
                        $line['supply']->id,
                        StockMovementType::In,
                        $line['quantity'],
                        $receivedOn,
                        $actorId,
                        receiptId: $receipt->id,
                        unitPrice: $line['unit_price'],
                        field: "lines.{$index}.quantity",
                        label: $line['supply']->name,
                        unit: $line['supply']->unit,
                    );
                    $total += $line['quantity'];
                }

                $this->audit->record(
                    InventoryAuditAction::SUPPLY_RECEIPT_CREATED,
                    InventoryAuditAction::SUBJECT_RECEIPT,
                    $receipt->id,
                    ['nota' => $documentNumber, 'sumber' => $source->value, 'baris' => count($parsed), 'jumlah' => $total, 'gudang' => $warehouse->name],
                    organizationId: $owner->id,
                    tenantId: $tenantId,
                );

                return $receipt;
            });
        } catch (Throwable $exception) {
            if ($stored !== null) {
                $this->files->delete($stored['path']);
            }

            throw $exception;
        }
    }

    /**
     * Gudang: ruangan aktif berjenis Gudang yang boleh menampung barang lembaga pemilik (OD-IV-22).
     *
     * @throws InventoryException
     */
    private function warehouse(string $tenantId, ?string $locationId, string $ownerId): Location
    {
        $warehouse = $locationId !== null && Str::isUuid($locationId)
            ? Location::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereKey($locationId)->sharedLock()->first()
            : null;

        if (! $warehouse instanceof Location) {
            throw InventoryException::make('location_id', 'Pilih gudang tempat barang diterima.');
        }

        $this->placement->assertCanHost($warehouse, $ownerId, 'location_id');

        if ($warehouse->room_type !== RoomType::Warehouse) {
            throw InventoryException::make('location_id', "{$warehouse->name} bukan gudang. Barang habis pakai disimpan di ruangan berjenis Gudang.");
        }

        return $warehouse;
    }

    /**
     * @param  array<mixed>  $lines
     * @return array<int, array{supply: Supply, quantity: int, unit_price: int|null}>
     *
     * @throws InventoryException
     */
    private function lines(string $tenantId, array $lines): array
    {
        if ($lines === []) {
            throw InventoryException::make('lines', 'Tambahkan minimal satu baris barang.');
        }

        if (count($lines) > self::MAX_LINES) {
            throw InventoryException::make('lines', 'Paling banyak '.self::MAX_LINES.' baris per penerimaan.');
        }

        $ids = [];

        foreach ($lines as $line) {
            if (is_array($line) && is_string($line['supply_id'] ?? null) && Str::isUuid($line['supply_id'])) {
                $ids[] = $line['supply_id'];
            }
        }

        $supplies = Supply::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereIn('id', $ids)->get()->keyBy('id');
        $parsed = [];
        $seen = [];

        foreach (array_values($lines) as $index => $line) {
            $line = is_array($line) ? $line : [];
            $supply = $supplies->get(self::text($line['supply_id'] ?? null) ?? '');

            if (! $supply instanceof Supply) {
                throw InventoryException::make("lines.{$index}.supply_id", 'Pilih barang dari katalog.');
            }

            if (! $supply->is_active) {
                throw InventoryException::make("lines.{$index}.supply_id", "{$supply->name} nonaktif di katalog.");
            }

            if (isset($seen[$supply->id])) {
                throw InventoryException::make("lines.{$index}.supply_id", "{$supply->name} sudah ada di baris ".($seen[$supply->id] + 1).'. Gabungkan jumlahnya.');
            }

            $seen[$supply->id] = $index;
            $quantity = self::integer($line['quantity'] ?? null, "lines.{$index}.quantity", 'Jumlah');

            if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
                throw InventoryException::make("lines.{$index}.quantity", 'Jumlah 1–'.number_format(self::MAX_QUANTITY, 0, ',', '.').'.');
            }

            $price = self::text($line['unit_price'] ?? null) === null ? null : self::integer($line['unit_price'], "lines.{$index}.unit_price", 'Harga satuan');

            $parsed[$index] = ['supply' => $supply, 'quantity' => $quantity, 'unit_price' => $price];
        }

        return $parsed;
    }
}
