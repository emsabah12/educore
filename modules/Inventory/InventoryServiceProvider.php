<?php

namespace Modules\Inventory;

use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Modules\Core\Application\Audit\AuditAction;
use Modules\Core\Application\Authorization\AccessCatalog;
use Modules\Core\Application\Authorization\AuthorizationService;
use Modules\Core\Application\Dashboard\DashboardCards;
use Modules\Core\Application\Notification\EmailNotificationKinds;
use Modules\Core\Application\Settings\SettingRegistry;
use Modules\Core\Domain\Tenancy\TenantContext;
use Modules\Core\Support\BusinessClock;
use Modules\Core\Support\ModuleServiceProvider;
use Modules\Finance\Contracts\LedgerPostings;
use Modules\Inventory\Application\Asset\AssetDirectory;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Damage\DamageDirectory;
use Modules\Inventory\Application\Depreciation\DepreciationRuns;
use Modules\Inventory\Application\Depreciation\DepreciationSchedule;
use Modules\Inventory\Application\Dormitory\RoomCheckDirectory;
use Modules\Inventory\Application\Loan\LoanDirectory;
use Modules\Inventory\Application\Maintenance\MaintenanceDirectory;
use Modules\Inventory\Application\Notification\InventoryEmails;
use Modules\Inventory\Application\OwnershipTransfer\OwnershipTransferDirectory;
use Modules\Inventory\Application\Stock\RequestDirectory;
use Modules\Inventory\Application\Stock\StockDirectory;
use Modules\Inventory\Application\Stocktake\StocktakeDirectory;
use Modules\Inventory\Application\SupplyCount\SupplyCountDirectory;
use Modules\Inventory\Application\Writeoff\WriteoffApprovalLimitSetting;
use Modules\Inventory\Application\Writeoff\WriteoffDirectory;
use Modules\Inventory\Console\NotifyLateLoansCommand;
use Modules\Inventory\Console\PruneAssetImportsCommand;
use Modules\Inventory\Domain\Asset\AcquisitionSource;

/**
 * Modul Inventory (Sarpras), spesifikasi: PRD-013.
 *
 * Aturan dependency (OD-IV-04): Inventory → Core + kontrak publik HR & Academic. Modul lain tidak bergantung ke
 * Inventory. Provider ini di-boot terakhir (bootstrap/providers.php) karena role bawaan Core diperluas di sini.
 */
class InventoryServiceProvider extends ModuleServiceProvider
{
    protected function modulePath(): string
    {
        return __DIR__;
    }

