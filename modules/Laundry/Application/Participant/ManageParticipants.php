<?php

namespace Modules\Laundry\Application\Participant;

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Academic\Contracts\Events\EnrollmentClosed;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Laundry\Application\Audit\LaundryAuditAction;
use Modules\Laundry\Application\Billing\InvoicePartners;
use Modules\Laundry\Domain\LaundryException;
use Modules\Laundry\Domain\Participant\EndKind;
use Modules\Laundry\Domain\Participant\Participant;
use Modules\Partner\Contracts\PartnerUnits;

/**
 * Tambah, ganti mitra, berhenti, dan batalkan peserta laundry (PRD-014 §5). Izin di lembaga diperiksa pemanggil.
 * Riwayat tidak pernah ditimpa: ganti mitra menutup periode lama dan membuka periode baru.
 */
final class ManageParticipants
{
    public const REASON_MIN_LENGTH = 5;

    public const REASON_MAX_LENGTH = 200;

    /** Tanggal paling jauh ke depan; menangkap salah ketik tahun. */
    private const MAX_DAYS_AHEAD = 366;

    /** Kode PostgreSQL: unique_violation (dua petugas bersamaan) dan exclusion_violation (trigger tumpang tindih). */
    private const OVERLAP_STATES = ['23505', '23P01'];

    public function __construct(
        private readonly EnrolledStudents $students,
        private readonly PartnerUnits $partners,
        private readonly AuditLogger $audit,
        private readonly InvoicePartners $invoices,
    ) {}

    /**
     * @param  bool  $audited  false = dicatat sekali oleh pemanggil (impor)
     *
     * @throws LaundryException
     */
    public function add(string $tenantId, string $organizationId, string $enrollmentId, string $partnerId, ?string $startOn, string $actorId, bool $audited = true): Participant
    {
        $date = self::date('start_on', $startOn, 'Tanggal mulai');
        $student = $this->activeStudent($tenantId, $organizationId, $enrollmentId);
        $entry = $this->students->enrollmentEntries($tenantId, [$enrollmentId])[$enrollmentId]['start_date'] ?? null;

        if ($entry !== null && $date < $entry) {
            throw LaundryException::make('start_on', 'Tanggal mulai tidak boleh sebelum santri masuk lembaga ini ('.self::human($entry).').');
        }

        $this->assertNoOverlap($enrollmentId, $date, $student['name']);

        return $this->guardOverlap(fn (): Participant => DB::transaction(function () use ($tenantId, $organizationId, $enrollmentId, $partnerId, $date, $actorId, $audited, $student): Participant {
            $this->lockPartner($tenantId, $organizationId, $partnerId);
            $participant = $this->open($tenantId, $organizationId, $enrollmentId, $partnerId, $date, $actorId);

            // Pendaftaran bisa ditutup petugas lain di sela-sela; INSERT di atas menunggu penutupan itu selesai.
            $this->activeStudent($tenantId, $organizationId, $enrollmentId);

            // Ikut lagi di bulan yang tagihannya sudah ada (mis. berhenti lalu pindah mitra di bulan yang sama).
            $this->invoices->sync($tenantId, $enrollmentId);

            if ($audited) {
                $this->record(LaundryAuditAction::PARTICIPANT_ADDED, $participant, $student['name'], ['mulai' => $date]);
            }

            return $participant;
        }));
    }

