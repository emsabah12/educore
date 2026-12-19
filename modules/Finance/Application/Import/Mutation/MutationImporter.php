<?php

namespace Modules\Finance\Application\Import\Mutation;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Finance\Application\Import\PaymentImporter;
use Modules\Finance\Application\Import\PaymentImportLine;
use Modules\Finance\Domain\Payment\PaymentMethod;
use Modules\Finance\Domain\Payment\PaymentStatus;

/**
 * Impor pembayaran dari file mutasi Bank BJB / buku besar Sitrendi (PRD-003 §22.2, FN-8b-1).
 *
 * Tiap baris uang masuk dicocokkan ke siswa lembaga ini lewat: (1) pilihan bendahara di pratinjau, (2) pemetaan yang
 * pernah disimpan, (3) untuk Sitrendi, nama santri yang sama persis dengan tepat satu siswa lembaga ini (yang sudah keluar
 * diberi peringatan), (4) untuk BJB, saran dari nama orang tua/wali tercatat (FN-8b-2; selalu Peringatan, wajib
 * dikonfirmasi). Sisanya PERLU_DIPILIH.
 * Baris yang siswanya diketahui lalu diperiksa & dialokasikan dengan aturan yang sama dengan impor template
 * (`PaymentImporter::evaluate`) dan disimpan lewat jalur Kasir (`PaymentImporter::persist`). Simpan semua atau tidak sama
 * sekali; pratinjau tidak menulis apa pun.
 *
 * @phpstan-import-type Plan from PaymentImporter
 *
 * @phpstan-type Decision array{action: 'SISWA'|'BUKAN'|'LEWATI', enrollment_id?: string, remember?: string|null}
 * @phpstan-type MutationResultRow array{key: string, line: int, date: string|null, amount: int, reference: string, description: string, payer: string|null, student_name: string|null, virtual_account: string|null, account: string|null, status: string, match: string|null, student: string|null, class: string|null, enrollment_id: string|null, allocations: list<string>, messages: list<string>, remember_options: array<string, string>, remember: string|null, decided: bool}
 * @phpstan-type MutationResult array{source: string, source_label: string, account: string|null, period: string|null, fee_type: string|null, rows: list<MutationResultRow>, counts: array<string, int>, total: int, skipped_count: int, skipped_amount: int}
 * @phpstan-type AliasToSave array{key_type: string, key_value: string, enrollment_id: string}
 */
final class MutationImporter
{
    public const ACTION_STUDENT = 'SISWA';

    public const ACTION_NOT_STUDENT = 'BUKAN';

    public const ACTION_SKIP = 'LEWATI';

    public const STATUS_READY = 'SIAP';

    public const STATUS_WARNING = 'PERINGATAN';

    public const STATUS_ERROR = 'SALAH';

    public const STATUS_CHOOSE = 'PERLU_DIPILIH';

    public const STATUS_NOT_STUDENT = 'BUKAN';

    public const STATUS_SKIPPED = 'LEWATI';

    public const STATUS_ALREADY = 'SUDAH';

    public const STATUS_OTHER = 'LAIN';

    public const MATCH_ALIAS = 'PEMETAAN';

    public const MATCH_NAME = 'NAMA';

    public const MATCH_CHOICE = 'PILIHAN';

    /** BJB: nama pengirim sama dengan tepat satu orang tua/wali tercatat yang punya tepat satu anak di lembaga ini. */
    public const MATCH_SUGGESTION = 'SARAN';

    private const RELATION_LABELS = ['AYAH' => 'Ayah', 'IBU' => 'Ibu', 'WALI' => 'Wali'];

    /** Kode jenis biaya bawaan untuk Sitrendi (Rekening SPP, OD-FN-13). */
    public const DEFAULT_FEE_TYPE = 'SPP';

    private const STATUSES = [self::STATUS_READY, self::STATUS_WARNING, self::STATUS_ERROR, self::STATUS_CHOOSE, self::STATUS_NOT_STUDENT, self::STATUS_SKIPPED, self::STATUS_ALREADY, self::STATUS_OTHER];

    public function __construct(
        private readonly PaymentImporter $importer,
        private readonly PaymentSourceAliases $aliases,
        private readonly EnrolledStudents $students,
    ) {}

    /**
     * @param  array<string, Decision>  $decisions  kunci baris → pilihan bendahara
     * @return MutationResult
     */
    public function preview(string $tenantId, string $organizationId, MutationFile $file, string $feeTypeCode, array $decisions): array
    {
        return $this->check($tenantId, $organizationId, $file, $feeTypeCode, $decisions)['result'];
    }

