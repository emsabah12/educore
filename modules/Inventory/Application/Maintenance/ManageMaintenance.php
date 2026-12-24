<?php

namespace Modules\Inventory\Application\Maintenance;

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Asset\AssetHistory;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Damage\ReportDamage;
use Modules\Inventory\Application\Receipt\ReceiptFileStore;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetCondition;
use Modules\Inventory\Domain\Asset\AssetEventType;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Asset\AssetTracking;
use Modules\Inventory\Domain\Damage\DamageReport;
use Modules\Inventory\Domain\Damage\DamageStatus;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Maintenance\Maintenance;
use Modules\Inventory\Domain\Maintenance\MaintenanceHandler;
use Modules\Inventory\Domain\Maintenance\MaintenanceKind;
use Modules\Inventory\Domain\Maintenance\MaintenanceStatus;

/**
 * Mulai, selesaikan, dan batalkan perawatan aset (PRD-013 §10.2, IV-6b). Hak akses (`inventory.items.manage` di
 * lembaga pemilik) dicek controller.
 *
 * Selama Berjalan, bagian yang dirawat dicatat di `inv_assets.qty_repair_*` (per unit: status Dalam perbaikan) dan
 * barangnya dikunci dari pinjam, mutasi, dan koreksi kondisi. Jumlah per kondisi aset baru berubah saat Selesai
 * (diganti hasil perawatan). Dibatalkan = kembali seperti sebelum perawatan.
 */
final class ManageMaintenance
{
    public const BACKDATE_DAYS = 30;

    public const MAX_COST = 1_000_000_000_000;

    public function __construct(
        private readonly AssetHistory $history,
        private readonly AuditLogger $audit,
        private readonly ReceiptFileStore $files,
    ) {}

    /**
     * @param  array<string, mixed>  $input  kind, report_id, qty_good, qty_minor, qty_major, handled_by, vendor_name, started_on, note
     *
     * @throws InventoryException
     */
    public function start(Asset $asset, array $input, string $actorId): Maintenance
    {
        $handler = MaintenanceHandler::tryFrom(self::text($input['handled_by'] ?? null));
        $vendor = self::text($input['vendor_name'] ?? null);
        $note = self::text($input['note'] ?? null);

        if ($handler === null) {
            throw InventoryException::make('handled_by', 'Pilih siapa yang mengerjakan.');
        }

        if ($handler === MaintenanceHandler::Vendor && (mb_strlen($vendor) < 2 || mb_strlen($vendor) > 150)) {
            throw InventoryException::make('vendor_name', 'Tulis nama vendor, 2–150 karakter.');
        }

        if (mb_strlen($note) > 300) {
            throw InventoryException::make('note', 'Catatan maksimal 300 karakter.');
        }

        return DB::transaction(function () use ($asset, $input, $handler, $vendor, $note, $actorId): Maintenance {
            $target = Asset::query()->withoutGlobalScope('tenant')->whereKey($asset->id)->lockForUpdate()->firstOrFail();
            $report = $this->linkedReport($target, $input['report_id'] ?? null);
            $kind = $report !== null ? MaintenanceKind::Repair : MaintenanceKind::tryFrom(self::text($input['kind'] ?? null));

            if ($kind === null) {
                throw InventoryException::make('kind', 'Pilih jenis perawatan.');
            }

            $startedOn = self::startDate($input['started_on'] ?? null, $target);
            [$good, $minor, $major] = self::taken($target, $kind, $input);

            $target->qty_repair_good += $good;
            $target->qty_repair_minor += $minor;
            $target->qty_repair_major += $major;

            if ($target->tracking === AssetTracking::Unit) {
                $target->status = AssetStatus::InRepair;
            }

            $target->save();

            $maintenance = new Maintenance;
            $maintenance->forceFill([
                'tenant_id' => $target->tenant_id,
                'organization_id' => $target->organization_id,
                'asset_id' => $target->id,
                'report_id' => $report?->id,
                'kind' => $kind,
                'qty_good' => $good,
                'qty_minor' => $minor,
                'qty_major' => $major,
                'handled_by' => $handler,
                'vendor_name' => $handler === MaintenanceHandler::Vendor ? $vendor : null,
                'started_on' => $startedOn->toDateString(),
                'note' => $note === '' ? null : $note,
                'status' => MaintenanceStatus::Running,
                'created_by' => $actorId,
            ])->save();

            $this->history->record($target->tenant_id, $target->id, AssetEventType::MaintenanceStarted, $startedOn, [
                'jenis' => $kind->label(),
                'jumlah' => $maintenance->quantity(),
                'ditangani' => $maintenance->handlerText(),
                'perawatan' => $maintenance->id,
            ], $actorId);
            $this->audit->record(InventoryAuditAction::MAINTENANCE_STARTED, InventoryAuditAction::SUBJECT_MAINTENANCE, $maintenance->id, [
                'kode' => $target->code, 'jenis' => $kind->value, 'jumlah' => $maintenance->quantity(), 'laporan' => $report?->id,
            ], organizationId: $maintenance->organization_id, tenantId: $maintenance->tenant_id);

            return $maintenance;
        });
    }

