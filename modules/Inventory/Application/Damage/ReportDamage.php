<?php

namespace Modules\Inventory\Application\Damage;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Application\Organization\OrganizationTree;
use Modules\HR\Contracts\ActiveEmployees;
use Modules\HR\Contracts\EmployeeLookup;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Notification\InventoryEmails;
use Modules\Inventory\Domain\Asset\Asset;
use Modules\Inventory\Domain\Asset\AssetCondition;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\Asset\AssetTracking;
use Modules\Inventory\Domain\Damage\DamageReport;
use Modules\Inventory\Domain\Damage\DamageStatus;
use Modules\Inventory\Domain\InventoryException;

/**
 * Lapor & batalkan laporan kerusakan (PRD-013 §10.1, IV-6a).
 *
 * Siapa boleh melapor (OD-IV-29 + [ASUMSI] §10.1 butir 1): pegawai aktif untuk aset milik lembaga penempatan
 * aktifnya (termasuk lembaga di bawahnya), atau siapa pun yang boleh melihat aset itu (pemegang izin lihat, PIC
 * ruangannya). Kondisi aset TIDAK berubah di sini; baru berubah saat petugas menerima laporan (OD-IV-30).
 */
final class ReportDamage
{
    public const DESCRIPTION_MIN = 10;

    public const DESCRIPTION_MAX = 500;

    public const MAX_PHOTOS = 3;

    public function __construct(
        private readonly EmployeeLookup $lookup,
        private readonly ActiveEmployees $employees,
        private readonly OrganizationTree $tree,
        private readonly AssetDirectory $assets,
        private readonly DamagePhotoStore $photos,
        private readonly AuditLogger $audit,
        private readonly InventoryEmails $emails,
    ) {}

    /**
     * Lembaga penempatan aktif pegawai pemilik akun ini beserta turunannya (kosong = bukan pegawai aktif).
     *
     * @return list<string>
     */
    public function reporterOrganizations(string $tenantId, string $membershipId): array
    {
        $employeeId = $this->lookup->employeeIdForMembership($tenantId, $membershipId);

        if ($employeeId === null) {
            return [];
        }

        $result = [];

        foreach ($this->employees->describe($tenantId, [$employeeId])[$employeeId]['active_organization_ids'] ?? [] as $organizationId) {
            array_push($result, ...$this->tree->descendantIds($tenantId, $organizationId));
        }

        return array_values(array_unique($result));
    }

    /**
     * Akun yang login boleh melaporkan aset ini? (Ketersediaan barang dicek saat menyimpan.)
     */
    public function canReport(Asset $asset, string $membershipId): bool
    {
        return in_array($asset->organization_id, $this->reporterOrganizations($asset->tenant_id, $membershipId), true)
            || $this->assets->canView($asset);
    }

    /**
     * @param  list<mixed>  $photos
     *
     * @throws InventoryException
     */
    public function submit(Asset $asset, string $membershipId, mixed $severity, mixed $quantity, mixed $description, array $photos): DamageReport
    {
        if (! $this->canReport($asset, $membershipId)) {
            throw InventoryException::make('asset_id', 'Anda hanya bisa melaporkan aset milik lembaga tempat Anda bertugas.');
        }

        $level = AssetCondition::tryFrom(is_string($severity) ? $severity : '');

        if ($level === null || $level === AssetCondition::Good) {
            throw InventoryException::make('severity', 'Pilih tingkat kerusakan.');
        }

        $text = trim((string) preg_replace('/\s+/u', ' ', is_string($description) ? $description : ''));

        if (mb_strlen($text) < self::DESCRIPTION_MIN || mb_strlen($text) > self::DESCRIPTION_MAX) {
            throw InventoryException::make('description', 'Tulis uraian kerusakan '.self::DESCRIPTION_MIN.'–'.self::DESCRIPTION_MAX.' karakter.');
        }

        $files = array_values(array_filter($photos, fn (mixed $file): bool => $file instanceof UploadedFile));

        if ($files === [] || count($files) !== count($photos)) {
            throw InventoryException::make('photos', 'Lampirkan minimal satu foto kerusakan.');
        }

        if (count($files) > self::MAX_PHOTOS) {
            throw InventoryException::make('photos', 'Paling banyak '.self::MAX_PHOTOS.' foto.');
        }

        foreach ($files as $index => $file) {
            $this->photos->check($file, 'photos.'.$index);
        }

        $stored = [];

        try {
            return DB::transaction(function () use ($asset, $membershipId, $level, $quantity, $text, $files, &$stored): DamageReport {
                $target = Asset::query()->withoutGlobalScope('tenant')->whereKey($asset->id)->lockForUpdate()->firstOrFail();
                $qty = self::reportable($target, $level, $quantity);

                $report = new DamageReport;
                $report->fill([
                    'tenant_id' => $target->tenant_id,
                    'organization_id' => $target->organization_id,
                    'asset_id' => $target->id,
                    'reporter_id' => $membershipId,
                    'severity' => $level,
                    'quantity' => $qty,
                    'description' => $text,
                    'status' => DamageStatus::Reported,
                ]);
                $report->save();

                foreach ($files as $index => $file) {
                    $saved = $this->photos->store($target->tenant_id, $file, 'photos.'.$index);
                    $stored[] = $saved['path'];
                    DB::table('inv_damage_photos')->insert([
                        'id' => (string) Str::uuid7(),
                        'report_id' => $report->id,
                        'path' => $saved['path'],
                        'mime' => $saved['mime'],
                        'size_bytes' => $saved['size'],
                        'position' => $index + 1,
                    ]);
                }

                $this->audit->record(InventoryAuditAction::DAMAGE_REPORTED, InventoryAuditAction::SUBJECT_DAMAGE, $report->id, [
                    'kode' => $target->code, 'tingkat' => $level->value, 'jumlah' => $qty, 'foto' => count($files),
                ], organizationId: $report->organization_id, tenantId: $report->tenant_id);
                $this->emails->damageReported($report->id);

                return $report;
            });
        } catch (\Throwable $exception) {
            // Transaksi batal: foto yang sudah tertulis ke disk tidak boleh tertinggal tanpa laporan.
            foreach ($stored as $path) {
                $this->photos->delete($path);
            }

            throw $exception;
        }
    }