    /**
     * Ganti mitra mulai $effectiveOn; mitra lama selesai sehari sebelumnya (§5 butir 3). Tepat di tanggal mulai =
     * mitra lama tidak pernah berlaku.
     *
     * @throws LaundryException
     */
    public function switchPartner(Participant $participant, string $partnerId, ?string $effectiveOn, string $actorId): Participant
    {
        $date = self::date('effective_on', $effectiveOn, 'Tanggal efektif');

        return $this->guardOverlap(fn (): Participant => DB::transaction(function () use ($participant, $partnerId, $date, $actorId): Participant {
            $current = $this->lock($participant);

            if (! $current->canSwitch()) {
                throw LaundryException::make('form', 'Kepesertaan ini sudah punya tanggal akhir, jadi mitranya tidak bisa diganti.');
            }

            if ($partnerId === $current->partner_id) {
                throw LaundryException::make('partner_id', 'Pilih mitra yang berbeda.');
            }

            if ($date < $current->start_on->toDateString()) {
                throw LaundryException::make('effective_on', 'Tanggal efektif tidak boleh sebelum tanggal mulai ('.self::human($current->start_on->toDateString()).').');
            }

            $student = $this->activeStudent($current->tenant_id, $current->organization_id, $current->enrollment_id, 'form');
            $this->lockPartner($current->tenant_id, $current->organization_id, $partnerId);
            $previous = $current->partner_id;
            $this->close($current, CarbonImmutable::parse($date)->subDay()->toDateString(), EndKind::PartnerChanged, null, $actorId);
            $next = $this->open($current->tenant_id, $current->organization_id, $current->enrollment_id, $partnerId, $date, $actorId);
            // Tagihan yang sudah terbit: mitranya ikut berganti untuk bulan yang terpengaruh, nominal tetap (§6.2 butir 4).
            $this->invoices->sync($current->tenant_id, $current->enrollment_id);
            $names = $this->partners->names($current->tenant_id, [$previous]);
            $this->record(LaundryAuditAction::PARTICIPANT_SWITCHED, $next, $student['name'], ['mitra_lama' => $names[$previous] ?? null, 'mulai' => $date]);

            return $next;
        }));
    }

    /**
     * Berhenti; $lastOn = hari terakhir menjadi peserta. Tanggal berhenti yang belum lewat masih bisa digeser.
     *
     * @return array{voided: int, held: int} tagihan bulan sesudahnya: dibatalkan otomatis (§6.2 butir 5), dan sudah dibayar tetapi hak mitranya ditahan
     *
     * @throws LaundryException
     */
    public function stop(Participant $participant, ?string $lastOn, ?string $reason, string $actorId): array
    {
        $date = self::date('last_on', $lastOn, 'Tanggal terakhir');
        $reason = self::reason($reason);

        return $this->guardOverlap(fn (): array => DB::transaction(function () use ($participant, $date, $reason, $actorId): array {
            $current = $this->lock($participant);

            if (! $current->canStop(BusinessClock::todayString())) {
                throw LaundryException::make('form', 'Kepesertaan ini sudah berakhir.');
            }

            if ($date < $current->start_on->toDateString()) {
                throw LaundryException::make('last_on', 'Tanggal terakhir tidak boleh sebelum tanggal mulai ('.self::human($current->start_on->toDateString()).').');
            }

            $this->close($current, $date, EndKind::Stopped, $reason, $actorId);
            $this->record(LaundryAuditAction::PARTICIPANT_STOPPED, $current, $this->nameOf($current), ['terakhir' => $date]);

            return $this->invoices->sync($current->tenant_id, $current->enrollment_id);
        }));
    }

    /**
     * Salah input atau batal ikut sebelum mulai: periodenya menjadi kosong, sehingga tidak pernah berlaku.
     *
     * @return array{voided: int, held: int} lihat stop()
     *
     * @throws LaundryException
     */
    public function cancel(Participant $participant, ?string $reason, string $actorId): array
    {
        $reason = self::reason($reason);

        return DB::transaction(function () use ($participant, $reason, $actorId): array {
            $current = $this->lock($participant);

            if (! $current->canCancel(BusinessClock::todayString())) {
                throw LaundryException::make('form', 'Hanya kepesertaan yang belum berjalan atau baru mulai hari ini yang bisa dibatalkan. Pakai Berhenti.');
            }

            $this->close($current, $current->start_on->subDay()->toDateString(), EndKind::Cancelled, $reason, $actorId);
            $this->record(LaundryAuditAction::PARTICIPANT_CANCELLED, $current, $this->nameOf($current), []);

            return $this->invoices->sync($current->tenant_id, $current->enrollment_id);
        });
    }

