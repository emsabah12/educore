<?php

namespace Modules\Inventory\Application\Import;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Support\BusinessClock;
use Modules\Core\Support\Import\ImportCell;
use Modules\Inventory\Application\Asset\AssetCodes;
use Modules\Inventory\Application\Asset\AssetHistory;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Domain\Asset\AcquisitionSource;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetEventType;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Asset\AssetTracking;
use Modules\Inventory\Domain\Category\Category;
use Modules\Inventory\Domain\Category\CategoryKind;
use Modules\Inventory\Domain\Location\LocationLevel;

/**
 * Impor aset lama (PRD-013 §6.6, OD-IV-16). Setiap baris diperiksa dengan aturan yang sama dengan form penerimaan
 * (kategori aktif berjenis aset, ruangan aktif yang boleh menampung barang lembaga itu, jumlah & kondisi), ditambah
 * nomor seri ganda di dalam file. Pratinjau tidak menulis apa pun. Simpan memeriksa ulang lalu menyimpan semua baris
 * dalam satu transaksi, hanya bila tidak ada baris salah (semua atau tidak). Kode aset dibuat sistem saat simpan;
 * setiap barang mendapat kejadian **Diimpor** (tanpa penerimaan).
 *
 * @phpstan-type RawRow array{line: int, values: array<string, bool|DateTimeImmutable|float|int|string|null>}
 * @phpstan-type ResultRow array{line: int, name: string, category: string, tracking: string, quantity: int|null, assets: int, location: string, date: string|null, error: string|null}
 * @phpstan-type ImportResult array{rows: list<ResultRow>, ready: int, errors: int, assets: int}
 * @phpstan-type ParsedRow array{category: Category, name: string, brand: string|null, serial: string|null, specification: string|null, size: string|null, material: string|null, fund_source_id: string|null, tracking: AssetTracking, quantity: int, conditions: array{good: int, minor: int, major: int}, location_id: string, location_name: string, date: CarbonImmutable, source: AcquisitionSource, value: int|null, document: string|null, note: string|null}
 */
final class AssetImporter
{
    /** Batas barang per baris Unit (sama dengan form penerimaan). */
    public const MAX_UNITS_PER_ROW = 200;

    /** Batas barang yang dibuat satu file [ASUMSI IV-2c]. */
    public const MAX_ASSETS = 2000;

    public const MAX_COLLECTIVE = 100000;

    private const EARLIEST_DATE = '1950-01-01';

