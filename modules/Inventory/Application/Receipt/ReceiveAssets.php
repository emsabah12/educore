<?php

namespace Modules\Inventory\Application\Receipt;

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Asset\AssetCodes;
use Modules\Inventory\Application\Asset\AssetHistory;
use Modules\Inventory\Application\Asset\AssetPlacement;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Domain\Asset\AcquisitionSource;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetCondition;
use Modules\Inventory\Domain\Asset\AssetEventType;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Asset\AssetTracking;
use Modules\Inventory\Domain\Asset\Receipt;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Category\CategoryKind;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Location\Location;
use Throwable;

/**
 * Penerimaan barang (PRD-013 §6.2, IV-2a): satu nota, 1–50 baris, maks. 200 barang. Per unit dengan jumlah N
 * membuat N barang berkode sendiri; kolektif membuat 1 barang berjumlah N (OD-IV-02). Semua tersimpan atau tidak
 * sama sekali. Isian dibaca dari array mentah (form) dan diperiksa di sini; kesalahan menyebut isian
 * (`lines.2.quantity`) agar tampil di baris yang tepat.
 */
final class ReceiveAssets
{
    public const MAX_LINES = 50;

    public const MAX_ASSETS = 200;

    public const MAX_COLLECTIVE = 100000;

    public const BACKDATE_DAYS = 365;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AssetCodes $codes,
        private readonly AssetHistory $history,
        private readonly AssetPlacement $placement,
        private readonly ReceiptFileStore $files,
    ) {}

    /**
     * @param  array<string, mixed>  $data  isian dokumen (received_on, source, document_number, supplier, note, organization_id, location_id)
     * @param  list<mixed>  $lines
     *
     * @throws InventoryException
     */
    public function handle(string $tenantId, array $data, array $lines, ?UploadedFile $file, string $actorId): Receipt
    {
        $receivedOn = self::date($data['received_on'] ?? null);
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
                $room = Location::query()->withoutGlobalScope('tenant')
                    ->where('tenant_id', $tenantId)
                    ->whereKey(self::text($data['location_id'] ?? null) ?? '')
                    ->sharedLock()
                    ->first();

                if (! $room instanceof Location) {
                    throw InventoryException::make('location_id', 'Pilih ruangan tempat barang diterima.');
                }

                $this->placement->assertCanHost($room, $owner->id, 'location_id');

                $receipt = new Receipt;
                $receipt->fill([
                    'tenant_id' => $tenantId,
                    'organization_id' => $owner->id,
                    'location_id' => $room->id,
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

                foreach ($parsed as $line) {
                    $count = $line['tracking'] === AssetTracking::Unit ? $line['quantity'] : 1;
                    $codes = $this->codes->reserve($tenantId, $owner->code, $line['category']->code, $receivedOn->year, $count);

                    foreach ($codes as $index => $code) {
                        $asset = new Asset;
                        $asset->fill([
                            'tenant_id' => $tenantId,
                            'organization_id' => $owner->id,
                            'category_id' => $line['category']->id,
                            'location_id' => $room->id,
                            'receipt_id' => $receipt->id,
                            'code' => $code,
                            'name' => $line['name'],
                            'brand_model' => $line['brand_model'],
                            'serial_number' => $line['tracking'] === AssetTracking::Unit ? ($line['serials'][$index] ?? null) : null,
                            'specification' => $line['specification'],
                            'tracking' => $line['tracking'],
                            'qty_good' => $line['qty']['good'],
                            'qty_minor' => $line['qty']['minor'],
                            'qty_major' => $line['qty']['major'],
                            'status' => AssetStatus::Active,
                            'acquisition_source' => $source,
                            'acquired_on' => $receivedOn,
                            'unit_value' => $line['unit_value'],
                            'document_number' => $documentNumber,
                        ]);
                        $asset->save();

                        $this->history->record($tenantId, $asset->id, AssetEventType::Received, $receivedOn, [
                            'nota' => $documentNumber,
                            'ruangan' => $room->name,
                        ], $actorId);
                        $total++;
                    }
                }

                $this->audit->record(
                    InventoryAuditAction::RECEIPT_CREATED,
                    InventoryAuditAction::SUBJECT_RECEIPT,
                    $receipt->id,
                    ['nota' => $documentNumber, 'sumber' => $source->value, 'barang' => $total, 'baris' => count($parsed)],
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
     * @param  array<mixed>  $lines  baris mentah dari form
     * @return list<array{category: Category, name: string, brand_model: string|null, specification: string|null, tracking: AssetTracking, quantity: int, unit_value: int|null, serials: list<string|null>, qty: array{good: int, minor: int, major: int}}>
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

        $categoryIds = [];

        foreach ($lines as $line) {
            if (is_array($line) && is_string($line['category_id'] ?? null)) {
                $categoryIds[] = $line['category_id'];
            }
        }

        $categories = Category::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->whereIn('id', array_values(array_filter($categoryIds, fn (string $id): bool => preg_match('/^[0-9a-f-]{36}$/i', $id) === 1)))
            ->get()
            ->keyBy('id');
        $parsed = [];
        $totalAssets = 0;

        foreach (array_values($lines) as $index => $line) {
            $field = "lines.{$index}";

            if (! is_array($line)) {
                throw InventoryException::make($field.'.name', 'Baris barang tidak lengkap.');
            }

            $category = $categories->get(self::text($line['category_id'] ?? null) ?? '');

            if (! $category instanceof Category) {
                throw InventoryException::make("{$field}.category_id", 'Pilih kategori.');
            }

            if ($category->kind !== CategoryKind::Asset) {
                throw InventoryException::make("{$field}.category_id", "{$category->name} kategori habis pakai. Penerimaan habis pakai menyusul (IV-4).");
            }

            if (! $category->is_active) {
                throw InventoryException::make("{$field}.category_id", "Kategori {$category->name} nonaktif.");
            }

            $name = self::limited($line['name'] ?? null, 150, "{$field}.name", 'Nama barang');

            if ($name === null) {
                throw InventoryException::make("{$field}.name", 'Nama barang wajib diisi.');
            }

            $tracking = AssetTracking::tryFrom(self::text($line['tracking'] ?? null) ?? '') ?? AssetTracking::Unit;
            $quantity = self::integer($line['quantity'] ?? null, "{$field}.quantity", 'Jumlah');
            $max = $tracking === AssetTracking::Unit ? self::MAX_ASSETS : self::MAX_COLLECTIVE;

            if ($quantity < ($tracking === AssetTracking::Unit ? 1 : 2) || $quantity > $max) {
                throw InventoryException::make("{$field}.quantity", $tracking === AssetTracking::Unit
                    ? 'Jumlah barang per unit 1–'.self::MAX_ASSETS.'.'
                    : 'Barang kolektif minimal 2 buah.');
            }

            $value = self::text($line['unit_value'] ?? null);
            $unitValue = $value === null ? null : self::integer($value, "{$field}.unit_value", 'Nilai satuan');

            if ($unitValue !== null && $unitValue > 999_999_999_999) {
                throw InventoryException::make("{$field}.unit_value", 'Nilai satuan terlalu besar.');
            }

            $parsed[] = [
                'category' => $category,
                'name' => $name,
                'brand_model' => self::limited($line['brand_model'] ?? null, 100, "{$field}.brand_model", 'Merek/tipe'),
                'specification' => self::limited($line['specification'] ?? null, 1000, "{$field}.specification", 'Spesifikasi'),
                'tracking' => $tracking,
                'quantity' => $quantity,
                'unit_value' => $unitValue,
                'serials' => $tracking === AssetTracking::Unit ? self::serials($line['serials'] ?? [], $quantity, $field) : [],
                'qty' => self::conditions($line, $tracking, $quantity, $field),
            ];

            $totalAssets += $tracking === AssetTracking::Unit ? $quantity : 1;
        }

        if ($totalAssets > self::MAX_ASSETS) {
            throw InventoryException::make('lines', 'Satu penerimaan paling banyak membuat '.self::MAX_ASSETS." barang (sekarang {$totalAssets}). Pecah menjadi beberapa penerimaan.");
        }

        return $parsed;
    }

    /**
     * Kondisi awal. Per unit: satu kondisi untuk semua unit di baris itu. Kolektif: jumlah rusak ringan & berat;
     * sisanya Baik.
     *
     * @param  array<mixed>  $line
     * @return array{good: int, minor: int, major: int}
     *
     * @throws InventoryException
     */
    private static function conditions(array $line, AssetTracking $tracking, int $quantity, string $field): array
    {
        if ($tracking === AssetTracking::Unit) {
            $condition = AssetCondition::tryFrom(self::text($line['condition'] ?? null) ?? '') ?? AssetCondition::Good;

            return [
                'good' => $condition === AssetCondition::Good ? 1 : 0,
                'minor' => $condition === AssetCondition::Minor ? 1 : 0,
                'major' => $condition === AssetCondition::Major ? 1 : 0,
            ];
        }

        $minor = self::text($line['qty_minor'] ?? null) === null ? 0 : self::integer($line['qty_minor'], "{$field}.qty_minor", 'Jumlah rusak ringan');
        $major = self::text($line['qty_major'] ?? null) === null ? 0 : self::integer($line['qty_major'], "{$field}.qty_major", 'Jumlah rusak berat');

        if ($minor + $major > $quantity) {
            throw InventoryException::make("{$field}.qty_minor", 'Jumlah rusak tidak boleh melebihi jumlah barang.');
        }

        return ['good' => $quantity - $minor - $major, 'minor' => $minor, 'major' => $major];
    }

    /**
     * @return list<string|null>
     *
     * @throws InventoryException
     */
    private static function serials(mixed $value, int $quantity, string $field): array
    {
        $values = is_array($value) ? array_values($value) : [];
        $serials = [];
        $seen = [];

        for ($index = 0; $index < $quantity; $index++) {
            $serial = self::limited($values[$index] ?? null, 100, "{$field}.serials", 'Nomor seri');

            if ($serial !== null) {
                $key = mb_strtolower($serial);

                if (isset($seen[$key])) {
                    throw InventoryException::make("{$field}.serials", "Nomor seri {$serial} tertulis dua kali.");
                }

                $seen[$key] = true;
            }

            $serials[] = $serial;
        }

        return $serials;
    }

    /**
     * @throws InventoryException
     */
    private function owner(string $tenantId, ?string $organizationId): Organization
    {
        $owner = $organizationId === null ? null : Organization::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->whereKey($organizationId)
            ->where('status', OrganizationStatus::Active->value)
            ->first();

        if (! $owner instanceof Organization) {
            throw InventoryException::make('organization_id', 'Pilih lembaga pemilik barang.');
        }

        return $owner;
    }

    /**
     * @throws InventoryException
     */
    private static function date(mixed $value): CarbonImmutable
    {
        $text = self::text($value);

        if ($text === null) {
            throw InventoryException::make('received_on', 'Isi tanggal masuk.');
        }

        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $text) : null;

        if (! $date instanceof CarbonImmutable || $date->format('Y-m-d') !== $text) {
            throw InventoryException::make('received_on', 'Format tanggal tidak dikenali.');
        }

        $today = CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today();

        if ($date->gt($today)) {
            throw InventoryException::make('received_on', 'Tanggal masuk tidak boleh di masa depan.');
        }

        if ($date->lt($today->subDays(self::BACKDATE_DAYS))) {
            throw InventoryException::make('received_on', 'Tanggal masuk paling jauh 1 tahun lalu. Barang yang lebih lama dimasukkan lewat impor aset lama.');
        }

        return $date;
    }

    /**
     * @throws InventoryException
     */
    private static function integer(mixed $value, string $field, string $label): int
    {
        $text = is_int($value) ? (string) $value : str_replace(['.', ' '], '', (string) self::text($value));

        if ($text === '' || preg_match('/^\d{1,13}$/', $text) !== 1) {
            throw InventoryException::make($field, "{$label} harus berupa angka bulat.");
        }

        return (int) $text;
    }

    /**
     * @throws InventoryException
     */
    private static function limited(mixed $value, int $max, string $field, string $label): ?string
    {
        $text = self::text($value);

        if ($text !== null && mb_strlen($text) > $max) {
            throw InventoryException::make($field, "{$label} paling panjang {$max} karakter.");
        }

        return $text;
    }

    private static function text(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $text = trim((string) preg_replace('/[ \t]+/u', ' ', (string) $value));

        return $text === '' ? null : $text;
    }
}
