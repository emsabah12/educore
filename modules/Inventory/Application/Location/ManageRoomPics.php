<?php

namespace Modules\Inventory\Application\Location;

use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\HR\Contracts\ActiveEmployees;
use Modules\Inventory\Application\Audit\InventoryAuditAction;
use Modules\Inventory\Domain\InventoryException;
use Modules\Inventory\Domain\Location\Location;
use Modules\Inventory\Domain\Location\LocationLevel;
use Modules\Inventory\Domain\Location\RoomPic;

/**
 * Penugasan PIC ruangan (PRD-013 §5.3, OD-IV-09): tugaskan (sekaligus mengganti PIC lama) dan akhiri. Berjalan di
 * transaksi yang mengunci baris ruangan; partial unique `inv_room_pics_one_active_per_room` menjaga satu PIC aktif
 * walau dua petugas menyimpan bersamaan.
 */
final class ManageRoomPics
{
    public const NOTE_MAX_LENGTH = 200;

    public const BACKDATE_DAYS = 365;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ActiveEmployees $employees,
    ) {}

    /**
     * Tugaskan PIC. Bila ruangan sudah punya PIC aktif, penugasan lama diakhiri pada tanggal mulai PIC baru (Ganti PIC).
     *
     * @throws InventoryException
     */
    public function assign(string $tenantId, string $locationId, string $membershipId, ?string $date, ?string $note, string $actorId): RoomPic
    {
        $startOn = self::date($date, 'Isi tanggal mulai.');
        $today = self::today();

        if ($startOn->gt($today)) {
            throw InventoryException::make('date', 'Tanggal mulai tidak boleh di masa depan.');
        }

        if ($startOn->lt($today->subDays(self::BACKDATE_DAYS))) {
            throw InventoryException::make('date', 'Tanggal mulai paling jauh 1 tahun ke belakang.');
        }

        $note = self::note($note);

        if ($this->employees->activeMembershipIds($tenantId, [$membershipId]) === []) {
            throw InventoryException::make('membership_id', 'PIC harus pegawai aktif.');
        }

        try {
            return DB::transaction(function () use ($tenantId, $locationId, $membershipId, $startOn, $note, $actorId): RoomPic {
                $room = Location::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereKey($locationId)->lockForUpdate()->first();

                if (! $room instanceof Location) {
                    throw InventoryException::make('form', 'Ruangan tidak ditemukan.');
                }

                if ($room->level !== LocationLevel::Room) {
                    throw InventoryException::make('form', 'PIC hanya untuk ruangan, bukan gedung atau lantai.');
                }

                if (! $room->is_active) {
                    throw InventoryException::make('form', "{$room->name} nonaktif, jadi tidak bisa diberi PIC.");
                }

                $current = RoomPic::query()->withoutGlobalScope('tenant')->where('location_id', $room->id)->whereNull('end_on')->lockForUpdate()->first();

                if ($current instanceof RoomPic) {
                    if ($current->membership_id === $membershipId) {
                        throw InventoryException::make('membership_id', 'Orang ini sudah menjadi PIC ruangan ini.');
                    }

                    if ($startOn->lt($current->start_on)) {
                        throw InventoryException::make('date', 'Tanggal mulai PIC baru tidak boleh sebelum PIC sekarang mulai ('.$current->start_on->format('d/m/Y').').');
                    }

                    $current->fill(['end_on' => $startOn, 'ended_by' => $actorId]);
                    $current->save();
                    $this->record(InventoryAuditAction::PIC_ENDED, $current, $room, ['selesai' => $startOn->toDateString(), 'diganti' => true]);
                }

                $pic = new RoomPic;
                $pic->fill([
                    'tenant_id' => $tenantId,
                    'organization_id' => $room->organization_id,
                    'location_id' => $room->id,
                    'membership_id' => $membershipId,
                    'start_on' => $startOn,
                    'note' => $note,
                    'created_by' => $actorId,
                ]);
                $pic->save();

                $this->record(InventoryAuditAction::PIC_ASSIGNED, $pic, $room, ['mulai' => $startOn->toDateString()]);

                return $pic;
            });
        } catch (UniqueConstraintViolationException) {
            throw InventoryException::make('form', 'Data PIC berubah karena petugas lain menyimpan bersamaan. Muat ulang halaman lalu coba lagi.');
        }
    }

    /**
     * @throws InventoryException
     */
    public function end(string $tenantId, string $picId, ?string $date, string $actorId): RoomPic
    {
        $endOn = self::date($date, 'Isi tanggal selesai.');

        if ($endOn->gt(self::today())) {
            throw InventoryException::make('date', 'Tanggal selesai tidak boleh di masa depan.');
        }

        return DB::transaction(function () use ($tenantId, $picId, $endOn, $actorId): RoomPic {
            $pic = RoomPic::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->whereKey($picId)->lockForUpdate()->first();

            if (! $pic instanceof RoomPic) {
                throw InventoryException::make('form', 'Penugasan PIC tidak ditemukan.');
            }

            if (! $pic->isActive()) {
                throw InventoryException::make('form', 'Penugasan ini sudah diakhiri.');
            }

            if ($endOn->lt($pic->start_on)) {
                throw InventoryException::make('date', 'Tanggal selesai tidak boleh sebelum tanggal mulai ('.$pic->start_on->format('d/m/Y').').');
            }

            $pic->fill(['end_on' => $endOn, 'ended_by' => $actorId]);
            $pic->save();

            $room = Location::query()->withoutGlobalScope('tenant')->whereKey($pic->location_id)->firstOrFail();
            $this->record(InventoryAuditAction::PIC_ENDED, $pic, $room, ['selesai' => $endOn->toDateString()]);

            return $pic;
        });
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function record(string $action, RoomPic $pic, Location $room, array $extra): void
    {
        $this->audit->record(
            $action,
            InventoryAuditAction::SUBJECT_PIC,
            $pic->id,
            array_merge(['ruangan' => $room->code], $extra),
            organizationId: $pic->organization_id,
            tenantId: $pic->tenant_id,
        );
    }

    /**
     * @throws InventoryException
     */
    private static function date(?string $value, string $emptyMessage): CarbonImmutable
    {
        $text = trim((string) $value);

        if ($text === '') {
            throw InventoryException::make('date', $emptyMessage);
        }

        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $text) : null;

        if (! $date instanceof CarbonImmutable || $date->format('Y-m-d') !== $text) {
            throw InventoryException::make('date', 'Format tanggal tidak dikenali.');
        }

        return $date;
    }

    /** "Hari ini" menurut zona waktu bisnis (EDUCORE_TIMEZONE), sebagai tanggal kalender. */
    private static function today(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', BusinessClock::todayString()) ?: CarbonImmutable::today();
    }

    /**
     * @throws InventoryException
     */
    private static function note(?string $value): ?string
    {
        $note = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        if (mb_strlen($note) > self::NOTE_MAX_LENGTH) {
            throw InventoryException::make('note', 'Keterangan paling panjang '.self::NOTE_MAX_LENGTH.' karakter.');
        }

        return $note === '' ? null : $note;
    }
}
