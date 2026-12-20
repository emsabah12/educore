<?php

namespace Modules\Inventory\Application\Notification;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Notification\EmailMessage;
use Modules\Core\Application\Notification\EmailNotificationKinds;
use Modules\Core\Application\Notification\EmailRecipients;
use Modules\Core\Application\Notification\SendEmailNotification;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Stock\SupplyRequests;
use Modules\Inventory\Domain\Stock\RequestStatus;

/**
 * Notifikasi email Sarpras (PRD-013 §8.6, IV-4c), lewat infrastruktur Core (PRD-010 DM-15). Email saja, tanpa WhatsApp.
 *
 * - Permintaan barang diajukan → pemegang `inventory.items.manage` di lembaga permintaan.
 * - Stok turun ke/di bawah minimum → pemegang `inventory.items.manage` di lembaga pemilik; sekali sampai saldo naik
 *   lagi di atas minimum (penanda di `inv_stock_balances.low_notified_at`, diatur StockLedger). [ASUMSI IV-4c] Pelaku
 *   yang mengeluarkan barang ikut menerima, karena ini peringatan keadaan stok, bukan kabar aksinya.
 * - Permintaan diserahkan/ditolak → pengaju.
 *
 * Isi email tanpa catatan pengaju & alasan penolakan; rinciannya dibuka di aplikasi. Email dikirim sesudah transaksi
 * pemicunya selesai (EmailNotice::afterCommit), jadi aksi yang batal tidak mengirim apa pun.
 */
final class InventoryEmails
{
    public const REQUEST_PENDING = 'inventory.request_pending';

    public const STOCK_LOW = 'inventory.stock_low';

    public const REQUEST_DECIDED = 'inventory.request_decided';

    public function __construct(
        private readonly SendEmailNotification $sender,
        private readonly EmailRecipients $recipients,
    ) {}

    /**
     * Jenis email Sarpras di Pengaturan → Notifikasi email.
     */
    public static function register(EmailNotificationKinds $kinds): void
    {
        $petugas = fn (string $tenantId, string $membershipId): bool => app(EmailRecipients::class)->holdsAnywhere($tenantId, $membershipId, InventoryAccess::MANAGE);
        $kinds->register(self::REQUEST_PENDING, 'Permintaan barang masuk', 'Saat pegawai mengajukan permintaan barang habis pakai ke lembaga yang Anda kelola.', EmailNotificationKinds::GROUP_STAFF, $petugas);
        $kinds->register(self::STOCK_LOW, 'Stok barang menipis', 'Saat stok barang habis pakai turun ke atau di bawah minimum yang diatur.', EmailNotificationKinds::GROUP_STAFF, $petugas);
        // Pengaju = siapa pun yang pernah mengajukan atau masih pegawai aktif (bisa mengajukan).
        $kinds->register(self::REQUEST_DECIDED, 'Permintaan barang saya diproses', 'Saat permintaan barang Anda diserahkan atau ditolak petugas sarpras.', EmailNotificationKinds::GROUP_PERSONAL,
            fn (string $tenantId, string $membershipId): bool => DB::table('inv_supply_requests')->where('tenant_id', $tenantId)->where('requester_id', $membershipId)->exists()
                || app(SupplyRequests::class)->organizationsOf($tenantId, $membershipId) !== []);
    }

    public function requestSubmitted(string $requestId): void
    {
        $request = $this->request($requestId);

        if ($request === null) {
            return;
        }

        $this->sender->send($request->tenant_id, self::REQUEST_PENDING, $this->recipients->holders($request->tenant_id, InventoryAccess::MANAGE, $request->organization_id), new EmailMessage(
            "Permintaan barang dari {$request->requester}",
            ["{$request->requester} mengajukan permintaan {$request->lines} barang ke {$request->organization}. Permintaan menunggu diserahkan atau ditolak."],
            'Buka permintaan',
            "/sarpras/permintaan/{$request->id}",
        ), $request->requester_id);
    }

    public function requestDecided(string $requestId, string $actorId): void
    {
        $request = $this->request($requestId);

        if ($request === null || ! in_array($request->status, [RequestStatus::Fulfilled->value, RequestStatus::Rejected->value], true)) {
            return;
        }

        $fulfilled = $request->status === RequestStatus::Fulfilled->value;
        $this->sender->send($request->tenant_id, self::REQUEST_DECIDED, [$request->requester_id], new EmailMessage(
            $fulfilled ? 'Permintaan barang Anda sudah diserahkan' : 'Permintaan barang Anda ditolak',
            [$fulfilled
                ? "Permintaan {$request->lines} barang Anda ke {$request->organization} sudah diserahkan. Jumlah yang diberikan bisa dilihat di aplikasi."
                : "Permintaan {$request->lines} barang Anda ke {$request->organization} ditolak petugas sarpras. Alasannya bisa dilihat di aplikasi."],
            'Lihat permintaan',
            "/permintaan-barang/{$request->id}",
        ), $actorId);
    }

    public function stockLow(string $balanceId): void
    {
        $row = DB::table('inv_stock_balances as b')
            ->join('inv_supplies as s', 's.id', '=', 'b.supply_id')
            ->join('inv_locations as l', 'l.id', '=', 'b.location_id')
            ->join('organizations as o', 'o.id', '=', 'b.organization_id')
            ->where('b.id', $balanceId)
            ->first(['b.id', 'b.tenant_id', 'b.organization_id', 'b.quantity', 'b.minimum', 's.name as supply', 's.unit', 'l.name as warehouse', 'o.name as organization']);

        if ($row === null || $row->minimum === null) {
            return;
        }

        $this->sender->send((string) $row->tenant_id, self::STOCK_LOW, $this->recipients->holders((string) $row->tenant_id, InventoryAccess::MANAGE, (string) $row->organization_id), new EmailMessage(
            "Stok {$row->supply} menipis",
            ["Stok {$row->supply} di {$row->warehouse} ({$row->organization}) tinggal {$row->quantity} {$row->unit}; minimum {$row->minimum} {$row->unit}."],
            'Buka kartu stok',
            "/sarpras/stok/{$row->id}",
        ));
    }

    /**
     * @return object{id: string, tenant_id: string, organization_id: string, requester_id: string, status: string, requester: string, organization: string, lines: int}|null
     */
    private function request(string $id): ?object
    {
        $row = DB::table('inv_supply_requests as r')
            ->join('memberships as m', 'm.id', '=', 'r.requester_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->join('organizations as o', 'o.id', '=', 'r.organization_id')
            ->where('r.id', $id)
            ->selectSub(fn ($sub) => $sub->from('inv_supply_request_lines as l')->whereColumn('l.request_id', 'r.id')->selectRaw('count(*)'), 'lines')
            ->addSelect(['r.id', 'r.tenant_id', 'r.organization_id', 'r.requester_id', 'r.status', 'p.name as requester', 'o.name as organization'])
            ->first();

        if ($row === null) {
            return null;
        }

        return (object) [
            'id' => (string) $row->id,
            'tenant_id' => (string) $row->tenant_id,
            'organization_id' => (string) $row->organization_id,
            'requester_id' => (string) $row->requester_id,
            'status' => (string) $row->status,
            'requester' => (string) $row->requester,
            'organization' => (string) $row->organization,
            'lines' => (int) $row->lines,
        ];
    }
}
