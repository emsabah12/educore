<?php

namespace Modules\Inventory\Application\Loan;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Asset\AssetHistory;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetEventType;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Asset\AssetTracking;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Loan\Loan;
use Modules\Inventory\Domain\Loan\LoanStatus;

/**
 * Terima kembali barang pinjaman (PRD-013 §9.2 butir 4, OD-IV-28). Hak akses dicek pemanggil.
 *
 * - Per barang, sekaligus seluruh jumlahnya; boleh sebagian barang dulu. Jumlah per kondisi (Baik / Rusak ringan /
 *   Rusak berat) harus sama dengan jumlah dipinjam.
 * - Kondisi rusak langsung mengubah kondisi aset: per unit kondisinya diganti; kolektif memindahkan jumlah dari Baik
 *   ke Rusak ringan/berat. Riwayat aset mencatat **Dikembalikan**.
 * - Semua barang kembali → peminjaman Selesai.
 */
final class ReturnLoanItems
{
    public function __construct(
        private readonly AssetHistory $history,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<mixed>  $returns  item_id → ['good' => n, 'minor' => n, 'major' => n, 'note' => teks]
     * @return int jumlah barang yang dikembalikan
     *
     * @throws InventoryException
     */
    public function handle(Loan $loan, array $returns, mixed $returnedOn, string $actorId): int
    {
        if ($returns === []) {
            throw InventoryException::make('returns', 'Pilih barang yang dikembalikan.');
        }

        return DB::transaction(function () use ($loan, $returns, $returnedOn, $actorId): int {
            $target = Loan::query()->withoutGlobalScope('tenant')->whereKey($loan->id)->lockForUpdate()->firstOrFail();

            if ($target->status !== LoanStatus::OnLoan || $target->loaned_on === null) {
                throw InventoryException::make('returns', "Peminjaman berstatus {$target->status->label()}; tidak ada barang yang bisa dikembalikan.");
            }

            $date = self::date($returnedOn, $target->loaned_on);
            $items = DB::table('inv_loan_items')->where('loan_id', $target->id)->whereIn('id', array_map('strval', array_keys($returns)))
                ->lockForUpdate()->get()->keyBy('id');

            if ($items->count() !== count($returns)) {
                throw InventoryException::make('returns', 'Ada barang yang bukan bagian peminjaman ini.');
            }

            $parsed = [];

            foreach ($returns as $itemId => $input) {
                $item = $items[(string) $itemId];

                if ($item->returned_on !== null) {
                    throw InventoryException::make("returns.{$itemId}.good", 'Barang ini sudah dikembalikan.');
                }

                $parsed[(string) $itemId] = self::counts(is_array($input) ? $input : [], (int) $item->quantity, (string) $itemId);
            }

            $assetIds = array_map(fn (object $item): string => (string) $item->asset_id, array_values($items->all()));
            sort($assetIds);
            /** @var array<string, Asset> $assets */
            $assets = Asset::query()->withoutGlobalScope('tenant')->whereIn('id', $assetIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id')->all();
            $total = 0;

            foreach ($parsed as $itemId => [$good, $minor, $major, $note]) {
                $item = $items[$itemId];
                $asset = $assets[(string) $item->asset_id];
                $quantity = (int) $item->quantity;
                $total += $quantity;

                if ($asset->tracking === AssetTracking::Unit) {
                    $asset->status = AssetStatus::Active;
                    $asset->qty_good = $good;
                    $asset->qty_minor = $minor;
                    $asset->qty_major = $major;
                } else {
                    // Yang dipinjam selalu dari jumlah Baik; yang kembali rusak pindah ke Rusak ringan/berat.
                    $asset->qty_loaned -= $quantity;
                    $asset->qty_good -= $minor + $major;
                    $asset->qty_minor += $minor;
                    $asset->qty_major += $major;
                }

                $asset->save();
                DB::table('inv_loan_items')->where('id', $itemId)->update([
                    'returned_on' => $date->toDateString(),
                    'returned_good' => $good,
                    'returned_minor' => $minor,
                    'returned_major' => $major,
                    'return_note' => $note,
                    'returned_by' => $actorId,
                ]);
                $this->history->record($asset->tenant_id, $asset->id, AssetEventType::Returned, $date, array_filter([
                    'jumlah' => $quantity,
                    'baik' => $good,
                    'rusak_ringan' => $minor,
                    'rusak_berat' => $major,
                    'catatan' => $note,
                    'peminjaman' => $target->id,
                ], fn (mixed $value): bool => $value !== null), $actorId);
            }

            $remaining = DB::table('inv_loan_items')->where('loan_id', $target->id)->whereNull('returned_on')->count();

            if ($remaining === 0) {
                $target->forceFill(['status' => LoanStatus::Finished, 'finished_on' => $date])->save();
            }

            $this->audit->record(InventoryAuditAction::LOAN_RETURNED, InventoryAuditAction::SUBJECT_LOAN, $target->id, [
                'barang' => count($parsed),
                'rusak' => array_sum(array_map(fn (array $row): int => $row[1] + $row[2], $parsed)),
                'selesai' => $remaining === 0,
            ], organizationId: $target->organization_id, tenantId: $target->tenant_id);

            return $total;
        });
    }

    /**
     * @param  array<mixed>  $input
     * @return array{0: int, 1: int, 2: int, 3: string|null}
     *
     * @throws InventoryException
     */
    private static function counts(array $input, int $quantity, string $itemId): array
    {
        $numbers = [];

        foreach (['good', 'minor', 'major'] as $key) {
            $raw = $input[$key] ?? '0';
            $text = is_int($raw) ? (string) $raw : (is_string($raw) ? trim($raw) : '');
            $text = $text === '' ? '0' : $text;

            if (preg_match('/^\d{1,6}$/', $text) !== 1) {
                throw InventoryException::make("returns.{$itemId}.{$key}", 'Isi jumlah dengan bilangan bulat ≥ 0.');
            }

            $numbers[] = (int) $text;
        }

        if (array_sum($numbers) !== $quantity) {
            throw InventoryException::make("returns.{$itemId}.good", "Jumlah per kondisi harus {$quantity} (sama dengan yang dipinjam).");
        }

        $note = trim((string) preg_replace('/\s+/u', ' ', is_string($input['note'] ?? null) ? $input['note'] : ''));

        if (mb_strlen($note) > 300) {
            throw InventoryException::make("returns.{$itemId}.note", 'Catatan paling panjang 300 karakter.');
        }

        return [$numbers[0], $numbers[1], $numbers[2], $note === '' ? null : $note];
    }

    /**
     * @throws InventoryException
     */
    private static function date(mixed $value, CarbonImmutable $loanedOn): CarbonImmutable
    {
        $today = CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today();
        $text = is_string($value) ? trim($value) : '';

        if ($text === '') {
            return $today;
        }

        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $text) : null;

        if (! $date instanceof CarbonImmutable || $date->toDateString() !== $text) {
            throw InventoryException::make('returned_on', 'Isi tanggal kembali yang benar.');
        }

        if ($date->gt($today) || $date->lt($loanedOn)) {
            throw InventoryException::make('returned_on', 'Tanggal kembali harus antara tanggal serah dan hari ini.');
        }

        return $date;
    }
}
