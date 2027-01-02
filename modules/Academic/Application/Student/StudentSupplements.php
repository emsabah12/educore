<?php

namespace Modules\Academic\Application\Student;

use BackedEnum;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Application\Audit\AcademicAuditAction;
use Modules\Academic\Contracts\DormitoryResidency;
use Modules\Academic\Domain\Student\Exceptions\StudentException;
use Modules\Academic\Domain\Student\ResidenceType;
use Modules\Academic\Domain\Student\UniformSize;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Application\Person\PersonNik;
use Modules\Core\Domain\Organization\OrganizationCategory;
use Modules\Core\Domain\Person\Religion;
use stdClass;

/**
 * Data pelengkap siswa (PRD-002 §29.1, AC-16a-1): agama, alamat terpisah, No. KK, akta lahir, saudara, tempat tinggal,
 * KIP, seragam. Semua opsional; yang dikosongkan berarti dihapus.
 *
 * - No. KK, akta, dan KIP disimpan terenkripsi; di halaman detail tampil tersamar.
 * - Siswa yang tercatat tinggal di asrama selalu dianggap "Asrama"; isian tersimpan dipakai lagi bila ia keluar.
 * - Audit mencatat nama isian saja, tanpa nilainya.
 *
 * Hak akses dicek pemanggil (lihat: view_personal; ubah: StudentManageAccess::canEditProfile).
 *
 * @phpstan-type Supplement array{email: string|null, religion: string|null, address: string|null, family_card: string|null, birth_certificate: string|null, aid_card: string|null, child_order: int|null, sibling_count: int|null, residence: string|null, residence_automatic: bool, uniform_size: string|null, missing: list<string>}
 */
final class StudentSupplements
{
    /** Kolom di `persons`. */
    private const PERSON = ['religion', 'address_rt', 'address_rw', 'village', 'district', 'regency', 'province', 'postal_code', 'contact_email'];

    /** Kolom biasa di `ac_students`. */
    private const STUDENT = ['child_order', 'sibling_count', 'residence_type', 'uniform_size'];

    /** Isian → kolom terenkripsi di `ac_students`. */
    private const ENCRYPTED = [
        'family_card' => 'family_card_encrypted',
        'birth_certificate' => 'birth_certificate_encrypted',
        'aid_card' => 'aid_card_encrypted',
    ];

    public const FIELDS = [...self::PERSON, ...self::STUDENT, 'family_card', 'birth_certificate', 'aid_card'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PersonNik $personNik,
        private readonly DormitoryResidency $residency,
    ) {}

    /**
     * Untuk halaman detail; nomor dokumen tersamar.
     *
     * @return Supplement|null
     */
    public function present(string $tenantId, string $studentId): ?array
    {
        $row = $this->row($tenantId, $studentId);

        if ($row === null) {
            return null;
        }

        $inDormitory = isset($this->residency->among($tenantId, [(string) $row->membership_id])[(string) $row->membership_id]);
        $residence = $inDormitory ? ResidenceType::Dormitory : ResidenceType::tryFrom((string) $row->residence_type);

        return [
            'email' => self::stored($row, 'contact_email'),
            'religion' => Religion::tryFrom((string) $row->religion)?->label(),
            'address' => self::fullAddress($row),
            'family_card' => self::mask(self::decrypt($row->family_card_encrypted)),
            'birth_certificate' => self::mask(self::decrypt($row->birth_certificate_encrypted)),
            'aid_card' => self::mask(self::decrypt($row->aid_card_encrypted)),
            'child_order' => $row->child_order === null ? null : (int) $row->child_order,
            'sibling_count' => $row->sibling_count === null ? null : (int) $row->sibling_count,
            'residence' => $residence?->label(),
            'residence_automatic' => $inDormitory,
            'uniform_size' => $row->uniform_size === null ? null : (string) $row->uniform_size,
            'missing' => $this->missing($row, $residence),
        ];
    }

