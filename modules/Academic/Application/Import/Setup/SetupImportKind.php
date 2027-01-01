<?php

namespace Modules\Academic\Application\Import\Setup;

/**
 * Satu jenis impor data awal akademik (PRD-002 §26, AC-13): kelas, mata pelajaran, mapel kelas, jadwal.
 * Jenis impor hanya menerjemahkan baris file menjadi panggilan service yang sudah ada; semua aturan
 * diperiksa service itu (lewat simulasi di SetupImportRunner).
 *
 * @phpstan-type Column array{key: string, label: string, required: bool, hint: string, text: bool}
 */
interface SetupImportKind
{
    /** Kunci di alamat, mis. "kelas". */
    public function key(): string;

    /** Mis. "Impor kelas". */
    public function title(): string;

    /** Kata benda jamak untuk pesan, mis. "kelas". */
    public function noun(): string;

    /** Nama lembar data di template, mis. "Kelas". */
    public function sheetName(): string;

    /** Butuh tahun ajaran berjalan lembaga (kelas, mapel kelas, jadwal). */
    public function needsYear(): bool;

    /** Halaman asal (tautan kembali & tujuan setelah simpan). */
    public function backUrl(SetupImportContext $context): string;

    /**
     * @param  SetupImportContext|null  $context  lembaga tujuan; kolom bisa berbeda per lembaga (jadwal: metode slot)
     * @return list<Column>
     */
    public function columns(?SetupImportContext $context = null): array;

    /**
     * Catatan di lembar Petunjuk.
     *
     * @return list<string>
     */
    public function notes(SetupImportContext $context): array;

    /**
     * Daftar rujukan di lembar Petunjuk (mis. pegawai aktif, kelompok mapel): [judul kolom, baris...].
     *
     * @return list<array{title: string, header: list<string>, rows: list<list<string>>}>
     */
    public function reference(SetupImportContext $context): array;

    /**
     * @param  array<string, mixed>  $values  isian baris per kunci kolom
     */
    public function prepare(array $values, SetupImportContext $context): SetupImportPlan;
}
