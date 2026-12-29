<?php

namespace Modules\Partner\Application\Complaint;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Support\BusinessClock;
use Modules\Partner\Domain\Complaint\Complaint;
use Modules\Partner\Domain\Complaint\ComplaintSource;
use Modules\Partner\Domain\Complaint\ComplaintStatus;
use Modules\Partner\Domain\Partner\BusinessKind;

/**
 * Bacaan komplain (PRD-015 §8a). Tiga pembaca dengan isi berbeda: penangani pesantren (lengkap), pelapor (miliknya),
 * dan mitra (hanya yang diteruskan, tanpa pelapor & asalnya).
 *
 * @phpstan-type Row array{id: string, partner_id: string, partner: string, organization_id: string, organization: string, kind_label: string, source: string, source_label: string, reporter: string, reporter_id: string, student: string|null, body: string, status: string, status_label: string, created_on: string, reviewed_on: string|null, reject_reason: string|null, response: string|null, responded_on: string|null, closed_on: string|null}
 * @phpstan-type PartnerRow array{id: string, organization: string, kind_label: string, student: string|null, body: string, status: string, status_label: string, forwarded_on: string|null, response: string|null, responded_on: string|null, closed_on: string|null}
 * @phpstan-type Page array{rows: list<Row>, total: int, page: int, last_page: int}
 */
final class ComplaintDirectory
{
    public const PER_PAGE = 30;

    /** Jumlah bulan di ringkasan evaluasi. */
    private const SUMMARY_MONTHS = 6;

    /**
     * Komplain yang boleh dibaca petugas: semua di lembaga yang ia tangani, ditambah yang ia laporkan sendiri.
     *
     * @param  list<string>  $managedIds  lembaga dengan izin menangani
     * @return Page
     */
    public function forStaff(string $tenantId, array $managedIds, string $reporterId, ?string $partnerId, ?ComplaintStatus $status, int $page): array
    {
        $query = $this->base($tenantId)
            ->where(fn (Builder $where) => $where->whereIn('c.organization_id', $managedIds)->orWhere('c.reporter_id', $reporterId))
            ->when($partnerId !== null, fn (Builder $query) => $query->where('c.partner_id', $partnerId))
            ->when($status !== null, fn (Builder $query) => $query->where('c.status', $status?->value));
        $total = (clone $query)->count();
        $last = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $last);

