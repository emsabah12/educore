<?php

namespace Modules\Core\Application\Portal;

use Closure;

/**
 * Tombol tambahan di halaman anak pada portal orang tua/wali "Anak saya" (PRD-002 §21), didaftarkan modul
 * saat boot — mis. Finance: "Tagihan" (PRD-003 FN-5). Halaman Anak saya milik Academic, tetapi Academic tidak
 * perlu tahu modul pemilik tombol (PRD-003 §7).
 *
 * Alamat tombol = "/anak-saya/{id siswa}/{suffix}". Modul pemilik halaman tujuan wajib memeriksa sendiri
 * tautan orang tua/wali (404 bila bukan anaknya). Syarat tampil opsional per anak (mis. Asrama: hanya anak yang
 * pernah tinggal di asrama, PRD-010 DM-10).
 *
 * @phpstan-type PortalLink array{key: string, label: string, suffix: string, icon: string}
 */
final class GuardianPortalLinks
{
    /** @var array<string, PortalLink> */
    private array $links = [];

    /** @var array<string, Closure(string, string): bool> */
    private array $conditions = [];

    /**
     * @param  string  $icon  nama ikon yang dikenali frontend (mis. "receipt")
     * @param  (Closure(string $tenantId, string $studentMembershipId): bool)|null  $visible  null = selalu tampil
     */
    public function register(string $key, string $label, string $suffix, string $icon, ?Closure $visible = null): self
    {
        $this->links[$key] = ['key' => $key, 'label' => $label, 'suffix' => $suffix, 'icon' => $icon];

        if ($visible !== null) {
            $this->conditions[$key] = $visible;
        } else {
            unset($this->conditions[$key]);
        }

        return $this;
    }

    /**
     * Tombol yang tampil untuk satu anak (syarat tampil dievaluasi), urut pendaftaran.
     *
     * @return list<PortalLink>
     */
    public function for(string $tenantId, string $studentMembershipId): array
    {
        return array_values(array_filter(
            $this->links,
            fn (array $link): bool => ! isset($this->conditions[$link['key']]) || ($this->conditions[$link['key']])($tenantId, $studentMembershipId),
        ));
    }

    /**
     * @return list<PortalLink> urut pendaftaran
     */
    public function all(): array
    {
        return array_values($this->links);
    }
}