    /**
     * @param  array<string, mixed>  $input  finished_on, result_good, result_minor, result_major, cost, document_number, note
     *
     * @throws InventoryException
     */
    public function finish(Maintenance $maintenance, array $input, ?UploadedFile $invoice, string $actorId): Maintenance
    {
        $cost = self::cost($input['cost'] ?? null);
        $document = self::text($input['document_number'] ?? null);
        $note = self::text($input['note'] ?? null);

        if (mb_strlen($document) > 60) {
            throw InventoryException::make('document_number', 'Nomor nota maksimal 60 karakter.');
        }

        if (mb_strlen($note) > 300) {
            throw InventoryException::make('note', 'Catatan maksimal 300 karakter.');
        }

        $stored = null;

        try {
            return DB::transaction(function () use ($maintenance, $input, $invoice, $cost, $document, $note, $actorId, &$stored): Maintenance {
                $target = $this->lockRunning($maintenance, 'finish');
                $asset = Asset::query()->withoutGlobalScope('tenant')->whereKey($target->asset_id)->lockForUpdate()->firstOrFail();
                $finishedOn = self::finishDate($input['finished_on'] ?? null, $target->started_on);
                $result = [];

                foreach (['result_good', 'result_minor', 'result_major'] as $field) {
                    $value = filter_var($input[$field] ?? 0, FILTER_VALIDATE_INT);

                    if ($value === false || $value < 0) {
                        throw InventoryException::make($field, 'Isi jumlah hasil dengan bilangan bulat 0 atau lebih.');
                    }

                    $result[$field] = $value;
                }

                if (array_sum($result) !== $target->quantity()) {
                    throw InventoryException::make('result', "Jumlah hasil harus sama dengan jumlah yang dirawat ({$target->quantity()}).");
                }

                if ($invoice !== null) {
                    $stored = $this->files->store($target->tenant_id, $invoice, 'invoice');
                }

                $before = ['baik' => $asset->qty_good, 'rusak_ringan' => $asset->qty_minor, 'rusak_berat' => $asset->qty_major];
                $asset->qty_repair_good -= $target->qty_good;
                $asset->qty_repair_minor -= $target->qty_minor;
                $asset->qty_repair_major -= $target->qty_major;
                $asset->qty_good += $result['result_good'] - $target->qty_good;
                $asset->qty_minor += $result['result_minor'] - $target->qty_minor;
                $asset->qty_major += $result['result_major'] - $target->qty_major;

                if ($asset->tracking === AssetTracking::Unit) {
                    $asset->status = AssetStatus::Active;
                }

                $asset->save();
                $after = ['baik' => $asset->qty_good, 'rusak_ringan' => $asset->qty_minor, 'rusak_berat' => $asset->qty_major];

                $target->forceFill([
                    'status' => MaintenanceStatus::Finished,
                    'finished_on' => $finishedOn->toDateString(),
                    'result_good' => $result['result_good'],
                    'result_minor' => $result['result_minor'],
                    'result_major' => $result['result_major'],
                    'cost' => $cost,
                    'document_number' => $document === '' ? null : $document,
                    'invoice_path' => $stored['path'] ?? null,
                    'invoice_name' => $stored['name'] ?? null,
                    'note' => $note === '' ? $target->note : $note,
                    'finished_by' => $actorId,
                ])->save();

                $this->history->record($asset->tenant_id, $asset->id, AssetEventType::MaintenanceFinished, $finishedOn, [
                    'jenis' => $target->kind->label(),
                    'hasil' => ['baik' => $result['result_good'], 'rusak_ringan' => $result['result_minor'], 'rusak_berat' => $result['result_major']],
                    'biaya' => $cost,
                    'ditangani' => $target->handlerText(),
                    'perawatan' => $target->id,
                    'sebelum' => $before,
                    'sesudah' => $after,
                ], $actorId);
                $this->audit->record(InventoryAuditAction::MAINTENANCE_FINISHED, InventoryAuditAction::SUBJECT_MAINTENANCE, $target->id, [
                    'kode' => $asset->code, 'biaya' => $cost, 'sebelum' => $before, 'sesudah' => $after,
                ], organizationId: $target->organization_id, tenantId: $target->tenant_id);

                return $target;
            });
        } catch (\Throwable $exception) {
            if ($stored !== null) {
                $this->files->delete($stored['path']);
            }

            throw $exception;
        }
    }

