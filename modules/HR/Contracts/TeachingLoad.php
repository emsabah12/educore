<?php

namespace Modules\HR\Contracts;

/**
 * Beban mengajar untuk honor JP (PRD-001 §16.2, HR-5b). Didefinisikan HR, diisi modul Academic dari
 * jadwal pelajaran & presensi mengajar (HR tidak bergantung pada Academic). Tanpa Academic dipakai
 * implementasi kosong: tidak ada yang mengajar.
 *
 * Hasil per pertemuan: durasi (menit) dan jumlah JP bila jadwalnya diisi lewat slot jam pelajaran (PRD-002 §27.3),
 * dikelompokkan per pegawai → lembaga kelas. jp null = HR menghitungnya dari durasi dengan "menit per JP" lembaga itu.
 *
 * @phpstan-type Session array{minutes: int, jp: int|null}
 *
 * $followPeriod (PRD-002 §27.2, OD-AC-45): saat ada periode jadwal khusus, mis. Ramadan, false = durasi menurut
 * jadwal reguler ("Tetap"), true = durasi menurut jadwal khusus ("Ikut jadwal khusus"). Di luar periode sama.
 */
interface TeachingLoad
{
    /**
     * Jam mati: jadwal mingguan yang berlaku pada $date (kelas aktif, tahun ajaran memuat tanggal itu),
     * satu durasi per baris jadwal yang diampu pegawai.
     *
     * @param  list<string>  $employeeIds
     * @return array<string, array<string, list<Session>>> pegawai → lembaga → baris jadwal
     */
    public function weekly(string $tenantId, array $employeeIds, string $date, bool $followPeriod = false): array;

    /**
     * Jam hidup: pertemuan yang terlaksana pada $start..$end — tercatat Mengajar sebagai pengampu, atau
     * Digantikan dengan pegawai itu sebagai pengganti. Pertemuan belum dicatat tidak dihitung.
     *
     * @param  list<string>  $employeeIds
     * @return array<string, array<string, list<Session>>> pegawai → lembaga → pertemuan
     */
    public function taught(string $tenantId, array $employeeIds, string $start, string $end, bool $followPeriod = false): array;
}
