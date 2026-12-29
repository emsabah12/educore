<?php

namespace Modules\Laundry\Application\Import;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\Import\ImportCell;
use Modules\Laundry\Application\Audit\LaundryAuditAction;
use Modules\Laundry\Application\Participant\ManageParticipants;
use Modules\Laundry\Domain\LaundryException;
use Modules\Partner\Contracts\PartnerUnits;
use Throwable;

/**
 * Impor peserta laundry (PRD-014 §5 butir 5). Tiap baris diperiksa dengan aturan yang SAMA dengan form Tambah
 * (ManageParticipants::add), berurutan di dalam satu transaksi: pratinjau membatalkan transaksi itu, simpan
 * meneruskannya hanya bila semua baris lolos. Santri ganda di file yang sama ikut tertangkap.
 *
 * @phpstan-type ResultRow array{line: int, identifier: string, name: string|null, partner: string, date: string|null, error: string|null}
 * @phpstan-type ImportResult array{rows: list<ResultRow>, ready: int, errors: int}
 */
final class ParticipantImporter
{
    public function __construct(
        private readonly ManageParticipants $participants,
        private readonly EnrolledStudents $students,
        private readonly PartnerUnits $partners,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<array{line: int, values: array<string, bool|DateTimeImmutable|float|int|string|null>}>  $rows
     * @param  bool  $commit  false = pratinjau, tidak menyimpan apa pun
     * @return ImportResult
     */
    public function run(string $tenantId, string $organizationId, array $rows, string $actorId, bool $commit): array
    {
        $identifiers = array_map(fn (array $row): string => (string) ImportCell::text($row['values'][ParticipantImportColumns::STUDENT] ?? null), $rows);
        $students = $this->students->findByIdentifiers($tenantId, $organizationId, $identifiers);
        $partners = [];

        foreach ($this->partners->selectable($tenantId, $organizationId, PartnerUnits::LAUNDRY) as $partner) {
            $partners[self::key($partner['name'])] = $partner['id'];
        }

        $result = ['rows' => [], 'ready' => 0, 'errors' => 0];

        DB::beginTransaction();

        try {
            foreach ($rows as $row) {
                $line = $this->line($tenantId, $organizationId, $row, $students, $partners, $actorId);
                $result['rows'][] = $line;
                $result[$line['error'] === null ? 'ready' : 'errors']++;
            }

            if ($commit && $result['errors'] === 0) {
                $this->audit->record(
                    LaundryAuditAction::PARTICIPANTS_IMPORTED,
                    LaundryAuditAction::SUBJECT_ORGANIZATION,
                    $organizationId,
                    ['baris' => $result['ready']],
                    organizationId: $organizationId,
                    tenantId: $tenantId,
                );
                DB::commit();
            } else {
                DB::rollBack();
            }
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        return $result;
    }

    /**
     * @param  array{line: int, values: array<string, bool|DateTimeImmutable|float|int|string|null>}  $row
     * @param  array<string, list<array{enrollment_id: string, student_id: string, organization_id: string, name: string, nisn: string|null, student_number: string|null, class: string|null, active: bool}>>  $students
     * @param  array<string, string>  $partners  nama dirapikan → id
     * @return ResultRow
     */
    private function line(string $tenantId, string $organizationId, array $row, array $students, array $partners, string $actorId): array
    {
        $identifier = (string) ImportCell::text($row['values'][ParticipantImportColumns::STUDENT] ?? null);
        $partnerName = (string) ImportCell::text($row['values'][ParticipantImportColumns::PARTNER] ?? null);
        $date = ImportCell::date($row['values'][ParticipantImportColumns::START] ?? null);
        $matches = $students[$identifier] ?? [];
        $student = count($matches) === 1 ? $matches[0] : null;
        $partnerId = $partners[self::key($partnerName)] ?? null;

        $error = match (true) {
            $identifier === '' => 'Isi NISN atau NIS santri.',
            $matches === [] => "Santri dengan NISN/NIS {$identifier} tidak ditemukan di lembaga ini.",
            $student === null => "NIS {$identifier} cocok dengan lebih dari satu santri. Isi NISN-nya.",
            $partnerName === '' => 'Isi nama mitra.',
            $partnerId === null => "Mitra \"{$partnerName}\" tidak ada di daftar mitra laundry aktif lembaga ini.",
            $date === null => 'Isi tanggal mulai.',
            $date === false => 'Tanggal tidak bisa dibaca. Pakai format YYYY-MM-DD.',
            default => null,
        };

        if ($error === null) {
            try {
                $this->participants->add($tenantId, $organizationId, $student['enrollment_id'], $partnerId, $date, $actorId, false);
            } catch (LaundryException $exception) {
                $error = $exception->getMessage();
            }
        }

        return [
            'line' => $row['line'],
            'identifier' => $identifier === '' ? '–' : $identifier,
            'name' => $student['name'] ?? null,
            'partner' => $partnerName,
            'date' => is_string($date) ? $date : null,
            'error' => $error,
        ];
    }

    private static function key(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
    }
}
