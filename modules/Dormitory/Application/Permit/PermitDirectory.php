<?php

namespace Modules\Dormitory\Application\Permit;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Support\BusinessClock;
use Modules\Dormitory\Domain\Permit\PermitKind;
use Modules\Dormitory\Domain\Permit\PermitStatus;
use Modules\Dormitory\Domain\Placement\PlacementCategory;
use Modules\Dormitory\Domain\Placement\PlacementStatus;
use stdClass;

/**
 * Bacaan izin santri (PRD-010 DM-9): daftar per tab, hitungan kartu Beranda, calon santri, dan siapa yang sedang izin
 * pada absen asrama.
 *
 * @phpstan-type PermitRow array{id: string, organization_id: string, dormitory_id: string, dormitory: string, room_id: string, room: string, membership_id: string, name: string, kind: string, kind_label: string, purpose: string, destination: string|null, planned_out_at: string, planned_return_at: string, pickup: string|null, status: string, status_label: string, requested_by: string|null, requested_by_name: string|null, decided_by_name: string|null, decision_note: string|null, out_at: string|null, returned_at: string|null, overdue: bool, late: bool}
 */
final class PermitDirectory
{
    public const PER_PAGE = 50;

    /**
     * @param  list<string>  $nodes  lembaga pemilik asrama yang boleh dilihat
     * @param  list<string>|null  $roomIds  batasi ke kamar tertentu (Kamar saya)
     * @return array{data: list<PermitRow>, total: int, page: int, last_page: int}
     */
    public function page(string $tenantId, array $nodes, string $tab, ?string $dormitoryId, int $page = 1, ?array $roomIds = null): array
    {
        $query = $this->base($tenantId)
            ->whereIn('pm.organization_id', $nodes)
            ->when($dormitoryId !== null, fn (Builder $q) => $q->where('pm.dormitory_id', $dormitoryId))
            ->when($roomIds !== null, fn (Builder $q) => $q->whereIn('pm.room_id', $roomIds));

        match ($tab) {
            'menunggu' => $query->where('pm.status', PermitStatus::Pending->value)->orderBy('pm.planned_out_at'),
            'berjalan' => $query->whereIn('pm.status', [PermitStatus::Approved->value, PermitStatus::Out->value])
                // Terlambat kembali dulu, lalu yang sedang keluar, lalu yang belum berangkat.
                ->orderByRaw("CASE WHEN pm.status = 'KELUAR' AND pm.planned_return_at < now() THEN 0 WHEN pm.status = 'KELUAR' THEN 1 ELSE 2 END")
                ->orderBy('pm.planned_return_at'),
            default => $query->whereNotIn('pm.status', PermitStatus::openValues())->orderByDesc('pm.updated_at')->orderByDesc('pm.id'),
        };

        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $lastPage);
        $rows = [];

        foreach ($query->forPage($page, self::PER_PAGE)->get() as $row) {
            $rows[] = $this->row($row);
        }