    /**
     * @throws InventoryException
     */
    public function cancel(DamageReport $report, string $membershipId): DamageReport
    {
        return DB::transaction(function () use ($report, $membershipId): DamageReport {
            $target = DamageReport::query()->withoutGlobalScope('tenant')->whereKey($report->id)->lockForUpdate()->firstOrFail();

            if ($target->reporter_id !== $membershipId) {
                throw InventoryException::make('cancel', 'Hanya pelapor yang bisa membatalkan laporan ini.');
            }

            if ($target->status !== DamageStatus::Reported) {
                throw InventoryException::make('cancel', "Laporan sudah berstatus {$target->status->label()}.");
            }

            $target->forceFill(['status' => DamageStatus::Cancelled, 'decided_by' => $membershipId, 'decided_at' => now()])->save();
            $this->audit->record(InventoryAuditAction::DAMAGE_CANCELLED, InventoryAuditAction::SUBJECT_DAMAGE, $target->id, [], organizationId: $target->organization_id, tenantId: $target->tenant_id);

            return $target;
        });
    }

    /**
     * Jumlah yang dilaporkan, bila barang (sudah dikunci) masih bisa dilaporkan pada tingkat ini.
     *
     * - Aset harus Aktif; per unit yang sedang dipinjam ditolak (kerusakannya dicatat saat kembali, OD-IV-28).
     * - Per unit: jumlah 1, kondisi sekarang harus lebih baik dari tingkat yang dilaporkan, dan belum ada laporan
     *   lain yang masih Dilaporkan.
     * - Kolektif: 1 s.d. jumlah Baik yang tidak dipinjam, dikurangi jumlah di laporan lain yang masih Dilaporkan.
     *
     * @throws InventoryException
     */
    private static function reportable(Asset $asset, AssetCondition $level, mixed $quantity): int
    {
        if ($asset->status === AssetStatus::Loaned) {
            throw InventoryException::make('asset_id', "{$asset->code} sedang dipinjam. Kerusakannya dicatat petugas saat barang dikembalikan.");
        }

        if ($asset->status !== AssetStatus::Active) {
            throw InventoryException::make('asset_id', "{$asset->code} berstatus {$asset->status->label()}, tidak bisa dilaporkan.");
        }

        $pending = DamageReport::query()->withoutGlobalScope('tenant')
            ->where('asset_id', $asset->id)
            ->where('status', DamageStatus::Reported->value);

        if ($asset->tracking === AssetTracking::Unit) {
            if (self::rank(self::unitCondition($asset)) >= self::rank($level)) {
                throw InventoryException::make('severity', "{$asset->code} sudah tercatat ".mb_strtolower(self::unitCondition($asset)->label()).'.');
            }

            if ($pending->exists()) {
                throw InventoryException::make('asset_id', "{$asset->code} sudah dilaporkan rusak dan sedang menunggu dicek petugas.");
            }

            return 1;
        }

        $qty = filter_var($quantity, FILTER_VALIDATE_INT);
        $free = $asset->qty_good - $asset->qty_loaned - (int) $pending->sum('quantity');

        if ($free < 1) {
            throw InventoryException::make('quantity', "Tidak ada lagi {$asset->name} berkondisi Baik yang bisa dilaporkan (sebagian mungkin sedang dipinjam atau sudah dilaporkan).");
        }

        if ($qty === false || $qty < 1 || $qty > $free) {
            throw InventoryException::make('quantity', "Isi jumlah yang rusak, 1–{$free}.");
        }

        return $qty;
    }

    public static function unitCondition(Asset $asset): AssetCondition
    {
        return $asset->qty_major > 0 ? AssetCondition::Major : ($asset->qty_minor > 0 ? AssetCondition::Minor : AssetCondition::Good);
    }

    public static function rank(AssetCondition $condition): int
    {
        return match ($condition) {
            AssetCondition::Good => 0,
            AssetCondition::Minor => 1,
            AssetCondition::Major => 2,
        };
    }
}
