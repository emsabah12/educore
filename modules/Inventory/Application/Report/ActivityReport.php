<?php

namespace Modules\Inventory\Application\Report;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Core\Support\BusinessClock;
use Modules\Inventory\Domain\Asset\AcquisitionSource;
use Modules\Inventory\Domain\Asset\AssetCondition;
use Modules\Inventory\Domain\Damage\DamageStatus;
use Modules\Inventory\Domain\Loan\LoanStatus;
use Modules\Inventory\Domain\Maintenance\MaintenanceKind;
use Modules\Inventory\Domain\OwnershipTransfer\OwnershipTransferStatus;
use Modules\Inventory\Domain\Writeoff\WriteoffMethod;
use Modules\Inventory\Domain\Writeoff\WriteoffReason;

/**
 * Rekap kegiatan aset per periode (PRD-013 §13.7, IV-9c): penerimaan, mutasi, peminjaman, kerusakan, perawatan,
 * penghapusan, opname. Baris rincian tanpa uraian, catatan, dan alasan (pola audit §6.7).
 *
 * @phpstan-type Section array{key: string, title: string, summary: list<array{label: string, value: string}>, columns: list<string>, rows: list<list<string|int>>, total_rows: int}
 */
final class ActivityReport
{
    /** Baris per bagian yang dikirim ke layar; unduhan memuat semuanya. */
    public const SCREEN_ROWS = 50;

    /** @var array<string, string> */
    private array $people = [];

