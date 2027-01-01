<?php

namespace Modules\Partner\Application\Settlement;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Contracts\Events\LinkedExpenseChanged;
use Modules\Finance\Contracts\ExpenseRejected;
use Modules\Finance\Contracts\LinkedExpenses;
use Modules\Partner\Application\Audit\PartnerAuditAction;
use Modules\Partner\Application\Notification\PartnerNotifications;
use Modules\Partner\Domain\Partner\BusinessKind;
use Modules\Partner\Domain\Partner\Partner;
use Modules\Partner\Domain\PartnerException;
use Modules\Partner\Domain\Settlement\ReceiptStatus;
use Modules\Partner\Domain\Settlement\Settlement;
use Modules\Partner\Domain\Settlement\SettlementOrigin;
use Modules\Partner\Domain\Settlement\SettlementStatus;

/**
 * Buat & batalkan penarikan hak mitra (dulu "settlement"; PRD-015 §7 MT-2, §7.2 MT-5). Izin diperiksa pemanggil.
 *
 * Dua awal: dibuat bendahara (create) atau diajukan mitra (request) lalu diperiksa kasir per santri (check).
 * Sesudah ada pengajuan pengeluarannya, statusnya selalu mengikuti pengajuan pengeluaran di Finance (event LinkedExpenseChanged), tidak pernah diubah
 * langsung dari halaman, supaya penarikan dan uang yang keluar tidak pernah berbeda cerita.
 *
 * @phpstan-type Item array{id: string, kind: string, kind_label: string, description: string, gross: int, fee: int, net: int}
 * @phpstan-type Draft array{items: list<Item>, subtotals: list<array{kind_label: string, count: int, gross: int, fee: int, net: int}>, count: int, total: int}
 */
final class ManageSettlements
{
    public const REASON_MIN_LENGTH = 5;

    public const REASON_MAX_LENGTH = 200;

    /** Mitra diingatkan bila belum menjawab sekian hari sesudah dibayar (§7.2 butir 6). */
    public const RECEIPT_REMIND_DAYS = 3;

    public function __construct(
        private readonly LinkedExpenses $expenses,
        private readonly AuditLogger $audit,
        private readonly PartnerNotifications $notifications,
    ) {}

    /**
     * Hak yang boleh dibayarkan sampai $cutoffOn; tidak menulis apa pun.
     *
     * @return Draft
     */
    public function draft(string $tenantId, string $partnerId, string $organizationId, string $cutoffOn): array
    {
        return $this->compose($this->payable($tenantId, $partnerId, $organizationId, $cutoffOn));
    }

    /**
     * @param  int  $expectedTotal  total yang dilihat petugas di pratinjau
     *
     * @throws PartnerException
     */
    public function create(Partner $partner, string $organizationId, string $cutoffOn, int $expectedTotal, string $actorId): Settlement
    {
        $cutoffOn = self::cutoff($cutoffOn);

        return DB::transaction(function () use ($partner, $organizationId, $cutoffOn, $expectedTotal, $actorId): Settlement {
            // Menahan penonaktifan mitra sampai selesai (ManagePartners::setActive).
            Partner::query()->withoutGlobalScope('tenant')->whereKey($partner->id)->sharedLock()->firstOrFail();
            // Baris hak dikunci: dua petugas bersamaan tidak bisa memasukkan hak yang sama (MT-U7).
            $draft = $this->compose($this->payable($partner->tenant_id, $partner->id, $organizationId, $cutoffOn)->lockForUpdate());

            if ($draft['items'] === []) {
                throw PartnerException::make('cutoff_on', 'Tidak ada hak mitra yang bisa dibayarkan sampai tanggal itu.');
            }

            if ($draft['total'] !== $expectedTotal) {
                throw PartnerException::make('form', 'Daftar haknya baru saja berubah. Periksa lagi rinciannya, lalu simpan.');
            }

            $settlement = new Settlement;
            $settlement->id = (string) Str::uuid7();
            $number = $this->nextNumber($partner->tenant_id);
            $expenseId = $this->submitExpense($partner->tenant_id, $organizationId, $settlement->id, $number, $partner->name, $cutoffOn, $draft['total'], $actorId);

            $settlement->fill([
                'tenant_id' => $partner->tenant_id, 'partner_id' => $partner->id, 'organization_id' => $organizationId, 'number' => $number,
                'cutoff_on' => $cutoffOn, 'total' => $draft['total'], 'item_count' => $draft['count'], 'status' => SettlementStatus::Waiting,
                'expense_request_id' => $expenseId, 'created_by' => $actorId,
            ]);
            $this->store($settlement, $draft['items']);
            $this->record(PartnerAuditAction::SETTLEMENT_CREATED, $settlement, ['mitra' => $partner->name, 'cutoff' => $cutoffOn, 'jumlah_hak' => $draft['count'], 'total' => $draft['total']]);

            return $settlement;
        });
    }

