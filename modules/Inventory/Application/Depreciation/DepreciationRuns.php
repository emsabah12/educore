<?php

namespace Modules\Inventory\Application\Depreciation;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Finance\Contracts\LedgerPostingRejected;
use Modules\Finance\Contracts\LedgerPostings;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Domain\Asset\AssetStatus;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Writeoff\WriteoffStatus;
use stdClass;

/**
 * Proses penyusutan bulanan (PRD-013 IV-14b §18.4–18.5, OD-IV-63/64): satu bulan untuk seluruh yayasan, berurutan
 * mulai bulan tanggal mulai pembukuan. Tiap aset bernilai mendapat baris PENYUSUTAN (keadaan per satuan dibekukan);
 * penghapusan yang disetujui di bulan itu mendapat baris PENGHAPUSAN. Satu jurnal `ASET` per lembaga buku, akhir bulan.
 *
 * Jumlah satuan bulan M = satuan yang masih dimiliki sekarang + satuan yang dihapuskan sejak awal bulan M (masih
 * dimiliki selama M). Aset tanpa keadaan terproses: bulan sebelum tanggal mulai pembukuan dihitung tetapi tidak dijurnal;
 * bulan sejak tanggal mulai yang terlewat (mis. aset dicatat terlambat) ikut dijurnal di bulan M [ASUMSI].
 *
 * @phpstan-import-type UnitState from DepreciationStates
 *
 * @phpstan-type RunLine array{asset_id: string, code: string, name: string, organization_id: string, ledger_organization_id: string|null, category_id: string, kind: string, quantity: int, amount: int, cost: int, accumulated: int, loss: int, writeoff_id: string|null, asset_account_id: string|null, accumulated_account_id: string|null, expense_account_id: string|null, unit_accumulated: int|null, months_done: int|null, book_at_fiscal_start: int|null}
 * @phpstan-type JournalLine array{account_id: string, organization_id: string|null, debit: int, credit: int}
 * @phpstan-type Computation array{index: int, lines: list<RunLine>, journals: array<string, list<JournalLine>>, no_value: int, missing_accounts: bool}
 */
final class DepreciationRuns
{
    public const STATUS_PROCESSED = 'DIPROSES';

    public const STATUS_VOIDED = 'DIBATALKAN';

    /** @var array<string, string|null> */
    private array $ledgerOrganizations = [];