    /**
     * @param  array<string, Decision>  $decisions
     * @return array{result: MutationResult, import_id: string|null, failure: string|null}
     */
    public function save(string $tenantId, string $organizationId, MutationFile $file, string $feeTypeCode, array $decisions, string $fileName, ?string $membershipId, bool $confirmWarnings): array
    {
        $checked = $this->check($tenantId, $organizationId, $file, $feeTypeCode, $decisions);
        $result = $checked['result'];
        $counts = $result['counts'];

        if ($checked['fee_type_missing']) {
            return ['result' => $result, 'import_id' => null, 'failure' => "Jenis biaya {$feeTypeCode} tidak ditemukan. Unggah ulang file dan pilih jenis biaya tujuan."];
        }

        if ($counts[self::STATUS_CHOOSE] > 0) {
            return ['result' => $result, 'import_id' => null, 'failure' => "Masih ada {$counts[self::STATUS_CHOOSE]} baris yang perlu dipilih siswanya (atau tandai Bukan pembayaran siswa / Lewati)."];
        }

        if ($counts[self::STATUS_ERROR] > 0) {
            return ['result' => $result, 'import_id' => null, 'failure' => "Ada {$counts[self::STATUS_ERROR]} baris salah. Perbaiki pilihannya atau ubah menjadi Lewati, lalu simpan lagi."];
        }

        if ($checked['plans'] === []) {
            return ['result' => $result, 'import_id' => null, 'failure' => 'Tidak ada pembayaran siswa yang siap disimpan dari file ini.'];
        }

        if ($counts[self::STATUS_WARNING] > 0 && ! $confirmWarnings) {
            return ['result' => $result, 'import_id' => null, 'failure' => "Ada {$counts[self::STATUS_WARNING]} baris berperingatan. Periksa lalu centang konfirmasi sebelum menyimpan."];
        }

        $remember = $checked['aliases'];
        $saved = $this->importer->persist(
            $tenantId,
            $organizationId,
            $file->source,
            $checked['plans'],
            count($file->rows),
            $result['total'],
            $fileName,
            $membershipId,
            function () use ($tenantId, $organizationId, $file, $remember, $membershipId): void {
                $this->aliases->remember($tenantId, $organizationId, $file->source, $remember, $membershipId);
            },
        );

        return ['result' => $result, 'import_id' => $saved['import_id'], 'failure' => $saved['failure']];
    }

    /**
     * Bersihkan pilihan dari request/session: hanya bentuk yang dikenal, id pendaftaran berupa UUID, jenis "ingat"
     * yang dikenal. Kunci baris dibatasi panjangnya.
     *
     * @return array<string, Decision>
     */
    public static function sanitizeDecisions(mixed $raw): array
    {
        $clean = [];

        if (! is_array($raw)) {
            return $clean;
        }

        foreach ($raw as $key => $decision) {
            if (! is_string($key) || $key === '' || mb_strlen($key) > 80 || ! is_array($decision)) {
                continue;
            }

            $action = $decision['action'] ?? null;

            if ($action === self::ACTION_NOT_STUDENT || $action === self::ACTION_SKIP) {
                $clean[$key] = ['action' => $action];
            } elseif ($action === self::ACTION_STUDENT && is_string($decision['enrollment_id'] ?? null) && Str::isUuid($decision['enrollment_id'])) {
                $remember = $decision['remember'] ?? null;
                $clean[$key] = [
                    'action' => self::ACTION_STUDENT,
                    'enrollment_id' => $decision['enrollment_id'],
                    'remember' => is_string($remember) && isset(PaymentSourceAliases::LABELS[$remember]) ? $remember : null,
                ];
            }
        }

        return $clean;
    }

