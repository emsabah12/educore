<?php

namespace Modules\HR\Contracts;

/**
 * Aturan honor mengajar yang dibutuhkan modul lain (PRD-001 §16.2). Hanya menit per JP; tarif tidak dibuka.
 * Dipakai Academic untuk pratinjau JP sebelum/sesudah Cocokkan jadwal lama (PRD-002 §27.3, AC-14b-2).
 */
interface TeachingPayRules
{
    /** Menit per JP yang berlaku di lembaga itu, untuk jadwal tanpa JP tersimpan. */
    public function minutesPerJp(string $tenantId, string $organizationId): int;
}