    /**
     * Penarikan yang diajukan mitra (§7.2 butir 1): semua hak yang siap diambil hari ini, bukan nominal bebas. Belum
     * menjadi pengajuan pengeluaran sampai diperiksa kasir.
     *
     * @param  int  $expectedTotal  saldo siap diambil yang dilihat mitra
     *
     * @throws PartnerException
     */
    public function request(Partner $partner, string $organizationId, int $expectedTotal, string $actorId): Settlement
    {
        $today = BusinessClock::todayString();

        return DB::transaction(function () use ($partner, $organizationId, $today, $expectedTotal, $actorId): Settlement {
            Partner::query()->withoutGlobalScope('tenant')->whereKey($partner->id)->sharedLock()->firstOrFail();
            $draft = $this->compose($this->payable($partner->tenant_id, $partner->id, $organizationId, $today)->lockForUpdate());
            // Kunci nomor juga membuat dua pengajuan bersamaan berurutan, jadi pemeriksaan di bawahnya selalu terbaru.
            $number = $this->nextNumber($partner->tenant_id);
            $open = DB::table('pt_settlements')->where('partner_id', $partner->id)->where('organization_id', $organizationId)
                ->where('origin', SettlementOrigin::Partner->value)->whereIn('status', SettlementStatus::UNFINISHED)->value('number');

            if (is_string($open)) {
                throw PartnerException::make('form', "Penarikan {$open} belum selesai. Tunggu selesai dulu sebelum mengajukan lagi.");
            }

            if ($draft['items'] === []) {
                throw PartnerException::make('form', 'Belum ada saldo yang siap diambil di lembaga ini.');
            }

            if ($draft['total'] !== $expectedTotal) {
                throw PartnerException::make('form', 'Saldo Anda baru saja berubah. Periksa lagi jumlahnya, lalu ajukan.');
            }

            $settlement = new Settlement;
            $settlement->id = (string) Str::uuid7();
            $settlement->fill([
                'tenant_id' => $partner->tenant_id, 'partner_id' => $partner->id, 'organization_id' => $organizationId, 'number' => $number,
                'cutoff_on' => $today, 'total' => $draft['total'], 'item_count' => $draft['count'], 'status' => SettlementStatus::Requested,
                'origin' => SettlementOrigin::Partner, 'requested_total' => $draft['total'], 'requested_count' => $draft['count'], 'created_by' => $actorId,
            ]);
            $this->store($settlement, $draft['items']);
            $this->record(PartnerAuditAction::SETTLEMENT_REQUESTED, $settlement, ['mitra' => $partner->name, 'jumlah_hak' => $draft['count'], 'total' => $draft['total']]);

            return $settlement;
        });
    }

