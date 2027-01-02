<?php

namespace Modules\Academic\Application\Guardian;

use BackedEnum;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Application\Audit\AcademicAuditAction;
use Modules\Academic\Application\Student\GuardianData;
use Modules\Academic\Application\Student\ManageGuardians;
use Modules\Academic\Domain\Student\Exceptions\StudentException;
use Modules\Academic\Domain\Student\GuardianEducation;
use Modules\Academic\Domain\Student\GuardianIncome;
use Modules\Academic\Domain\Student\GuardianLifeStatus;
use Modules\Academic\Domain\Student\GuardianOccupation;
use Modules\Academic\Domain\Student\GuardianRelation;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Domain\Person\Gender;

/**
 * Tambah & ubah orang tua/wali dari Master data (PRD-002 §29.2, AC-16a-2). Aturan orang, HP, NIK, dan tautan tetap
 * milik ManageGuardians; di sini ditambah tempat/tanggal lahir, pendidikan, pekerjaan, penghasilan, dan keadaan.
 *
 * - Tambah wajib menautkan minimal satu siswa: "orang tua/wali" di EduCore = orang yang tertaut ke siswa. HP unik,
 *   pencarian, dan hak lihat operator semuanya bergantung pada tautan itu.
 * - Orang yang ternyata sudah tercatat (NIK, atau nama + HP sama) hanya ditautkan; datanya tidak ditimpa.
 * - Yang meninggal/tidak diketahui keadaannya tidak bisa menjadi kontak utama. Bila ia kontak utama dan siswanya punya
 *   orang tua/wali lain, penggantinya dipilih dulu; bila tidak ada, siswanya menjadi tanpa kontak utama.
 * - Penghasilan hanya diubah bila `$withIncome` (izin view_economic); bila tidak, yang tersimpan dipertahankan.
 * - Audit mencatat nama isian saja.
 *
 * Hak akses dicek pemanggil.
 *
 * @phpstan-type Details array{contact_email: string|null, birth_place: string|null, birth_date: string|null, life_status: GuardianLifeStatus|null, last_education: GuardianEducation|null, occupation: GuardianOccupation|null, income_range: GuardianIncome|null}
 * @phpstan-type ChildLink array{student_id: string, relation: GuardianRelation, note: string|null, primary: bool}
 */
final class SaveGuardian
{
    public function __construct(
        private readonly ManageGuardians $guardians,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  Details  $details
     * @param  non-empty-list<ChildLink>  $children
     * @return array{0: string, 1: bool} id keanggotaan, dan apakah orangnya sudah tercatat
     *
     * @throws StudentException
     */
    public function create(string $tenantId, GuardianData $guardian, array $details, array $children, bool $withIncome): array
    {
        $this->guardians->assertGuardianInput($guardian->name, $guardian->phone, $guardian->nik);

        return $this->guardians->transaction(function () use ($tenantId, $guardian, $details, $children, $withIncome): array {
            // Kunci semua siswa dulu dengan urutan tetap, supaya dua penyimpanan bersamaan tidak saling menunggu.
            usort($children, fn (array $a, array $b): int => $a['student_id'] <=> $b['student_id']);
            $students = [];

            foreach ($children as $child) {
                $students[$child['student_id']] = $this->guardians->lockStudent($tenantId, $child['student_id']);
            }

            [$membership, $reused] = $this->guardians->membershipFor($tenantId, $guardian);

            if (! $reused) {
                DB::table('persons')->where('id', $membership->person_id)->update([
                    'contact_email' => $details['contact_email'],
                    'birth_place' => $details['birth_place'],
                    'birth_date' => $details['birth_date'],
                ]);
                $this->saveDetails($tenantId, $membership->id, $details, $withIncome);
            }

            foreach ($children as $child) {
                $this->guardians->link($students[$child['student_id']], $membership, $child['relation'], $child['primary'], $reused, $child['note']);
            }

            return [$membership->id, $reused];
        });
    }

    /**
     * @param  Details  $details
     * @return list<string> isian yang berubah
     *
     * @throws StudentException
     */
    public function update(string $tenantId, string $membershipId, string $name, ?Gender $gender, ?string $phone, ?string $nik, array $details, bool $withIncome): array
    {
        return $this->guardians->transaction(function () use ($tenantId, $membershipId, $name, $gender, $phone, $nik, $details, $withIncome): array {
            if ($details['life_status'] !== null && ! $details['life_status']->contactable()) {
                $this->releasePrimaryContact($tenantId, $membershipId);
            }

            $changed = [
                ...$this->guardians->updatePerson($tenantId, $membershipId, [
                    'name' => $name,
                    'gender' => $gender,
                    'phone' => $phone,
                    'contact_email' => $details['contact_email'],
                    'birth_place' => $details['birth_place'],
                    'birth_date' => $details['birth_date'],
                ], $nik),
                ...$this->saveDetails($tenantId, $membershipId, $details, $withIncome),
            ];

            if ($changed !== []) {
                $this->audit->record(
                    AcademicAuditAction::GUARDIAN_UPDATED,
                    AcademicAuditAction::SUBJECT_GUARDIAN,
                    $membershipId,
                    ['field_diubah' => $changed],
                    tenantId: $tenantId,
                );
            }

            return $changed;
        });
    }

    /**
     * @param  Details  $details
     * @return list<string>
     */
    private function saveDetails(string $tenantId, string $membershipId, array $details, bool $withIncome): array
    {
        $current = DB::table('ac_guardian_details')->where('membership_id', $membershipId)->lockForUpdate()->first();
        $fields = ['life_status', 'last_education', 'occupation', ...($withIncome ? ['income_range'] : [])];
        $values = [];

        foreach ($fields as $field) {
            $choice = $details[$field];
            $value = $choice instanceof BackedEnum ? (string) $choice->value : null;

            if ($value !== ($current?->{$field} === null ? null : (string) $current->{$field})) {
                $values[$field] = $value;
            }
        }

        if ($values === []) {
            return [];
        }

        if ($current === null) {
            DB::table('ac_guardian_details')->insert($values + [
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'membership_id' => $membershipId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } else {
            DB::table('ac_guardian_details')->where('id', $current->id)->update($values + ['updated_at' => now()]);
        }

        return array_keys($values);
    }

    /**
     * @throws StudentException
     */
    private function releasePrimaryContact(string $tenantId, string $membershipId): void
    {
        $links = DB::table('ac_student_guardians')
            ->where('tenant_id', $tenantId)
            ->where('guardian_membership_id', $membershipId)
            ->where('is_primary_contact', true)
            ->orderBy('student_id')
            ->get(['id', 'student_id']);
        $needReplacement = 0;

        foreach ($links as $link) {
            $this->guardians->lockStudent($tenantId, (string) $link->student_id);
            $needReplacement += $this->guardians->hasOtherContact((string) $link->student_id, $membershipId) ? 1 : 0;
        }

        if ($needReplacement > 0) {
            throw StudentException::make('life_status', "Orang ini masih kontak utama untuk {$needReplacement} siswa. Pilih kontak utama penggantinya dulu di halaman siswanya, lalu ubah keadaannya.");
        }

        DB::table('ac_student_guardians')->whereIn('id', $links->pluck('id')->all())->update(['is_primary_contact' => false, 'updated_at' => now()]);
    }
}