    public function boot(): void
    {
        parent::boot();

        InventoryAccess::register($this->app->make(AccessCatalog::class));
        AuditAction::registerLabels(InventoryAuditAction::labels());
        // Batas persetujuan penghapusan berjenjang per jenjang/lembaga (PRD-013 §11.2 butir 7, IV-7).
        $this->app->make(SettingRegistry::class)->define(WriteoffApprovalLimitSetting::definition());

        // Menu Sarpras → Aset untuk PIC ruangan tanpa izin lihat inventaris (PRD-013 §6.4); halaman tetap dicek server.
        Inertia::share('inventory', fn (): array => ['roomPic' => $this->app->make(AssetDirectory::class)->isRoomPic()]);

        // IV-4c (PRD-013 §8.6): notifikasi email & kartu Beranda petugas.
        InventoryEmails::register($this->app->make(EmailNotificationKinds::class));
        $this->app->make(DashboardCards::class)
            ->register('inventory.stock_low', fn (): ?array => $this->stockLowCard())
            ->register('inventory.requests_pending', fn (): ?array => $this->requestsPendingCard())
            ->register('inventory.loans_late', fn (): ?array => $this->loansLateCard())
            ->register('inventory.loan_requests_pending', fn (): ?array => $this->loanRequestsPendingCard())
            ->register('inventory.damage_pending', fn (): ?array => $this->damagePendingCard())
            ->register('inventory.in_repair', fn (): ?array => $this->inRepairCard())
            ->register('inventory.writeoffs_pending', fn (): ?array => $this->writeoffsPendingCard())
            ->register('inventory.stocktakes_running', fn (): ?array => $this->stocktakesRunningCard())
            ->register('inventory.stocktake_rooms_pic', fn (): ?array => $this->stocktakePicCard())
            ->register('inventory.room_checks_due', fn (): ?array => $this->roomChecksDueCard())
            ->register('inventory.supply_counts_running', fn (): ?array => $this->supplyCountsRunningCard())
            ->register('inventory.supply_counts_pic', fn (): ?array => $this->supplyCountPicCard())
            ->register('inventory.ownership_transfers_pending', fn (): ?array => $this->ownershipPendingCard())
            ->register('inventory.receipts_unlinked', fn (): ?array => $this->unlinkedReceiptsCard())
            ->register('inventory.depreciation_due', fn (): ?array => $this->depreciationDueCard());

        if ($this->app->runningInConsole()) {
            $this->commands([PruneAssetImportsCommand::class, NotifyLateLoansCommand::class]);
        }

        // File impor aset sementara tidak boleh tertinggal lebih dari 24 jam (IV-2c).
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('inventory:prune-imports')->hourly()->withoutOverlapping();
            // IV-5b: email peminjaman terlambat tiap pagi (jam yayasan), sekali per peminjaman.
            $schedule->command('inventory:notify-late-loans')->dailyAt('06:30')->timezone(BusinessClock::timezone())->withoutOverlapping();
        });
    }

    /**
     * Stok menipis (saldo ≤ minimum) di lembaga yang dikelola.
     *
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function stockLowCard(): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();
        $nodes = $this->app->make(AuthorizationService::class)->visibleNodeIds(InventoryAccess::MANAGE);
        $count = $context === null ? 0 : $this->app->make(StockDirectory::class)->lowCount($context->tenantId, $nodes);

        return $count === 0 ? null : [
            'key' => 'inventory.stock_low',
            'title' => 'Stok menipis',
            'value' => $count,
            'description' => 'Barang habis pakai yang stoknya sudah di atau di bawah minimum. Segera tambah stok.',
            'href' => '/sarpras/stok?menipis=1',
            'tone' => 'warning',
        ];
    }

    /**
     * Permintaan barang berstatus Diajukan di lembaga yang dikelola.
     *
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function requestsPendingCard(): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();
        $count = $context === null ? 0 : $this->app->make(RequestDirectory::class)->pendingCount($context->tenantId);

        return $count === 0 ? null : [
            'key' => 'inventory.requests_pending',
            'title' => 'Permintaan barang menunggu',
            'value' => $count,
            'description' => 'Permintaan dari pegawai yang belum diserahkan atau ditolak.',
            'href' => '/sarpras/stok?tab=permintaan&status=DIAJUKAN',
            'tone' => 'default',
        ];
    }

    /**
     * Peminjaman lewat batas kembali (masih ada barang belum kembali) di lembaga yang dikelola (OD-IV-27).
     *
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function loansLateCard(): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();
        $nodes = $this->app->make(AuthorizationService::class)->visibleNodeIds(InventoryAccess::MANAGE);
        $count = $context === null ? 0 : $this->app->make(LoanDirectory::class)->lateCount($context->tenantId, $nodes);

        return $count === 0 ? null : [
            'key' => 'inventory.loans_late',
            'title' => 'Peminjaman terlambat',
            'value' => $count,
            'description' => 'Aset pinjaman yang lewat batas kembali dan belum dikembalikan.',
            'href' => '/sarpras/peminjaman',
            'tone' => 'danger',
        ];
    }

    /**
     * Pengajuan peminjaman dari PIC yang menunggu diserahkan/ditolak.
     *
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function loanRequestsPendingCard(): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();
        $nodes = $this->app->make(AuthorizationService::class)->visibleNodeIds(InventoryAccess::MANAGE);
        $count = $context === null ? 0 : $this->app->make(LoanDirectory::class)->requestedCount($context->tenantId, $nodes);

        return $count === 0 ? null : [
            'key' => 'inventory.loan_requests_pending',
            'title' => 'Pengajuan peminjaman menunggu',
            'value' => $count,
            'description' => 'Pengajuan pinjam aset dari PIC ruangan yang belum diserahkan atau ditolak.',
            'href' => '/sarpras/peminjaman?tab=pengajuan',
            'tone' => 'default',
        ];
    }

    /**
     * Laporan kerusakan yang menunggu dicek di lembaga yang dikelola (IV-6a, PRD-013 §10.5).
     *
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function damagePendingCard(): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();
        $nodes = $this->app->make(AuthorizationService::class)->visibleNodeIds(InventoryAccess::MANAGE);
        $count = $context === null ? 0 : $this->app->make(DamageDirectory::class)->pendingCount($context->tenantId, $nodes);

        return $count === 0 ? null : [
            'key' => 'inventory.damage_pending',
            'title' => 'Laporan kerusakan menunggu',
            'value' => $count,
            'description' => 'Laporan kerusakan aset dari pegawai yang belum dicek dan diterima atau ditolak.',
            'href' => '/sarpras/kerusakan',
            'tone' => 'warning',
        ];
    }

    /**
     * Aset yang sedang dirawat di lembaga yang dikelola (IV-6b, PRD-013 §10.5).
     *
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function inRepairCard(): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();
        $nodes = $this->app->make(AuthorizationService::class)->visibleNodeIds(InventoryAccess::MANAGE);
        $count = $context === null ? 0 : $this->app->make(MaintenanceDirectory::class)->assetsInRepair($context->tenantId, $nodes);

        return $count === 0 ? null : [
            'key' => 'inventory.in_repair',
            'title' => 'Sedang diperbaiki',
            'value' => $count,
            'description' => 'Aset yang sedang dirawat atau diservis dan belum dicatat selesai.',
            'href' => '/sarpras/kerusakan?tab=perbaikan',
            'tone' => 'default',
        ];
    }

    /**
     * Pengajuan penghapusan yang bisa diputuskan pengguna ini (IV-7b, PRD-013 §11.5).
     *
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function writeoffsPendingCard(): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();
        $count = $context === null ? 0 : $this->app->make(WriteoffDirectory::class)->decidableCount($context->tenantId, $context->membershipId);

        return $count === 0 ? null : [
            'key' => 'inventory.writeoffs_pending',
            'title' => 'Penghapusan menunggu persetujuan',
            'value' => $count,
            'description' => 'Pengajuan penghapusan aset yang menunggu keputusan Anda.',
            'href' => '/sarpras/penghapusan',
            'tone' => 'warning',
        ];
    }

    /**
     * Penerimaan Pembelian 90 hari terakhir yang belum bertaut ke pengeluaran Keuangan (IV-13 §17.4, OD-IV-58).
     *
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function unlinkedReceiptsCard(): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();
        $managed = $context === null ? [] : $this->app->make(AuthorizationService::class)->visibleNodeIds(InventoryAccess::MANAGE);
        $since = CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString())?->subDays(90)->toDateString();
        $count = $context === null || $managed === [] ? 0 : DB::table('inv_receipts')->where('tenant_id', $context->tenantId)
            ->whereIn('organization_id', $managed)->where('source', AcquisitionSource::Purchase->value)
            ->whereNull('expense_id')->whereNull('voided_at')->where('received_on', '>=', $since)->count();

        return $count === 0 ? null : [
            'key' => 'inventory.receipts_unlinked',
            'title' => 'Pembelian belum bertaut ke pengeluaran',
            'value' => $count,
            'description' => 'Penerimaan barang hasil pembelian 90 hari terakhir yang belum ditautkan ke pengeluaran Keuangan.',
            'href' => '/sarpras/penerimaan?tautan=belum',
            'tone' => 'default',
        ];
    }

    /**
     * Penyusutan bulan lalu belum diproses (IV-14b §18.4), untuk pemegang buku tingkat Yayasan.
     *
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function depreciationDueCard(): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();

        if ($context === null || ! $this->app->make(AuthorizationService::class)->inspectTarget(LedgerPostings::PERMISSION_MANAGE, null, null)->allowed()) {
            return null;
        }

        $schedule = $this->app->make(DepreciationRuns::class)->schedule($context->tenantId);

        if ($schedule['due'] === 0 || $schedule['next'] === null) {
            return null;
        }

        $index = (int) DepreciationSchedule::parse($schedule['next']);

        return [
            'key' => 'inventory.depreciation_due',
            'title' => 'Penyusutan belum diproses',
            'value' => $schedule['due'],
            'description' => 'Bulan yang belum diproses mulai '.DepreciationSchedule::monthName($index).'. Proses berurutan dari halaman Penyusutan.',
            'href' => '/sarpras/penyusutan',
            'tone' => 'warning',
        ];
    }

    /**
     * Pindah kepemilikan yang menunggu diterima lembaga yang dikelola pengguna (IV-12b, PRD-013 §16.6).
     *
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function ownershipPendingCard(): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();
        $count = $context === null ? 0 : $this->app->make(OwnershipTransferDirectory::class)->pendingIncoming($context->tenantId);

        return $count === 0 ? null : [
            'key' => 'inventory.ownership_transfers_pending',
            'title' => 'Pindah kepemilikan menunggu diterima',
            'value' => $count,
            'description' => 'Aset dari lembaga lain yang diajukan pindah ke lembaga Anda.',
            'href' => '/sarpras/mutasi?tab=kepemilikan&pk_status=DIAJUKAN',
            'tone' => 'warning',
        ];
    }

    /**
     * Sesi opname berjalan di lembaga yang dikelola petugas (IV-8b, PRD-013 §12.5).
     *
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function stocktakesRunningCard(): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();
        $count = $context === null ? 0 : $this->app->make(StocktakeDirectory::class)->runningCount($context->tenantId);

        return $count === 0 ? null : [
            'key' => 'inventory.stocktakes_running',
            'title' => 'Opname berjalan',
            'value' => $count,
            'description' => 'Sesi stok opname yang belum ditutup. Tutup & terapkan sesudah semua ruangan dihitung.',
            'href' => '/sarpras/opname',
            'tone' => 'default',
        ];
    }

    /**
     * Lembar opname ruangan PIC yang belum selesai dihitung (IV-8b, PRD-013 §12.5).
     *
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function stocktakePicCard(): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();
        $rooms = $context === null ? [] : $this->app->make(StocktakeDirectory::class)->picPendingRooms($context->tenantId);

        if ($rooms === []) {
            return null;
        }

        return [
            'key' => 'inventory.stocktake_rooms_pic',
            'title' => 'Lembar opname ruangan Anda',
            'value' => count($rooms),
            'description' => 'Ruangan yang Anda pegang sedang diopname. Hitung barangnya lalu tandai Selesai dihitung.',
            'href' => count($rooms) === 1 ? '/sarpras/opname/'.$rooms[0]['stocktake_id'].'/ruang/'.$rooms[0]['room_id'] : '/sarpras/opname',
            'tone' => 'warning',
        ];
    }

    /**
     * Kamar asrama wali kamar yang belum dicek 30 hari terakhir (IV-10b, PRD-013 §14.4).
     *
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function roomChecksDueCard(): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();
        $rooms = $context === null ? [] : $this->app->make(RoomCheckDirectory::class)->supervisorPending($context->tenantId, $context->membershipId);

        if ($rooms === []) {
            return null;
        }

        return [
            'key' => 'inventory.room_checks_due',
            'title' => 'Cek barang kamar',
            'value' => count($rooms),
            'description' => 'Kamar yang Anda walikan belum dicek barangnya dalam 30 hari terakhir.',
            'href' => count($rooms) === 1 ? '/sarpras/kamar-asrama/'.$rooms[0]['room_id'].'/cek' : '/kamar-saya',
            'tone' => 'warning',
        ];
    }

    /**
     * Sesi hitung stok barang habis pakai yang belum ditutup (IV-11, PRD-013 §15.5).
     *
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function supplyCountsRunningCard(): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();
        $nodes = $this->app->make(AuthorizationService::class)->visibleNodeIds(InventoryAccess::MANAGE);
        $count = $context === null ? 0 : $this->app->make(SupplyCountDirectory::class)->runningCount($context->tenantId, $nodes);

        if ($count === 0) {
            return null;
        }

        return [
            'key' => 'inventory.supply_counts_running',
            'title' => 'Hitung stok berjalan',
            'value' => $count,
            'description' => 'Sesi hitung stok gudang yang belum ditutup. Tutup & terapkan sesudah semua barang dihitung.',
            'href' => '/sarpras/stok?tab=hitung',
            'tone' => 'default',
        ];
    }

    /**
     * Lembar hitung stok gudang yang di-PIC-i dan belum selesai dihitung (IV-11, PRD-013 §15.5).
     *
     * @return array{key: string, title: string, value: int, description: string, href: string, tone: 'default'|'warning'|'danger'}|null
     */
    private function supplyCountPicCard(): ?array
    {
        $context = $this->app->make(TenantContext::class)->get();
        $counts = $context === null ? [] : $this->app->make(SupplyCountDirectory::class)->picPending($context->tenantId);

        if ($counts === []) {
            return null;
        }

        return [
            'key' => 'inventory.supply_counts_pic',
            'title' => 'Lembar hitung stok gudang Anda',
            'value' => count($counts),
            'description' => 'Gudang yang Anda pegang sedang dihitung stoknya. Isi jumlah fisik lalu tandai Selesai dihitung.',
            'href' => count($counts) === 1 ? '/sarpras/hitung-stok/'.$counts[0].'/lembar' : '/sarpras/stok?tab=hitung',
            'tone' => 'warning',
        ];
    }
}