    /**
     * @param  array<string, Decision>  $decisions
     * @return array{result: MutationResult, plans: list<Plan>, aliases: list<AliasToSave>, fee_type_missing: bool}
     */
    private function check(string $tenantId, string $organizationId, MutationFile $file, string $feeTypeCode, array $decisions): array
    {
        $feeType = $this->importer->feeTypes($tenantId)[mb_strtoupper($feeTypeCode)] ?? null;
        $rows = $file->rows;

        // Status awal tiap baris (kunci baris → data kerja).
        /** @var array<string, MutationRowState> $state */
        $state = [];

        foreach ($rows as $row) {
            $state[$row->key] = new MutationRowState(self::STATUS_CHOOSE);
        }

        // 1. Nomor referensi yang sudah dicatat sebagai pembayaran sah di yayasan ini → sudah diimpor.
        $taken = $this->takenReferences($tenantId, array_map(fn (MutationRow $row): string => $row->reference, $rows));

        foreach ($rows as $row) {
            if (isset($taken[$row->reference])) {
                $state[$row->key]->mark(self::STATUS_ALREADY, [$taken[$row->reference] === $organizationId
                    ? 'Nomor referensi ini sudah pernah dicatat (sudah diimpor atau dicatat lewat Kasir).'
                    : 'Nomor referensi ini sudah dicatat di lembaga lain.']);
            }
        }

        // 2. Pilihan bendahara (paling diutamakan).
        $chosenIds = [];

        foreach ($rows as $row) {
            $decision = $decisions[$row->key] ?? null;

            if ($decision !== null && $state[$row->key]->status !== self::STATUS_ALREADY && $decision['action'] === self::ACTION_STUDENT) {
                $chosenIds[] = $decision['enrollment_id'] ?? '';
            }
        }

        $chosen = $this->students->describe($tenantId, array_values(array_unique(array_filter($chosenIds))));

        foreach ($rows as $row) {
            $decision = $decisions[$row->key] ?? null;

            if ($decision === null || $state[$row->key]->status === self::STATUS_ALREADY) {
                continue;
            }

            $state[$row->key]->decided = true;

            if ($decision['action'] === self::ACTION_NOT_STUDENT) {
                $state[$row->key]->mark(self::STATUS_NOT_STUDENT, ['Ditandai bukan pembayaran siswa.']);
            } elseif ($decision['action'] === self::ACTION_SKIP) {
                $state[$row->key]->mark(self::STATUS_SKIPPED, ['Dilewati; tidak disimpan.']);
            } else {
                $student = $chosen[$decision['enrollment_id'] ?? ''] ?? null;

                if ($student === null || $student['organization_id'] !== $organizationId) {
                    $state[$row->key]->decided = false;
                    $state[$row->key]->messages[] = 'Siswa yang dipilih tidak ditemukan di lembaga ini. Pilih ulang.';

                    continue;
                }

                $state[$row->key]->matched(self::MATCH_CHOICE, $student['enrollment_id']);
            }
        }

        // 3. Baris yang otomatis bukan pembayaran siswa (setor tunai, RTGS, bunga, transfer tanpa nomor rekening tujuan).
        foreach ($rows as $row) {
            if ($row->nonStudent !== null && $state[$row->key]->status === self::STATUS_CHOOSE && ! $state[$row->key]->decided) {
                $state[$row->key]->mark(self::STATUS_NOT_STUDENT, ["Otomatis dianggap bukan pembayaran siswa: {$row->nonStudent}."]);
            }
        }

        // 4. Pemetaan tersimpan.
        $values = [];

        foreach ($rows as $row) {
            if ($state[$row->key]->status === self::STATUS_CHOOSE) {
                foreach (PaymentSourceAliases::keysOf($file->source, $row) as $value) {
                    $values[] = $value;
                }
            }
        }

        $found = $this->aliases->find($tenantId, $file->source, $values);

        foreach ($rows as $row) {
            if ($state[$row->key]->status !== self::STATUS_CHOOSE) {
                continue;
            }

            foreach (PaymentSourceAliases::keysOf($file->source, $row) as $type => $value) {
                $alias = $found[$type.'|'.$value] ?? null;

                if ($alias === null) {
                    continue;
                }

                if ($alias['organization_id'] !== $organizationId) {
                    $state[$row->key]->mark(self::STATUS_OTHER, ['Pemetaan '.mb_strtolower(PaymentSourceAliases::LABELS[$type] ?? $type).' menunjuk ke siswa lembaga lain; impor baris ini dari lembaga tersebut.']);
                } else {
                    $state[$row->key]->matched(self::MATCH_ALIAS, $alias['enrollment_id']);
                }

                break;
            }
        }

        // 5. Sitrendi: nama santri sama persis dengan tepat satu siswa aktif di lembaga ini.
        if ($file->source === MutationFile::SOURCE_SITRENDI) {
            /** @var array<string, list<string>> $byName nama → id pendaftaran */
            $byName = [];

            foreach ($rows as $row) {
                if ($state[$row->key]->status !== self::STATUS_CHOOSE || $row->studentName === null || $state[$row->key]->decided) {
                    continue;
                }

                if (! isset($byName[$row->studentName])) {
                    // Termasuk siswa yang sudah keluar (diberi peringatan). Satu siswa = satu pendaftaran: hasil pencarian
                    // mendahulukan pendaftaran yang masih terbuka, jadi pendaftaran lama siswa yang sama dilewati.
                    $perStudent = [];

                    foreach ($this->students->search($tenantId, $organizationId, $row->studentName, 50, includeClosed: true) as $candidate) {
                        if (MutationFileReader::normalizeName($candidate['name']) === $row->studentName && ! isset($perStudent[$candidate['student_id']])) {
                            $perStudent[$candidate['student_id']] = $candidate['enrollment_id'];
                        }
                    }

                    $byName[$row->studentName] = array_values($perStudent);
                }

                $matches = $byName[$row->studentName];

                if (count($matches) === 1) {
                    $state[$row->key]->matched(self::MATCH_NAME, $matches[0]);
                } elseif (count($matches) > 1) {
                    $state[$row->key]->messages = ['Ada '.count($matches).' siswa bernama sama di lembaga ini. Pilih siswanya.'];
                }
            }
        }

        // 5b. BJB (FN-8b-2): saran dari nama orang tua/wali tercatat. Hanya bila tepat satu orang tua/wali bernama itu
        // dan ia punya tepat satu anak di lembaga ini (yang masih aktif didahulukan); selalu wajib dikonfirmasi.
        if ($file->source === MutationFile::SOURCE_BJB) {
            $payers = [];

            foreach ($rows as $row) {
                if ($state[$row->key]->status === self::STATUS_CHOOSE && ! $state[$row->key]->decided && $row->payer !== null) {
                    $payers[] = $row->payer;
                }
            }

            $guardians = $this->students->guardiansNamed($tenantId, $organizationId, array_values(array_unique($payers)));

            foreach ($rows as $row) {
                if ($state[$row->key]->status !== self::STATUS_CHOOSE || $state[$row->key]->decided || $row->payer === null) {
                    continue;
                }

                $named = $guardians[$row->payer] ?? [];

                if (count($named) > 1) {
                    $state[$row->key]->messages = ['Ada '.count($named).' orang tua/wali tercatat bernama sama dengan pengirim. Pilih siswanya.'];

                    continue;
                }

                if ($named === []) {
                    continue;
                }

                $children = $named[0]['children'];
                $active = array_values(array_filter($children, fn (array $child): bool => $child['active']));
                $candidates = $active !== [] ? $active : $children;

                if (count($candidates) === 1) {
                    $state[$row->key]->matched(self::MATCH_SUGGESTION, $candidates[0]['enrollment_id']);
                    $state[$row->key]->suggestion = self::RELATION_LABELS[$named[0]['relation']] ?? 'Orang tua/wali';
                } else {
                    $state[$row->key]->messages = ['Pengirim cocok dengan orang tua/wali tercatat yang punya '.count($candidates).' anak di lembaga ini. Pilih siswanya.'];
                }
            }
        }

        foreach ($rows as $row) {
            if ($state[$row->key]->status === self::STATUS_CHOOSE && $state[$row->key]->messages === []) {
                $state[$row->key]->messages = ['Siswa belum dikenali. Pilih siswanya, atau tandai Bukan pembayaran siswa / Lewati.'];
            }
        }

        // 6. Baris dengan siswa → periksa & alokasikan seperti impor template.
        $enrollmentIds = [];

        foreach ($state as $item) {
            if ($item->enrollmentId !== null) {
                $enrollmentIds[$item->enrollmentId] = true;
            }
        }

        $described = $this->students->describe($tenantId, array_map('strval', array_keys($enrollmentIds)));
        /** @var array<int, PaymentImportLine> $lines nomor baris → baris kerja */
        $lines = [];

        foreach ($rows as $row) {
            $item = $state[$row->key];

            if ($item->enrollmentId === null || $item->status !== self::STATUS_READY) {
                continue;
            }

            $student = $described[$item->enrollmentId] ?? null;

            if ($student === null || $student['organization_id'] !== $organizationId) {
                // Pemetaan menunjuk pendaftaran yang sudah tidak ada di lembaga ini.
                $state[$row->key]->mark(self::STATUS_CHOOSE, ['Siswa pada pemetaan tidak ditemukan di lembaga ini. Pilih ulang siswanya.']);

                continue;
            }

            $line = $this->importer->externalLine(
                $tenantId,
                $row->line,
                $row->date,
                $row->amount,
                PaymentMethod::Transfer->value,
                $feeType,
                $row->reference,
                $file->sourceLabel().': '.$row->description,
                ['enrollment_id' => $student['enrollment_id'], 'name' => $student['name'], 'class' => $student['class'], 'active' => $student['active']],
            );

            if ($feeType === null) {
                $line->errors[] = "Jenis biaya {$feeTypeCode} tidak ditemukan.";
            }

            if (! $student['active']) {
                $line->warnings[] = 'Siswa sudah keluar dari lembaga ini.';
            }

            if ($item->match === self::MATCH_SUGGESTION) {
                $line->warnings[] = "Saran: nama pengirim sama dengan {$item->suggestion} siswa ini yang tercatat. Pastikan benar; bila salah, pilih siswa lain.";
            }

            $lines[$row->line] = $line;
        }

        $evaluated = $this->importer->evaluate($tenantId, $organizationId, array_values($lines));
        $evaluatedRows = [];

        foreach ($evaluated['result']['rows'] as $evaluatedRow) {
            $evaluatedRows[$evaluatedRow['line']] = $evaluatedRow;
        }

        // 7. Susun hasil dan pemetaan yang akan disimpan.
        $counts = array_fill_keys(self::STATUSES, 0);
        $total = 0;
        $resultRows = [];
        $aliases = [];

        foreach ($rows as $row) {
            $item = $state[$row->key];
            $evaluatedRow = isset($lines[$row->line]) ? ($evaluatedRows[$row->line] ?? null) : null;
            $status = $evaluatedRow['status'] ?? $item->status;
            $messages = $evaluatedRow !== null ? $evaluatedRow['messages'] : $item->messages;
            $line = $lines[$row->line] ?? null;
            $decision = $decisions[$row->key] ?? null;
            $remember = $decision !== null && $item->match === self::MATCH_CHOICE ? ($decision['remember'] ?? null) : null;
            $options = [];

            foreach (PaymentSourceAliases::keysOf($file->source, $row) as $type => $value) {
                $options[$type] = PaymentSourceAliases::LABELS[$type].': '.$value;
            }

            if ($remember !== null && ! isset($options[$remember])) {
                $remember = null;
            }

            $counts[$status]++;

            if ($status === self::STATUS_READY || $status === self::STATUS_WARNING) {
                $total += $row->amount;

                if ($remember !== null && $line !== null && $line->student !== null) {
                    $aliases[] = ['key_type' => $remember, 'key_value' => PaymentSourceAliases::keysOf($file->source, $row)[$remember], 'enrollment_id' => $line->student['enrollment_id']];
                }
            }

            $resultRows[] = [
                'key' => $row->key,
                'line' => $row->line,
                'date' => $row->date,
                'amount' => $row->amount,
                'reference' => $row->reference,
                'description' => $row->description,
                'payer' => $row->payer,
                'student_name' => $row->studentName,
                'virtual_account' => $row->virtualAccount,
                'account' => $row->account,
                'status' => $status,
                'match' => $line !== null ? $item->match : null,
                'student' => $line?->student['name'] ?? null,
                'class' => $line?->student['class'] ?? null,
                'enrollment_id' => $line?->student['enrollment_id'] ?? null,
                'allocations' => $line !== null ? $line->allocations : [],
                'messages' => $messages,
                'remember_options' => $options,
                'remember' => $remember,
                'decided' => $item->decided,
            ];
        }

        return [
            'result' => [
                'source' => $file->source,
                'source_label' => $file->sourceLabel(),
                'account' => $file->account,
                'period' => $file->period,
                'fee_type' => $feeType === null ? null : $feeType['name'],
                'rows' => $resultRows,
                'counts' => $counts,
                'total' => $total,
                'skipped_count' => $file->skippedCount,
                'skipped_amount' => $file->skippedAmount,
            ],
            'plans' => $evaluated['plans'],
            'aliases' => $aliases,
            'fee_type_missing' => $feeType === null,
        ];
    }

    /**
     * Nomor referensi yang sudah dipakai pembayaran sah di yayasan ini.
     *
     * @param  list<string>  $references
     * @return array<string, string> nomor → id lembaga
     */
    private function takenReferences(string $tenantId, array $references): array
    {
        $taken = [];

        foreach (array_chunk(array_values(array_unique($references)), 500) as $chunk) {
            foreach (DB::table('fn_payments')
                ->where('tenant_id', $tenantId)
                ->where('status', PaymentStatus::Valid->value)
                ->whereIn('reference_no', $chunk)
                ->get(['reference_no', 'organization_id']) as $payment) {
                $taken[(string) $payment->reference_no] = (string) $payment->organization_id;
            }
        }

        return $taken;
    }
}
