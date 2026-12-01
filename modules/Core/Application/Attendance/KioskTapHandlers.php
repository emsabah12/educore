<?php

namespace Modules\Core\Application\Attendance;

use Closure;

/**
 * Penangan tap kartu di kios (PRD-009). Core mengenali kartu → keanggotaan; modul (HR pegawai, Akademik siswa,
 * Asrama santri) mendaftarkan penangan saat boot. Penangan mengembalikan null bila orang itu bukan urusannya di kios
 * tersebut (mis. bukan pegawai), atau hasil tap bila ia yang menangani. Dipanggil berurutan sesuai pendaftaran;
 * hasil pertama yang bukan null dipakai. Core tetap tidak mengenal modul-modul itu (ADR-001).
 *
 * @phpstan-import-type Kiosk from AttendanceKiosks
 * @phpstan-import-type TapResult from AttendanceKiosks
 */
final class KioskTapHandlers
{
    /** @var array<string, Closure(Kiosk, string, string): (TapResult|null)> */
    private array $handlers = [];

    /**
     * @param  Closure(Kiosk, string, string): (TapResult|null)  $handler  (kios, id keanggotaan, nama orang)
     */
    public function register(string $key, Closure $handler): self
    {
        $this->handlers[$key] = $handler;

        return $this;
    }

    /**
     * @param  Kiosk  $kiosk
     * @return TapResult|null
     */
    public function handle(array $kiosk, string $membershipId, string $name): ?array
    {
        foreach ($this->handlers as $handler) {
            $result = $handler($kiosk, $membershipId, $name);

            if ($result !== null) {
                return $result;
            }
        }

        return null;
    }
}
