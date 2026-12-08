<?php

namespace Modules\Academic\Application\Calendar;

/**
 * Isian tambah/ubah agenda (PRD-002 §24.2). Diperiksa lagi oleh ManageAgenda.
 */
final class AgendaData
{
    /**
     * @param  list<string>  $organizationIds  lembaga tertentu (kosong bila $allOrganizations)
     */
    public function __construct(
        public string $title,
        public string $category,
        public string $startDate,
        public string $endDate,
        public ?string $description,
        public bool $allOrganizations,
        public ?string $calendarId,
        public array $organizationIds,
        public bool $showToGuardians,
    ) {}
}
