<?php

namespace Modules\Core\Application\Notification;

use Closure;

/**
 * Registri jenis notifikasi email (PRD-010 DM-15). Modul mendaftarkan jenisnya; halaman Pengaturan → Notifikasi email
 * menampilkan sakelar per jenis yang relevan bagi pengguna (`visible`), dan pengirim menolak jenis yang tidak terdaftar.
 *
 * @phpstan-type Kind array{key: string, label: string, description: string, group: string}
 */
final class EmailNotificationKinds
{
    public const GROUP_STAFF = 'Untuk petugas';

    public const GROUP_GUARDIAN = 'Untuk orang tua/wali';

    /** Kabar tentang pengajuan milik pengguna sendiri (mis. permintaan barang, PRD-013 §8.6). */
    public const GROUP_PERSONAL = 'Untuk saya';

    /** @var array<string, array{kind: Kind, visible: Closure(string, string): bool}> */
    private array $kinds = [];

    /**
     * @param  Closure(string $tenantId, string $membershipId): bool  $visible  tampil di pengaturan bagi pengguna ini?
     */
    public function register(string $key, string $label, string $description, string $group, Closure $visible): void
    {
        $this->kinds[$key] = [
            'kind' => ['key' => $key, 'label' => $label, 'description' => $description, 'group' => $group],
            'visible' => $visible,
        ];
    }

    public function label(string $key): string
    {
        return $this->kinds[$key]['kind']['label'] ?? $key;
    }

    public function has(string $key): bool
    {
        return isset($this->kinds[$key]);
    }

    /**
     * Jenis yang relevan bagi keanggotaan ini, urut kelompok lalu urutan daftar.
     *
     * @return list<Kind>
     */
    public function for(string $tenantId, string $membershipId): array
    {
        $result = [];

        foreach ([self::GROUP_STAFF, self::GROUP_PERSONAL, self::GROUP_GUARDIAN] as $group) {
            foreach ($this->kinds as $entry) {
                if ($entry['kind']['group'] === $group && ($entry['visible'])($tenantId, $membershipId)) {
                    $result[] = $entry['kind'];
                }
            }
        }

        return $result;
    }
}
