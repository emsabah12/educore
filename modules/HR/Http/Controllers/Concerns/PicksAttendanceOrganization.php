<?php

namespace Modules\HR\Http\Controllers\Concerns;

use Modules\Core\Domain\Organization\Organization;
use Modules\Core\Domain\Organization\OrganizationStatus;
use Modules\HR\Application\Authorization\HrAccess;

/**
 * Pilihan lembaga untuk halaman presensi pegawai petugas (lembar, rekap, kartu): lembaga aktif dalam cakupan
 * `hr.attendance.manage`. Tanpa izin di mana pun → 403; lembaga di luar cakupan → 404.
 * Pemakai wajib punya properti `$authorization` (AuthorizationService).
 *
 * @phpstan-type OrganizationOption array{value: string, label: string}
 */
trait PicksAttendanceOrganization
{
    /**
     * Pemegang izin tingkat Yayasan (Admin SDM / Admin Yayasan di lembaga kerja Seluruh Yayasan):
     * bebas memilih tanggal (tidak di masa depan).
     */
    private function tenantWide(): bool
    {
        return $this->authorization->inspectTarget(HrAccess::ATTENDANCE_MANAGE, null, null)->allowed();
    }

    /**
     * Lembaga yang boleh dikelola, dan lembaga terpilih (kosong = yang pertama).
     *
     * @return array{0: list<OrganizationOption>, 1: OrganizationOption}
     */
    private function organization(string $requested): array
    {
        $ids = $this->authorization->visibleNodeIds(HrAccess::ATTENDANCE_MANAGE);

        if ($ids === []) {
            abort(403);
        }

        $options = [];

        $organizations = Organization::query()
            ->whereIn('id', $ids)
            ->where('status', OrganizationStatus::Active->value)
            ->orderBy('name')
            ->get();

        foreach ($organizations as $organization) {
            $options[] = ['value' => $organization->id, 'label' => "{$organization->name} ({$organization->code})"];
        }

        if ($options === []) {
            abort(403);
        }

        if ($requested === '') {
            return [$options, $options[0]];
        }

        foreach ($options as $option) {
            if ($option['value'] === $requested) {
                return [$options, $option];
            }
        }

        abort(404);
    }
}
