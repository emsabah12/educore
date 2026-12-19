<?php

namespace Modules\Finance\Application\Import\Mutation;

/**
 * Status kerja satu baris mutasi selama diperiksa `MutationImporter` (PRD-003 §22.2). Kelas, bukan array shape, supaya
 * Larastan tetap tahu semua isiannya ada walau diubah bertahap (pelajaran FN-8a fix1).
 */
final class MutationRowState
{
    /** @var list<string> */
    public array $messages = [];

    /** Sumber kecocokan siswa: PEMETAAN / NAMA / SARAN / PILIHAN. */
    public ?string $match = null;

    public ?string $enrollmentId = null;

    /** Baris punya pilihan bendahara yang berlaku. */
    public bool $decided = false;

    /** Keterangan saran (FN-8b-2), mis. "Ayah"; diisi hanya bila kecocokan berasal dari nama orang tua/wali. */
    public ?string $suggestion = null;

    public function __construct(
        public string $status,
    ) {}

    /**
     * Siswa diketahui → siap diperiksa & dialokasikan.
     */
    public function matched(string $match, string $enrollmentId): void
    {
        $this->status = MutationImporter::STATUS_READY;
        $this->match = $match;
        $this->enrollmentId = $enrollmentId;
    }

    /**
     * Ganti status dan pesannya (siswa dilepas).
     *
     * @param  list<string>  $messages
     */
    public function mark(string $status, array $messages): void
    {
        $this->status = $status;
        $this->messages = $messages;
        $this->match = null;
        $this->enrollmentId = null;
        $this->suggestion = null;
    }
}