    /**
     * @param  list<string>  $organizations
     * @return list<Section>
     */
    public function build(string $tenantId, array $organizations, ReportPeriod $period, ?int $rowLimit = self::SCREEN_ROWS): array
    {
        $scope = $organizations === [] ? ['00000000-0000-0000-0000-000000000000'] : $organizations;
        $from = $period->from->toDateString();
        $to = $period->to->toDateString();
        $fromAt = $period->from->startOfDay();
        $toAt = $period->to->endOfDay();
        $orgNames = array_map('strval', DB::table('organizations')->whereIn('id', $scope)->pluck('name', 'id')->all());
        $org = fn (mixed $id): string => $orgNames[(string) $id] ?? '—';
        $sections = [];

        // Penerimaan aset tetap yang tidak dibatalkan.
        $receipts = DB::table('inv_receipts as r')->where('r.tenant_id', $tenantId)->whereIn('r.organization_id', $scope)
            ->where('r.kind', 'ASET')->whereNull('r.voided_at')->whereBetween('r.received_on', [$from, $to])
            ->leftJoinSub(DB::table('inv_assets')->groupBy('receipt_id')->selectRaw('receipt_id, count(*) as codes, sum(qty_good + qty_minor + qty_major) as items, sum(coalesce(unit_value, 0) * (qty_good + qty_minor + qty_major)) as value'), 'a', 'a.receipt_id', '=', 'r.id')
            ->orderBy('r.received_on')->get(['r.received_on', 'r.document_number', 'r.source', 'r.organization_id', 'a.codes', 'a.items', 'a.value']);
        $sections[] = $this->section('penerimaan', 'Penerimaan', [
            ['Penerimaan', count($receipts)],
            ['Kode', (int) $receipts->sum('codes')],
            ['Barang', (int) $receipts->sum('items')],
            ['Nilai perolehan', self::rupiah((int) $receipts->sum('value'))],
        ], ['Tanggal', 'Nomor dokumen', 'Sumber', 'Lembaga', 'Kode', 'Barang', 'Nilai (Rp)'], $receipts->map(fn (object $row): array => [
            self::date($row->received_on), (string) ($row->document_number ?? ''), AcquisitionSource::tryFrom((string) $row->source)?->label() ?? (string) $row->source,
            $org($row->organization_id), (int) $row->codes, (int) $row->items, (int) $row->value,
        ])->all(), $rowLimit);

        // Mutasi: tiap baris = satu mutasi yang memuat barang lembaga dalam cakupan.
        $transfers = DB::table('inv_transfers as t')->join('inv_transfer_items as i', 'i.transfer_id', '=', 't.id')
            ->join('inv_assets as a', 'a.id', '=', 'i.asset_id')->leftJoin('inv_locations as l', 'l.id', '=', 't.to_location_id')
            ->where('t.tenant_id', $tenantId)->whereIn('a.organization_id', $scope)->whereBetween('t.moved_on', [$from, $to])
            ->groupBy('t.id', 't.moved_on', 'l.name')->orderBy('t.moved_on')
            ->selectRaw('t.moved_on, l.name as room, count(*) as codes, sum(i.qty_good + i.qty_minor + i.qty_major) as items')->get();
        // IV-12b (§16.6): pindah kepemilikan yang diterima dalam periode, bila lembaga asal atau tujuan dalam cakupan.
        $ownership = DB::table('inv_ownership_transfers as t')->leftJoin('inv_locations as l', 'l.id', '=', 't.to_location_id')
            ->join('organizations as f', 'f.id', '=', 't.from_organization_id')->join('organizations as d', 'd.id', '=', 't.to_organization_id')
            ->where('t.tenant_id', $tenantId)->where('t.status', OwnershipTransferStatus::Accepted->value)->whereBetween('t.received_on', [$from, $to])
            ->where(fn ($inner) => $inner->whereIn('t.from_organization_id', $scope)->orWhereIn('t.to_organization_id', $scope))
            ->leftJoinSub(DB::table('inv_ownership_transfer_items')->groupBy('transfer_id')->selectRaw('transfer_id, count(*) as codes, sum(qty_good + qty_minor + qty_major) as items'), 'i', 'i.transfer_id', '=', 't.id')
            ->orderBy('t.received_on')->get(['t.received_on', 't.number', 'l.name as room', 'f.name as from_name', 'd.name as to_name', 'i.codes', 'i.items']);
        $moves = $transfers->map(fn (object $row): array => [
            'date' => (string) $row->moved_on, 'row' => [self::date($row->moved_on), 'Pindah ruangan', (string) ($row->room ?? '—'), (int) $row->codes, (int) $row->items],
        ])->merge($ownership->map(fn (object $row): array => [
            'date' => (string) $row->received_on, 'row' => [self::date($row->received_on), "Pindah kepemilikan {$row->number}: {$row->from_name} → {$row->to_name}", (string) ($row->room ?? '—'), (int) $row->codes, (int) $row->items],
        ]))->sortBy('date')->pluck('row')->all();
        $sections[] = $this->section('mutasi', 'Mutasi', [
            ['Mutasi', count($transfers)],
            ['Barang dipindah', (int) $transfers->sum('items')],
            ['Pindah kepemilikan', count($ownership)],
            ['Barang pindah pemilik', (int) $ownership->sum('items')],
        ], ['Tanggal', 'Jenis', 'Ruangan tujuan', 'Kode', 'Barang'], $moves, $rowLimit);

        // Peminjaman yang diserahkan dalam periode.
        $today = BusinessClock::todayString();
        $loans = DB::table('inv_loans as l')->where('l.tenant_id', $tenantId)->whereIn('l.organization_id', $scope)
            ->whereIn('l.status', [LoanStatus::OnLoan->value, LoanStatus::Finished->value])->whereBetween('l.loaned_on', [$from, $to])
            ->leftJoinSub(DB::table('inv_loan_items')->groupBy('loan_id')->selectRaw('loan_id, sum(quantity) as items'), 'i', 'i.loan_id', '=', 'l.id')
            ->orderBy('l.loaned_on')->get(['l.loaned_on', 'l.due_on', 'l.finished_on', 'l.status', 'l.borrower_id', 'l.organization_id', 'i.items']);
        $late = function (object $row) use ($today): bool {
            /** @var object{status: string, due_on: string, finished_on: string|null} $row */
            return $row->status === LoanStatus::OnLoan->value ? $row->due_on < $today : ($row->finished_on !== null && $row->finished_on > $row->due_on);
        };
        $sections[] = $this->section('peminjaman', 'Peminjaman', [
            ['Peminjaman', count($loans)],
            ['Sudah kembali', $loans->where('status', LoanStatus::Finished->value)->count()],
            ['Masih dipinjam', $loans->where('status', LoanStatus::OnLoan->value)->count()],
            ['Terlambat', $loans->filter($late)->count()],
        ], ['Tanggal pinjam', 'Batas kembali', 'Peminjam', 'Lembaga', 'Barang', 'Status', 'Selesai', 'Terlambat'], $loans->map(fn (object $row): array => [
            self::date($row->loaned_on), self::date($row->due_on), $this->person($row->borrower_id), $org($row->organization_id), (int) $row->items,
            LoanStatus::tryFrom((string) $row->status)?->label() ?? (string) $row->status, $row->finished_on === null ? '' : self::date($row->finished_on), $late($row) ? 'Ya' : '',
        ])->all(), $rowLimit);

        // Kerusakan yang dilaporkan dalam periode.
        $damages = DB::table('inv_damage_reports as d')->join('inv_assets as a', 'a.id', '=', 'd.asset_id')
            ->where('d.tenant_id', $tenantId)->whereIn('d.organization_id', $scope)->whereBetween('d.created_at', [$fromAt, $toAt])
            ->orderBy('d.created_at')->get(['d.created_at', 'a.code', 'a.name', 'd.severity', 'd.quantity', 'd.status', 'd.accepted_severity', 'd.accepted_quantity']);
        $accepted = $damages->where('status', DamageStatus::Accepted->value);
        $sections[] = $this->section('kerusakan', 'Kerusakan', [
            ['Dilaporkan', count($damages)],
            ['Diterima', $accepted->count()],
            ['Ditolak', $damages->where('status', DamageStatus::Rejected->value)->count()],
            ['Menunggu', $damages->where('status', DamageStatus::Reported->value)->count()],
            ['Rusak ringan (diterima)', (int) $accepted->where('accepted_severity', AssetCondition::Minor->value)->sum('accepted_quantity')],
            ['Rusak berat (diterima)', (int) $accepted->where('accepted_severity', AssetCondition::Major->value)->sum('accepted_quantity')],
        ], ['Tanggal', 'Kode', 'Nama barang', 'Tingkat', 'Jumlah', 'Status'], $damages->map(fn (object $row): array => [
            self::date($row->created_at), (string) $row->code, (string) $row->name,
            AssetCondition::tryFrom((string) ($row->accepted_severity ?? $row->severity))?->label() ?? '', (int) ($row->accepted_quantity ?? $row->quantity),
            DamageStatus::tryFrom((string) $row->status)?->label() ?? (string) $row->status,
        ])->all(), $rowLimit);

        // Perawatan yang selesai dalam periode.
        $maintenances = DB::table('inv_maintenances as m')->join('inv_assets as a', 'a.id', '=', 'm.asset_id')
            ->where('m.tenant_id', $tenantId)->whereIn('m.organization_id', $scope)->where('m.status', 'SELESAI')
            ->whereBetween('m.finished_on', [$from, $to])->orderBy('m.finished_on')
            ->get(['m.finished_on', 'a.code', 'a.name', 'm.kind', 'm.handled_by', 'm.vendor_name', 'm.organization_id', 'm.cost']);
        $vendor = function (object $row): string {
            /** @var object{handled_by: string, vendor_name: string|null} $row */
            return $row->handled_by === 'VENDOR' ? (string) ($row->vendor_name ?? 'Vendor') : 'Internal';
        };
        $byVendor = $maintenances->groupBy($vendor)->map(fn ($rows): int => (int) $rows->sum('cost'))->sortDesc();
        $sections[] = $this->section('perawatan', 'Perawatan', [
            ['Perawatan selesai', count($maintenances)],
            ['Total biaya', self::rupiah((int) $maintenances->sum('cost'))],
            ...$byVendor->take(5)->map(fn (int $cost, string $name): array => ['Biaya '.$name, self::rupiah($cost)])->values()->all(),
        ], ['Selesai', 'Kode', 'Nama barang', 'Jenis', 'Ditangani', 'Lembaga', 'Biaya (Rp)'], $maintenances->map(fn (object $row): array => [
            self::date($row->finished_on), (string) $row->code, (string) $row->name, MaintenanceKind::tryFrom((string) $row->kind)?->label() ?? (string) $row->kind,
            $vendor($row), $org($row->organization_id), (int) ($row->cost ?? 0),
        ])->all(), $rowLimit);

        // Penghapusan yang disetujui dalam periode.
        $writeoffs = DB::table('inv_writeoffs as w')->where('w.tenant_id', $tenantId)->whereIn('w.organization_id', $scope)
            ->where('w.status', 'DISETUJUI')->whereBetween('w.decided_at', [$fromAt, $toAt])
            ->leftJoinSub(DB::table('inv_writeoff_items')->groupBy('writeoff_id')->selectRaw('writeoff_id, sum(qty_good + qty_minor + qty_major) as items'), 'i', 'i.writeoff_id', '=', 'w.id')
            ->orderBy('w.decided_at')->get(['w.number', 'w.decided_at', 'w.organization_id', 'w.reason', 'w.method', 'w.total_value', 'w.proceeds', 'i.items']);
        $sections[] = $this->section('penghapusan', 'Penghapusan', [
            ['Disetujui', count($writeoffs)],
            ['Barang dihapus', (int) $writeoffs->sum('items')],
            ['Nilai perolehan dihapus', self::rupiah((int) $writeoffs->sum('total_value'))],
            ['Hasil penjualan', self::rupiah((int) $writeoffs->sum('proceeds'))],
            ...$writeoffs->groupBy('reason')->map(fn ($rows, string $reason): array => ['Alasan '.(WriteoffReason::tryFrom($reason)?->label() ?? $reason), (string) count($rows)])->values()->all(),
        ], ['Nomor', 'Disetujui', 'Lembaga', 'Alasan', 'Cara', 'Barang', 'Nilai (Rp)', 'Hasil penjualan (Rp)'], $writeoffs->map(fn (object $row): array => [
            (string) $row->number, self::date($row->decided_at), $org($row->organization_id), WriteoffReason::tryFrom((string) $row->reason)?->label() ?? (string) $row->reason,
            $row->method === null ? 'Hilang' : (WriteoffMethod::tryFrom((string) $row->method)?->label() ?? (string) $row->method), (int) $row->items, (int) $row->total_value, $row->proceeds === null ? '' : (int) $row->proceeds,
        ])->all(), $rowLimit);

        // Opname yang ditutup dalam periode.
        $stocktakes = DB::table('inv_stocktakes')->where('tenant_id', $tenantId)->whereIn('organization_id', $scope)
            ->where('status', 'DITUTUP')->whereBetween('closed_at', [$fromAt, $toAt])->orderBy('closed_at')
            ->get(['number', 'title', 'closed_at', 'organization_id', 'summary']);
        $summaries = $stocktakes->map(fn (object $row): array => is_string($row->summary) ? (array) json_decode($row->summary, true) : []);
        $sum = fn (string $key): int => (int) $summaries->sum(fn (array $summary): int => (int) ($summary[$key] ?? 0));
        $sections[] = $this->section('opname', 'Opname', [
            ['Sesi ditutup', count($stocktakes)],
            ['Sesuai', $sum('matched')],
            ['Kondisi diperbarui', $sum('condition')],
            ['Dipindah', $sum('moved')],
            ['Hilang/kurang', $sum('missing')],
            ['Belum dicek', $sum('pending')],
        ], ['Nomor', 'Judul', 'Ditutup', 'Lembaga', 'Sesuai', 'Kondisi diperbarui', 'Dipindah', 'Hilang/kurang', 'Belum dicek'], $stocktakes->values()->map(fn (object $row, int $index): array => [
            (string) $row->number, (string) $row->title, self::date($row->closed_at), $org($row->organization_id),
            (int) ($summaries[$index]['matched'] ?? 0), (int) ($summaries[$index]['condition'] ?? 0), (int) ($summaries[$index]['moved'] ?? 0),
            (int) ($summaries[$index]['missing'] ?? 0), (int) ($summaries[$index]['pending'] ?? 0),
        ])->all(), $rowLimit);

        return $sections;
    }

