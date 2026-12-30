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
use Modules\Partner\Domain\Settlement\Settlement;
use Modules\Partner\Domain\Settlement\SettlementStatus;

/**
 * Buat & batalkan settlement (PRD-015 §7, MT-2). Izin `partner.settlements.manage` di lembaganya diperiksa pemanggil.
 *
 * Statusnya selalu mengikuti pengajuan pengeluaran di Finance (event LinkedExpenseChanged), tidak pernah diubah
 * langsung dari halaman, supaya settlement dan uang yang keluar tidak pernah berbeda cerita.
 *
 * @phpstan-type Item array{id: string, kind: string, kind_label: string, description: string, gross: int, fee: int, net: int}
 * @phpstan-type Draft array{items: list<Item>, subtotals: list<array{kind_label: string, count: int, gross: int, fee: int, net: int}>, count: int, total: int}
 */
final class ManageSettlements
{
    public const REASON_MIN_LENGTH = 5;

    public const REASON_MAX_LENGTH = 200;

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

            try {
                $expenseId = $this->expenses->submit(
                    $partner->tenant_id, $organizationId, LinkedExpenses::SOURCE_PARTNER, $settlement->id,
                    "Settlement {$number}", "/mitra/settlement/{$settlement->id}",
                    "Hak mitra {$partner->name} s.d. ".CarbonImmutable::parse($cutoffOn)->format('d-m-Y')." ({$number})", $draft['total'], $actorId,
                );
            } catch (ExpenseRejected $exception) {
                throw PartnerException::make('form', $exception->getMessage());
            }

            $settlement->fill([
                'tenant_id' => $partner->tenant_id, 'partner_id' => $partner->id, 'organization_id' => $organizationId, 'number' => $number,
                'cutoff_on' => $cutoffOn, 'total' => $draft['total'], 'item_count' => $draft['count'], 'status' => SettlementStatus::Waiting,
                'expense_request_id' => $expenseId, 'created_by' => $actorId,
            ]);
            $settlement->save();

            foreach (array_chunk($draft['items'], 500) as $chunk) {
                DB::table('pt_settlement_items')->insert(array_map(fn (array $item): array => [
                    'id' => (string) Str::uuid7(), 'tenant_id' => $partner->tenant_id, 'settlement_id' => $settlement->id, 'entitlement_id' => $item['id'],
                    'kind' => $item['kind'], 'description' => $item['description'], 'gross' => $item['gross'], 'fee' => $item['fee'], 'net' => $item['net'],
                ], $chunk));
                DB::table('pt_entitlements')->whereIn('id', array_column($chunk, 'id'))->update(['settlement_id' => $settlement->id, 'updated_at' => now()]);
            }

            $this->record(PartnerAuditAction::SETTLEMENT_CREATED, $settlement, ['mitra' => $partner->name, 'cutoff' => $cutoffOn, 'jumlah_hak' => $draft['count'], 'total' => $draft['total']]);

            return $settlement;
        });
    }

    /**
     * Batalkan selama uangnya belum keluar. Menarik pengajuan pengeluarannya; settlement ikut batal lewat onExpenseChanged.
     *
     * @throws PartnerException
     */
    public function cancel(Settlement $settlement, ?string $reason): void
    {
        $reason = trim((string) preg_replace('/\s+/u', ' ', (string) $reason));

        if (mb_strlen($reason) < self::REASON_MIN_LENGTH || mb_strlen($reason) > self::REASON_MAX_LENGTH) {
            throw PartnerException::make('reason', 'Alasan wajib diisi, '.self::REASON_MIN_LENGTH.'–'.self::REASON_MAX_LENGTH.' karakter.');
        }

        DB::transaction(function () use ($settlement, $reason): void {
            try {
                $this->expenses->withdraw($settlement->tenant_id, LinkedExpenses::SOURCE_PARTNER, $settlement->id, $reason);
            } catch (ExpenseRejected $exception) {
                throw PartnerException::make('form', $exception->getMessage());
            }
        });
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
        [$settlement->status, $action] = match ($event->status) {
            LinkedExpenseChanged::PAID => [SettlementStatus::Paid, PartnerAuditAction::SETTLEMENT_PAID],
            LinkedExpenseChanged::CLOSED => [SettlementStatus::Cancelled, PartnerAuditAction::SETTLEMENT_CANCELLED],
            default => [SettlementStatus::Approved, $previous === SettlementStatus::Paid ? PartnerAuditAction::SETTLEMENT_REOPENED : PartnerAuditAction::SETTLEMENT_APPROVED],
        };
        $settlement->forceFill([
            'paid_on' => $event->status === LinkedExpenseChanged::PAID ? $event->date : null,
            'cancel_reason' => $event->status === LinkedExpenseChanged::CLOSED ? mb_substr((string) $event->note, 0, 220) : null,
        ])->save();

        // Haknya bebas lagi dan bisa masuk settlement berikutnya (MT-U8).
        if ($settlement->status === SettlementStatus::Cancelled) {
            DB::table('pt_entitlements')->where('settlement_id', $settlement->id)->update(['settlement_id' => null, 'updated_at' => now()]);
        }

        $this->record($action, $settlement, ['total' => $settlement->total]);

        if ($settlement->status === SettlementStatus::Paid) {
            $this->notifications->settlementPaid($settlement);
        }
    }

    /**
     * Nomor settlement mitra yang belum selesai (menunggu atau disetujui), untuk menolak penonaktifan (§5 butir 1).
     *
     * @return list<string>
     */
    public static function unfinished(string $tenantId, string $partnerId, ?string $organizationId = null): array
    {
        $numbers = [];

        foreach (DB::table('pt_settlements')->where('tenant_id', $tenantId)->where('partner_id', $partnerId)
            ->when($organizationId !== null, fn (Builder $query) => $query->where('organization_id', $organizationId))
            ->whereIn('status', [SettlementStatus::Waiting->value, SettlementStatus::Approved->value])->orderBy('number')->pluck('number') as $number) {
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
