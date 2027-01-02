<?php

namespace Modules\Academic\Contracts;

/**
 * Catatan kesehatan santri untuk keadaan darurat di asrama (PRD-002 §29.3, OWNER 2027-01-02): hanya alergi & riwayat
 * penyakit. Pemanggil wajib memastikan penggunanya pengurus asrama atau wali kamar santri itu.
 */
interface StudentHealthNotes
{
    /**
     * @param  list<string>  $membershipIds
     * @return array<string, array{allergies: string|null, medical_history: string|null}> hanya yang ada catatannya
     */
    public function among(string $tenantId, array $membershipIds): array;
}
