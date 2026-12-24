<?php

namespace Modules\Inventory\Application\Asset;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\Verification\VerificationLinks;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Domain\Asset\AssetStatus;

/**
 * Label QR aset & halaman cek publik (PRD-013 §6.5, IV-2b).
 *
 * Cetak label: hanya aset **Aktif** di lembaga tempat pengguna berizin `inventory.items.manage` [ASUMSI IV-2b];
 * yang lain dilewati dan disebut jumlahnya. QR berisi `APP_URL/cek/aset/{verify_token}` (OD-IV-15).
 */
final class AssetLabels
{
    public const MAX_LABELS = 210;

    public function __construct(
        private readonly AuthorizationService $authorization,
        private readonly AuditLogger $audit,
    ) {}

    public static function verifyUrl(string $token): string
    {
        return VerificationLinks::url('cek/aset/'.$token);
    }

    /**
     * Label untuk dicetak, urut kode. `skipped` = jumlah id yang tidak dicetak (tidak ditemukan/di luar izin
     * kelola/tidak aktif).
     *
     * @param  list<string>  $assetIds
     * @return array{labels: list<array{id: string, code: string, name: string, organization: string, qr: string, url: string}>, skipped: int}
     */
    public function forPrint(string $tenantId, array $assetIds): array
    {
        $ids = array_values(array_unique(array_filter($assetIds, fn (string $id): bool => preg_match('/^[0-9a-f-]{36}$/i', $id) === 1)));
        $manageable = $this->authorization->visibleNodeIds(InventoryAccess::MANAGE);

        if ($ids === [] || $manageable === []) {
            return ['labels' => [], 'skipped' => count($assetIds)];
        }

        $rows = DB::table('inv_assets as a')
            ->join('organizations as o', 'o.id', '=', 'a.organization_id')
            ->where('a.tenant_id', $tenantId)
            ->whereIn('a.id', $ids)
            ->whereIn('a.organization_id', $manageable)
            ->where('a.status', AssetStatus::Active->value)
            ->orderBy('a.code')
            ->get(['a.id', 'a.code', 'a.name', 'a.verify_token', 'o.name as organization']);

        $labels = [];

        foreach ($rows as $row) {
            $token = (string) $row->verify_token;
            $labels[] = [
                'id' => (string) $row->id,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'organization' => (string) $row->organization,
                'qr' => '/sarpras/label/qr/'.$token,
                'url' => self::verifyUrl($token),
            ];
        }

        return ['labels' => $labels, 'skipped' => count($assetIds) - count($labels)];
    }

    /**
     * Catat pencetakan di audit, sekali per lembaga pemilik (ringkasan jumlah saja, §6.7).
     *
     * @param  list<string>  $assetIds  aset yang benar-benar dicetak
     */
    public function recordPrinted(string $tenantId, array $assetIds): void
    {
        if ($assetIds === []) {
            return;
        }

        $perOrganization = DB::table('inv_assets')
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $assetIds)
            ->groupBy('organization_id')
            ->selectRaw('organization_id, count(*) as total')
            ->pluck('total', 'organization_id');

        foreach ($perOrganization as $organizationId => $total) {
            $this->audit->record(
                InventoryAuditAction::LABELS_PRINTED,
                InventoryAuditAction::SUBJECT_ASSET,
                null,
                ['label' => (int) $total],
                organizationId: (string) $organizationId,
                tenantId: $tenantId,
            );
        }
    }

    /**
     * Data halaman cek publik: tanpa lokasi, PIC, nilai, nomor seri (§6.5). Null bila kode tidak dikenal.
     *
     * @return array{active: bool, status_label: string, code: string, name: string, category: string, organization: string, tenant: string}|null
     */
    public function verify(string $token): ?array
    {
        if (! VerificationLinks::isToken($token)) {
            return null;
        }

        // Tanpa konteks kerja (halaman publik), jadi disaring langsung lewat token unik, bukan scope tenant.
        $row = DB::table('inv_assets as a')
            ->join('inv_categories as c', 'c.id', '=', 'a.category_id')
            ->join('organizations as o', 'o.id', '=', 'a.organization_id')
            ->join('tenants as t', 't.id', '=', 'a.tenant_id')
            ->where('a.verify_token', $token)
            ->first(['a.code', 'a.name', 'a.status', 'c.name as category', 'o.name as organization', 't.name as tenant']);

        if ($row === null) {
            return null;
        }

        $status = AssetStatus::from((string) $row->status);

        return [
            // Barang yang dipinjam atau sedang dirawat tetap terdaftar aktif (perbaikan IV-6b; sebelumnya hanya Aktif).
            'active' => ! in_array($status, [AssetStatus::Voided, AssetStatus::WrittenOff, AssetStatus::Lost], true),
            'status_label' => $status->label(),
            'code' => (string) $row->code,
            'name' => (string) $row->name,
            'category' => (string) $row->category,
            'organization' => (string) $row->organization,
            'tenant' => (string) $row->tenant,
        ];
    }
}