    /**
     * Pendaftaran santri ditutup → kepesertaannya ikut berakhir di tanggal keluar (§5 butir 4). Berjalan di dalam
     * transaksi penutupan pendaftaran. Kepesertaan yang baru mulai sesudah tanggal keluar menjadi batal.
     */
    public function handleEnrollmentClosed(EnrollmentClosed $event): void
    {
        $rows = Participant::query()->withoutGlobalScope('tenant')
            ->where('tenant_id', $event->tenantId)
            ->where('enrollment_id', $event->enrollmentId)
            ->where(fn ($query) => $query->whereNull('end_on')->orWhere('end_on', '>', $event->endDate))
            ->orderBy('start_on')->lockForUpdate()->get();

        foreach ($rows as $row) {
            // Baris yang sudah batal (periode kosong) tidak perlu disentuh.
            if ($row->end_on !== null && $row->end_on->lessThan($row->start_on)) {
                continue;
            }

            $last = max($event->endDate, $row->start_on->subDay()->toDateString());
            $this->close($row, $last, EndKind::EnrollmentClosed, null, null);
            $this->record(LaundryAuditAction::PARTICIPANT_CLOSED, $row, $this->nameOf($row), ['terakhir' => $last]);
        }

        if ($rows->isNotEmpty()) {
            $this->invoices->sync($event->tenantId, $event->enrollmentId);
        }
    }

    /**
     * Peserta yang sedang berjalan atau akan mulai pada mitra ini (PRD-015 §5 butir 1).
     */
    public static function countCurrent(string $tenantId, string $partnerId, ?string $organizationId): int
    {
        return DB::table('ld_participants')
            ->where('tenant_id', $tenantId)
            ->where('partner_id', $partnerId)
            ->when($organizationId !== null, fn ($query) => $query->where('organization_id', $organizationId))
            ->where(fn ($query) => $query->whereNull('end_on')
                ->orWhere(fn ($ended) => $ended->where('end_on', '>=', BusinessClock::todayString())->whereColumn('end_on', '>=', 'start_on')))
            ->count();
    }

    private function open(string $tenantId, string $organizationId, string $enrollmentId, string $partnerId, string $startOn, string $actorId): Participant
    {
        $participant = new Participant;
        $participant->fill([
            'tenant_id' => $tenantId,
            'organization_id' => $organizationId,
            'enrollment_id' => $enrollmentId,
            'partner_id' => $partnerId,
            'start_on' => $startOn,
            'created_by' => $actorId,
        ]);
        $participant->save();

        return $participant;
    }

    private function close(Participant $participant, string $lastOn, EndKind $kind, ?string $reason, ?string $actorId): void
    {
        $participant->fill(['end_on' => $lastOn, 'end_kind' => $kind, 'end_reason' => $reason, 'ended_by' => $actorId]);
        $participant->save();
    }

