<?php

namespace Modules\Inventory\Application\Stock;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\HR\Contracts\ActiveEmployees;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Stock\StockIssue;
use Modules\Inventory\Domain\Stock\StockMovementType;
use Modules\Inventory\Domain\Stock\Supply;

/**
 * Barang keluar (PRD-013 §8.4, IV-4b): satu gudang, 1–50 baris, jumlah ≤ saldo (StockLedger menolak minus dan
 * mengurutkan dua petugas yang mengeluarkan bersamaan). Penerima = pegawai aktif (dipilih) ATAU nama bebas; keperluan
 * 5–200 karakter; tanggal ≤ hari ini, paling jauh 30 hari lalu. Dipakai juga oleh penyerahan permintaan (§8.5):
 * riwayat berjenis **Diserahkan** dan tertaut ke permintaannya. Semua tersimpan atau tidak sama sekali.
 */
final class IssueStock
{
    public const MAX_LINES = 50;

    public const BACKDATE_DAYS = 30;

    public function __construct(
        private readonly StockLedger $ledger,
        private readonly Warehouses $warehouses,
        private readonly ActiveEmployees $employees,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<mixed>  $lines  baris mentah: [['supply_id' => …, 'quantity' => …], …]
     *
     * @throws InventoryException
     */
    public function handle(
        string $tenantId,
        string $organizationId,
        mixed $locationId,
        mixed $issuedOn,
        mixed $recipientId,
        mixed $recipientName,
        mixed $purpose,
        array $lines,
        string $actorId,
        ?string $requestId = null,
    ): StockIssue {
        $date = self::date($issuedOn);
        $purposeText = self::text($purpose);

        if ($purposeText === null || mb_strlen($purposeText) < 5 || mb_strlen($purposeText) > 200) {
            throw InventoryException::make('purpose', 'Isi keperluan, 5–200 karakter.');
        }

        [$recipient, $name] = $this->recipient($tenantId, $recipientId, $recipientName);
        $parsed = $this->lines($tenantId, $lines);

        return DB::transaction(function () use ($tenantId, $organizationId, $locationId, $date, $recipient, $name, $purposeText, $parsed, $actorId, $requestId): StockIssue {
            $warehouse = $this->warehouses->assertWarehouse($tenantId, $locationId, $organizationId);

            $issue = new StockIssue;
            $issue->fill([
                'tenant_id' => $tenantId,
                'organization_id' => $organizationId,
                'location_id' => $warehouse->id,
                'issued_on' => $date,
                'recipient_id' => $recipient,
                'recipient_name' => $name,
                'purpose' => $purposeText,
                'request_id' => $requestId,
                'created_by' => $actorId,
            ]);
            $issue->save();

            $total = 0;

            // Urut id barang agar dua transaksi mengunci baris saldo dengan urutan yang sama (tanpa deadlock).
            uasort($parsed, fn (array $a, array $b): int => strcmp($a['supply']->id, $b['supply']->id));

            foreach ($parsed as $index => $line) {
                $this->ledger->apply(
                    $tenantId,
                    $organizationId,
                    $warehouse->id,
                    $line['supply']->id,
                    $requestId === null ? StockMovementType::Out : StockMovementType::Handed,
                    -$line['quantity'],
                    $date,
                    $actorId,
                    issueId: $issue->id,
                    field: "lines.{$index}.quantity",
                    label: $line['supply']->name,
                    unit: $line['supply']->unit,
                );
                $total += $line['quantity'];
            }

            $this->audit->record(
                InventoryAuditAction::STOCK_ISSUED,
                InventoryAuditAction::SUBJECT_ISSUE,
                $issue->id,
                ['baris' => count($parsed), 'jumlah' => $total, 'gudang' => $warehouse->name, 'permintaan' => $requestId !== null],
                organizationId: $organizationId,
                tenantId: $tenantId,
            );

            return $issue;
        });
    }

    /**
     * @return array{0: string|null, 1: string|null} [membership penerima, nama bebas]
     *
     * @throws InventoryException
     */
    private function recipient(string $tenantId, mixed $recipientId, mixed $recipientName): array
    {
        if (is_string($recipientId) && $recipientId !== '') {
            if (! Str::isUuid($recipientId) || $this->employees->activeMembershipIds($tenantId, [$recipientId]) === []) {
                throw InventoryException::make('recipient_id', 'Penerima harus pegawai aktif.');
            }

            return [$recipientId, null];
        }

        $name = self::text($recipientName);

        if ($name === null || mb_strlen($name) < 2 || mb_strlen($name) > 150) {
            throw InventoryException::make('recipient_name', 'Pilih pegawai penerima, atau tulis nama penerima (2–150 karakter).');
        }

        return [null, $name];
    }

    /**
     * @param  array<mixed>  $lines
     * @return array<int, array{supply: Supply, quantity: int}>
     *
     * @throws InventoryException
     */
    private function lines(string $tenantId, array $lines): array
    {
        if ($lines === []) {
            throw InventoryException::make('lines', 'Tambahkan minimal satu baris barang.');
        }

        if (count($lines) > self::MAX_LINES) {
            throw InventoryException::make('lines', 'Paling banyak '.self::MAX_LINES.' baris sekali keluar.');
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
            $supply = $supplies->get(is_string($line['supply_id'] ?? null) ? $line['supply_id'] : '');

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
            $raw = is_int($line['quantity'] ?? null) ? (string) $line['quantity'] : (is_string($line['quantity'] ?? null) ? trim($line['quantity']) : '');

            if (preg_match('/^\d{1,7}$/', $raw) !== 1 || (int) $raw < 1) {
                throw InventoryException::make("lines.{$index}.quantity", 'Jumlah minimal 1.');
            }

            $parsed[$index] = ['supply' => $supply, 'quantity' => (int) $raw];
        }

        return $parsed;
    }

    /**
     * @throws InventoryException
     */
    private static function date(mixed $value): CarbonImmutable
    {
        $text = is_string($value) ? trim($value) : '';
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $text) : null;

        if (! $date instanceof CarbonImmutable || $date->toDateString() !== $text) {
            throw InventoryException::make('issued_on', 'Isi tanggal keluar yang benar.');
        }

        $today = CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today();

        if ($date->gt($today)) {
            throw InventoryException::make('issued_on', 'Tanggal keluar tidak boleh di masa depan.');
        }

        if ($date->lt($today->subDays(self::BACKDATE_DAYS))) {
            throw InventoryException::make('issued_on', 'Tanggal keluar paling jauh '.self::BACKDATE_DAYS.' hari lalu.');
        }

        return $date;
    }

    private static function text(mixed $value): ?string
    {
        $text = is_string($value) ? trim((string) preg_replace('/\s+/u', ' ', $value)) : '';

        return $text === '' ? null : $text;
    }
}
