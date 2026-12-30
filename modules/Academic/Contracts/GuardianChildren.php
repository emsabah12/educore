<?php

namespace Modules\Academic\Contracts;

/**
 * Kontrak publik Academic untuk modul lain (mis. Finance portal orang tua, PRD-003 FN-5): anak yang tertaut ke
 * orang tua/wali yang login (ac_student_guardians, PRD-002 §21) beserta pendaftarannya. Tanpa data pribadi.
 *
 * @phpstan-type ChildEnrollment array{enrollment_id: string, organization_id: string, organization: string, student_number: string|null, active: bool}
 */
interface GuardianChildren
{
    /**
     * Anak (siswa) orang tua/wali ini beserta SEMUA pendaftarannya (terbuka maupun sudah ditutup), urut:
     * yang masih berjalan dulu, lalu nama lembaga. Null bila siswa ini bukan anaknya (→ 404 di pemanggil).
     *
     * `membership_id` = keanggotaan siswa itu (mis. untuk riwayat kunjungan asrama, PRD-010 DM-10).
     *
     * @return array{id: string, membership_id: string, name: string, enrollments: list<ChildEnrollment>}|null
     */
    public function child(string $tenantId, string $guardianMembershipId, string $studentId): ?array;

    /**
     * Orang tua/wali tercatat seorang siswa, dari keanggotaan siswa itu (mis. penerima notifikasi email asrama,
     * PRD-010 DM-15). `student_id` dipakai untuk tautan portal; null bila keanggotaan ini bukan siswa.
     *
     * @return array{student_id: string|null, guardian_membership_ids: list<string>}
     */
    public function guardiansOfMember(string $tenantId, string $studentMembershipId): array;

    /**
     * Orang tua/wali tercatat per pendaftaran, sekaligus banyak (mis. notifikasi tagihan satu lembaga, PRD-016 NT-2).
     * Pendaftaran yang tidak dikenal atau siswanya tanpa orang tua/wali tidak muncul.
     *
     * @param  list<string>  $enrollmentIds
     * @return array<string, array{student_id: string, name: string, organization: string, guardian_membership_ids: list<string>}> id pendaftaran → data
     */
    public function guardiansOfEnrollments(string $tenantId, array $enrollmentIds): array;

    /**
     * Apakah keanggotaan ini orang tua/wali tercatat dari setidaknya satu siswa.
     */
    public function isGuardian(string $tenantId, string $membershipId): bool;
}