    public function __construct(
        private readonly LedgerPostings $ledger,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Jadwal: bulan berikutnya yang boleh diproses dan apakah sudah jatuh tempo.
     *
     * @return array{active: bool, start: string|null, locked_through: string|null, next: string|null, through: string, due: int, last: string|null}
     */
    public function schedule(string $tenantId): array
    {
        $status = $this->ledger->status($tenantId);
        $today = BusinessClock::todayString();
        $through = DepreciationSchedule::index((int) substr($today, 0, 4), (int) substr($today, 5, 2)) - 1;
        $lastMonth = DB::table('inv_depreciation_runs')->where('tenant_id', $tenantId)->where('status', self::STATUS_PROCESSED)->max('month');
        $last = $lastMonth === null ? null : DepreciationSchedule::parse(substr((string) $lastMonth, 0, 10));
        $start = $status['start_date'] === null ? null : DepreciationSchedule::parse($status['start_date']);
        $next = $last !== null ? $last + 1 : $start;

        return [
            'active' => $status['active'],
            'start' => $start === null ? null : DepreciationSchedule::label($start),
            'locked_through' => $status['locked_through'],
            'next' => $next === null ? null : DepreciationSchedule::label($next),
            'through' => DepreciationSchedule::label($through),
            'due' => $status['active'] && $next !== null ? max(0, $through - $next + 1) : 0,
            'last' => $last === null ? null : DepreciationSchedule::label($last),
        ];
    }

    /**
     * Hitung satu bulan (pratinjau & proses memakai hitungan yang sama).
     *
     * @return Computation
     */
    public function compute(string $tenantId, int $index, int $startIndex): array
    {
        $fiscal = $this->ledger->fiscalStartMonth($tenantId);
        $timezone = BusinessClock::timezone();
        $monthStart = CarbonImmutable::createFromFormat('!Y-m-d', DepreciationSchedule::firstDay($index), $timezone);
        $nextStart = CarbonImmutable::createFromFormat('!Y-m-d', DepreciationSchedule::firstDay($index + 1), $timezone);
        $lastDay = DepreciationSchedule::lastDay($index);
        $owned = array_map(fn (AssetStatus $status): string => $status->value, AssetBookValues::OWNED);
        $defaults = $this->ledger->accountIdsByCode($tenantId, [LedgerPostings::DEFAULT_EQUIPMENT, LedgerPostings::DEFAULT_ACCUMULATED, LedgerPostings::DEFAULT_DEPRECIATION_EXPENSE, LedgerPostings::DEFAULT_DISPOSAL_LOSS]);
        $lossAccount = $defaults[LedgerPostings::DEFAULT_DISPOSAL_LOSS] ?? null;

        // Penghapusan disetujui sejak awal bulan M: satuannya masih dimiliki selama M.
        $later = [];
        $disposals = [];

        if ($monthStart !== null && $nextStart !== null) {
            foreach (DB::table('inv_writeoff_items as i')->join('inv_writeoffs as w', 'w.id', '=', 'i.writeoff_id')
                ->where('w.tenant_id', $tenantId)->where('w.status', WriteoffStatus::Approved->value)->where('w.decided_at', '>=', $monthStart)
                ->get(['i.asset_id', 'i.writeoff_id', 'w.decided_at', DB::raw('i.qty_good + i.qty_minor + i.qty_major as quantity')]) as $item) {
                $assetId = (string) $item->asset_id;
                $later[$assetId] = ($later[$assetId] ?? 0) + (int) $item->quantity;

                if (CarbonImmutable::parse((string) $item->decided_at)->lessThan($nextStart)) {
                    $disposals[$assetId][] = ['writeoff_id' => (string) $item->writeoff_id, 'quantity' => (int) $item->quantity];
                }
            }
        }

        $assets = DB::table('inv_assets as a')->join('inv_categories as c', 'c.id', '=', 'a.category_id')
            ->where('a.tenant_id', $tenantId)->where('a.acquired_on', '<=', $lastDay)
            ->where(fn ($query) => $query->whereIn('a.status', $owned)->orWhereIn('a.id', array_keys($later)))
            ->orderBy('a.code')
            ->get([
                'a.id', 'a.code', 'a.name', 'a.organization_id', 'a.category_id', 'a.status', 'a.acquired_on', 'a.unit_value',
                'a.depreciation_method', 'a.useful_life_months', 'a.residual_value', DB::raw('a.qty_good + a.qty_minor + a.qty_major as quantity'),
                'c.depreciation_method as category_method', 'c.useful_life_months as category_life',
                'c.asset_account_id', 'c.accumulated_account_id', 'c.expense_account_id',
            ]);

        $valued = $assets->filter(fn (object $asset): bool => $asset->unit_value !== null && (int) $asset->unit_value > 0);
        $states = DepreciationStates::latest(array_values($valued->pluck('id')->map(fn (mixed $id): string => (string) $id)->all()));
        $lines = [];
        $noValue = 0;
        $missingAccounts = false;

        foreach ($assets as $asset) {
            $assetId = (string) $asset->id;
            $quantity = (in_array((string) $asset->status, $owned, true) ? (int) $asset->quantity : 0) + ($later[$assetId] ?? 0);

            if ($quantity <= 0) {
                continue;
            }

            if ($asset->unit_value === null || (int) $asset->unit_value <= 0) {
                $noValue++;

                continue;
            }

            $unitValue = (int) $asset->unit_value;
            [$method, $life, $residual] = AssetBookValues::settingsFrom(
                $asset->depreciation_method === null ? null : (string) $asset->depreciation_method,
                $asset->useful_life_months === null ? null : (int) $asset->useful_life_months,
                $asset->residual_value === null ? null : (int) $asset->residual_value,
                $asset->category_method === null ? null : (string) $asset->category_method,
                $asset->category_life === null ? null : (int) $asset->category_life,
            );
            $acquired = (string) $asset->acquired_on;
            $first = DepreciationSchedule::index((int) substr($acquired, 0, 4), (int) substr($acquired, 5, 2)) + 1;
            $state = $states[$assetId] ?? null;

            if ($state !== null && $state['index'] < $index) {
                $base = $state;
                $from = $state['index'] + 1;
            } else {
                // Bulan sebelum tanggal mulai pembukuan: dihitung untuk akumulasi, tidak dijurnal (§18.4).
                $base = DepreciationSchedule::run($unitValue, $residual, $method, $life, $first, $startIndex - 1, $fiscal);
                $from = max($first, $startIndex);
            }

            $after = DepreciationSchedule::run($unitValue, $residual, $method, $life, $from, $index, $fiscal, [
                'accumulated' => $base['accumulated'], 'months_done' => $base['months_done'], 'book_at_fiscal_start' => $base['book_at_fiscal_start'],
            ]);
            $unitAmount = $after['accumulated'] - $base['accumulated'];
            $ledgerOrganization = $this->ledgerOrganization($tenantId, (string) $asset->organization_id);
            $accounts = [
                'asset_account_id' => $asset->asset_account_id === null ? ($defaults[LedgerPostings::DEFAULT_EQUIPMENT] ?? null) : (string) $asset->asset_account_id,
                'accumulated_account_id' => $asset->accumulated_account_id === null ? ($defaults[LedgerPostings::DEFAULT_ACCUMULATED] ?? null) : (string) $asset->accumulated_account_id,
                'expense_account_id' => $asset->expense_account_id === null ? ($defaults[LedgerPostings::DEFAULT_DEPRECIATION_EXPENSE] ?? null) : (string) $asset->expense_account_id,
            ];
            $common = [
                'asset_id' => $assetId, 'code' => (string) $asset->code, 'name' => (string) $asset->name,
                'organization_id' => (string) $asset->organization_id, 'ledger_organization_id' => $ledgerOrganization, 'category_id' => (string) $asset->category_id,
            ] + $accounts;

            $lines[] = $common + [
                'kind' => DepreciationStates::KIND_DEPRECIATION, 'quantity' => $quantity, 'amount' => $unitAmount * $quantity,
                'cost' => $unitValue * $quantity, 'accumulated' => $after['accumulated'] * $quantity, 'loss' => 0, 'writeoff_id' => null,
                'unit_accumulated' => $after['accumulated'], 'months_done' => $after['months_done'], 'book_at_fiscal_start' => $after['book_at_fiscal_start'],
            ];

            if ($unitAmount > 0 && ($accounts['expense_account_id'] === null || $accounts['accumulated_account_id'] === null)) {
                $missingAccounts = true;
            }

            // Penghapusan bulan ini: sesudah penyusutan bulan ini (§18.5).
            foreach ($disposals[$assetId] ?? [] as $disposal) {
                $cost = $unitValue * $disposal['quantity'];
                $accumulated = min($cost, $after['accumulated'] * $disposal['quantity']);
                $lines[] = $common + [
                    'kind' => DepreciationStates::KIND_DISPOSAL, 'quantity' => $disposal['quantity'], 'amount' => 0,
                    'cost' => $cost, 'accumulated' => $accumulated, 'loss' => $cost - $accumulated, 'writeoff_id' => $disposal['writeoff_id'],
                    'unit_accumulated' => null, 'months_done' => null, 'book_at_fiscal_start' => null,
                ];

                if ($accounts['asset_account_id'] === null || $accounts['accumulated_account_id'] === null || ($cost > $accumulated && $lossAccount === null)) {
                    $missingAccounts = true;
                }
            }
        }

        return ['index' => $index, 'lines' => $lines, 'journals' => $this->journalLines($lines, $lossAccount), 'no_value' => $noValue, 'missing_accounts' => $missingAccounts];
    }

    /**
     * Pratinjau bulan berikutnya (null bila pembukuan belum aktif atau belum ada bulan lengkap).
     *
     * @param  list<string>|null  $organizations  saringan lembaga pemilik (null = semua)
     * @return array<string, mixed>|null
     */
    public function preview(string $tenantId, ?array $organizations = null): ?array
    {
        $schedule = $this->schedule($tenantId);
        $index = $schedule['next'] === null ? null : DepreciationSchedule::parse($schedule['next']);
        $start = $schedule['start'] === null ? null : DepreciationSchedule::parse($schedule['start']);

        if (! $schedule['active'] || $index === null || $start === null || $schedule['due'] === 0) {
            return null;
        }

        $computed = $this->compute($tenantId, $index, $start);
        $lines = $organizations === null ? $computed['lines'] : array_values(array_filter($computed['lines'], fn (array $line): bool => in_array($line['organization_id'], $organizations, true)));
        $organizationNames = $this->organizationNames(array_column($lines, 'organization_id'));
        $categoryNames = DB::table('inv_categories')->whereIn('id', array_unique(array_column($lines, 'category_id')))->pluck('name', 'id')->all();
        $groups = [];
        $disposals = [];

        foreach ($lines as $line) {
            if ($line['kind'] === DepreciationStates::KIND_DISPOSAL) {
                $disposals[] = [
                    'code' => $line['code'], 'name' => $line['name'], 'organization' => $organizationNames[$line['organization_id']] ?? '—',
                    'quantity' => $line['quantity'], 'cost' => $line['cost'], 'accumulated' => $line['accumulated'], 'loss' => $line['loss'],
                ];

                continue;
            }

            $key = $line['organization_id'].'|'.$line['category_id'];
            $groups[$key] ??= ['organization' => $organizationNames[$line['organization_id']] ?? '—', 'category' => (string) ($categoryNames[$line['category_id']] ?? '—'), 'assets' => 0, 'amount' => 0];
            $groups[$key]['assets']++;
            $groups[$key]['amount'] += $line['amount'];
        }

        usort($groups, fn (array $a, array $b): int => strnatcasecmp($a['organization'].$a['category'], $b['organization'].$b['category']));
        $locked = $schedule['locked_through'] !== null && DepreciationSchedule::lastDay($index) <= $schedule['locked_through'];

        return [
            'month' => DepreciationSchedule::label($index),
            'label' => DepreciationSchedule::monthName($index),
            'groups' => $groups,
            'disposals' => $disposals,
            'total' => array_sum(array_column($groups, 'amount')),
            'journals' => $organizations === null ? $this->journalPreview($tenantId, $computed['journals']) : [],
            'warnings' => array_values(array_filter([
                $computed['no_value'] > 0 ? "{$computed['no_value']} aset tanpa nilai perolehan tidak disusutkan." : null,
                $locked ? 'Periode '.DepreciationSchedule::monthName($index).' sudah dikunci di Pembukuan; buka kunci dulu untuk memproses.' : null,
                $computed['missing_accounts'] ? 'Akun penyusutan belum lengkap (COA Pembukuan belum dibuat atau akun kategori tidak ada).' : null,
            ])),
        ];
    }

    /**
     * Proses satu bulan: harus bulan berikutnya yang jatuh tempo. Semua atau tidak sama sekali.
     *
     * @throws InventoryException
     */
    public function process(string $tenantId, string $month, ?string $actorId): string
    {
        return DB::transaction(function () use ($tenantId, $month, $actorId): string {
            // Satu proses penyusutan per yayasan pada satu waktu.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['inv_depreciation:'.$tenantId]);
            $schedule = $this->schedule($tenantId);
            $index = DepreciationSchedule::parse($month);
            $next = $schedule['next'] === null ? null : DepreciationSchedule::parse($schedule['next']);
            $start = $schedule['start'] === null ? null : DepreciationSchedule::parse($schedule['start']);

            if (! $schedule['active'] || $next === null || $start === null) {
                throw InventoryException::make('form', 'Pembukuan belum aktif. Atur tanggal mulai pembukuan dulu.');
            }

            if ($index === null || $index !== $next) {
                throw InventoryException::make('form', 'Bulan yang bisa diproses sekarang hanya '.DepreciationSchedule::monthName($next).' (berurutan, satu kali per bulan).');
            }

            if ($schedule['due'] === 0) {
                throw InventoryException::make('form', DepreciationSchedule::monthName($index).' belum selesai; penyusutan diproses sesudah akhir bulan.');
            }

            $computed = $this->compute($tenantId, $index, $start);

            if ($computed['missing_accounts']) {
                throw InventoryException::make('form', 'Akun penyusutan belum lengkap. Buat COA Pembukuan atau periksa akun kategori aset.');
            }

            $runId = (string) Str::uuid7();
            $depreciation = array_values(array_filter($computed['lines'], fn (array $line): bool => $line['kind'] === DepreciationStates::KIND_DEPRECIATION));
            $disposal = array_values(array_filter($computed['lines'], fn (array $line): bool => $line['kind'] === DepreciationStates::KIND_DISPOSAL));
            $total = array_sum(array_column($depreciation, 'amount'));

            DB::table('inv_depreciation_runs')->insert([
                'id' => $runId, 'tenant_id' => $tenantId, 'month' => DepreciationSchedule::firstDay($index), 'status' => self::STATUS_PROCESSED,
                'asset_count' => count(array_filter($depreciation, fn (array $line): bool => $line['amount'] > 0)),
                'depreciation_total' => $total, 'disposal_count' => count($disposal), 'disposal_cost' => array_sum(array_column($disposal, 'cost')),
                'processed_by' => $actorId, 'processed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);

            foreach (array_chunk($computed['lines'], 500) as $chunk) {
                DB::table('inv_depreciation_lines')->insert(array_map(fn (array $line): array => [
                    'id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'run_id' => $runId, 'month' => DepreciationSchedule::firstDay($index),
                ] + array_diff_key($line, ['code' => true, 'name' => true]), $chunk));
            }

            $hasDisposal = $disposal !== [];
            $description = ($hasDisposal ? 'Penyusutan & penghapusan aset ' : 'Penyusutan aset ').DepreciationSchedule::monthName($index);

            foreach ($computed['journals'] as $organizationKey => $journalLines) {
                $recordId = (string) Str::uuid7();
                $organizationId = $organizationKey === '' ? null : $organizationKey;

                try {
                    $journalId = $this->ledger->post($tenantId, $recordId, DepreciationSchedule::lastDay($index), $description, $journalLines, $actorId);
                } catch (LedgerPostingRejected $exception) {
                    throw InventoryException::make('form', $exception->getMessage());
                }

                DB::table('inv_depreciation_journals')->insert([
                    'id' => $recordId, 'tenant_id' => $tenantId, 'run_id' => $runId, 'organization_id' => $organizationId,
                    'journal_id' => $journalId, 'amount' => array_sum(array_column($journalLines, 'debit')),
                ]);
            }

            $this->audit->record(InventoryAuditAction::DEPRECIATION_PROCESSED, InventoryAuditAction::SUBJECT_DEPRECIATION_RUN, $runId, [
                'bulan' => DepreciationSchedule::label($index), 'aset' => count($depreciation), 'total' => $total, 'penghapusan' => count($disposal),
            ], organizationId: null, tenantId: $tenantId);

            return $runId;
        });
    }

    /**
     * Batalkan proses terakhir: jurnalnya BATAL (ditolak bila periode terkunci), baris penyusutannya dihapus.
     *
     * @throws InventoryException
     */
    public function void(string $tenantId, string $runId, mixed $reason, ?string $actorId): void
    {
        $reason = trim(is_string($reason) ? $reason : '');

        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 300) {
            throw InventoryException::make('reason', 'Alasan pembatalan 5–300 karakter.');
        }

        DB::transaction(function () use ($tenantId, $runId, $reason, $actorId): void {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['inv_depreciation:'.$tenantId]);
            $run = DB::table('inv_depreciation_runs')->where('tenant_id', $tenantId)->where('id', $runId)->lockForUpdate()->first();

            if ($run === null || (string) $run->status !== self::STATUS_PROCESSED) {
                throw InventoryException::make('form', 'Proses penyusutan ini tidak ditemukan atau sudah dibatalkan.');
            }

            $latest = DB::table('inv_depreciation_runs')->where('tenant_id', $tenantId)->where('status', self::STATUS_PROCESSED)->max('month');

            if ((string) $latest !== (string) $run->month) {
                throw InventoryException::make('form', 'Hanya proses bulan terakhir yang bisa dibatalkan. Batalkan bulan sesudahnya dulu.');
            }

            foreach (DB::table('inv_depreciation_journals')->where('run_id', $runId)->pluck('journal_id') as $journalId) {
                try {
                    $this->ledger->void($tenantId, (string) $journalId, 'Proses penyusutan dibatalkan: '.$reason);
                } catch (LedgerPostingRejected $exception) {
                    throw InventoryException::make('form', $exception->getMessage());
                }
            }

            DB::table('inv_depreciation_lines')->where('run_id', $runId)->delete();
            DB::table('inv_depreciation_runs')->where('id', $runId)->update([
                'status' => self::STATUS_VOIDED, 'voided_by' => $actorId, 'voided_at' => now(), 'void_reason' => $reason, 'updated_at' => now(),
            ]);

            $this->audit->record(InventoryAuditAction::DEPRECIATION_VOIDED, InventoryAuditAction::SUBJECT_DEPRECIATION_RUN, $runId, [
                'bulan' => substr((string) $run->month, 0, 7), 'alasan' => $reason,
            ], organizationId: null, tenantId: $tenantId);
        });
    }

    /**
     * Riwayat proses, terbaru dulu.
     *
     * @return list<array<string, mixed>>
     */
    public function runs(string $tenantId): array
    {
        $runs = DB::table('inv_depreciation_runs as r')
            ->leftJoin('memberships as pm', 'pm.id', '=', 'r.processed_by')->leftJoin('persons as pu', 'pu.id', '=', 'pm.person_id')
            ->leftJoin('memberships as vm', 'vm.id', '=', 'r.voided_by')->leftJoin('persons as vu', 'vu.id', '=', 'vm.person_id')
            ->where('r.tenant_id', $tenantId)->orderByDesc('r.month')->orderByDesc('r.processed_at')->limit(36)
            ->get(['r.*', 'pu.name as processed_by_name', 'vu.name as voided_by_name']);
        $journals = DB::table('inv_depreciation_journals')->whereIn('run_id', $runs->pluck('id'))->get()->groupBy('run_id');
        $organizationNames = $this->organizationNames(array_values(array_filter($journals->flatten()->pluck('organization_id')->map(fn (mixed $id): string => (string) $id)->all())));
        $latest = $runs->firstWhere('status', self::STATUS_PROCESSED);
        $rows = [];

        foreach ($runs as $run) {
            $index = (int) DepreciationSchedule::parse(substr((string) $run->month, 0, 10));
            $rows[] = [
                'id' => (string) $run->id,
                'month' => DepreciationSchedule::label($index),
                'label' => DepreciationSchedule::monthName($index),
                'status' => (string) $run->status,
                'asset_count' => (int) $run->asset_count,
                'depreciation_total' => (int) $run->depreciation_total,
                'disposal_count' => (int) $run->disposal_count,
                'disposal_cost' => (int) $run->disposal_cost,
                'processed_by' => $run->processed_by_name === null ? null : (string) $run->processed_by_name,
                'processed_at' => (string) $run->processed_at,
                'voided_by' => $run->voided_by_name === null ? null : (string) $run->voided_by_name,
                'voided_at' => $run->voided_at === null ? null : (string) $run->voided_at,
                'void_reason' => $run->void_reason === null ? null : (string) $run->void_reason,
                'can_void' => $latest !== null && $latest->id === $run->id,
                'journals' => array_values(array_map(fn (stdClass $journal): array => [
                    'journal_id' => (string) $journal->journal_id,
                    'organization' => $journal->organization_id === null ? 'Yayasan' : ($organizationNames[(string) $journal->organization_id] ?? '—'),
                    'amount' => (int) $journal->amount,
                ], ($journals->get($run->id) ?? collect())->all())),
            ];
        }

        return $rows;
    }

    /**
     * Ringkasan saldo aset tetap pada tanggal mulai pembukuan (§18.6): bantuan jurnal saldo awal, per lembaga buku × akun.
     *
     * @return list<array{organization: string, account: string, cost: int, accumulated: int, book: int, assets: int}>
     */
    public function openingSummary(string $tenantId): array
    {
        $schedule = $this->schedule($tenantId);
        $start = $schedule['start'] === null ? null : DepreciationSchedule::parse($schedule['start']);

        if ($start === null) {
            return [];
        }

        $timezone = BusinessClock::timezone();
        $startAt = CarbonImmutable::createFromFormat('!Y-m-d', DepreciationSchedule::firstDay($start), $timezone);
        $owned = array_map(fn (AssetStatus $status): string => $status->value, AssetBookValues::OWNED);
        $later = $startAt === null ? [] : DB::table('inv_writeoff_items as i')->join('inv_writeoffs as w', 'w.id', '=', 'i.writeoff_id')
            ->where('w.tenant_id', $tenantId)->where('w.status', WriteoffStatus::Approved->value)->where('w.decided_at', '>=', $startAt)
            ->groupBy('i.asset_id')->selectRaw('i.asset_id, sum(i.qty_good + i.qty_minor + i.qty_major) as quantity')->pluck('quantity', 'i.asset_id')->all();
        $fiscal = $this->ledger->fiscalStartMonth($tenantId);
        $defaults = $this->ledger->accountIdsByCode($tenantId, [LedgerPostings::DEFAULT_EQUIPMENT, LedgerPostings::DEFAULT_ACCUMULATED]);
        // Akumulasi sebelum bulan mulai dari baris bulan mulai (bila sudah diproses), supaya tidak bergeser bila pengaturan diubah.
        $frozen = DB::table('inv_depreciation_lines as l')->join('inv_depreciation_runs as r', 'r.id', '=', 'l.run_id')
            ->where('r.tenant_id', $tenantId)->where('r.status', self::STATUS_PROCESSED)->where('l.month', DepreciationSchedule::firstDay($start))
            ->where('l.kind', DepreciationStates::KIND_DEPRECIATION)->get(['l.asset_id', 'l.unit_accumulated', 'l.amount', 'l.quantity'])->keyBy('asset_id');
        $groups = [];

        foreach (DB::table('inv_assets as a')->join('inv_categories as c', 'c.id', '=', 'a.category_id')
            ->where('a.tenant_id', $tenantId)->where('a.acquired_on', '<', DepreciationSchedule::firstDay($start))
            ->whereNotNull('a.unit_value')->where('a.unit_value', '>', 0)
            ->where(fn ($query) => $query->whereIn('a.status', $owned)->orWhereIn('a.id', array_keys($later)))
            ->get(['a.id', 'a.organization_id', 'a.status', 'a.acquired_on', 'a.unit_value', 'a.depreciation_method', 'a.useful_life_months', 'a.residual_value',
                DB::raw('a.qty_good + a.qty_minor + a.qty_major as quantity'), 'c.depreciation_method as category_method', 'c.useful_life_months as category_life',
                'c.asset_account_id', 'c.accumulated_account_id']) as $asset) {
            $quantity = (in_array((string) $asset->status, $owned, true) ? (int) $asset->quantity : 0) + (int) ($later[(string) $asset->id] ?? 0);

            if ($quantity <= 0) {
                continue;
            }

            $unitValue = (int) $asset->unit_value;
            $line = $frozen->get($asset->id);

            if ($line !== null && (int) $line->quantity > 0) {
                $unitAccumulated = (int) $line->unit_accumulated - intdiv((int) $line->amount, (int) $line->quantity);
            } else {
                [$method, $life, $residual] = AssetBookValues::settingsFrom(
                    $asset->depreciation_method === null ? null : (string) $asset->depreciation_method,
                    $asset->useful_life_months === null ? null : (int) $asset->useful_life_months,
                    $asset->residual_value === null ? null : (int) $asset->residual_value,
                    $asset->category_method === null ? null : (string) $asset->category_method,
                    $asset->category_life === null ? null : (int) $asset->category_life,
                );
                $acquired = (string) $asset->acquired_on;
                $first = DepreciationSchedule::index((int) substr($acquired, 0, 4), (int) substr($acquired, 5, 2)) + 1;
                $unitAccumulated = DepreciationSchedule::run($unitValue, $residual, $method, $life, $first, $start - 1, $fiscal)['accumulated'];
            }

            $organization = $this->ledgerOrganization($tenantId, (string) $asset->organization_id) ?? '';
            $assetAccount = $asset->asset_account_id === null ? ($defaults[LedgerPostings::DEFAULT_EQUIPMENT] ?? '') : (string) $asset->asset_account_id;
            $key = $organization.'|'.$assetAccount;
            $groups[$key] ??= ['organization_id' => $organization, 'account_id' => $assetAccount, 'cost' => 0, 'accumulated' => 0, 'assets' => 0];
            $groups[$key]['cost'] += $unitValue * $quantity;
            $groups[$key]['accumulated'] += $unitAccumulated * $quantity;
            $groups[$key]['assets']++;
        }

        return $this->labelGroups($tenantId, array_values($groups));
    }

    /**
     * Cek kecocokan (§18.6): nilai perolehan & akumulasi aset dimiliki vs saldo akun di buku besar, per lembaga buku × akun aset.
     *
     * @return array{rows: list<array<string, mixed>>, moved: list<array{code: string, name: string, from: string, to: string}>}
     */
    public function reconciliation(string $tenantId): array
    {
        $owned = array_map(fn (AssetStatus $status): string => $status->value, AssetBookValues::OWNED);
        $defaults = $this->ledger->accountIdsByCode($tenantId, [LedgerPostings::DEFAULT_EQUIPMENT, LedgerPostings::DEFAULT_ACCUMULATED]);
        $assets = DB::table('inv_assets as a')->join('inv_categories as c', 'c.id', '=', 'a.category_id')
            ->where('a.tenant_id', $tenantId)->whereIn('a.status', $owned)->whereNotNull('a.unit_value')->where('a.unit_value', '>', 0)
            ->get(['a.id', 'a.code', 'a.name', 'a.organization_id', 'a.unit_value', DB::raw('a.qty_good + a.qty_minor + a.qty_major as quantity'), 'c.asset_account_id', 'c.accumulated_account_id']);
        $states = DepreciationStates::latest(array_values($assets->pluck('id')->map(fn (mixed $id): string => (string) $id)->all()));
        // Lembaga buku terakhir tiap aset di baris penyusutan (untuk aset yang pindah lembaga sesudah disusutkan).
        $lastLedger = DB::table('inv_depreciation_lines')->selectRaw('DISTINCT ON (asset_id) asset_id, ledger_organization_id')
            ->where('tenant_id', $tenantId)->where('kind', DepreciationStates::KIND_DEPRECIATION)->orderBy('asset_id')->orderByDesc('month')
            ->get()->keyBy('asset_id');
        $groups = [];
        $moved = [];
        $accumulatedAccounts = [];

        foreach ($assets as $asset) {
            $assetId = (string) $asset->id;
            $organization = $this->ledgerOrganization($tenantId, (string) $asset->organization_id) ?? '';
            $assetAccount = $asset->asset_account_id === null ? ($defaults[LedgerPostings::DEFAULT_EQUIPMENT] ?? '') : (string) $asset->asset_account_id;
            $accumulatedAccount = $asset->accumulated_account_id === null ? ($defaults[LedgerPostings::DEFAULT_ACCUMULATED] ?? '') : (string) $asset->accumulated_account_id;
            $key = $organization.'|'.$assetAccount;
            $groups[$key] ??= ['organization_id' => $organization, 'account_id' => $assetAccount, 'cost' => 0, 'accumulated' => 0, 'assets' => 0];
            $groups[$key]['cost'] += (int) $asset->unit_value * (int) $asset->quantity;
            $groups[$key]['accumulated'] += ($states[$assetId]['accumulated'] ?? 0) * (int) $asset->quantity;
            $groups[$key]['assets']++;
            $accumulatedAccounts[$key][$accumulatedAccount] = true;

            $previous = $lastLedger->get($asset->id);

            if ($previous !== null && (string) ($previous->ledger_organization_id ?? '') !== $organization) {
                $names = $this->organizationNames(array_values(array_filter([(string) ($previous->ledger_organization_id ?? ''), $organization])));
                $moved[] = [
                    'code' => (string) $asset->code, 'name' => (string) $asset->name,
                    'from' => $previous->ledger_organization_id === null ? 'Yayasan' : ($names[(string) $previous->ledger_organization_id] ?? '—'),
                    'to' => $organization === '' ? 'Yayasan' : ($names[$organization] ?? '—'),
                ];
            }
        }

        $accountIds = array_column($groups, 'account_id');

        foreach ($accumulatedAccounts as $set) {
            $accountIds = array_merge($accountIds, array_map('strval', array_keys($set)));
        }

        $accountIds = array_values(array_unique(array_filter($accountIds)));
        $balances = [];

        foreach ($this->ledger->balances($tenantId, $accountIds, BusinessClock::todayString()) as $balance) {
            $balances[($balance['organization_id'] ?? '').'|'.$balance['account_id']] = $balance['balance'];
        }

        // Akun aset yang punya saldo di buku besar tetapi tidak ada asetnya tetap ditampilkan.
        foreach ($balances as $key => $balance) {
            [$organization, $account] = explode('|', $key, 2);

            if (! isset($groups[$key]) && in_array($account, array_column($groups, 'account_id'), true)) {
                $groups[$key] = ['organization_id' => $organization, 'account_id' => $account, 'cost' => 0, 'accumulated' => 0, 'assets' => 0];
            }
        }

        $rows = [];

        foreach ($this->labelGroups($tenantId, array_values($groups)) as $row) {
            $key = $row['organization_id'].'|'.$row['account_id'];
            $ledgerCost = $balances[$key] ?? 0;
            $ledgerAccumulated = 0;

            foreach (array_keys($accumulatedAccounts[$key] ?? []) as $account) {
                $ledgerAccumulated -= $balances[$row['organization_id'].'|'.$account] ?? 0;
            }

            $rows[] = $row + [
                'ledger_cost' => $ledgerCost,
                'cost_difference' => $row['cost'] - $ledgerCost,
                'ledger_accumulated' => $ledgerAccumulated,
                'accumulated_difference' => $row['accumulated'] - $ledgerAccumulated,
            ];
        }

        return ['rows' => $rows, 'moved' => $moved];
    }

    /**
     * Baris jurnal per lembaga buku ('' = Yayasan), dijumlah per akun.
     *
     * @param  list<RunLine>  $lines
     * @return array<string, list<JournalLine>>
     */
    private function journalLines(array $lines, ?string $lossAccount): array
    {
        $sums = [];

        foreach ($lines as $line) {
            $organization = $line['ledger_organization_id'] ?? '';

            if ($line['kind'] === DepreciationStates::KIND_DEPRECIATION) {
                if ($line['amount'] > 0 && $line['expense_account_id'] !== null && $line['accumulated_account_id'] !== null) {
                    $sums[$organization]['D|'.$line['expense_account_id']] = ($sums[$organization]['D|'.$line['expense_account_id']] ?? 0) + $line['amount'];
                    $sums[$organization]['C|'.$line['accumulated_account_id']] = ($sums[$organization]['C|'.$line['accumulated_account_id']] ?? 0) + $line['amount'];
                }

                continue;
            }

            if ($line['asset_account_id'] === null || $line['accumulated_account_id'] === null || $line['cost'] === 0) {
                continue;
            }

            if ($line['accumulated'] > 0) {
                $sums[$organization]['D|'.$line['accumulated_account_id']] = ($sums[$organization]['D|'.$line['accumulated_account_id']] ?? 0) + $line['accumulated'];
            }

            if ($line['loss'] > 0 && $lossAccount !== null) {
                $sums[$organization]['D|'.$lossAccount] = ($sums[$organization]['D|'.$lossAccount] ?? 0) + $line['loss'];
            }

            $sums[$organization]['C|'.$line['asset_account_id']] = ($sums[$organization]['C|'.$line['asset_account_id']] ?? 0) + $line['cost'];
        }

        $journals = [];
        ksort($sums);

        foreach ($sums as $organization => $entries) {
            // Debit dulu, lalu kredit.
            uksort($entries, fn (string $a, string $b): int => strcmp($b[0], $a[0]) ?: strcmp($a, $b));

            foreach ($entries as $key => $amount) {
                if ($amount <= 0) {
                    continue;
                }

                $debit = str_starts_with($key, 'D|');
                $journals[(string) $organization][] = [
                    'account_id' => substr($key, 2), 'organization_id' => $organization === '' ? null : (string) $organization,
                    'debit' => $debit ? $amount : 0, 'credit' => $debit ? 0 : $amount,
                ];
            }
        }

        return $journals;
    }

    /**
     * @param  array<string, list<JournalLine>>  $journals
     * @return list<array{organization: string, lines: list<array{account: string, debit: int, credit: int}>, total: int}>
     */
    private function journalPreview(string $tenantId, array $journals): array
    {
        $accounts = $this->accountLabels($tenantId);
        $names = $this->organizationNames(array_values(array_filter(array_map('strval', array_keys($journals)))));
        $result = [];

        foreach ($journals as $organization => $lines) {
            $result[] = [
                'organization' => $organization === '' ? 'Yayasan' : ($names[(string) $organization] ?? '—'),
                'lines' => array_map(fn (array $line): array => ['account' => $accounts[$line['account_id']] ?? '—', 'debit' => $line['debit'], 'credit' => $line['credit']], $lines),
                'total' => array_sum(array_column($lines, 'debit')),
            ];
        }

        return $result;
    }

    /**
     * @param  list<array{organization_id: string, account_id: string, cost: int, accumulated: int, assets: int}>  $groups
     * @return list<array{organization_id: string, account_id: string, organization: string, account: string, cost: int, accumulated: int, book: int, assets: int}>
     */
    private function labelGroups(string $tenantId, array $groups): array
    {
        $accounts = $this->accountLabels($tenantId);
        $names = $this->organizationNames(array_values(array_filter(array_column($groups, 'organization_id'))));
        $rows = array_map(fn (array $group): array => $group + [
            'organization' => $group['organization_id'] === '' ? 'Yayasan' : ($names[$group['organization_id']] ?? '—'),
            'account' => $accounts[$group['account_id']] ?? 'Akun bawaan (COA belum dibuat)',
            'book' => $group['cost'] - $group['accumulated'],
        ], $groups);
        usort($rows, fn (array $a, array $b): int => strnatcasecmp($a['organization'].$a['account'], $b['organization'].$b['account']));

        return $rows;
    }

    /** @return array<string, string> id akun → "kode nama" */
    private function accountLabels(string $tenantId): array
    {
        $labels = [];

        foreach (array_merge($this->ledger->accountOptions($tenantId, 'ASET'), $this->ledger->accountOptions($tenantId, 'BEBAN')) as $account) {
            $labels[$account['id']] = $account['code'].' '.$account['name'];
        }

        return $labels;
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    private function organizationNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));

        return $ids === [] ? [] : array_map('strval', DB::table('organizations')->whereIn('id', $ids)->pluck('name', 'id')->all());
    }

    private function ledgerOrganization(string $tenantId, string $organizationId): ?string
    {
        if (! array_key_exists($organizationId, $this->ledgerOrganizations)) {
            $this->ledgerOrganizations[$organizationId] = $this->ledger->ledgerOrganization($tenantId, $organizationId);
        }

        return $this->ledgerOrganizations[$organizationId];
    }
}
