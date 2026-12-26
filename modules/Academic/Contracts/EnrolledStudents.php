<?php

namespace Modules\Academic\Contracts;

/**
 * Kontrak publik Academic untuk modul lain (mis. Finance, PRD-003 §7): siswa berdasarkan PENDAFTARAN
 * di sebuah lembaga (PRD-002 §4). Tagihan & potongan melekat pada pendaftaran, bukan pada siswa.
 *
 * Hanya data dasar (tanpa data pribadi): nama, NISN, nomor induk, kelas berjalan.
 *
 * @phpstan-type EnrolledStudent array{enrollment_id: string, student_id: string, organization_id: string, name: string, nisn: string|null, student_number: string|null, class: string|null, active: bool}
 * @phpstan-type BillableEnrollment array{enrollment_id: string, membership_id: string, name: string, start_date: string, end_date: string|null, class_id: string|null, class: string|null, grade: int|null}
 * @phpstan-type SchoolClassOption array{id: string, name: string, grade: int}
 * @phpstan-type GuardianWithChildren array{guardian_membership_id: string, relation: string, children: list<EnrolledStudent>}
 */
interface EnrolledStudents
{
    /**
     * Pendaftaran TERBUKA di lembaga (atau juga yang sudah ditutup bila $includeClosed) yang cocok dengan
     * sebagian nama, atau awal NISN / nomor induk. Urut nama, paling banyak $limit.
     *
     * @return list<EnrolledStudent>
     */
    public function search(string $tenantId, string $organizationId, string $query, int $limit, bool $includeClosed = false): array;

    /**
     * Cari siswa di lembaga berdasarkan NISN atau nomor induk yang **persis sama** (impor pembayaran, PRD-003 §22.1).
     * Termasuk pendaftaran yang sudah ditutup. Untuk tiap nilai: bila ada siswa dengan NISN itu, hasilnya siswa ber-NISN
     * itu saja (NISN didahulukan); bila tidak, siswa dengan nomor induk itu. Satu siswa diwakili satu pendaftaran
     * (yang masih terbuka, kalau tidak yang terbaru). Lebih dari satu hasil = nilai itu ganda di lembaga.
     *
     * @param  list<string>  $identifiers
     * @return array<string, list<EnrolledStudent>> nilai (sudah dipangkas) → siswa yang cocok; nilai tanpa hasil tidak muncul
     */
    public function findByIdentifiers(string $tenantId, string $organizationId, array $identifiers): array;

    /**
     * Data pendaftaran (terbuka maupun sudah ditutup) milik yayasan ini; id lain diabaikan.
     *
     * @param  list<string>  $enrollmentIds
     * @return array<string, EnrolledStudent> id pendaftaran → data
     */
    public function describe(string $tenantId, array $enrollmentIds): array;

    /**
     * Orang tua/wali tercatat yang namanya — dirapikan: huruf besar, spasi tunggal — sama persis dengan salah satu nama
     * yang diberikan, beserta anaknya yang punya pendaftaran di lembaga ini (satu baris per anak: pendaftaran terbuka
     * didahulukan, kalau tidak yang terbaru). Orang tua/wali tanpa anak di lembaga ini tidak muncul. Dipakai saran
     * pencocokan transfer bank (PRD-003 §22.2, FN-8b-2).
     *
     * @param  list<string>  $names  sudah dirapikan
     * @return array<string, list<GuardianWithChildren>> nama → orang tua/wali bernama itu; nama tanpa hasil tidak muncul
     */
    public function guardiansNamed(string $tenantId, string $organizationId, array $names): array;

    /**
     * Pendaftaran di lembaga yang aktif pada sebagian rentang [$from, $to] (tanggal Y-m-d, inklusif),
     * beserta kelas & tingkatnya di tahun ajaran $academicYearId (keanggotaan kelas terbaru di tahun itu;
     * null bila belum masuk kelas). Dipakai Finance untuk membuat tagihan (PRD-003 §4). Urut nama.
     *
     * @return list<BillableEnrollment>
     */
    public function activeBetween(string $tenantId, string $organizationId, string $academicYearId, string $from, string $to): array;

    /**
     * Sekolah formal (lembaga berkategori FORMAL) per keanggotaan siswa beserta tanggal masuknya, untuk angkatan &
     * tarif angkatan per sekolah (PRD-003 §25.3 OD-FN-27, §26 OD-FN-28): pendaftaran formal yang masih berjalan
     * dengan tanggal masuk paling akhir; bila tidak ada yang berjalan, pendaftaran formal yang terakhir ditutup.
     * Keanggotaan tanpa sekolah formal tidak muncul.
     *
     * @param  list<string>  $membershipIds
     * @return array<string, array{organization_id: string, start_date: string}> id keanggotaan → sekolah & tanggal masuk (Y-m-d)
     */
    public function formalSchools(string $tenantId, array $membershipIds): array;

    /**
     * Keanggotaan & tanggal masuk pendaftaran (angkatan tarif, PRD-003 §25.3). Id yang tidak dikenal tidak muncul.
     *
     * @param  list<string>  $enrollmentIds
     * @return array<string, array{membership_id: string, start_date: string}> id pendaftaran → data
     */
    public function enrollmentEntries(string $tenantId, array $enrollmentIds): array;

    /**
     * Sekolah (lembaga mana pun dalam yayasan, formal maupun nonformal) tempat keanggotaan siswa terdaftar pada
     * tanggal $date — masuk ≤ $date dan belum keluar ($date ≤ tanggal keluar) — beserta kelasnya: keanggotaan kelas
     * yang berlaku pada tanggal itu; bila belum ada, kelas terbaru di tahun ajaran yang memuat tanggal itu. Dipakai
     * Finance untuk merekam lingkup tagihan (PRD-003 §25.4, FN-10b). Keanggotaan tanpa sekolah tidak muncul.
     *
     * @param  list<string>  $membershipIds
     * @return array<string, list<array{organization_id: string, class_id: string|null, class: string|null}>> id keanggotaan → sekolah
     */
    public function schoolsOn(string $tenantId, array $membershipIds, string $date): array;

    /**
     * Semua pendaftaran (terbuka maupun ditutup) milik keanggotaan siswa ini di yayasan. Dipakai Finance untuk
     * mencari tagihan seorang santri dari kejadian modul lain (mis. keluar asrama, PRD-003 §20).
     *
     * @return list<string>
     */
    public function enrollmentIdsOfMember(string $tenantId, string $membershipId): array;

    /**
     * Kelas aktif lembaga di tahun ajaran itu, urut tingkat lalu nama.
     *
     * @return list<SchoolClassOption>
     */
    public function classes(string $tenantId, string $organizationId, string $academicYearId): array;
}