    /**
     * Pemeriksaan kasir per santri (§7.2 butir 2–3): yang dicentang menjadi pengajuan pengeluaran, sisanya kembali ke
     * saldo mitra beserta alasannya. Tidak ada yang dicentang → penarikannya dibatalkan.
     *
     * @param  list<string>  $acceptedIds  id baris rincian yang dicentang
     * @param  array<array-key, mixed>  $reasons  id baris → alasan
     * @return bool true = diajukan ke Pengeluaran; false = tidak ada yang lolos
     *
     * @throws PartnerException
     */
    public function check(string $settlementId, array $acceptedIds, array $reasons, string $actorId): bool
    {
        return DB::transaction(function () use ($settlementId, $acceptedIds, $reasons, $actorId): bool {
            $settlement = $this->lockRequested($settlementId, 'Penarikan ini sudah diperiksa atau dibatalkan. Muat ulang halaman.');

            // Pemeriksanya harus orang pesantren, bukan orang mitra itu sendiri.
            if (DB::table('pt_partner_members')->where('partner_id', $settlement->partner_id)->where('membership_id', $actorId)->whereNull('end_on')->exists()) {
                throw PartnerException::make('form', 'Anda terdaftar sebagai orang mitra ini, jadi penarikannya harus diperiksa petugas lain.');
            }

            $accepted = ['total' => 0, 'count' => 0];
            $rejected = [];

            foreach (DB::table('pt_settlement_items')->where('settlement_id', $settlementId)->get(['id', 'entitlement_id', 'net']) as $item) {
                if (in_array((string) $item->id, $acceptedIds, true)) {
                    $accepted['total'] += (int) $item->net;
                    $accepted['count']++;

                    continue;
                }

                $reason = $reasons[(string) $item->id] ?? null;
                $reason = is_string($reason) ? self::squish($reason) : '';

                if (mb_strlen($reason) < self::REASON_MIN_LENGTH || mb_strlen($reason) > self::REASON_MAX_LENGTH) {
                    throw PartnerException::make('form', 'Isi alasan '.self::REASON_MIN_LENGTH.'–'.self::REASON_MAX_LENGTH.' karakter untuk setiap hak yang tidak dicentang.');
                }

                $rejected[$reason]['items'][] = (string) $item->id;
                $rejected[$reason]['entitlements'][] = (string) $item->entitlement_id;
            }

            foreach ($rejected as $reason => $ids) {
                DB::table('pt_settlement_items')->whereIn('id', $ids['items'])->update(['reject_reason' => (string) $reason]);
                DB::table('pt_entitlements')->whereIn('id', $ids['entitlements'])->where('settlement_id', $settlementId)->update(['settlement_id' => null, 'updated_at' => now()]);
            }

            $settlement->forceFill(['checked_by' => $actorId, 'checked_at' => now()]);

            if ($accepted['count'] === 0) {
                $settlement->forceFill(['status' => SettlementStatus::Cancelled, 'cancel_reason' => 'Tidak ada hak yang lolos pemeriksaan'])->save();
            } else {
                $partner = (string) DB::table('pt_partners')->where('id', $settlement->partner_id)->value('name');
                $settlement->forceFill([
                    'status' => SettlementStatus::Waiting, 'total' => $accepted['total'], 'item_count' => $accepted['count'],
                    // Pengajunya = pemeriksa, sehingga ia tidak bisa menyetujuinya sendiri (PRD-004 §14).
                    'expense_request_id' => $this->submitExpense($settlement->tenant_id, $settlement->organization_id, $settlement->id, $settlement->number, $partner, $settlement->cutoff_on->toDateString(), $accepted['total'], $actorId),
                ])->save();
            }

            $this->record(PartnerAuditAction::SETTLEMENT_CHECKED, $settlement, [
                'diajukan' => $settlement->requested_count, 'lolos' => $accepted['count'], 'total' => $accepted['total'],
            ]);

            return $accepted['count'] > 0;
        });
    }

    /**
     * Batalkan selama uangnya belum keluar. Menarik pengajuan pengeluarannya; penarikan ikut batal lewat onExpenseChanged.
     * Yang belum diperiksa kasir belum punya pengajuan, jadi langsung dibatalkan.
     *
     * @throws PartnerException
     */
    public function cancel(Settlement $settlement, ?string $reason): void
    {
        $reason = self::squish((string) $reason);

        if (mb_strlen($reason) < self::REASON_MIN_LENGTH || mb_strlen($reason) > self::REASON_MAX_LENGTH) {
            throw PartnerException::make('reason', 'Alasan wajib diisi, '.self::REASON_MIN_LENGTH.'–'.self::REASON_MAX_LENGTH.' karakter.');
        }

        DB::transaction(function () use ($settlement, $reason): void {
            // Belum diperiksa: dikunci dan dibaca ulang, karena kasir bisa sedang memeriksanya.
            if ($settlement->status === SettlementStatus::Requested) {
                $target = $this->lockRequested($settlement->id, 'Penarikan ini baru saja diperiksa atau dibatalkan. Muat ulang halaman.');
                $target->forceFill(['status' => SettlementStatus::Cancelled, 'cancel_reason' => $reason])->save();
                $this->release($target);
                $this->record(PartnerAuditAction::SETTLEMENT_CANCELLED, $target, ['total' => $target->total]);

                return;
            }

            try {
                $this->expenses->withdraw($settlement->tenant_id, LinkedExpenses::SOURCE_PARTNER, $settlement->id, $reason);
            } catch (ExpenseRejected $exception) {
                throw PartnerException::make('form', $exception->getMessage());
            }
        });
    }

