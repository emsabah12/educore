<?php

namespace Modules\Core\Application\Profile;

use Closure;

/**
 * Bagian tambahan dari modul lain di halaman profil orang (PRD-010 DM-8): detail siswa & detail pegawai (`staff`) dan
 * detail anak di portal orang tua (`guardian`). Halaman-halaman itu milik Academic/HR, yang tidak boleh mengenal modul
 * pemilik bagian (ADR-001) — pola sama dengan DashboardCards dan GuardianPortalLinks.
 *
 * Penyedia memeriksa sendiri hak akses untuk `staff` (null = tidak tampil). Untuk `guardian`, pemanggil (portal) sudah
 * memastikan orang itu anak dari pengguna; penyedia hanya mengembalikan data yang pantas untuk orang tua.
 *
 * @phpstan-type ProfileBadge array{label: string, tone: 'default'|'warning'}
 * @phpstan-type ProfileItem array{title: string, subtitle: string|null, badges: list<ProfileBadge>, rows: list<array{label: string, value: string}>, href: string|null}
 * @phpstan-type ProfileSection array{key: string, title: string, items: list<ProfileItem>, empty: string|null, link: array{label: string, href: string}|null}
 */
final class ProfileSections
{
    public const VIEWER_STAFF = 'staff';

    public const VIEWER_GUARDIAN = 'guardian';

    /** @var array<string, Closure(string, string, string): (ProfileSection|null)> */
    private array $providers = [];

    /**
     * @param  Closure(string $tenantId, string $membershipId, string $viewer): (ProfileSection|null)  $provider
     */
    public function register(string $key, Closure $provider): self
    {
        $this->providers[$key] = $provider;

        return $this;
    }

    /**
     * @return list<ProfileSection> urut pendaftaran
     */
    public function for(string $tenantId, string $membershipId, string $viewer): array
    {
        $sections = [];

        foreach ($this->providers as $provider) {
            $section = $provider($tenantId, $membershipId, $viewer);

            if ($section !== null) {
                $sections[] = $section;
            }
        }

        return $sections;
    }
}
