<?php

namespace Modules\Academic\Application\Import\Setup;

use Modules\Academic\Domain\Calendar\AcademicYear;
use Modules\Core\Domain\Organization\Organization;

/**
 * Konteks satu impor data awal akademik (PRD-002 §26, AC-13): satu file = satu lembaga; kelas, mapel
 * kelas, dan jadwal memakai tahun ajaran berjalan lembaga itu. `cache` dipakai jenis impor untuk
 * menyimpan data rujukan (mis. daftar pegawai) selama satu kali pemeriksaan.
 */
final class SetupImportContext
{
    /** @var array<string, mixed> */
    public array $cache = [];

    public function __construct(
        public readonly string $tenantId,
        public readonly Organization $organization,
        public readonly ?AcademicYear $year,
    ) {}

    /**
     * Tandai data yang dibuat baris file ini (dipanggil di akhir aksi simpan, jadi hanya bila berhasil),
     * supaya baris berikutnya yang sama disebut dobel, bukan "sudah ada".
     */
    public function markCreated(string $key): void
    {
        $this->cache['created'][mb_strtolower($key)] = true;
    }

    public function wasCreated(string $key): bool
    {
        return isset($this->cache['created'][mb_strtolower($key)]);
    }
}
