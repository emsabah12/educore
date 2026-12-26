<?php

namespace Modules\Inventory\Application\Notification;

use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Notification\EmailMessage;
use Modules\Core\Application\Notification\EmailNotificationKinds;
use Modules\Core\Application\Notification\EmailRecipients;
use Modules\Core\Application\Notification\SendEmailNotification;
use Modules\Core\Domain\Organization\AssignmentStatus;
use Modules\Inventory\Application\Authorization\InventoryAccess;
use Modules\Inventory\Application\Stock\SupplyRequests;
use Modules\Inventory\Domain\Asset\AssetCondition;
use Modules\Inventory\Domain\Damage\DamageStatus;
use Modules\Inventory\Domain\Loan\LoanStatus;
use Modules\Inventory\Domain\OwnershipTransfer\OwnershipTransferStatus;
use Modules\Inventory\Domain\Stock\RequestStatus;
use Modules\Inventory\Domain\Writeoff\WriteoffStatus;

/**
 * Notifikasi email Sarpras (PRD-013 §8.6, IV-4c), lewat infrastruktur Core (PRD-010 DM-15). Email saja, tanpa WhatsApp.
 *
 * - Permintaan barang diajukan → pemegang `inventory.items.manage` di lembaga permintaan.
 * - Stok turun ke/di bawah minimum → pemegang `inventory.items.manage` di lembaga pemilik; sekali sampai saldo naik
 *   lagi di atas minimum (penanda di `inv_stock_balances.low_notified_at`, diatur StockLedger). [ASUMSI IV-4c] Pelaku
 *   yang mengeluarkan barang ikut menerima, karena ini peringatan keadaan stok, bukan kabar aksinya.
 * - Permintaan diserahkan/ditolak → pengaju.
 * - IV-5b: pengajuan peminjaman → petugas; diserahkan/ditolak → PIC pengaju; terlambat → petugas + penanggung jawab.
 * - IV-6a: laporan kerusakan baru → petugas lembaga pemilik; diterima/ditolak → pelapor. Tanpa uraian, foto, alasan.
 * - IV-7b: pengajuan penghapusan baru → penyetuju lembaga; naik ke Yayasan → penyetuju tingkat Yayasan; disetujui/ditolak
 *   → pengaju. Tanpa uraian & alasan.
 * - IV-12b: pengajuan pindah kepemilikan baru → petugas lembaga tujuan; diterima/ditolak → pengaju. Tanpa alasan.
 *
 * Isi email tanpa catatan pengaju & alasan penolakan; rinciannya dibuka di aplikasi. Email dikirim sesudah transaksi
 * pemicunya selesai (EmailNotice::afterCommit), jadi aksi yang batal tidak mengirim apa pun.
 */
final class InventoryEmails
{
    public const REQUEST_PENDING = 'inventory.request_pending';

    public const STOCK_LOW = 'inventory.stock_low';

    public const REQUEST_DECIDED = 'inventory.request_decided';

    public const LOAN_REQUEST_PENDING = 'inventory.loan_request_pending';

    public const LOAN_REQUEST_DECIDED = 'inventory.loan_request_decided';

    public const LOAN_LATE = 'inventory.loan_late';

    public const DAMAGE_REPORTED = 'inventory.damage_reported';

    public const DAMAGE_DECIDED = 'inventory.damage_decided';

    public const WRITEOFF_PENDING = 'inventory.writeoff_pending';

    public const WRITEOFF_DECIDED = 'inventory.writeoff_decided';

    public const OWNERSHIP_PENDING = 'inventory.ownership_transfer_pending';

    public const OWNERSHIP_DECIDED = 'inventory.ownership_transfer_decided';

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