    /**
     * Jawaban penanggung jawab mitra sesudah dibayar (§7.2 butir 6): diterima, atau belum beserta alasannya. Tidak
     * membuat jurnal. "Belum" bisa berubah menjadi "diterima"; "diterima" tidak bisa ditarik lagi.
     *
     * @throws PartnerException
     */
    public function answerReceipt(string $settlementId, ReceiptStatus $answer, ?string $reason, string $actorId): void
    {
        $reason = $answer === ReceiptStatus::Received ? null : self::squish((string) $reason);

        if ($reason !== null && (mb_strlen($reason) < self::REASON_MIN_LENGTH || mb_strlen($reason) > self::REASON_MAX_LENGTH)) {
            throw PartnerException::make('reason', 'Alasan wajib diisi, '.self::REASON_MIN_LENGTH.'–'.self::REASON_MAX_LENGTH.' karakter.');
        }

        DB::transaction(function () use ($settlementId, $answer, $reason, $actorId): void {
            $settlement = Settlement::query()->withoutGlobalScope('tenant')->whereKey($settlementId)->lockForUpdate()->firstOrFail();

            if ($settlement->status !== SettlementStatus::Paid) {
                throw PartnerException::make('form', 'Penarikan ini belum dibayar atau pembayarannya dibatalkan. Muat ulang halaman.');
            }

            if ($settlement->receipt_status === ReceiptStatus::Received) {
                throw PartnerException::make('form', 'Uang penarikan ini sudah dikonfirmasi diterima.');
            }

            if ($settlement->receipt_status === $answer) {
                throw PartnerException::make('form', 'Laporan belum diterima sudah dikirim. Pesantren sedang memeriksanya.');
            }

            $settlement->forceFill(['receipt_status' => $answer, 'receipt_note' => $reason, 'receipt_at' => now(), 'receipt_by' => $actorId, 'receipt_remind_on' => null])->save();
            $this->record($answer === ReceiptStatus::Received ? PartnerAuditAction::RECEIPT_CONFIRMED : PartnerAuditAction::RECEIPT_DISPUTED, $settlement, ['total' => $settlement->total]);

            if ($answer === ReceiptStatus::NotReceived) {
                $this->notifications->receiptDisputed($settlement, $actorId);
            }
        });
    }

    /**
     * Ingatkan mitra yang belum menjawab, sekali per pembayaran; tidak pernah dianggap diterima otomatis.
     *
     * @return int jumlah penarikan yang diingatkan
     */
    public function remindReceipts(string $today): int
    {
        $count = 0;

        foreach (DB::table('pt_settlements')->where('receipt_remind_on', '<=', $today)->orderBy('receipt_remind_on')->orderBy('id')->limit(200)->pluck('id') as $id) {
            // Ditandai dulu, supaya dua proses bersamaan tidak mengingatkan dua kali.
            if (DB::table('pt_settlements')->where('id', $id)->whereNotNull('receipt_remind_on')->update(['receipt_remind_on' => null]) === 0) {
                continue;
            }

            $this->notifications->receiptReminder(Settlement::query()->withoutGlobalScope('tenant')->whereKey($id)->firstOrFail());
            $count++;
        }

        return $count;
    }

