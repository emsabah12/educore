<?php

namespace Modules\Academic\Application\Student;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Application\Audit\AcademicAuditAction;
use Modules\Academic\Contracts\StudentHealthNotes;
use Modules\Academic\Domain\Student\Exceptions\StudentException;
use Modules\Academic\Domain\Student\SpecialNeed;
use Modules\Core\Application\Audit\AuditLogger;

/**
 * Kesehatan santri (PRD-002 §29.2, AC-16a-3): golongan darah, alergi, riwayat penyakit, kebutuhan khusus. Semua
 * opsional. Alergi & riwayat penyakit disimpan terenkripsi; audit mencatat nama isian saja (DO-U8).
 *
 * Hak akses dicek pemanggil (view_health; ubah juga butuh canEditProfile).
 *
 * @phpstan-type Health array{blood_type: string|null, allergies: string|null, medical_history: string|null, special_needs: list<string>}
 */
final class StudentHealth implements StudentHealthNotes
{
    public const BLOOD_TYPES = ['A', 'B', 'AB', 'O'];

    public const ALLERGIES_MAX = 300;

    public const HISTORY_MAX = 500;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return Health
     */
    public function values(string $tenantId, string $studentId): array
    {
        $row = Str::isUuid($studentId) ? DB::table('ac_student_health')->where('tenant_id', $tenantId)->where('student_id', $studentId)->first() : null;

        return [
            'blood_type' => $row?->blood_type === null ? null : (string) $row->blood_type,
            'allergies' => self::decrypt($row?->allergies_encrypted),
            'medical_history' => self::decrypt($row?->medical_history_encrypted),
            'special_needs' => self::needs($row?->special_needs),
        ];
    }

    /**
     * @param  list<string>  $codes
     * @return list<string> nama kebutuhan khusus
     */
    public static function needLabels(array $codes): array
    {
        return array_map(fn (string $code): string => SpecialNeed::tryFrom($code)?->label() ?? $code, $codes);
    }

    /**
     * @param  list<SpecialNeed>  $needs
     * @return bool ada yang berubah
     *
     * @throws StudentException
     */
    public function update(string $tenantId, string $studentId, ?string $bloodType, ?string $allergies, ?string $history, array $needs): bool
    {
        if (count($needs) > 1 && in_array(SpecialNeed::None, $needs, true)) {
            throw StudentException::make('special_needs', 'Pilih "Tidak ada" saja, atau kebutuhan khususnya saja.');
        }

        // Urutan daftar, supaya urutan centang tidak terbaca sebagai perubahan.
        $codes = array_values(array_map(fn (SpecialNeed $need): string => $need->value, array_filter(SpecialNeed::cases(), fn (SpecialNeed $need): bool => in_array($need, $needs, true))));
        $next = ['blood_type' => $bloodType, 'allergies' => $allergies, 'medical_history' => $history, 'special_needs' => $codes];

        return DB::transaction(function () use ($tenantId, $studentId, $next): bool {
            // Baris siswa dikunci supaya dua penyimpanan pertama tidak membuat dua baris kesehatan.
            if (! DB::table('ac_students')->where('tenant_id', $tenantId)->where('id', $studentId)->lockForUpdate()->exists()) {
                throw StudentException::make('form', 'Siswa tidak ditemukan di yayasan ini.');
            }

            $current = $this->values($tenantId, $studentId);
            $changed = array_keys(array_filter($next, fn (mixed $value, string $field): bool => $value !== $current[$field], ARRAY_FILTER_USE_BOTH));

            if ($changed === []) {
                return false;
            }

            $columns = [
                'blood_type' => $next['blood_type'],
                'allergies_encrypted' => $next['allergies'] === null ? null : Crypt::encryptString($next['allergies']),
                'medical_history_encrypted' => $next['medical_history'] === null ? null : Crypt::encryptString($next['medical_history']),
                'special_needs' => $next['special_needs'] === [] ? null : json_encode($next['special_needs'], JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ];
            $updated = DB::table('ac_student_health')->where('student_id', $studentId)->update($columns);

            if ($updated === 0) {
                DB::table('ac_student_health')->insert($columns + ['id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'student_id' => $studentId, 'created_at' => now()]);
            }

            $this->audit->record(
                AcademicAuditAction::STUDENT_UPDATED,
                AcademicAuditAction::SUBJECT_STUDENT,
                $studentId,
                ['field_diubah' => $changed],
                tenantId: $tenantId,
            );

            return true;
        });
    }

    public function among(string $tenantId, array $membershipIds): array
    {
        if ($membershipIds === []) {
            return [];
        }

        $notes = [];

        foreach (DB::table('ac_student_health as h')
            ->join('ac_students as s', 's.id', '=', 'h.student_id')
            ->where('h.tenant_id', $tenantId)
            ->whereIn('s.membership_id', $membershipIds)
            ->get(['s.membership_id', 'h.allergies_encrypted', 'h.medical_history_encrypted']) as $row) {
            $note = ['allergies' => self::decrypt($row->allergies_encrypted), 'medical_history' => self::decrypt($row->medical_history_encrypted)];

            if ($note['allergies'] !== null || $note['medical_history'] !== null) {
                $notes[(string) $row->membership_id] = $note;
            }
        }

        return $notes;
    }

    private static function decrypt(mixed $encrypted): ?string
    {
        if (! is_string($encrypted) || $encrypted === '') {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            // Kunci aplikasi berganti: anggap belum diisi daripada membuat halaman gagal.
            return null;
        }
    }

    /**
     * @return list<string>
     */
    private static function needs(mixed $json): array
    {
        $codes = is_string($json) ? json_decode($json, true) : null;

        return is_array($codes) ? array_values(array_filter($codes, is_string(...))) : [];
    }
}