    /**
     * Isi awal form (nilai lengkap). Hanya untuk pengguna yang boleh mengubah data siswa ini.
     *
     * @return array<string, string>|null
     */
    public function editValues(string $tenantId, string $studentId): ?array
    {
        $row = $this->row($tenantId, $studentId);

        if ($row === null) {
            return null;
        }

        $values = [];

        foreach ([...self::PERSON, ...self::STUDENT] as $field) {
            $values[$field] = self::stored($row, $field) ?? '';
        }

        foreach (self::ENCRYPTED as $field => $column) {
            $values[$field] = self::decrypt($row->{$column}) ?? '';
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $input  isian form (FIELDS); kosong = dihapus
     * @return bool ada yang berubah
     *
     * @throws StudentException
     */
    public function update(string $tenantId, string $studentId, array $input): bool
    {
        $values = self::normalize($input);

        return DB::transaction(function () use ($tenantId, $studentId, $values): bool {
            // Kunci siswa lalu orangnya, urutan yang sama dengan UpdateStudentProfile.
            $membershipId = Str::isUuid($studentId)
                ? DB::table('ac_students')->where('tenant_id', $tenantId)->where('id', $studentId)->lockForUpdate()->value('membership_id')
                : null;
            DB::table('persons')->where('id', DB::table('memberships')->where('id', $membershipId)->value('person_id'))->lockForUpdate()->first(['id']);
            $row = $this->row($tenantId, $studentId);

            if ($row === null) {
                throw StudentException::make('form', 'Siswa tidak ditemukan di yayasan ini.');
            }

            if ($values['family_card'] !== null && $values['family_card'] === $this->personNik->valueOf((string) $row->person_id)) {
                throw StudentException::make('family_card', 'No. KK sama dengan NIK siswa. Periksa kembali; keduanya nomor yang berbeda di Kartu Keluarga.');
            }

            $person = [];
            $student = [];
            $changed = [];

            foreach (self::PERSON as $field) {
                if (self::stored($row, $field) !== $values[$field]) {
                    $person[$field] = $values[$field];
                    $changed[] = $field;
                }
            }

            foreach (self::STUDENT as $field) {
                if (self::stored($row, $field) !== $values[$field]) {
                    $student[$field] = $values[$field];
                    $changed[] = $field;
                }
            }

            foreach (self::ENCRYPTED as $field => $column) {
                if (self::decrypt($row->{$column}) !== $values[$field]) {
                    $student[$column] = $values[$field] === null ? null : Crypt::encryptString($values[$field]);
                    $changed[] = $field;
                }
            }

            if ($changed === []) {
                return false;
            }

            if ($person !== []) {
                DB::table('persons')->where('id', $row->person_id)->update($person + ['updated_at' => now()]);
            }

            if ($student !== []) {
                DB::table('ac_students')->where('id', $studentId)->update($student + ['updated_at' => now()]);
            }

            $this->audit->record(
                AcademicAuditAction::STUDENT_UPDATED,
                AcademicAuditAction::SUBJECT_STUDENT,
                $studentId,
                ['nama' => (string) $row->name, 'field_diubah' => $changed],
                tenantId: $tenantId,
            );

            return true;
        });
    }

    private function row(string $tenantId, string $studentId): ?stdClass
    {
        if (! Str::isUuid($studentId)) {
            return null;
        }

        /** @var stdClass|null $row */
        $row = DB::table('ac_students as s')
            ->join('memberships as m', 'm.id', '=', 's.membership_id')
            ->join('persons as p', 'p.id', '=', 'm.person_id')
            ->where('s.tenant_id', $tenantId)
            ->where('s.id', $studentId)
            ->first([
                's.id', 's.membership_id', 's.nisn', 'p.id as person_id', 'p.name', 'p.birth_place', 'p.birth_date', 'p.address',
                ...array_map(fn (string $field): string => 'p.'.$field, self::PERSON),
                ...array_map(fn (string $field): string => 's.'.$field, [...self::STUDENT, ...array_values(self::ENCRYPTED)]),
            ]);

        return $row;
    }

    /**
     * Isian yang dibutuhkan pelaporan tetapi masih kosong. NISN dan sekolah asal hanya untuk siswa lembaga formal;
     * RT/RW, kode pos, akta, KIP, dan seragam tidak dihitung [ASUMSI].
     *
     * @return list<string>
     */
    private function missing(stdClass $row, ?ResidenceType $residence): array
    {
        $formal = DB::table('ac_enrollments as e')
            ->join('organizations as o', 'o.id', '=', 'e.organization_id')
            ->where('e.student_id', $row->id)
            ->whereNull('e.end_date')
            ->where('o.category', OrganizationCategory::Formal->value)
            ->orderBy('o.name')
            ->get(['o.name', 'e.previous_school']);

        $filled = [
            'NIK' => $this->personNik->valueOf((string) $row->person_id),
            'Tempat lahir' => $row->birth_place,
            'Tanggal lahir' => $row->birth_date,
            'Agama' => $row->religion,
            'Alamat (jalan/dusun)' => $row->address,
            'Desa/kelurahan' => $row->village,
            'Kecamatan' => $row->district,
            'Kabupaten/kota' => $row->regency,
            'Provinsi' => $row->province,
            'No. KK' => $row->family_card_encrypted,
            'Anak ke-' => $row->child_order,
            'Jumlah saudara' => $row->sibling_count,
            'Tempat tinggal' => $residence,
        ];

        if ($formal->isNotEmpty()) {
            $filled = ['NISN' => $row->nisn] + $filled;
        }

        foreach ($formal as $enrollment) {
            $filled['Sekolah asal ('.$enrollment->name.')'] = $enrollment->previous_school;
        }

        return array_keys(array_filter($filled, is_null(...)));
    }

    private static function stored(stdClass $row, string $field): ?string
    {
        return $row->{$field} === null ? null : (string) $row->{$field};
    }

    private static function fullAddress(stdClass $row): ?string
    {
        $neighbourhood = trim(($row->address_rt === null ? '' : 'RT '.$row->address_rt).($row->address_rw === null ? '' : ' RW '.$row->address_rw));
        $parts = array_filter([
            (string) $row->address,
            $neighbourhood,
            (string) $row->village,
            $row->district === null ? '' : 'Kec. '.$row->district,
            (string) $row->regency,
            trim($row->province.' '.$row->postal_code),
        ], fn (string $part): bool => $part !== '');

        return $parts === [] ? null : implode(', ', $parts);
    }

    /** Empat karakter terakhir saja; nomor pendek disamarkan seluruhnya. */
    private static function mask(?string $value): ?string
    {
        return $value === null ? null : '•••• '.(mb_strlen($value) > 8 ? mb_substr($value, -4) : '••••');
    }

    private static function decrypt(mixed $encrypted): ?string
    {
        if ($encrypted === null || $encrypted === '') {
            return null;
        }

        try {
            return Crypt::decryptString((string) $encrypted);
        } catch (DecryptException) {
            // Kunci aplikasi berganti: anggap belum diisi daripada membuat halaman gagal.
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string|null>
     *
     * @throws StudentException
     */
    private static function normalize(array $input): array
    {
        $values = [];

        foreach (self::FIELDS as $field) {
            $raw = $input[$field] ?? null;
            $values[$field] = StudentInput::name(is_int($raw) ? (string) $raw : $raw);
        }

        // Spasi, titik, dan tanda hubung di dalam nomor dirapikan.
        foreach (['family_card', 'aid_card', 'postal_code'] as $field) {
            $values[$field] = PersonNik::normalize($values[$field]);
        }

        $rules = [
            'address_rt' => ['/^\d{1,3}$/', 'RT hanya angka, paling banyak 3 digit.'],
            'address_rw' => ['/^\d{1,3}$/', 'RW hanya angka, paling banyak 3 digit.'],
            'village' => ['/^.{1,100}$/u', 'Desa/kelurahan paling panjang 100 karakter.'],
            'district' => ['/^.{1,100}$/u', 'Kecamatan paling panjang 100 karakter.'],
            'regency' => ['/^.{1,100}$/u', 'Kabupaten/kota paling panjang 100 karakter.'],
            'province' => ['/^.{1,100}$/u', 'Provinsi paling panjang 100 karakter.'],
            'postal_code' => ['/^\d{5}$/', 'Kode pos harus 5 angka.'],
            'family_card' => ['/^\d{16}$/', 'No. KK harus 16 angka.'],
            'birth_certificate' => ['/^.{3,50}$/u', 'Nomor akta lahir 3–50 karakter.'],
            'aid_card' => ['/^[A-Za-z0-9]{4,30}$/', 'Nomor KIP hanya huruf dan angka, 4–30 karakter.'],
            'child_order' => ['/^([1-9]|[12]\d|30)$/', 'Anak ke- harus angka 1–30.'],
            'sibling_count' => ['/^(\d|[12]\d|30)$/', 'Jumlah saudara harus angka 0–30.'],
        ];

        foreach ($rules as $field => [$pattern, $message]) {
            if ($values[$field] !== null && preg_match($pattern, $values[$field]) !== 1) {
                throw StudentException::make($field, $message);
            }
        }

        if ($values['contact_email'] !== null && (mb_strlen($values['contact_email']) > 150 || filter_var($values['contact_email'], FILTER_VALIDATE_EMAIL) === false)) {
            throw StudentException::make('contact_email', 'Format email tidak benar, mis. nama@contoh.com.');
        }

        /** @var array<string, array{class-string<BackedEnum>, string}> $choices */
        $choices = [
            'religion' => [Religion::class, 'Pilih agama dari daftar.'],
            'residence_type' => [ResidenceType::class, 'Pilih tempat tinggal dari daftar.'],
            'uniform_size' => [UniformSize::class, 'Pilih ukuran seragam dari daftar.'],
        ];

        foreach ($choices as $field => [$enum, $message]) {
            if ($values[$field] !== null && $enum::tryFrom($values[$field]) === null) {
                throw StudentException::make($field, $message);
            }
        }

        return $values;
    }
}