    /**
     * @throws InventoryException
     */
    public function cancel(Maintenance $maintenance, mixed $reason, string $actorId): Maintenance
    {
        $text = self::text($reason);

        if (mb_strlen($text) < 5 || mb_strlen($text) > 300) {
            throw InventoryException::make('reason', 'Tulis alasan pembatalan, 5–300 karakter.');
        }

        return DB::transaction(function () use ($maintenance, $text, $actorId): Maintenance {
            $target = $this->lockRunning($maintenance, 'reason');
            $asset = Asset::query()->withoutGlobalScope('tenant')->whereKey($target->asset_id)->lockForUpdate()->firstOrFail();

            $asset->qty_repair_good -= $target->qty_good;
            $asset->qty_repair_minor -= $target->qty_minor;
            $asset->qty_repair_major -= $target->qty_major;

            if ($asset->tracking === AssetTracking::Unit) {
                $asset->status = AssetStatus::Active;
            }

            $asset->save();
            $target->forceFill(['status' => MaintenanceStatus::Cancelled, 'cancel_reason' => $text, 'cancelled_by' => $actorId])->save();

            $this->history->record($asset->tenant_id, $asset->id, AssetEventType::MaintenanceCancelled, self::today(), [
                'jenis' => $target->kind->label(),
                'jumlah' => $target->quantity(),
                'alasan' => $text,
                'perawatan' => $target->id,
            ], $actorId);
            $this->audit->record(InventoryAuditAction::MAINTENANCE_CANCELLED, InventoryAuditAction::SUBJECT_MAINTENANCE, $target->id, [
                'kode' => $asset->code, 'jumlah' => $target->quantity(),
            ], organizationId: $target->organization_id, tenantId: $target->tenant_id);

            return $target;
        });
    }

    /**
     * Laporan kerusakan asal (opsional): harus Diterima, untuk aset yang sama, dan belum ditindaklanjuti perawatan lain
     * yang belum dibatalkan.
     *
     * @throws InventoryException
     */
    private function linkedReport(Asset $asset, mixed $reportId): ?DamageReport
    {
        $id = self::text($reportId);

        if ($id === '') {
            return null;
        }

        $report = DamageReport::query()->withoutGlobalScope('tenant')->whereKey($id)->lockForUpdate()->first();

        if ($report === null || $report->asset_id !== $asset->id || $report->status !== DamageStatus::Accepted) {
            throw InventoryException::make('report_id', 'Laporan kerusakan tidak cocok atau belum diterima.');
        }

        $used = Maintenance::query()->withoutGlobalScope('tenant')
            ->where('report_id', $report->id)->where('status', '<>', MaintenanceStatus::Cancelled->value)->exists();

        if ($used) {
            throw InventoryException::make('report_id', 'Laporan ini sudah ditindaklanjuti perawatan lain.');
        }

        return $report;
    }