    private function lock(Participant $participant): Participant
    {
        return Participant::query()->withoutGlobalScope('tenant')->whereKey($participant->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * @throws LaundryException
     */
    private function lockPartner(string $tenantId, string $organizationId, string $partnerId): void
    {
        if (! $this->partners->lockSelectable($tenantId, $organizationId, PartnerUnits::LAUNDRY, $partnerId)) {
            throw LaundryException::make('partner_id', 'Pilih mitra laundry yang aktif di lembaga ini.');
        }
    }

    /**
     * @return array{enrollment_id: string, student_id: string, organization_id: string, name: string, nisn: string|null, student_number: string|null, class: string|null, active: bool}
     *
     * @throws LaundryException
     */
    private function activeStudent(string $tenantId, string $organizationId, string $enrollmentId, string $field = 'enrollment_id'): array
    {
        $student = $this->students->describe($tenantId, [$enrollmentId])[$enrollmentId] ?? null;

        if ($student === null || $student['organization_id'] !== $organizationId) {
            throw LaundryException::make($field, 'Santri tidak ditemukan di lembaga ini.');
        }

        if (! $student['active']) {
            throw LaundryException::make($field, "Pendaftaran {$student['name']} di lembaga ini sudah ditutup.");
        }

        return $student;
    }

    /**
     * Pesan yang jelas sebelum database menolak (§5 butir 1).
     *
     * @throws LaundryException
     */
    private function assertNoOverlap(string $enrollmentId, string $startOn, string $name): void
    {
        $existing = Participant::query()->withoutGlobalScope('tenant')
            ->where('enrollment_id', $enrollmentId)
            ->where(fn ($query) => $query->whereNull('end_on')->orWhere(fn ($ended) => $ended->where('end_on', '>=', $startOn)->whereColumn('end_on', '>=', 'start_on')))
            ->orderByRaw('end_on IS NOT NULL')->orderByDesc('end_on')->first();

        if ($existing === null) {
            return;
        }

        $partner = $this->partners->names($existing->tenant_id, [$existing->partner_id])[$existing->partner_id] ?? 'mitra lain';

        throw $existing->end_on === null
            ? LaundryException::make('enrollment_id', "{$name} sudah menjadi peserta {$partner} sejak ".self::human($existing->start_on->toDateString()).'. Pakai Ganti mitra bila ingin pindah.')
            : LaundryException::make('start_on', "{$name} masih peserta {$partner} sampai ".self::human($existing->end_on->toDateString()).'. Pilih tanggal mulai sesudahnya.');
    }

    /**
     * @template T
     *
     * @param  callable(): T  $action
     * @return T
     *
     * @throws LaundryException
     */
    private function guardOverlap(callable $action): mixed
    {
        try {
            return $action();
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), self::OVERLAP_STATES, true)) {
                throw LaundryException::make('form', 'Periodenya bertabrakan dengan kepesertaan lain santri ini. Muat ulang halaman lalu periksa lagi.');
            }

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function record(string $action, Participant $participant, string $name, array $changes): void
    {
        $partner = $this->partners->names($participant->tenant_id, [$participant->partner_id])[$participant->partner_id] ?? null;
        $this->audit->record(
            $action,
            LaundryAuditAction::SUBJECT_PARTICIPANT,
            $participant->id,
            ['santri' => $name, 'mitra' => $partner] + $changes,
            organizationId: $participant->organization_id,
            tenantId: $participant->tenant_id,
        );
    }

    private function nameOf(Participant $participant): string
    {
        return $this->students->describe($participant->tenant_id, [$participant->enrollment_id])[$participant->enrollment_id]['name'] ?? 'Santri';
    }

    /**
     * @throws LaundryException
     */
    private static function date(string $field, ?string $value, string $label): string
    {
        $parts = [];

        if ($value === null || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1 || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw LaundryException::make($field, "{$label} wajib diisi dengan tanggal yang benar.");
        }

        if ($value > BusinessClock::today()->addDays(self::MAX_DAYS_AHEAD)->toDateString()) {
            throw LaundryException::make($field, "{$label} terlalu jauh, paling lama satu tahun dari hari ini.");
        }

        return $value;
    }

    /**
     * @throws LaundryException
     */
    private static function reason(?string $value): string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        if (mb_strlen($value) < self::REASON_MIN_LENGTH || mb_strlen($value) > self::REASON_MAX_LENGTH) {
            throw LaundryException::make('reason', 'Alasan wajib diisi, '.self::REASON_MIN_LENGTH.'–'.self::REASON_MAX_LENGTH.' karakter.');
        }

        return $value;
    }

    private static function human(string $date): string
    {
        return CarbonImmutable::parse($date)->format('d-m-Y');
    }
}
