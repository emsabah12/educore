<?php

namespace Modules\Dormitory\Application\Facility;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Attendance\AttendanceKiosks;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\Core\Domain\Organization\OrganizationType;
use Modules\Dormitory\Application\Audit\DormitoryAuditAction;
use Modules\Dormitory\Application\Placement\ResidentEligibility;
use Modules\Dormitory\Domain\Facility\Dormitory;
use Modules\Dormitory\Domain\Facility\Exceptions\FacilityException;
use Modules\Dormitory\Domain\Mutation\MutationStatus;
use Modules\Dormitory\Domain\Permit\PermitStatus;
use Modules\Dormitory\Domain\Placement\PlacementCategory;
use Modules\Dormitory\Domain\Placement\PlacementStatus;

/**
 * Pindah asrama ke lembaga pemilik lain (PRD-010 DM-14, OD-DA-23 s.d. OD-DA-26).
 *
 * Aturan:
 * - Pemilik baru = LEMBAGA/UNIT aktif di yayasan yang sama, bukan pemilik sekarang. Hak kelola fasilitas di pemilik
 *   lama & baru dicek pemanggil.
 * - Ditolak selama ada pengajuan yang menunggu keputusan: mutasi Diajukan dari/ke asrama ini, kelebihan muatan
 *   Diajukan, izin santri Menunggu.
 * - Seluruh data asrama ikut pindah dalam satu transaksi (OD-DA-23). FK berantai pemilik DEFERRABLE: pemeriksaannya
 *   ditunda selama tabel diperbarui satu per satu, lalu dipaksa (SET CONSTRAINTS ALL IMMEDIATE) sebelum selesai.
 * - Santri yang tidak layak di pemilik baru tetap tinggal dan otomatis bertanda Perlu ditinjau (OD-DA-24).
 * - Jenis pelanggaran yang dipakai dicocokkan menurut nama di katalog pemilik baru, atau dibuat baru nonaktif
 *   (OD-DA-25). Jenis lama tetap di pemilik lama.
 * - Riwayat pemilik di dm_dormitory_owner_changes; audit tanpa isi alasan.
 */
final class MoveDormitoryOwner
{
    public const REASON_MIN = 5;

    public const REASON_MAX = 300;

    /**
     * Tabel ber-dormitory_id yang kolom organization_id-nya ikut pemilik asrama.
     */
    private const TABLES = [
        'dm_buildings', 'dm_rooms', 'dm_placements', 'dm_room_supervisors', 'dm_mutations', 'dm_year_end_runs',
        'dm_attendance_kinds', 'dm_attendance_sessions', 'dm_permits', 'dm_visit_schedules', 'dm_visits',
        'dm_violations', 'dm_inventory_items', 'dm_inventory_checks', 'dm_overflow_requests',
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ResidentEligibility $eligibility,
        private readonly AttendanceKiosks $kiosks,
    ) {}

    /**
     * Pratinjau tanpa mengubah apa pun.
     *
     * @return array{blockers: list<string>, buildings: int, rooms: int, residents: int, review: int, types_matched: int, types_created: int, kiosks: int}
     *
     * @throws FacilityException
     */
    public function preview(Dormitory $dormitory, string $organizationId): array
    {
        $owner = $this->newOwner($dormitory, $organizationId);
        $types = $this->typeMap($dormitory, $owner->id, false);

        return [
            'blockers' => $this->blockers($dormitory),
            'buildings' => DB::table('dm_buildings')->where('dormitory_id', $dormitory->id)->count(),
            'rooms' => DB::table('dm_rooms')->where('dormitory_id', $dormitory->id)->count(),
            'residents' => DB::table('dm_placements')->where('dormitory_id', $dormitory->id)->where('status', PlacementStatus::Active->value)->count(),
            'review' => $this->reviewCount($dormitory, $owner->id),
            'types_matched' => $types['matched'],
            'types_created' => $types['created'],
            'kiosks' => count($this->kiosks->forDormitory($dormitory->tenant_id, $dormitory->id)),
        ];
    }