    public function __construct(
        private readonly ImportLocations $locations,
        private readonly AssetCodes $codes,
        private readonly AssetHistory $history,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<RawRow>  $rows
     * @return ImportResult
     */
    public function preview(string $tenantId, Organization $owner, array $rows): array
    {
        return $this->check($tenantId, $owner, $rows)['result'];
    }

    /**
     * Simpan semua baris; bila ada baris salah, tidak ada yang disimpan dan hasil pemeriksaan dikembalikan.
     *
     * @param  list<RawRow>  $rows
     * @return ImportResult
     */
    public function save(string $tenantId, Organization $owner, array $rows, string $actorId): array
    {
        ['result' => $result, 'parsed' => $parsed] = $this->check($tenantId, $owner, $rows);

        if ($result['errors'] > 0 || $parsed === []) {
            return $result;
        }

        DB::transaction(function () use ($tenantId, $owner, $parsed, $result, $actorId): void {
            foreach ($parsed as $row) {
                $this->store($tenantId, $owner, $row, $actorId);
            }

            $this->audit->record(
                InventoryAuditAction::ASSETS_IMPORTED,
                InventoryAuditAction::SUBJECT_ASSET,
                null,
                ['baris' => $result['ready'], 'barang' => $result['assets']],
                organizationId: $owner->id,
                tenantId: $tenantId,
            );
        });

        return $result;
    }

    /**
     * @param  list<RawRow>  $rows
     * @return array{result: ImportResult, parsed: list<ParsedRow>}
     */
    private function check(string $tenantId, Organization $owner, array $rows): array
    {
        $categories = Category::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->get()
            ->keyBy(fn (Category $category): string => mb_strtoupper($category->code));
        $paths = $this->locations->paths($tenantId, $owner->id);
        $today = CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today();
        // IV-17a §21.2: sumber dana aktif dicocokkan lewat kode atau nama (huruf besar/kecil tidak dibedakan).
        $fundSources = [];

        foreach (DB::table('inv_fund_sources')->where('tenant_id', $tenantId)->where('is_active', true)->get(['id', 'code', 'name']) as $fund) {
            $fundSources[mb_strtolower((string) $fund->code)] = (string) $fund->id;
            $fundSources[mb_strtolower((string) $fund->name)] = (string) $fund->id;
        }

        $result = ['rows' => [], 'ready' => 0, 'errors' => 0, 'assets' => 0];
        $parsed = [];
        $serials = [];

        foreach ($rows as $row) {
            $value = fn (string $key): ?string => ImportCell::text($row['values'][$key] ?? null);
            $display = [
                'line' => $row['line'],
                'name' => (string) $value(AssetImportColumns::NAME),
                'category' => mb_strtoupper((string) $value(AssetImportColumns::CATEGORY)),
                'tracking' => (string) $value(AssetImportColumns::TRACKING),
                'quantity' => null,
                'assets' => 0,
                'location' => ImportLocations::normalize((string) $value(AssetImportColumns::LOCATION)),
                'date' => null,
            ];

            $line = $this->parse($row['values'], $categories, $paths, $today, $fundSources);

            if (is_string($line)) {
                $result['rows'][] = $display + ['error' => $line];
                $result['errors']++;

                continue;
            }

            // Nomor seri ganda di dalam file yang sama.
            if ($line['serial'] !== null) {
                $key = mb_strtolower($line['serial']);

                if (isset($serials[$key])) {
                    $result['rows'][] = $display + ['error' => "Nomor seri {$line['serial']} sama dengan baris {$serials[$key]}."];
                    $result['errors']++;

                    continue;
                }

                $serials[$key] = $row['line'];
            }

            $assets = $line['tracking'] === AssetTracking::Unit ? $line['quantity'] : 1;
            $result['rows'][] = array_merge($display, [
                'tracking' => $line['tracking']->label(),
                'quantity' => $line['quantity'],
                'assets' => $assets,
                'date' => $line['date']->toDateString(),
                'error' => null,
            ]);
            $result['ready']++;
            $result['assets'] += $assets;
            $parsed[] = $line;
        }

        if ($result['assets'] > self::MAX_ASSETS) {
            // Batas seluruh file: tandai sebagai salah agar Simpan tidak aktif.
            $result['errors']++;
            $result['rows'][] = [
                'line' => 0, 'name' => 'Seluruh file', 'category' => '', 'tracking' => '', 'quantity' => null, 'assets' => 0, 'location' => '', 'date' => null,
                'error' => 'File ini membuat '.$result['assets'].' barang; paling banyak '.self::MAX_ASSETS.' per impor. Pecah menjadi beberapa file.',
            ];
        }

        return ['result' => $result, 'parsed' => $parsed];
    }

    /**
     * Satu baris → data siap simpan, atau pesan salah pertama.
     *
     * @param  array<string, bool|DateTimeImmutable|float|int|string|null>  $values
     * @param  Collection<string, Category>  $categories
     * @param  array<string, array{id: string, path: string, name: string, level: LocationLevel, active: bool, organization: string}>  $paths
     * @param  array<string, string>  $fundSources  kode/nama (huruf kecil) → id sumber dana aktif
     * @return ParsedRow|string
     */
    private function parse(array $values, $categories, array $paths, CarbonImmutable $today, array $fundSources = []): array|string
    {
        $raw = fn (string $key): bool|DateTimeImmutable|float|int|string|null => $values[$key] ?? null;
        $text = fn (string $key): ?string => ImportCell::text($raw($key));

        $code = mb_strtoupper((string) $text(AssetImportColumns::CATEGORY));
        $category = $code === '' ? null : $categories->get($code);

        if ($code === '') {
            return 'Kategori wajib diisi.';
        }

        if (! $category instanceof Category) {
            return "Kode kategori {$code} tidak dikenal.";
        }

        if ($category->kind !== CategoryKind::Asset) {
            return "{$category->name} kategori habis pakai. Impor hanya untuk aset tetap.";
        }

        if (! $category->is_active) {
            return "Kategori {$category->name} nonaktif.";
        }

        $name = $text(AssetImportColumns::NAME);

        if ($name === null) {
            return 'Nama barang wajib diisi.';
        }

        foreach ([
            [$name, 150, 'Nama barang'],
            [$text(AssetImportColumns::BRAND), 100, 'Merek/tipe'],
            [$text(AssetImportColumns::SPECIFICATION), 1000, 'Spesifikasi'],
            [$text(AssetImportColumns::SIZE), 50, 'Ukuran'],
            [$text(AssetImportColumns::MATERIAL), 50, 'Bahan'],
            [$text(AssetImportColumns::DOCUMENT), 60, 'Nomor dokumen'],
            [$text(AssetImportColumns::NOTE), 300, 'Catatan'],
        ] as [$field, $max, $label]) {
            if ($field !== null && mb_strlen($field) > $max) {
                return "{$label} paling banyak {$max} karakter.";
            }
        }

        $tracking = match (mb_strtolower((string) $text(AssetImportColumns::TRACKING))) {
            'unit', 'per unit' => AssetTracking::Unit,
            'kolektif' => AssetTracking::Collective,
            default => null,
        };

        if ($tracking === null) {
            return 'Kolom dicatat harus Unit atau Kolektif.';
        }

        $quantity = self::integer($raw(AssetImportColumns::QUANTITY));

        if (! is_int($quantity)) {
            return $quantity ?? 'Jumlah wajib diisi.';
        }

        if ($tracking === AssetTracking::Unit && ($quantity < 1 || $quantity > self::MAX_UNITS_PER_ROW)) {
            return 'Jumlah barang Unit per baris 1–'.self::MAX_UNITS_PER_ROW.'.';
        }

        if ($tracking === AssetTracking::Collective && ($quantity < 2 || $quantity > self::MAX_COLLECTIVE)) {
            return 'Barang kolektif minimal 2 buah.';
        }

        $serialRaw = $raw(AssetImportColumns::SERIAL);

        if (ImportCell::isNumber($serialRaw)) {
            return 'Nomor seri tersimpan sebagai angka di Excel (angka panjang bisa rusak). Ubah kolom nomor_seri menjadi Teks lalu ketik ulang.';
        }

        $serial = $text(AssetImportColumns::SERIAL);

        if ($serial !== null && mb_strlen($serial) > 100) {
            return 'Nomor seri paling banyak 100 karakter.';
        }

        if ($serial !== null && ($tracking !== AssetTracking::Unit || $quantity !== 1)) {
            return 'Nomor seri hanya untuk barang Unit dengan jumlah 1.';
        }

        $conditions = self::conditions($raw(AssetImportColumns::GOOD), $raw(AssetImportColumns::MINOR), $raw(AssetImportColumns::MAJOR), $quantity);

        if (is_string($conditions)) {
            return $conditions;
        }

        $path = ImportLocations::normalize((string) $text(AssetImportColumns::LOCATION));
        $location = $path === '' ? null : ($paths[$path] ?? null);

        if ($path === '') {
            return 'Lokasi wajib diisi.';
        }

        if ($location === null) {
            return "Lokasi {$path} tidak dikenal di pohon lokasi lembaga ini (atau induknya).";
        }

        if ($location['level'] !== LocationLevel::Room) {
            return "{$location['path']} adalah {$location['level']->label()}; barang hanya bisa ditempatkan di ruangan.";
        }

        if (! $location['active']) {
            return "{$location['name']} nonaktif. Pilih ruangan lain.";
        }

        $dateRaw = ImportCell::date($raw(AssetImportColumns::DATE));

        if ($dateRaw === false) {
            return 'Tanggal masuk tidak dikenali. Pakai YYYY-MM-DD.';
        }

        $date = $dateRaw === null ? $today : (CarbonImmutable::createFromFormat('!Y-m-d', $dateRaw) ?: $today);

        if ($date->gt($today)) {
            return 'Tanggal masuk tidak boleh di masa depan.';
        }

        if ($date->toDateString() < self::EARLIEST_DATE) {
            return 'Tanggal masuk paling awal '.self::EARLIEST_DATE.'.';
        }

        $source = self::source($text(AssetImportColumns::SOURCE));

        if ($source === null) {
            return 'Sumber harus Pembelian, Hibah, Wakaf, Sewa/pinjam, atau Inventarisasi awal.';
        }

        $fundText = $text(AssetImportColumns::FUND_SOURCE);
        $fundSourceId = $fundText === null ? null : ($fundSources[mb_strtolower(trim($fundText))] ?? null);

        if ($fundText !== null && $fundSourceId === null) {
            return "Sumber dana \"{$fundText}\" tidak dikenal atau nonaktif. Pakai kode/nama di Pengaturan Sarpras → Sumber dana.";
        }

        $value = self::integer($raw(AssetImportColumns::VALUE));

        if (is_string($value)) {
            return str_replace('Jumlah', 'Nilai satuan', $value);
        }

        if ($value !== null && $value > 999_999_999_999) {
            return 'Nilai satuan terlalu besar.';
        }

        return [
            'category' => $category,
            'name' => $name,
            'brand' => $text(AssetImportColumns::BRAND),
            'serial' => $serial,
            'specification' => $text(AssetImportColumns::SPECIFICATION),
            'size' => $text(AssetImportColumns::SIZE),
            'material' => $text(AssetImportColumns::MATERIAL),
            'fund_source_id' => $fundSourceId,
            'tracking' => $tracking,
            'quantity' => $quantity,
            'conditions' => $conditions,
            'location_id' => $location['id'],
            'location_name' => $location['name'],
            'date' => $date,
            'source' => $source,
            'value' => $value,
            'document' => $text(AssetImportColumns::DOCUMENT),
            'note' => $text(AssetImportColumns::NOTE),
        ];
    }

    /**
     * @param  ParsedRow  $row
     */
    private function store(string $tenantId, Organization $owner, array $row, string $actorId): void
    {
        $count = $row['tracking'] === AssetTracking::Unit ? $row['quantity'] : 1;
        $codes = $this->codes->reserve($tenantId, $owner->code, $row['category']->code, $row['date']->year, $count);
        // Unit: kondisi dibagi berurutan (Baik dulu, lalu rusak ringan, lalu rusak berat).
        $remaining = $row['conditions'];

        foreach ($codes as $code) {
            if ($row['tracking'] === AssetTracking::Unit) {
                $kind = $remaining['good'] > 0 ? 'good' : ($remaining['minor'] > 0 ? 'minor' : 'major');
                $remaining[$kind]--;
                $qty = ['good' => 0, 'minor' => 0, 'major' => 0];
                $qty[$kind] = 1;
            } else {
                $qty = $row['conditions'];
            }

            $asset = new Asset;
            $asset->fill([
                'tenant_id' => $tenantId,
                'organization_id' => $owner->id,
                'category_id' => $row['category']->id,
                'location_id' => $row['location_id'],
                'receipt_id' => null,
                'code' => $code,
                'name' => $row['name'],
                'brand_model' => $row['brand'],
                'serial_number' => $row['serial'],
                'specification' => $row['specification'],
                'size' => $row['size'],
                'material' => $row['material'],
                'fund_source_id' => $row['fund_source_id'],
                'tracking' => $row['tracking'],
                'qty_good' => $qty['good'],
                'qty_minor' => $qty['minor'],
                'qty_major' => $qty['major'],
                'status' => AssetStatus::Active,
                'acquisition_source' => $row['source'],
                'acquired_on' => $row['date'],
                'unit_value' => $row['value'],
                'document_number' => $row['document'],
            ]);
            $asset->save();

            $this->history->record($tenantId, $asset->id, AssetEventType::Imported, CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today(), array_filter([
                'ruangan' => $row['location_name'],
                'catatan' => $row['note'],
            ], fn (?string $value): bool => $value !== null), $actorId);
        }
    }

    /**
     * Angka bulat dari sel: angka Excel bulat, atau teks angka dengan pemisah ribuan "." / ",". Kosong → null;
     * salah → pesan.
     */
    public static function integer(bool|DateTimeImmutable|float|int|string|null $raw): int|string|null
    {
        if (ImportCell::isEmpty($raw)) {
            return null;
        }

        if (is_int($raw)) {
            return $raw >= 0 ? $raw : 'Jumlah tidak boleh negatif.';
        }

        if (is_float($raw)) {
            return floor($raw) === $raw && $raw >= 0 && $raw <= PHP_INT_MAX ? (int) $raw : 'Jumlah harus angka bulat.';
        }

        $text = (string) ImportCell::text($raw);
        $digits = preg_match('/^\d{1,3}([.,]\d{3})+$/', $text) === 1 ? (string) preg_replace('/[.,]/', '', $text) : $text;

        return preg_match('/^\d{1,15}$/', $digits) === 1 ? (int) $digits : 'Jumlah harus angka bulat.';
    }

    /**
     * Kondisi awal: tiga kolom kosong = semuanya Baik; bila salah satu diisi, totalnya harus sama dengan jumlah.
     *
     * @return array{good: int, minor: int, major: int}|string
     */
    private static function conditions(bool|DateTimeImmutable|float|int|string|null $good, bool|DateTimeImmutable|float|int|string|null $minor, bool|DateTimeImmutable|float|int|string|null $major, int $quantity): array|string
    {
        if (ImportCell::isEmpty($good) && ImportCell::isEmpty($minor) && ImportCell::isEmpty($major)) {
            return ['good' => $quantity, 'minor' => 0, 'major' => 0];
        }

        $counts = [];

        foreach (['good' => $good, 'minor' => $minor, 'major' => $major] as $key => $raw) {
            $value = self::integer($raw);

            if (is_string($value)) {
                return 'Kolom kondisi harus angka bulat.';
            }

            $counts[$key] = $value ?? 0;
        }

        if (array_sum($counts) !== $quantity) {
            return 'Jumlah baik + rusak ringan + rusak berat ('.array_sum($counts).") harus sama dengan jumlah ({$quantity}).";
        }

        return $counts;
    }

    private static function source(?string $text): ?AcquisitionSource
    {
        if ($text === null) {
            return AcquisitionSource::Initial;
        }

        return match ((string) preg_replace('/[\s_\/]+/', ' ', mb_strtolower($text))) {
            'pembelian', 'beli' => AcquisitionSource::Purchase,
            'hibah', 'bantuan', 'hibah bantuan' => AcquisitionSource::Grant,
            'wakaf' => AcquisitionSource::Waqf,
            'sewa', 'pinjam', 'sewa pinjam' => AcquisitionSource::Rental,
            'inventarisasi awal', 'inventarisasi' => AcquisitionSource::Initial,
            default => null,
        };
    }
}