    /**
     * Jumlah yang dirawat per kondisi [Baik, Rusak ringan, Rusak berat] untuk aset yang sudah dikunci.
     *
     * - Aset harus Aktif (per unit yang dipinjam/sedang dirawat ditolak).
     * - Per unit: Perbaikan hanya bila rusak; Servis rutin hanya bila Baik.
     * - Kolektif: Perbaikan dari jumlah rusak yang belum dirawat; Servis rutin dari jumlah Baik yang bebas.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: int, 1: int, 2: int}
     *
     * @throws InventoryException
     */
    private static function taken(Asset $asset, MaintenanceKind $kind, array $input): array
    {
        if ($asset->status === AssetStatus::Loaned) {
            throw InventoryException::make('asset_id', "{$asset->code} sedang dipinjam; mulai perawatan sesudah barang kembali.");
        }

        if ($asset->status !== AssetStatus::Active) {
            throw InventoryException::make('asset_id', "{$asset->code} berstatus {$asset->status->label()}; tidak bisa mulai perawatan baru.");
        }

        if ($asset->tracking === AssetTracking::Unit) {
            $condition = ReportDamage::unitCondition($asset);

            if ($kind === MaintenanceKind::Repair && $condition === AssetCondition::Good) {
                throw InventoryException::make('kind', "{$asset->code} berkondisi Baik. Pilih Servis rutin, atau terima laporan kerusakannya dulu.");
            }

            if ($kind === MaintenanceKind::Service && $condition !== AssetCondition::Good) {
                throw InventoryException::make('kind', "{$asset->code} tercatat ".mb_strtolower($condition->label()).'; pilih Perbaikan.');
            }

            return [$condition === AssetCondition::Good ? 1 : 0, $condition === AssetCondition::Minor ? 1 : 0, $condition === AssetCondition::Major ? 1 : 0];
        }

        if ($kind === MaintenanceKind::Service) {
            $good = self::count($input['qty_good'] ?? null, 'qty_good');
            $free = $asset->freeGood();

            if ($good < 1 || $good > $free) {
                throw InventoryException::make('qty_good', $free < 1 ? 'Tidak ada barang Baik yang bebas untuk diservis.' : "Isi jumlah yang diservis, 1–{$free}.");
            }

            return [$good, 0, 0];
        }

        $minor = self::count($input['qty_minor'] ?? null, 'qty_minor');
        $major = self::count($input['qty_major'] ?? null, 'qty_major');
        $freeMinor = $asset->qty_minor - $asset->qty_repair_minor;
        $freeMajor = $asset->qty_major - $asset->qty_repair_major;

        if ($minor > $freeMinor) {
            throw InventoryException::make('qty_minor', "Rusak ringan yang belum dirawat hanya {$freeMinor}.");
        }

        if ($major > $freeMajor) {
            throw InventoryException::make('qty_major', "Rusak berat yang belum dirawat hanya {$freeMajor}.");
        }

        if ($minor + $major < 1) {
            throw InventoryException::make('qty_minor', $freeMinor + $freeMajor < 1 ? 'Tidak ada barang rusak yang belum dirawat.' : 'Isi jumlah barang rusak yang diperbaiki.');
        }

        return [0, $minor, $major];
    }

    /**
     * @throws InventoryException
     */
    private function lockRunning(Maintenance $maintenance, string $field): Maintenance
    {
        $target = Maintenance::query()->withoutGlobalScope('tenant')->whereKey($maintenance->id)->lockForUpdate()->firstOrFail();

        if ($target->status !== MaintenanceStatus::Running) {
            throw InventoryException::make($field, "Perawatan sudah berstatus {$target->status->label()}.");
        }

        return $target;
    }

    /**
     * @throws InventoryException
     */
    private static function startDate(mixed $value, Asset $asset): CarbonImmutable
    {
        $date = self::parse($value);
        $today = self::today();

        if ($date === null) {
            throw InventoryException::make('started_on', 'Isi tanggal mulai dengan benar.');
        }

        if ($date->gt($today) || $date->lt($today->subDays(self::BACKDATE_DAYS))) {
            throw InventoryException::make('started_on', 'Tanggal mulai paling jauh '.self::BACKDATE_DAYS.' hari lalu dan tidak di masa depan.');
        }

        if ($date->lt($asset->acquired_on->startOfDay())) {
            throw InventoryException::make('started_on', 'Tanggal mulai tidak boleh sebelum tanggal masuk barang.');
        }

        return $date;
    }

    /**
     * @throws InventoryException
     */
    private static function finishDate(mixed $value, CarbonImmutable $startedOn): CarbonImmutable
    {
        $date = self::parse($value);

        if ($date === null || $date->gt(self::today()) || $date->lt($startedOn->startOfDay())) {
            throw InventoryException::make('finished_on', 'Tanggal selesai harus antara tanggal mulai dan hari ini.');
        }

        return $date;
    }

    /**
     * @throws InventoryException
     */
    private static function cost(mixed $value): ?int
    {
        $text = str_replace(['.', ' '], '', self::text($value));

        if ($text === '') {
            return null;
        }

        $cost = filter_var($text, FILTER_VALIDATE_INT);

        if ($cost === false || $cost < 0 || $cost > self::MAX_COST) {
            throw InventoryException::make('cost', 'Isi biaya dalam rupiah tanpa desimal (boleh kosong).');
        }

        return $cost;
    }

    /**
     * @throws InventoryException
     */
    private static function count(mixed $value, string $field): int
    {
        $text = self::text($value);

        if ($text === '') {
            return 0;
        }

        $number = filter_var($text, FILTER_VALIDATE_INT);

        if ($number === false || $number < 0) {
            throw InventoryException::make($field, 'Isi jumlah dengan bilangan bulat 0 atau lebih.');
        }

        return $number;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) || is_int($value) ? trim((string) preg_replace('/\s+/u', ' ', (string) $value)) : '';
    }

    private static function parse(mixed $value): ?CarbonImmutable
    {
        $text = is_string($value) ? trim($value) : '';
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $text) : null;

        return $date instanceof CarbonImmutable && $date->toDateString() === $text ? $date : null;
    }

    private static function today(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today();
    }
}