        // IV-5b (PRD-013 §9.5): peminjaman aset.
        $kinds->register(self::LOAN_REQUEST_PENDING, 'Pengajuan peminjaman masuk', 'Saat PIC ruangan mengajukan peminjaman aset lembaga yang Anda kelola.', EmailNotificationKinds::GROUP_STAFF, $petugas);
        $pic = fn (string $tenantId, string $membershipId): bool => DB::table('inv_room_pics as p')->join('inv_locations as l', 'l.id', '=', 'p.location_id')
            ->where('l.tenant_id', $tenantId)->where('p.membership_id', $membershipId)->exists();
        $kinds->register(self::LOAN_REQUEST_DECIDED, 'Pengajuan peminjaman saya diproses', 'Saat pengajuan peminjaman yang Anda ajukan sebagai PIC ruangan diserahkan atau ditolak.', EmailNotificationKinds::GROUP_PERSONAL, $pic);
        // Terlambat → petugas lembaga pemilik & pegawai penanggung jawab (pegawai aktif mana pun bisa menjadi penanggung jawab).
        $kinds->register(self::LOAN_LATE, 'Peminjaman aset terlambat', 'Saat aset yang dipinjam lewat batas kembali (untuk petugas sarpras dan pegawai penanggung jawab).', EmailNotificationKinds::GROUP_STAFF,
            fn (string $tenantId, string $membershipId): bool => $petugas($tenantId, $membershipId)
                || DB::table('inv_loans')->where('tenant_id', $tenantId)->where('responsible_id', $membershipId)->exists()
                || app(SupplyRequests::class)->organizationsOf($tenantId, $membershipId) !== []);

        // IV-6a (PRD-013 §10.5): laporan kerusakan. Pelapor = siapa pun yang pernah melapor atau pegawai aktif.
        $kinds->register(self::DAMAGE_REPORTED, 'Laporan kerusakan aset masuk', 'Saat pegawai melaporkan kerusakan aset lembaga yang Anda kelola.', EmailNotificationKinds::GROUP_STAFF, $petugas);
        $kinds->register(self::DAMAGE_DECIDED, 'Laporan kerusakan saya diproses', 'Saat laporan kerusakan aset yang Anda kirim diterima atau ditolak petugas sarpras.', EmailNotificationKinds::GROUP_PERSONAL,
            fn (string $tenantId, string $membershipId): bool => DB::table('inv_damage_reports')->where('tenant_id', $tenantId)->where('reporter_id', $membershipId)->exists()
                || app(SupplyRequests::class)->organizationsOf($tenantId, $membershipId) !== []);

        // IV-7b (PRD-013 §11.5): penghapusan aset.
        $kinds->register(self::WRITEOFF_PENDING, 'Penghapusan aset menunggu persetujuan', 'Saat ada pengajuan penghapusan aset yang perlu Anda setujui (tahap lembaga atau Yayasan).', EmailNotificationKinds::GROUP_STAFF,
            fn (string $tenantId, string $membershipId): bool => app(EmailRecipients::class)->holdsAnywhere($tenantId, $membershipId, InventoryAccess::WRITEOFF_APPROVE));
        $kinds->register(self::WRITEOFF_DECIDED, 'Pengajuan penghapusan saya diputuskan', 'Saat pengajuan penghapusan aset yang Anda kirim disetujui atau ditolak.', EmailNotificationKinds::GROUP_STAFF, $petugas);