    /**
     * @throws FacilityException
     */
    public function move(Dormitory $dormitory, string $organizationId, string $reason, string $actorId): Organization
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < self::REASON_MIN || mb_strlen($reason) > self::REASON_MAX) {
            throw FacilityException::make('reason', 'Tulis alasan pemindahan (5–300 karakter).');
        }

        return DB::transaction(function () use ($dormitory, $organizationId, $reason, $actorId): Organization {
            $locked = Dormitory::query()->withoutGlobalScope('tenant')->whereKey($dormitory->id)->lockForUpdate()->first();

            if (! $locked instanceof Dormitory) {
                throw FacilityException::make('form', 'Asrama tidak ditemukan.');
            }

            $owner = $this->newOwner($locked, $organizationId);
            $blockers = $this->blockers($locked);

            if ($blockers !== []) {
                throw FacilityException::make('form', 'Belum bisa dipindah: '.implode('; ', $blockers).'.');
            }

            $tenantId = $locked->tenant_id;
            $fromId = $locked->organization_id;
            $review = $this->reviewCount($locked, $owner->id);
            $summary = [
                'gedung' => DB::table('dm_buildings')->where('dormitory_id', $locked->id)->count(),
                'kamar' => DB::table('dm_rooms')->where('dormitory_id', $locked->id)->count(),
                'penghuni' => DB::table('dm_placements')->where('dormitory_id', $locked->id)->where('status', PlacementStatus::Active->value)->count(),
                'perlu_ditinjau' => $review,
            ];

            DB::statement('SET CONSTRAINTS ALL DEFERRED');

            $types = $this->typeMap($locked, $owner->id, true);

            foreach ($types['map'] as $oldTypeId => $newTypeId) {
                DB::table('dm_violations')->where('dormitory_id', $locked->id)->where('type_id', $oldTypeId)->update(['type_id' => $newTypeId]);
            }

            DB::table('dm_dormitories')->where('id', $locked->id)->update(['organization_id' => $owner->id, 'updated_at' => now()]);

            foreach (self::TABLES as $table) {
                DB::table($table)->where('dormitory_id', $locked->id)->update(['organization_id' => $owner->id]);
            }

            DB::table('dm_mutations')->where('to_dormitory_id', $locked->id)->update(['to_organization_id' => $owner->id]);
            $roomIds = DB::table('dm_rooms')->where('dormitory_id', $locked->id)->select('id');
            DB::table('dm_beds')->whereIn('room_id', $roomIds)->update(['organization_id' => $owner->id]);
            DB::table('dm_lockers')->whereIn('room_id', $roomIds)->update(['organization_id' => $owner->id]);
            $kiosks = $this->kiosks->moveDormitoryKiosks($tenantId, $locked->id, $owner->id);

            // Semua rantai pemilik diperiksa sekarang juga (bukan menunggu commit), supaya kesalahan menggagalkan aksi ini.
            DB::statement('SET CONSTRAINTS ALL IMMEDIATE');

            $summary += ['jenis_pelanggaran_dicocokkan' => $types['matched'], 'jenis_pelanggaran_dibuat' => $types['created'], 'kios' => $kiosks];
            $from = Organization::query()->withoutGlobalScope('tenant')->whereKey($fromId)->first();

            DB::table('dm_dormitory_owner_changes')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'dormitory_id' => $locked->id,
                'from_organization_id' => $fromId,
                'to_organization_id' => $owner->id,
                'reason' => $reason,
                'summary' => json_encode($summary, JSON_THROW_ON_ERROR),
                'changed_by' => $actorId,
                'created_at' => now(),
            ]);

            $this->audit->record(
                DormitoryAuditAction::OWNER_CHANGED,
                DormitoryAuditAction::SUBJECT_DORMITORY,
                $locked->id,
                ['kode' => $locked->code, 'pemilik_lama' => $from?->code, 'pemilik_baru' => $owner->code] + $summary,
                organizationId: $owner->id,
                tenantId: $tenantId,
            );

            return $owner;
        });
    }

    /**
     * Riwayat pemilik, terbaru dulu.
     *
     * @return list<array{date: string, from: string, to: string, by: string|null, reason: string}>
     */
    public function history(string $dormitoryId): array
    {
        $result = [];

        foreach (DB::table('dm_dormitory_owner_changes as c')
            ->join('organizations as f', 'f.id', '=', 'c.from_organization_id')
            ->join('organizations as t', 't.id', '=', 'c.to_organization_id')
            ->leftJoin('memberships as m', 'm.id', '=', 'c.changed_by')
            ->leftJoin('persons as p', 'p.id', '=', 'm.person_id')
            ->where('c.dormitory_id', $dormitoryId)
            ->orderByDesc('c.created_at')->orderByDesc('c.id')
            ->get(['c.created_at', 'f.name as from_name', 't.name as to_name', 'p.name as by_name', 'c.reason']) as $row) {
            $result[] = [
                'date' => (string) $row->created_at,
                'from' => (string) $row->from_name,
                'to' => (string) $row->to_name,
                'by' => $row->by_name === null ? null : (string) $row->by_name,
                'reason' => (string) $row->reason,
            ];
        }

        return $result;
    }

    /**
     * @throws FacilityException
     */
    private function newOwner(Dormitory $dormitory, string $organizationId): Organization
    {
        $owner = Str::isUuid($organizationId)
            ? Organization::query()->withoutGlobalScope('tenant')->where('tenant_id', $dormitory->tenant_id)->whereKey($organizationId)->first()
            : null;

        if (! $owner instanceof Organization) {
            throw FacilityException::make('organization_id', 'Pilih lembaga pemilik baru.');
        }

        if ($owner->id === $dormitory->organization_id) {
            throw FacilityException::make('organization_id', "Asrama ini sudah milik {$owner->name}.");
        }

        if (! in_array($owner->type, [OrganizationType::Lembaga, OrganizationType::Unit], true)) {
            throw FacilityException::make('organization_id', 'Asrama hanya bisa dimiliki lembaga atau unit, bukan biro.');
        }

        if ($owner->status !== OrganizationStatus::Active) {
            throw FacilityException::make('organization_id', "{$owner->name} nonaktif, jadi tidak bisa memiliki asrama.");
        }

        return $owner;
    }

    /**
     * @return list<string>
     */
    private function blockers(Dormitory $dormitory): array
    {
        $mutations = DB::table('dm_mutations')->where('status', MutationStatus::Requested->value)
            ->where(fn ($query) => $query->where('dormitory_id', $dormitory->id)->orWhere('to_dormitory_id', $dormitory->id))
            ->count();
        $overflow = DB::table('dm_overflow_requests')->where('dormitory_id', $dormitory->id)->where('status', 'DIAJUKAN')->count();
        $permits = DB::table('dm_permits')->where('dormitory_id', $dormitory->id)->where('status', PermitStatus::Pending->value)->count();
        $result = [];

        if ($mutations > 0) {
            $result[] = "{$mutations} pengajuan mutasi menunggu persetujuan (menu Mutasi)";
        }

        if ($overflow > 0) {
            $result[] = "{$overflow} pengajuan kelebihan muatan menunggu persetujuan (menu Kelebihan muatan)";
        }

        if ($permits > 0) {
            $result[] = "{$permits} izin santri menunggu persetujuan (menu Perizinan)";
        }

        return $result;
    }

    /**
     * Santri Aktif/Direncanakan yang tidak layak di pemilik baru (akan bertanda Perlu ditinjau).
     */
    private function reviewCount(Dormitory $dormitory, string $ownerId): int
    {
        $members = [];

        foreach (DB::table('dm_placements')->where('dormitory_id', $dormitory->id)
            ->where('category', PlacementCategory::Resident->value)
            ->whereIn('status', PlacementStatus::holdingValues())
            ->pluck('membership_id') as $membershipId) {
            $members[] = (string) $membershipId;
        }

        if ($members === []) {
            return 0;
        }

        $members = array_values(array_unique($members));
        $eligible = $this->eligibility->eligibleAmong($dormitory->tenant_id, $ownerId, $members, PlacementCategory::Resident);

        return count(array_diff($members, $eligible));
    }

    /**
     * Pemetaan jenis pelanggaran lama → jenis di katalog pemilik baru (OD-DA-25). Dengan $create, jenis yang belum ada
     * dibuat nonaktif.
     *
     * @return array{map: array<string, string>, matched: int, created: int}
     */
    private function typeMap(Dormitory $dormitory, string $ownerId, bool $create): array
    {
        $used = DB::table('dm_violation_types as t')
            ->whereIn('t.id', DB::table('dm_violations')->where('dormitory_id', $dormitory->id)->select('type_id'))
            ->orderBy('t.name')
            ->get(['t.id', 't.name', 't.category', 't.points']);
        $map = [];
        $matched = 0;
        $created = 0;

        foreach ($used as $type) {
            $existing = DB::table('dm_violation_types')
                ->where('tenant_id', $dormitory->tenant_id)
                ->where('organization_id', $ownerId)
                ->whereRaw('lower(name) = lower(?)', [(string) $type->name])
                ->value('id');

            if ($existing !== null) {
                $map[(string) $type->id] = (string) $existing;
                $matched++;

                continue;
            }

            $created++;

            if ($create) {
                $id = (string) Str::uuid7();
                DB::table('dm_violation_types')->insert([
                    'id' => $id,
                    'tenant_id' => $dormitory->tenant_id,
                    'organization_id' => $ownerId,
                    'name' => (string) $type->name,
                    'category' => (string) $type->category,
                    'points' => (int) $type->points,
                    'is_active' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $map[(string) $type->id] = $id;
            }
        }

        return ['map' => $map, 'matched' => $matched, 'created' => $created];
    }
}