    /**
     * Pengajuan pengeluarannya disetujui, dibayar, ditutup, atau realisasinya dibatalkan (di transaksi Finance).
     */
    public function onExpenseChanged(LinkedExpenseChanged $event): void
    {
        if ($event->source !== LinkedExpenses::SOURCE_PARTNER) {
            return;
        }

        $settlement = Settlement::query()->withoutGlobalScope('tenant')->where('tenant_id', $event->tenantId)->whereKey($event->sourceId)->lockForUpdate()->firstOrFail();
        $previous = $settlement->status;

        // Sudah dikonfirmasi mitra → pembayarannya tidak bisa dibatalkan (§7.2 butir 8).
        if ($previous === SettlementStatus::Paid && $settlement->receipt_status === ReceiptStatus::Received) {
            throw new ExpenseRejected("Mitra sudah mengonfirmasi uang {$settlement->number} diterima, jadi pembayarannya tidak bisa dibatalkan.");
        }

        [$settlement->status, $action] = match ($event->status) {
            LinkedExpenseChanged::PAID => [SettlementStatus::Paid, PartnerAuditAction::SETTLEMENT_PAID],
            LinkedExpenseChanged::CLOSED => [SettlementStatus::Cancelled, PartnerAuditAction::SETTLEMENT_CANCELLED],
            default => [SettlementStatus::Approved, $previous === SettlementStatus::Paid ? PartnerAuditAction::SETTLEMENT_REOPENED : PartnerAuditAction::SETTLEMENT_APPROVED],
        };
        $settlement->forceFill([
            'paid_on' => $event->status === LinkedExpenseChanged::PAID ? $event->date : null,
            'cancel_reason' => $event->status === LinkedExpenseChanged::CLOSED ? mb_substr((string) $event->note, 0, 220) : null,
            // Pembayaran baru = jawaban baru; laporan "belum diterima" ikut hilang saat pembayarannya dibatalkan.
            'receipt_status' => null, 'receipt_note' => null, 'receipt_at' => null, 'receipt_by' => null,
            'receipt_remind_on' => $event->status === LinkedExpenseChanged::PAID ? BusinessClock::today()->addDays(self::RECEIPT_REMIND_DAYS)->toDateString() : null,
        ])->save();

        // Haknya bebas lagi dan bisa masuk settlement berikutnya (MT-U8).
        if ($settlement->status === SettlementStatus::Cancelled) {
            $this->release($settlement);
        }

        $this->record($action, $settlement, ['total' => $settlement->total]);

        if ($settlement->status === SettlementStatus::Paid) {
            $this->notifications->settlementPaid($settlement);
        }
    }

    /**
     * Nomor penarikan mitra yang belum selesai, untuk menolak penonaktifan (§5 butir 1).
     *
     * @return list<string>
     */
    public static function unfinished(string $tenantId, string $partnerId, ?string $organizationId = null): array
    {
        $numbers = [];

        foreach (DB::table('pt_settlements')->where('tenant_id', $tenantId)->where('partner_id', $partnerId)
            ->when($organizationId !== null, fn (Builder $query) => $query->where('organization_id', $organizationId))
            ->whereIn('status', SettlementStatus::UNFINISHED)->orderBy('number')->pluck('number') as $number) {
            $numbers[] = (string) $number;
        }

        return $numbers;
    }

