<?php

namespace Modules\Partner\Contracts;

/**
 * Kontrak publik komplain dari orang tua/wali (PRD-015 §8a). Halamannya ada di modul usaha, karena hanya modul itu yang
 * tahu mitra mana yang melayani seorang santri. Pemanggil WAJIB sudah memeriksa bahwa santri itu anak pelapor dan
 * dilayani mitra tersebut.
 *
 * @phpstan-type GuardianComplaint array{id: string, partner: string, body: string, status: string, status_label: string, created_on: string, response: string|null, reject_reason: string|null}
 */
interface GuardianComplaints
{
    /**
     * @throws ComplaintRejected isian tidak sah atau mitranya sudah tidak aktif di lembaga itu
     */
    public function submit(string $tenantId, string $reporterId, string $partnerId, string $organizationId, string $kind, string $studentMembershipId, string $body): void;

    /**
     * Komplain yang dikirim pelapor ini untuk santri itu, terbaru dulu.
     *
     * @return list<GuardianComplaint>
     */
    public function of(string $tenantId, string $reporterId, string $kind, string $studentMembershipId): array;
}
