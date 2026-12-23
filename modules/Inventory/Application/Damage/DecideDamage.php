<?php

namespace Modules\Inventory\Application\Damage;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Application\Asset\AssetHistory;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Notification\InventoryEmails;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetCondition;
use Modules\Inventory\Domain\Asset\AssetEventType;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Asset\AssetTracking;
use Modules\Inventory\Domain\Damage\DamageReport;
use Modules\Inventory\Domain\Damage\DamageStatus;
use Modules\Inventory\Domain\InventoryException;

/**
 * Verifikasi laporan kerusakan oleh petugas (PRD-013 §10.1 butir 3–4, OD-IV-30). Hak akses (`inventory.items.manage`
 * di lembaga pemilik) dicek controller.
 *
 * Terima: petugas boleh menyesuaikan tingkat & jumlah (jumlah ≤ yang dilaporkan) sesudah mengecek barangnya. Aset
 * dikunci & dicek ulang (bisa sudah dipinjam/dipindah sejak dilaporkan), lalu kondisinya langsung berubah dan
 * tercatat di riwayat **Kerusakan**. Tolak: alasan 5–300, kondisi aset tidak berubah.
 */
final class DecideDamage
{
    public function __construct(
        private readonly AssetHistory $history,
        private readonly AuditLogger $audit,
        private readonly InventoryEmails $emails,
    ) {}

    /**
     * @throws InventoryException
     */
    public function accept(DamageReport $report, mixed $severity, mixed $quantity, string $actorId): DamageReport
    {
        return DB::transaction(function () use ($report, $severity, $quantity, $actorId): DamageReport {
            $target = $this->lockReported($report, 'accept');
            $asset = Asset::query()->withoutGlobalScope('tenant')->whereKey($target->asset_id)->lockForUpdate()->firstOrFail();

            $level = $severity === null || $severity === '' ? $target->severity : AssetCondition::tryFrom(is_string($severity) ? $severity : '');

            if ($level === null || $level === AssetCondition::Good) {
                throw InventoryException::make('severity', 'Pilih tingkat kerusakan. Bila barang ternyata baik, tolak laporannya.');
            }

            if ($asset->status === AssetStatus::Loaned) {
                throw InventoryException::make('accept', "{$asset->code} sedang dipinjam. Terima laporan ini sesudah barang kembali, atau catat kerusakannya saat pengembalian.");
            }

            if ($asset->status !== AssetStatus::Active) {
                throw InventoryException::make('accept', "{$asset->code} berstatus {$asset->status->label()}; laporan tidak bisa diterima.");
            }

            if ($asset->tracking === AssetTracking::Unit) {
                $current = ReportDamage::unitCondition($asset);

                if (ReportDamage::rank($current) >= ReportDamage::rank($level)) {
                    throw InventoryException::make('severity', "{$asset->code} sudah tercatat ".mb_strtolower($current->label()).'.');
                }

                $qty = 1;
                $before = ['baik' => $asset->qty_good, 'rusak_ringan' => $asset->qty_minor, 'rusak_berat' => $asset->qty_major];
                $asset->fill(['qty_good' => 0, 'qty_minor' => 0, 'qty_major' => 0]);
                $asset->{$level->column()} = 1;
            } else {
                $qty = $quantity === null || $quantity === '' ? $target->quantity : filter_var($quantity, FILTER_VALIDATE_INT);
                $free = $asset->qty_good - $asset->qty_loaned;

                if ($qty === false || $qty < 1 || $qty > $target->quantity) {
                    throw InventoryException::make('quantity', "Jumlah rusak 1–{$target->quantity} (tidak boleh melebihi yang dilaporkan).");
                }

                if ($qty > $free) {
                    throw InventoryException::make('quantity', "Hanya {$free} {$asset->name} berkondisi Baik yang tidak sedang dipinjam.");
                }

                $before = ['baik' => $asset->qty_good, 'rusak_ringan' => $asset->qty_minor, 'rusak_berat' => $asset->qty_major];
                $asset->qty_good -= $qty;
                $asset->{$level->column()} += $qty;
            }

            $asset->save();
            $after = ['baik' => $asset->qty_good, 'rusak_ringan' => $asset->qty_minor, 'rusak_berat' => $asset->qty_major];

            $target->forceFill([
                'status' => DamageStatus::Accepted,
                'accepted_severity' => $level,
                'accepted_quantity' => $qty,
                'decided_by' => $actorId,
                'decided_at' => now(),
            ])->save();

            $reporter = DB::table('memberships as m')->join('persons as p', 'p.id', '=', 'm.person_id')->where('m.id', $target->reporter_id)->value('p.name');
            $this->history->record($asset->tenant_id, $asset->id, AssetEventType::Damaged, self::today(), [
                'tingkat' => $level->label(),
                'jumlah' => $qty,
                'pelapor' => is_string($reporter) ? $reporter : null,
                'laporan' => $target->id,
                'sebelum' => $before,
                'sesudah' => $after,
            ], $actorId);
            $this->audit->record(InventoryAuditAction::DAMAGE_ACCEPTED, InventoryAuditAction::SUBJECT_DAMAGE, $target->id, [
                'kode' => $asset->code, 'tingkat' => $level->value, 'jumlah' => $qty, 'sebelum' => $before, 'sesudah' => $after,
            ], organizationId: $target->organization_id, tenantId: $target->tenant_id);
            $this->emails->damageDecided($target->id, $actorId);

            return $target;
        });
    }

    /**
     * @throws InventoryException
     */
    public function reject(DamageReport $report, mixed $reason, string $actorId): DamageReport
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', is_string($reason) ? $reason : ''));

        if (mb_strlen($text) < 5 || mb_strlen($text) > 300) {
            throw InventoryException::make('reason', 'Tulis alasan penolakan, 5–300 karakter.');
        }

        return DB::transaction(function () use ($report, $text, $actorId): DamageReport {
            $target = $this->lockReported($report, 'reason');
            $target->forceFill([
                'status' => DamageStatus::Rejected,
                'reject_reason' => $text,
                'decided_by' => $actorId,
                'decided_at' => now(),
            ])->save();
            $this->audit->record(InventoryAuditAction::DAMAGE_REJECTED, InventoryAuditAction::SUBJECT_DAMAGE, $target->id, [], organizationId: $target->organization_id, tenantId: $target->tenant_id);
            $this->emails->damageDecided($target->id, $actorId);

            return $target;
        });
    }

    /**
     * @throws InventoryException
     */
    private function lockReported(DamageReport $report, string $field): DamageReport
    {
        $target = DamageReport::query()->withoutGlobalScope('tenant')->whereKey($report->id)->lockForUpdate()->firstOrFail();

        if ($target->status !== DamageStatus::Reported) {
            throw InventoryException::make($field, "Laporan sudah berstatus {$target->status->label()}.");
        }

        return $target;
    }

    private static function today(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today();
    }
}