    /**
     * Tanggal cutoff tidak boleh di masa depan: hak bulan mendatang belum boleh dibayarkan (OD-MT-10).
     *
     * @throws PartnerException
     */
    public static function cutoff(string $value): string
    {
        $valid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4));

        if (! $valid || $value > BusinessClock::todayString()) {
            throw PartnerException::make('cutoff_on', 'Isi tanggal yang benar dan tidak melewati hari ini.');
        }

        return $value;
    }

    /**
     * @param  list<Item>  $items
     */
    private function store(Settlement $settlement, array $items): void
    {
        $settlement->save();

        foreach (array_chunk($items, 500) as $chunk) {
            DB::table('pt_settlement_items')->insert(array_map(fn (array $item): array => [
                'id' => (string) Str::uuid7(), 'tenant_id' => $settlement->tenant_id, 'settlement_id' => $settlement->id, 'entitlement_id' => $item['id'],
                'kind' => $item['kind'], 'description' => $item['description'], 'gross' => $item['gross'], 'fee' => $item['fee'], 'net' => $item['net'],
            ], $chunk));
            DB::table('pt_entitlements')->whereIn('id', array_column($chunk, 'id'))->update(['settlement_id' => $settlement->id, 'updated_at' => now()]);
        }
    }

    /** Haknya kembali ke saldo mitra. */
    private function release(Settlement $settlement): void
    {
        DB::table('pt_entitlements')->where('settlement_id', $settlement->id)->update(['settlement_id' => null, 'updated_at' => now()]);
    }

    /**
     * @throws PartnerException
     */
    private function lockRequested(string $settlementId, string $message): Settlement
    {
        $settlement = Settlement::query()->withoutGlobalScope('tenant')->whereKey($settlementId)->lockForUpdate()->firstOrFail();

        if ($settlement->status !== SettlementStatus::Requested) {
            throw PartnerException::make('form', $message);
        }

        return $settlement;
    }

    /**
     * @throws PartnerException
     */
    private function submitExpense(string $tenantId, string $organizationId, string $settlementId, string $number, string $partner, string $cutoffOn, int $total, string $actorId): string
    {
        try {
            return $this->expenses->submit(
                $tenantId, $organizationId, LinkedExpenses::SOURCE_PARTNER, $settlementId, "Penarikan {$number}", "/mitra/settlement/{$settlementId}",
                "Hak mitra {$partner} s.d. ".CarbonImmutable::parse($cutoffOn)->format('d-m-Y')." ({$number})", $total, $actorId,
            );
        } catch (ExpenseRejected $exception) {
            throw PartnerException::make('form', $exception->getMessage());
        }
    }

    private static function squish(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private function payable(string $tenantId, string $partnerId, string $organizationId, string $cutoffOn): Builder
    {
        return DB::table('pt_entitlements')
            ->where('tenant_id', $tenantId)->where('partner_id', $partnerId)->where('organization_id', $organizationId)
            ->whereNull('settlement_id')->whereNull('withdrawn_at')->where('available_on', '<=', $cutoffOn)
            ->orderBy('kind')->orderBy('available_on')->orderBy('description')->orderBy('id');
    }

    /**
     * @return Draft
     */
    private function compose(Builder $query): array
    {
        $items = [];
        $subtotals = [];
        $total = 0;

        foreach ($query->get(['id', 'kind', 'description', 'gross', 'fee', 'net']) as $row) {
            $kind = (string) $row->kind;
            $label = BusinessKind::from($kind)->label();
            $items[] = ['id' => (string) $row->id, 'kind' => $kind, 'kind_label' => $label, 'description' => (string) $row->description, 'gross' => (int) $row->gross, 'fee' => (int) $row->fee, 'net' => (int) $row->net];
            $subtotals[$kind] ??= ['kind_label' => $label, 'count' => 0, 'gross' => 0, 'fee' => 0, 'net' => 0];
            $subtotals[$kind]['count']++;
            $subtotals[$kind]['gross'] += (int) $row->gross;
            $subtotals[$kind]['fee'] += (int) $row->fee;
            $subtotals[$kind]['net'] += (int) $row->net;
            $total += (int) $row->net;
        }

        return ['items' => $items, 'subtotals' => array_values($subtotals), 'count' => count($items), 'total' => $total];
    }

    /** SET-YYYYMM-000001, urut per yayasan per bulan pembuatan. */
    private function nextNumber(string $tenantId): string
    {
        $prefix = 'SET-'.BusinessClock::today()->format('Ym').'-';
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ["partner-settlement-number:{$tenantId}:{$prefix}"]);
        $last = DB::table('pt_settlements')->where('tenant_id', $tenantId)->where('number', 'like', $prefix.'%')->max('number');

        return $prefix.str_pad((string) ((is_string($last) ? (int) substr($last, -6) : 0) + 1), 6, '0', STR_PAD_LEFT);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function record(string $action, Settlement $settlement, array $changes): void
    {
        $this->audit->record($action, 'partner_settlement', $settlement->id, ['nomor' => $settlement->number] + $changes, $settlement->organization_id, $settlement->tenant_id);
    }
}