    /**
     * @param  list<array{0: string, 1: int|string}>  $summary
     * @param  list<string>  $columns
     * @param  array<int, list<string|int>>  $rows
     * @return Section
     */
    private function section(string $key, string $title, array $summary, array $columns, array $rows, ?int $limit): array
    {
        $rows = array_values($rows);

        return [
            'key' => $key,
            'title' => $title,
            'summary' => array_map(fn (array $item): array => ['label' => $item[0], 'value' => is_int($item[1]) ? number_format($item[1], 0, ',', '.') : $item[1]], $summary),
            'columns' => $columns,
            'rows' => $limit === null ? $rows : array_slice($rows, 0, $limit),
            'total_rows' => count($rows),
        ];
    }

    private function person(mixed $membershipId): string
    {
        $id = (string) $membershipId;

        return $this->people[$id] ??= (string) (DB::table('memberships as m')->join('persons as p', 'p.id', '=', 'm.person_id')->where('m.id', $id)->value('p.name') ?? '—');
    }

    private static function date(mixed $value): string
    {
        return $value === null ? '' : CarbonImmutable::parse((string) $value)->setTimezone(BusinessClock::timezone())->format('d/m/Y');
    }

    private static function rupiah(int $value): string
    {
        return 'Rp'.number_format($value, 0, ',', '.');
    }
}