        return ['rows' => $this->rows(
            // Yang menunggu tindakan pesantren lebih dulu.
            $query->orderByRaw("CASE c.status WHEN 'BARU' THEN 0 WHEN 'DITANGGAPI' THEN 1 WHEN 'DITERUSKAN' THEN 2 ELSE 3 END")
                ->orderByDesc('c.created_at')->orderByDesc('c.id')->offset(($page - 1) * self::PER_PAGE)->limit(self::PER_PAGE),
        ), 'total' => $total, 'page' => $page, 'last_page' => $last];
    }

    /**
     * Komplain yang belum diperiksa, untuk kartu Beranda.
     *
     * @param  list<string>  $organizationIds
     */
    public function countNew(string $tenantId, array $organizationIds): int
    {
        return DB::table('pt_complaints')->where('tenant_id', $tenantId)->whereIn('organization_id', $organizationIds)->where('status', ComplaintStatus::New->value)->count();
    }

    /**
     * @return list<Row>
     */
    public function ofReporter(string $tenantId, string $reporterId, string $kind, string $studentMembershipId): array
    {
        return $this->rows($this->base($tenantId)->where('c.reporter_id', $reporterId)->where('c.kind', $kind)
            ->where('c.student_membership_id', $studentMembershipId)->where('c.source', ComplaintSource::Guardian->value)
            ->orderByDesc('c.created_at')->orderByDesc('c.id')->limit(self::PER_PAGE));
    }

    /**
     * Untuk mitra: hanya yang sudah diteruskan, tanpa nama pelapor dan asalnya (§8a butir 3).
     *
     * @return array{rows: list<PartnerRow>, total: int, page: int, last_page: int}
     */
    public function forPartner(string $tenantId, string $partnerId, int $page): array
    {
        $query = $this->base($tenantId)->where('c.partner_id', $partnerId)
            ->whereIn('c.status', array_map(fn (ComplaintStatus $status): string => $status->value, ComplaintStatus::FOR_PARTNER));
        $total = (clone $query)->count();
        $last = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $last);
        $rows = array_map(fn (array $row): array => [
            'id' => $row['id'], 'organization' => $row['organization'], 'kind_label' => $row['kind_label'], 'student' => $row['student'], 'body' => $row['body'],
            'status' => $row['status'], 'status_label' => $row['status'] === ComplaintStatus::Forwarded->value ? 'Perlu ditanggapi' : $row['status_label'],
            'forwarded_on' => $row['reviewed_on'], 'response' => $row['response'], 'responded_on' => $row['responded_on'], 'closed_on' => $row['closed_on'],
        ], $this->rows($query->orderByRaw("c.status <> 'DITERUSKAN'")->orderByDesc('c.reviewed_at')->orderByDesc('c.id')->offset(($page - 1) * self::PER_PAGE)->limit(self::PER_PAGE)));

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'last_page' => $last];
    }

    public function find(string $tenantId, string $id): ?Complaint
    {
        return Str::isUuid($id) ? Complaint::query()->where('tenant_id', $tenantId)->whereKey($id)->first() : null;
    }

    /**
     * Jumlah komplain per mitra per bulan, enam bulan terakhir, sebagai bahan evaluasi (§8a butir 5). Yang ditolak
     * tidak dihitung.
     *
     * @param  list<string>  $organizationIds
     * @return array{months: list<string>, rows: list<array{partner_id: string, partner: string, counts: list<int>, total: int}>}
     */
    public function summary(string $tenantId, array $organizationIds): array
    {
        $first = BusinessClock::today()->startOfMonth()->subMonths(self::SUMMARY_MONTHS - 1);
        $months = [];

        for ($index = 0; $index < self::SUMMARY_MONTHS; $index++) {
            $months[] = $first->addMonths($index)->toDateString();
        }

        $rows = [];

        foreach (DB::table('pt_complaints as c')->join('pt_partners as p', 'p.id', '=', 'c.partner_id')
            ->where('c.tenant_id', $tenantId)->whereIn('c.organization_id', $organizationIds)->where('c.status', '!=', ComplaintStatus::Rejected->value)
            ->where('c.created_at', '>=', $first->utc())->orderBy('p.name')->get(['c.partner_id', 'p.name', 'c.created_at']) as $row) {
            $id = (string) $row->partner_id;
            $rows[$id] ??= ['partner_id' => $id, 'partner' => (string) $row->name, 'counts' => array_fill(0, self::SUMMARY_MONTHS, 0), 'total' => 0];
            $position = array_search(substr((string) self::day($row->created_at), 0, 7).'-01', $months, true);

            if (is_int($position)) {
                $rows[$id]['counts'][$position]++;
                $rows[$id]['total']++;
            }
        }

        return ['months' => $months, 'rows' => array_map(fn (array $row): array => [...$row, 'counts' => array_values($row['counts'])], array_values($rows))];
    }

    private function base(string $tenantId): Builder
    {
        return DB::table('pt_complaints as c')->where('c.tenant_id', $tenantId);
    }

    /**
     * @return list<Row>
     */
    private function rows(Builder $query): array
    {
        $rows = [];

        foreach ($query
            ->join('pt_partners as p', 'p.id', '=', 'c.partner_id')
            ->join('organizations as o', 'o.id', '=', 'c.organization_id')
            ->join('memberships as rm', 'rm.id', '=', 'c.reporter_id')
            ->join('persons as rp', 'rp.id', '=', 'rm.person_id')
            ->leftJoin('memberships as sm', 'sm.id', '=', 'c.student_membership_id')
            ->leftJoin('persons as sp', 'sp.id', '=', 'sm.person_id')
            ->get(['c.*', 'p.name as partner', 'o.name as organization', 'rp.name as reporter', 'sp.name as student']) as $row) {
            $status = ComplaintStatus::from((string) $row->status);
            $source = ComplaintSource::from((string) $row->source);
            $rows[] = [
                'id' => (string) $row->id,
                'partner_id' => (string) $row->partner_id,
                'partner' => (string) $row->partner,
                'organization_id' => (string) $row->organization_id,
                'organization' => (string) $row->organization,
                'kind_label' => BusinessKind::from((string) $row->kind)->label(),
                'source' => $source->value,
                'source_label' => $source->label(),
                'reporter' => (string) $row->reporter,
                'reporter_id' => (string) $row->reporter_id,
                'student' => $row->student === null ? null : (string) $row->student,
                'body' => (string) $row->body,
                'status' => $status->value,
                'status_label' => $status->label(),
                'created_on' => (string) self::day($row->created_at),
                'reviewed_on' => self::day($row->reviewed_at),
                'reject_reason' => $row->reject_reason === null ? null : (string) $row->reject_reason,
                'response' => $row->response === null ? null : (string) $row->response,
                'responded_on' => self::day($row->responded_at),
                'closed_on' => self::day($row->closed_at),
            ];
        }

        return $rows;
    }

    private static function day(mixed $timestamp): ?string
    {
        return is_string($timestamp) ? CarbonImmutable::parse($timestamp)->setTimezone(BusinessClock::timezone())->toDateString() : null;
    }
}