        // IV-12b (PRD-013 §16.6): pindah kepemilikan antar lembaga.
        $kinds->register(self::OWNERSHIP_PENDING, 'Pindah kepemilikan aset masuk', 'Saat lembaga lain mengajukan pindah kepemilikan aset ke lembaga yang Anda kelola.', EmailNotificationKinds::GROUP_STAFF, $petugas);
        $kinds->register(self::OWNERSHIP_DECIDED, 'Pengajuan pindah kepemilikan saya diputuskan', 'Saat pengajuan pindah kepemilikan aset yang Anda kirim diterima atau ditolak lembaga tujuan.', EmailNotificationKinds::GROUP_STAFF, $petugas);
    }

    /** Pengajuan pindah kepemilikan baru → petugas lembaga tujuan (tanpa pengaju). */
    public function ownershipSubmitted(string $transferId): void
    {
        $transfer = $this->ownership($transferId);

        if ($transfer === null) {
            return;
        }

        $this->sender->send($transfer->tenant_id, self::OWNERSHIP_PENDING, $this->recipients->holders($transfer->tenant_id, InventoryAccess::MANAGE, $transfer->to_organization_id), new EmailMessage(
            "Pindah kepemilikan {$transfer->number}",
            ["{$transfer->submitter} ({$transfer->from}) mengajukan pindah kepemilikan {$transfer->items} barang senilai {$transfer->total} ke {$transfer->to}. Pengajuan menunggu diterima atau ditolak."],
            'Buka pengajuan',
            "/sarpras/mutasi/kepemilikan/{$transfer->id}",
        ), $transfer->submitted_by);
    }

    /** Diterima / ditolak → pengaju. */
    public function ownershipDecided(string $transferId, string $actorId): void
    {
        $transfer = $this->ownership($transferId);

        if ($transfer === null || ! in_array($transfer->status, [OwnershipTransferStatus::Accepted->value, OwnershipTransferStatus::Rejected->value], true)) {
            return;
        }

        $accepted = $transfer->status === OwnershipTransferStatus::Accepted->value;
        $this->sender->send($transfer->tenant_id, self::OWNERSHIP_DECIDED, [$transfer->submitted_by], new EmailMessage(
            $accepted ? "Pindah kepemilikan {$transfer->number} diterima" : "Pindah kepemilikan {$transfer->number} ditolak",
            [$accepted
                ? "{$transfer->to} sudah menerima {$transfer->items} barang dari {$transfer->from}. Barang kini berkode baru; berita acara serah terima bisa dicetak dari aplikasi."
                : "{$transfer->to} menolak pindah kepemilikan {$transfer->items} barang dari {$transfer->from}; barangnya tidak terkunci lagi. Alasannya bisa dilihat di aplikasi."],
            'Buka pengajuan',
            "/sarpras/mutasi/kepemilikan/{$transfer->id}",
        ), $actorId);
    }

    /**
     * @return object{id: string, tenant_id: string, to_organization_id: string, number: string, status: string, submitted_by: string, items: int, total: string, from: string, to: string, submitter: string}|null
     */
    private function ownership(string $id): ?object
    {
        $row = DB::table('inv_ownership_transfers as t')
            ->join('organizations as f', 'f.id', '=', 't.from_organization_id')
            ->join('organizations as d', 'd.id', '=', 't.to_organization_id')
            ->leftJoin('memberships as m', 'm.id', '=', 't.submitted_by')
            ->leftJoin('persons as p', 'p.id', '=', 'm.person_id')
            ->where('t.id', $id)
            ->first(['t.id', 't.tenant_id', 't.to_organization_id', 't.number', 't.status', 't.submitted_by', 'f.name as from_name', 'd.name as to_name', 'p.name as submitter']);

        if ($row === null) {
            return null;
        }

        $items = DB::table('inv_ownership_transfer_items')->where('transfer_id', $id)
            ->selectRaw('count(*) as codes, coalesce(sum(coalesce(unit_value, 0) * (qty_good + qty_minor + qty_major)), 0) as total')->first();

        return (object) [
            'id' => (string) $row->id,
            'tenant_id' => (string) $row->tenant_id,
            'to_organization_id' => (string) $row->to_organization_id,
            'number' => (string) $row->number,
            'status' => (string) $row->status,
            'submitted_by' => (string) $row->submitted_by,
            'items' => (int) ($items->codes ?? 0),
            'total' => 'Rp'.number_format((int) ($items->total ?? 0), 0, ',', '.'),
            'from' => (string) $row->from_name,
            'to' => (string) $row->to_name,
            'submitter' => $row->submitter === null ? 'Petugas sarpras' : (string) $row->submitter,
        ];
    }

    /** Pengajuan baru → penyetuju tahap 1 di lembaga pemilik (tanpa pengaju). */
    public function writeoffSubmitted(string $writeoffId): void
    {
        $writeoff = $this->writeoff($writeoffId);

        if ($writeoff === null) {
            return;
        }

        $this->sender->send($writeoff->tenant_id, self::WRITEOFF_PENDING, $this->recipients->holders($writeoff->tenant_id, InventoryAccess::WRITEOFF_APPROVE, $writeoff->organization_id), new EmailMessage(
            "Pengajuan penghapusan {$writeoff->number}",
            ["{$writeoff->submitter} mengajukan penghapusan {$writeoff->items} barang {$writeoff->organization} senilai {$writeoff->total}. Pengajuan menunggu persetujuan Anda."],
            'Buka pengajuan',
            "/sarpras/penghapusan/{$writeoff->id}",
        ), $writeoff->submitted_by);
    }

    /**
     * Naik ke Yayasan → penyetuju tingkat Yayasan (peran se-Yayasan atau penugasan tanpa lembaga), selain pengaju dan
     * penyetuju tahap 1.
     */
    public function writeoffEscalated(string $writeoffId): void
    {
        $writeoff = $this->writeoff($writeoffId);

        if ($writeoff === null) {
            return;
        }

        $holders = $this->recipients->holders($writeoff->tenant_id, InventoryAccess::WRITEOFF_APPROVE, $writeoff->organization_id);
        $foundation = array_values(array_intersect($holders, $this->foundationMembers($writeoff->tenant_id)));
        $foundation = array_values(array_diff($foundation, array_filter([$writeoff->first_decided_by])));

        $this->sender->send($writeoff->tenant_id, self::WRITEOFF_PENDING, $foundation, new EmailMessage(
            "Penghapusan {$writeoff->number} menunggu persetujuan Yayasan",
            ["Penghapusan {$writeoff->items} barang {$writeoff->organization} senilai {$writeoff->total} sudah disetujui lembaga dan melebihi batas, sehingga perlu persetujuan Yayasan."],
            'Buka pengajuan',
            "/sarpras/penghapusan/{$writeoff->id}",
        ), $writeoff->submitted_by);
    }

    /** Disetujui (final) / ditolak → pengaju. */
    public function writeoffDecided(string $writeoffId, string $actorId): void
    {
        $writeoff = $this->writeoff($writeoffId);

        if ($writeoff === null || $writeoff->submitted_by === null || ! in_array($writeoff->status, [WriteoffStatus::Approved->value, WriteoffStatus::Rejected->value], true)) {
            return;
        }

        $approved = $writeoff->status === WriteoffStatus::Approved->value;
        $this->sender->send($writeoff->tenant_id, self::WRITEOFF_DECIDED, [$writeoff->submitted_by], new EmailMessage(
            $approved ? "Penghapusan {$writeoff->number} disetujui" : "Penghapusan {$writeoff->number} ditolak",
            [$approved
                ? "Pengajuan penghapusan {$writeoff->items} barang {$writeoff->organization} sudah disetujui. Status barang sudah diperbarui; berita acara bisa dicetak dari aplikasi."
                : "Pengajuan penghapusan {$writeoff->items} barang {$writeoff->organization} ditolak dan barangnya kembali aktif. Alasannya bisa dilihat di aplikasi."],
            'Buka pengajuan',
            "/sarpras/penghapusan/{$writeoff->id}",
        ), $actorId);
    }

    /**
     * Keanggotaan yang punya peran se-Yayasan atau penugasan aktif tanpa lembaga (tingkat Yayasan).
     *
     * @return list<string>
     */
    private function foundationMembers(string $tenantId): array
    {
        return array_values(array_unique(array_map('strval', DB::table('membership_roles')->where('tenant_id', $tenantId)->pluck('membership_id')
            ->merge(DB::table('organizational_assignments')->where('tenant_id', $tenantId)->whereNull('organization_id')->whereNull('jenjang_filter')->where('status', AssignmentStatus::Active->value)->pluck('membership_id'))
            ->all())));
    }

    /**
     * @return object{id: string, tenant_id: string, organization_id: string, number: string, status: string, submitted_by: string|null, first_decided_by: string|null, items: int, total: string, organization: string, submitter: string}|null
     */
    private function writeoff(string $id): ?object
    {
        $row = DB::table('inv_writeoffs as w')
            ->join('organizations as o', 'o.id', '=', 'w.organization_id')
            ->leftJoin('memberships as m', 'm.id', '=', 'w.submitted_by')
            ->leftJoin('persons as p', 'p.id', '=', 'm.person_id')
            ->where('w.id', $id)
            ->first(['w.id', 'w.tenant_id', 'w.organization_id', 'w.number', 'w.status', 'w.submitted_by', 'w.first_decided_by', 'w.total_value', 'o.name as organization', 'p.name as submitter']);

        if ($row === null) {
            return null;
        }

        return (object) [
            'id' => (string) $row->id,
            'tenant_id' => (string) $row->tenant_id,
            'organization_id' => (string) $row->organization_id,
            'number' => (string) $row->number,
            'status' => (string) $row->status,
            'submitted_by' => $row->submitted_by === null ? null : (string) $row->submitted_by,
            'first_decided_by' => $row->first_decided_by === null ? null : (string) $row->first_decided_by,
            'items' => DB::table('inv_writeoff_items')->where('writeoff_id', $id)->count(),
            'total' => 'Rp'.number_format((int) $row->total_value, 0, ',', '.'),
            'organization' => (string) $row->organization,
            'submitter' => $row->submitter === null ? 'Petugas sarpras' : (string) $row->submitter,
        ];
    }

    public function damageReported(string $reportId): void
    {
        $report = $this->damage($reportId);

        if ($report === null) {
            return;
        }

        $this->sender->send($report->tenant_id, self::DAMAGE_REPORTED, $this->recipients->holders($report->tenant_id, InventoryAccess::MANAGE, $report->organization_id), new EmailMessage(
            "Laporan kerusakan {$report->code}",
            ["{$report->reporter} melaporkan {$report->asset} ({$report->code}, {$report->organization}) {$report->severity}. Laporan menunggu dicek dan diterima atau ditolak."],
            'Buka laporan',
            "/sarpras/kerusakan/{$report->id}",
        ), $report->reporter_id);
    }

    public function damageDecided(string $reportId, string $actorId): void
    {
        $report = $this->damage($reportId);

        if ($report === null || ! in_array($report->status, [DamageStatus::Accepted->value, DamageStatus::Rejected->value], true)) {
            return;
        }

        $accepted = $report->status === DamageStatus::Accepted->value;
        $this->sender->send($report->tenant_id, self::DAMAGE_DECIDED, [$report->reporter_id], new EmailMessage(
            $accepted ? 'Laporan kerusakan Anda diterima' : 'Laporan kerusakan Anda ditolak',
            [$accepted
                ? "Laporan kerusakan {$report->asset} ({$report->code}) sudah dicek dan diterima petugas sarpras. Kondisi aset sudah diperbarui."
                : "Laporan kerusakan {$report->asset} ({$report->code}) ditolak petugas sarpras. Alasannya bisa dilihat di aplikasi."],
            'Lihat laporan',
            "/lapor-kerusakan/{$report->id}",
        ), $actorId);
    }

    /**
     * @return object{id: string, tenant_id: string, organization_id: string, reporter_id: string, status: string, code: string, asset: string, organization: string, reporter: string, severity: string}|null
     */
    private function damage(string $id): ?object
    {
        $row = DB::table('inv_damage_reports as r')
            ->join('inv_assets as a', 'a.id', '=', 'r.asset_id')
            ->join('memberships as m', 'm.id', '=', 'r.reporter_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->join('organizations as o', 'o.id', '=', 'r.organization_id')
            ->where('r.id', $id)
            ->first(['r.id', 'r.tenant_id', 'r.organization_id', 'r.reporter_id', 'r.status', 'r.severity', 'a.code', 'a.name as asset', 'o.name as organization', 'p.name as reporter']);

        if ($row === null) {
            return null;
        }

        return (object) [
            'id' => (string) $row->id,
            'tenant_id' => (string) $row->tenant_id,
            'organization_id' => (string) $row->organization_id,
            'reporter_id' => (string) $row->reporter_id,
            'status' => (string) $row->status,
            'code' => (string) $row->code,
            'asset' => (string) $row->asset,
            'organization' => (string) $row->organization,
            'reporter' => (string) $row->reporter,
            'severity' => mb_strtolower(AssetCondition::from((string) $row->severity)->label()),
        ];
    }

    public function loanRequested(string $loanId): void
    {
        $loan = $this->loan($loanId);

        if ($loan === null || $loan->requested_by === null) {
            return;
        }

        $this->sender->send($loan->tenant_id, self::LOAN_REQUEST_PENDING, $this->recipients->holders($loan->tenant_id, InventoryAccess::MANAGE, $loan->organization_id), new EmailMessage(
            "Pengajuan peminjaman dari {$loan->requester}",
            ["{$loan->requester} (PIC ruangan) mengajukan peminjaman {$loan->items} barang {$loan->organization} untuk {$loan->borrower}. Pengajuan menunggu diserahkan atau ditolak."],
            'Buka pengajuan',
            "/sarpras/peminjaman/{$loan->id}",
        ), $loan->requested_by);
    }

    public function loanDecided(string $loanId, string $actorId): void
    {
        $loan = $this->loan($loanId);

        if ($loan === null || $loan->requested_by === null || ! in_array($loan->status, [LoanStatus::OnLoan->value, LoanStatus::Rejected->value], true)) {
            return;
        }

        $handed = $loan->status === LoanStatus::OnLoan->value;
        $this->sender->send($loan->tenant_id, self::LOAN_REQUEST_DECIDED, [$loan->requested_by], new EmailMessage(
            $handed ? 'Pengajuan peminjaman Anda sudah diserahkan' : 'Pengajuan peminjaman Anda ditolak',
            [$handed
                ? "Pengajuan peminjaman {$loan->items} barang untuk {$loan->borrower} sudah diserahkan petugas sarpras. Batas kembali bisa dilihat di aplikasi."
                : "Pengajuan peminjaman {$loan->items} barang untuk {$loan->borrower} ditolak petugas sarpras. Alasannya bisa dilihat di aplikasi."],
            'Lihat pengajuan',
            "/sarpras/peminjaman/{$loan->id}",
        ), $actorId);
    }

    /**
     * Email "peminjaman terlambat" sekali per peminjaman (OD-IV-27): petugas lembaga pemilik + penanggung jawab.
     * Dipanggil perintah terjadwal tiap pagi; penanda diklaim dulu (UPDATE … WHERE NULL) supaya tidak terkirim dua kali.
     */
    public function lateLoans(string $today): int
    {
        $count = 0;

        foreach (DB::table('inv_loans as l')
            ->where('l.status', LoanStatus::OnLoan->value)
            ->where('l.due_on', '<', $today)
            ->whereNull('l.late_notified_at')
            ->whereExists(fn ($sub) => $sub->from('inv_loan_items as i')->whereColumn('i.loan_id', 'l.id')->whereNull('i.returned_on'))
            ->orderBy('l.due_on')->limit(200)
            ->pluck('l.id') as $loanId) {
            if (DB::table('inv_loans')->where('id', $loanId)->whereNull('late_notified_at')->update(['late_notified_at' => now()]) === 0) {
                continue;
            }

            $loan = $this->loan((string) $loanId);

            if ($loan === null) {
                continue;
            }

            $recipients = $this->recipients->holders($loan->tenant_id, InventoryAccess::MANAGE, $loan->organization_id);
            $recipients[] = $loan->responsible_id;
            $this->sender->send($loan->tenant_id, self::LOAN_LATE, array_values(array_unique($recipients)), new EmailMessage(
                "Peminjaman aset {$loan->borrower} terlambat",
                ["{$loan->borrower} belum mengembalikan {$loan->outstanding} barang {$loan->organization}. Batas kembali {$loan->due_on}."],
                'Buka peminjaman',
                "/sarpras/peminjaman/{$loan->id}",
            ));
            $count++;
        }

        return $count;
    }

    /**
     * @return object{id: string, tenant_id: string, organization_id: string, requested_by: string|null, responsible_id: string, status: string, borrower: string, requester: string|null, organization: string, items: int, outstanding: int, due_on: string}|null
     */
    private function loan(string $id): ?object
    {
        $row = DB::table('inv_loans as l')
            ->join('memberships as mb', 'mb.id', '=', 'l.borrower_id')
            ->join('persons as pb', 'pb.id', '=', 'mb.person_id')
            ->leftJoin('memberships as mr', 'mr.id', '=', 'l.requested_by')
            ->leftJoin('persons as pr', 'pr.id', '=', 'mr.person_id')
            ->join('organizations as o', 'o.id', '=', 'l.organization_id')
            ->where('l.id', $id)
            ->selectSub(fn ($sub) => $sub->from('inv_loan_items as i')->whereColumn('i.loan_id', 'l.id')->selectRaw('count(*)'), 'items')
            ->selectSub(fn ($sub) => $sub->from('inv_loan_items as i')->whereColumn('i.loan_id', 'l.id')->whereNull('i.returned_on')->selectRaw('count(*)'), 'outstanding')
            ->addSelect(['l.id', 'l.tenant_id', 'l.organization_id', 'l.requested_by', 'l.responsible_id', 'l.status', 'l.due_on', 'pb.name as borrower', 'pr.name as requester', 'o.name as organization'])
            ->first();

        if ($row === null) {
            return null;
        }

        return (object) [
            'id' => (string) $row->id,
            'tenant_id' => (string) $row->tenant_id,
            'organization_id' => (string) $row->organization_id,
            'requested_by' => $row->requested_by === null ? null : (string) $row->requested_by,
            'responsible_id' => (string) $row->responsible_id,
            'status' => (string) $row->status,
            'borrower' => (string) $row->borrower,
            'requester' => $row->requester === null ? null : (string) $row->requester,
            'organization' => (string) $row->organization,
            'items' => (int) $row->items,
            'outstanding' => (int) $row->outstanding,
            'due_on' => self::date((string) $row->due_on),
        ];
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

    /** "20 Desember 2026" (tanpa bergantung data locale server). */
    private static function date(string $date): string
    {
        $months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        [$year, $month, $day] = array_map('intval', explode('-', substr($date, 0, 10)));

        return $day.' '.$months[$month - 1].' '.$year;
    }
}
