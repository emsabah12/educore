<?php

namespace Modules\Partner\Contracts;

/**
 * Kontrak yang DIISI modul usaha (PRD-015 §8a): santri mana yang dilayani sebuah mitra. Dipakai untuk memilih santri
 * terkait saat pengurus mencatat komplain.
 */
interface PartnerCustomers
{
    /**
     * Cari santri yang sedang atau baru saja dilayani mitra ini di lembaga itu.
     *
     * @return list<array{membership_id: string, name: string, student_number: string|null, class: string|null}>
     */
    public function search(string $tenantId, string $organizationId, string $partnerId, string $query, int $limit): array;

    public function serves(string $tenantId, string $organizationId, string $partnerId, string $studentMembershipId): bool;

    /**
     * Halaman orang tua/wali untuk melihat komplain tentang santri ini, dipakai tautan notifikasi (PRD-016 NT-3).
     */
    public function guardianComplaintPath(string $tenantId, string $studentMembershipId): ?string;
}