        return ['data' => $rows, 'total' => $total, 'page' => $page, 'last_page' => $lastPage];
    }

    /**
     * Izin terbuka per santri di kamar-kamar tertentu (Kamar saya).
     *
     * @param  list<string>  $roomIds
     * @return array<string, PermitRow> membership_id => izin
     */
    public function openByMember(string $tenantId, array $roomIds): array
    {
        if ($roomIds === []) {
            return [];
        }

        $result = [];

        foreach ($this->base($tenantId)->whereIn('pm.room_id', $roomIds)->whereIn('pm.status', PermitStatus::openValues())->get() as $row) {
            $result[(string) $row->membership_id] = $this->row($row);
        }

        return $result;
    }

    /**
     * @param  list<string>  $approveNodes
     * @param  list<string>  $manageNodes
     * @return array{pending: int, overdue: int}
     */
    public function counts(string $tenantId, array $approveNodes, array $manageNodes): array
    {
        return [
            'pending' => $approveNodes === [] ? 0 : DB::table('dm_permits')->where('tenant_id', $tenantId)->whereIn('organization_id', $approveNodes)->where('status', PermitStatus::Pending->value)->count(),
            'overdue' => $manageNodes === [] ? 0 : DB::table('dm_permits')->where('tenant_id', $tenantId)->whereIn('organization_id', $manageNodes)
                ->where('status', PermitStatus::Out->value)->where('planned_return_at', '<', CarbonImmutable::now())->count(),
        ];
    }

    /**
     * Santri Aktif yang bisa dicatatkan izin (maks. 20), dicari menurut nama.
     *
     * @param  list<string>|null  $nodes  lembaga pemilik asrama (null = tanpa batas lembaga)
     * @param  list<string>|null  $roomIds  batasi kamar (wali kamar)
     * @return list<array{placement_id: string, name: string, room: string, dormitory: string, open_permit: string|null}>
     */
    public function candidates(string $tenantId, ?array $nodes, ?array $roomIds, string $search): array
    {
        $search = trim($search);

        if (mb_strlen($search) < 2) {
            return [];
        }

        $rows = DB::table('dm_placements as pl')
            ->join('memberships as m', 'm.id', '=', 'pl.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->join('dm_rooms as r', 'r.id', '=', 'pl.room_id')
            ->join('dm_dormitories as d', 'd.id', '=', 'pl.dormitory_id')
            ->leftJoin('dm_permits as pm', fn ($join) => $join->on('pm.membership_id', '=', 'pl.membership_id')->whereIn('pm.status', PermitStatus::openValues()))
            ->where('pl.tenant_id', $tenantId)
            ->where('pl.status', PlacementStatus::Active->value)
            ->where('pl.category', PlacementCategory::Resident->value)
            ->when($nodes !== null, fn (Builder $q) => $q->whereIn('pl.organization_id', $nodes))
            ->when($roomIds !== null, fn (Builder $q) => $q->whereIn('pl.room_id', $roomIds))
            ->where('p.name', 'ilike', '%'.addcslashes($search, '%_\\').'%')
            ->orderBy('p.name')
            ->limit(20)
            ->get(['pl.id', 'p.name', 'r.code as room', 'd.name as dormitory', 'pm.status as open_status']);
        $result = [];

        foreach ($rows as $row) {
            $result[] = [
                'placement_id' => (string) $row->id,
                'name' => (string) $row->name,
                'room' => (string) $row->room,
                'dormitory' => (string) $row->dormitory,
                'open_permit' => $row->open_status === null ? null : PermitStatus::from((string) $row->open_status)->label(),
            ];
        }

        return $result;
    }

    /**
     * Siapa yang sedang izin pada absen tanggal itu (OD-DA-02: absen otomatis Izin). Hitungan memakai izin yang sudah
     * berangkat: tercakup bila berangkat paling lambat tanggal itu dan belum kembali sebelum tanggal itu. Bila jenis
     * absen punya jam buka (KR-3): berangkat sesudah jam selesai atau kembali sebelum jam mulai di hari itu = tidak
     * tercakup.
     *
     * @param  list<string>  $membershipIds
     * @return array<string, string> membership_id => label, mis. "Izin pulang"
     */
    public function onLeave(string $tenantId, array $membershipIds, string $date, ?string $openFrom = null, ?string $openUntil = null): array
    {
        if ($membershipIds === []) {
            return [];
        }

        $tz = BusinessClock::timezone();
        $rows = DB::table('dm_permits')
            ->where('tenant_id', $tenantId)
            ->whereIn('membership_id', $membershipIds)
            ->whereIn('status', [PermitStatus::Out->value, PermitStatus::Returned->value])
            ->whereNotNull('out_at')
            ->whereRaw('(out_at AT TIME ZONE ?)::date <= ?::date', [$tz, $date])
            ->where(fn (Builder $q) => $q->whereNull('returned_at')->orWhereRaw('(returned_at AT TIME ZONE ?)::date >= ?::date', [$tz, $date]))
            ->get(['membership_id', 'kind', 'out_at', 'returned_at']);
        $result = [];

        foreach ($rows as $row) {
            $out = CarbonImmutable::parse((string) $row->out_at)->setTimezone($tz);
            $back = $row->returned_at === null ? null : CarbonImmutable::parse((string) $row->returned_at)->setTimezone($tz);

            if ($openUntil !== null && $out->toDateString() === $date && $out->format('H:i') > substr($openUntil, 0, 5)) {
                continue;
            }

            if ($back !== null && $back->toDateString() === $date && ($openFrom === null || $back->format('H:i') < substr($openFrom, 0, 5))) {
                // Sudah kembali hari itu: tanpa jam buka dianggap hadir; dengan jam buka, kembali sebelum absen dibuka.
                continue;
            }

            $result[(string) $row->membership_id] = PermitKind::from((string) $row->kind)->label();
        }

        return $result;
    }

    /**
     * Santri ini kembali dari izin pada tanggal itu (zona waktu yayasan)? Dipakai kios asrama (DM-9b): status Izin
     * bawaan dari izin yang sudah selesai boleh diganti Hadir saat ia menempel kartu.
     */
    public function returnedOn(string $tenantId, string $membershipId, string $date): bool
    {
        return DB::table('dm_permits')
            ->where('tenant_id', $tenantId)
            ->where('membership_id', $membershipId)
            ->where('status', PermitStatus::Returned->value)
            ->whereRaw('(returned_at AT TIME ZONE ?)::date = ?::date', [BusinessClock::timezone(), $date])
            ->exists();
    }

    private function base(string $tenantId): Builder
    {
        return DB::table('dm_permits as pm')
            ->join('memberships as m', 'm.id', '=', 'pm.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->join('dm_rooms as r', 'r.id', '=', 'pm.room_id')
            ->join('dm_dormitories as d', 'd.id', '=', 'pm.dormitory_id')
            ->leftJoin('memberships as rm', 'rm.id', '=', 'pm.requested_by')
            ->leftJoin('persons as rp', 'rp.id', '=', 'rm.person_id')
            ->leftJoin('memberships as dmm', 'dmm.id', '=', 'pm.decided_by')
            ->leftJoin('persons as dp', 'dp.id', '=', 'dmm.person_id')
            ->where('pm.tenant_id', $tenantId)
            ->select([
                'pm.*', 'p.name', 'r.code as room', 'd.name as dormitory',
                'rp.name as requested_by_name', 'dp.name as decided_by_name',
            ]);
    }

    /**
     * @return PermitRow
     */
    private function row(stdClass $row): array
    {
        $now = CarbonImmutable::now();
        $plannedReturn = CarbonImmutable::parse((string) $row->planned_return_at);
        $status = PermitStatus::from((string) $row->status);
        $returned = $row->returned_at === null ? null : CarbonImmutable::parse((string) $row->returned_at);
        $pickup = trim(implode(' · ', array_filter([(string) $row->pickup_name, (string) $row->pickup_relation])));

        return [
            'id' => (string) $row->id,
            'organization_id' => (string) $row->organization_id,
            'dormitory_id' => (string) $row->dormitory_id,
            'dormitory' => (string) $row->dormitory,
            'room_id' => (string) $row->room_id,
            'room' => (string) $row->room,
            'membership_id' => (string) $row->membership_id,
            'name' => (string) $row->name,
            'kind' => (string) $row->kind,
            'kind_label' => PermitKind::from((string) $row->kind)->label(),
            'purpose' => (string) $row->purpose,
            'destination' => $row->destination === null ? null : (string) $row->destination,
            'planned_out_at' => CarbonImmutable::parse((string) $row->planned_out_at)->toIso8601String(),
            'planned_return_at' => $plannedReturn->toIso8601String(),
            'pickup' => $pickup === '' ? null : $pickup,
            'status' => $status->value,
            'status_label' => $status->label(),
            'requested_by' => $row->requested_by === null ? null : (string) $row->requested_by,
            'requested_by_name' => $row->requested_by_name === null ? null : (string) $row->requested_by_name,
            'decided_by_name' => $row->decided_by_name === null ? null : (string) $row->decided_by_name,
            'decision_note' => $row->decision_note === null ? null : (string) $row->decision_note,
            'out_at' => $row->out_at === null ? null : CarbonImmutable::parse((string) $row->out_at)->toIso8601String(),
            'returned_at' => $returned?->toIso8601String(),
            'overdue' => $status === PermitStatus::Out && $plannedReturn->lt($now),
            'late' => $returned !== null && $returned->gt($plannedReturn),
        ];
    }
}
