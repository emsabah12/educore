<?php

namespace Modules\Finance\Application\Discount\Import;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\Import\ImportCell;
use Modules\Finance\Application\Audit\FinanceAuditAction;
use Modules\Finance\Application\Discount\DiscountApplier;
use Modules\Finance\Application\Discount\ManageDiscounts;
use Modules\Finance\Application\Fee\ManageFeeRates;
use Modules\Finance\Application\Fee\Rupiah;
use Modules\Finance\Domain\Fee\Exceptions\FinanceException;
use Modules\Finance\Domain\Fee\FeeKind;
use Throwable;

/**
 * Impor potongan massal (PRD-003 §27, FN-12) untuk satu lembaga × tahun ajaran, pola impor tunggakan awal FN-9b:
 * pratinjau Siap/Peringatan/Salah tanpa menulis apa pun; simpan semua baris dalam satu transaksi atau tidak sama sekali.
 *
 * - Aturan isian sama dengan form potongan (§13, FN-7a): siswa aktif, jenis biaya aktif, PERSEN 1–100 / NOMINAL
 *   Rp 1 – 100 juta, bulan mulai hanya untuk jenis bulanan di dalam tahun ajaran, alasan 1–100.
 * - Dua baris siswa × jenis biaya sama di file → Salah. Potongan yang sudah ada → Peringatan, lalu diganti (OD-FN-31).
 * - Pratinjau selalu menghitung akibat "Terapkan ke tagihan yang sudah dibuat" (DiscountApplier); diterapkan hanya bila
 *   dicentang saat menyimpan (OD-FN-30).
 *
 * @phpstan-type RawRow array{line: int, values: array<string, bool|DateTimeImmutable|float|int|string|null>}
 * @phpstan-type ResultRow array{line: int, identifier: string, student: string|null, class: string|null, fee_type: string|null, value: string|null, starts: string|null, reason: string|null, previous: string|null, status: 'SIAP'|'PERINGATAN'|'SALAH', messages: list<string>}
 * @phpstan-type ApplySummary array{changes: int, difference: int, skipped: int, skipped_rows: list<array{student: string, description: string, reason: string}>}
 * @phpstan-type ImportResult array{rows: list<ResultRow>, ready: int, warnings: int, errors: int, created: int, replaced: int, apply: ApplySummary}
 * @phpstan-type Plan array{enrollment_id: string, fee_type_id: string, percent: int|null, amount: int|null, starts_on: string|null, reason: string, replaced: bool}
 */
final class DiscountImporter
{
    private const SKIPPED_LISTED = 30;

    public function __construct(
        private readonly EnrolledStudents $students,
        private readonly ManageDiscounts $discounts,
        private readonly DiscountApplier $applier,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{id: string, name: string, start_date: string, end_date: string}  $year
     * @param  list<RawRow>  $rows
     * @return ImportResult
     */
    public function preview(string $tenantId, string $organizationId, array $year, array $rows): array
    {
        return $this->check($tenantId, $organizationId, $year, $rows)['result'];
    }

    /**
     * @param  array{id: string, name: string, start_date: string, end_date: string}  $year
     * @param  list<RawRow>  $rows
     * @return array{result: ImportResult, import_id: string|null, failure: string|null, applied: int, skipped: int}
     */
    public function save(string $tenantId, string $organizationId, array $year, array $rows, string $fileName, ?string $membershipId, bool $confirmWarnings, bool $apply): array
    {
        ['result' => $result, 'plans' => $plans] = $this->check($tenantId, $organizationId, $year, $rows);
        $none = ['result' => $result, 'import_id' => null, 'applied' => 0, 'skipped' => 0];

        if ($result['errors'] > 0) {
            return $none + ['failure' => "Ada {$result['errors']} baris salah. Perbaiki file lalu unggah ulang."];
        }

        if ($plans === []) {
            return $none + ['failure' => 'File tidak berisi baris potongan.'];
        }

        if ($result['warnings'] > 0 && ! $confirmWarnings) {
            return $none + ['failure' => "Ada {$result['warnings']} baris berperingatan. Periksa lalu centang konfirmasi sebelum menyimpan."];
        }

        $importId = (string) Str::uuid7();

        try {
            $totals = DB::transaction(function () use ($tenantId, $organizationId, $year, $plans, $fileName, $membershipId, $apply, $importId): array {
                $totals = ['created' => 0, 'replaced' => 0, 'applied' => 0, 'skipped' => 0, 'difference' => 0];

                foreach ($plans as $plan) {
                    $saved = $this->discounts->importRow($tenantId, $organizationId, $plan['enrollment_id'], $plan['fee_type_id'], $year['id'], $plan['percent'], $plan['amount'], $plan['reason'], $plan['starts_on'], $membershipId, $apply);
                    $totals[$saved['created'] ? 'created' : 'replaced']++;
                    $totals['applied'] += $saved['applied'];
                    $totals['skipped'] += $saved['skipped'];
                    $totals['difference'] += $saved['difference'];
                }

                $now = now();
                DB::table('fn_discount_imports')->insert([
                    'id' => $importId,
                    'tenant_id' => $tenantId,
                    'organization_id' => $organizationId,
                    'academic_year_id' => $year['id'],
                    'file_name' => mb_substr($fileName, 0, 200),
                    'row_count' => count($plans),
                    'created_count' => $totals['created'],
                    'replaced_count' => $totals['replaced'],
                    'applied' => $apply,
                    'invoices_changed' => $totals['applied'],
                    'invoices_skipped' => $totals['skipped'],
                    'imported_by_membership_id' => $membershipId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                // Alasan potongan tidak dicatat (bisa memuat keadaan pribadi siswa, §13).
                $this->audit->record(
                    FinanceAuditAction::DISCOUNTS_IMPORTED,
                    FinanceAuditAction::SUBJECT_DISCOUNT_IMPORT,
                    $importId,
                    [
                        'file' => mb_substr($fileName, 0, 200), 'tahun_ajaran' => $year['name'], 'baris' => count($plans),
                        'baru' => $totals['created'], 'diganti' => $totals['replaced'], 'terapkan' => $apply,
                        'disesuaikan' => $totals['applied'], 'dilewati' => $totals['skipped'], 'selisih' => $totals['difference'],
                    ],
                    organizationId: $organizationId,
                    tenantId: $tenantId,
                );

                return $totals;
            });
        } catch (Throwable $exception) {
            // Mis. jenis biaya dinonaktifkan atau periode dikunci di antara pemeriksaan dan penyimpanan.
            report($exception);

            return $none + ['failure' => 'Tidak ada yang disimpan: data berubah saat menyimpan (mis. jenis biaya dinonaktifkan atau periode baru saja dikunci). Muat ulang halaman untuk memeriksa ulang file.'];
        }

        return ['result' => $result, 'import_id' => $importId, 'failure' => null, 'applied' => $totals['applied'], 'skipped' => $totals['skipped']];
    }

    /**
     * @param  array{id: string, name: string, start_date: string, end_date: string}  $year
     * @param  list<RawRow>  $rows
     * @return array{result: ImportResult, plans: list<Plan>}
     */
    private function check(string $tenantId, string $organizationId, array $year, array $rows): array
    {
        $feeTypes = [];

        foreach (DB::table('fn_fee_types')->where('tenant_id', $tenantId)->where('is_active', true)->get(['id', 'code', 'name', 'kind']) as $type) {
            $feeTypes[mb_strtoupper((string) $type->code)] = ['id' => (string) $type->id, 'code' => (string) $type->code, 'name' => (string) $type->name, 'monthly' => (string) $type->kind === FeeKind::Monthly->value];
        }

        // 1. Isian tiap baris.
        $lines = array_map(fn (array $row): DiscountImportLine => $this->parse($row, $feeTypes, $year), $rows);

        // 2. Siswa aktif (NISN / nomor induk persis).
        $identifiers = array_values(array_unique(array_filter(array_map(fn (DiscountImportLine $line): string => $line->identifier, $lines))));
        $found = $identifiers === [] ? [] : $this->students->findByIdentifiers($tenantId, $organizationId, $identifiers);

        foreach ($lines as $line) {
            if ($line->identifier === '') {
                continue;
            }

            $matches = $found[$line->identifier] ?? [];

            if ($matches === []) {
                $line->errors[] = "Siswa dengan NIS/NISN {$line->identifier} tidak ditemukan di lembaga ini."
                    .($line->numeric ? ' Sel ini berupa angka di Excel; angka 0 di depan bisa hilang — ubah kolom menjadi Teks lalu ketik ulang.' : '');
            } elseif (count($matches) > 1) {
                $line->errors[] = "NIS/NISN {$line->identifier} dipakai ".count($matches).' siswa di lembaga ini. Pakai NISN, atau atur potongannya satu per satu.';
            } elseif (! $matches[0]['active']) {
                $line->errors[] = 'Siswa sudah keluar dari lembaga ini; potongan hanya untuk siswa aktif.';
            } else {
                $line->student = ['enrollment_id' => $matches[0]['enrollment_id'], 'name' => $matches[0]['name'], 'class' => $matches[0]['class']];
            }
        }

        // 3. Dobel di file → Salah; potongan yang sudah ada → Peringatan (OD-FN-31).
        $existing = [];
        $enrollmentIds = array_values(array_unique(array_filter(array_map(fn (DiscountImportLine $line): ?string => $line->student['enrollment_id'] ?? null, $lines))));

        foreach (array_chunk($enrollmentIds, 1000) as $chunk) {
            foreach (DB::table('fn_discounts')->where('tenant_id', $tenantId)->where('academic_year_id', $year['id'])->whereIn('enrollment_id', $chunk)
                ->get(['enrollment_id', 'fee_type_id', 'percent', 'amount', 'starts_on']) as $discount) {
                $existing[$discount->enrollment_id.'|'.$discount->fee_type_id] = ($discount->percent !== null ? (int) $discount->percent.'%' : Rupiah::format((int) $discount->amount))
                    .($discount->starts_on === null ? '' : ' mulai '.substr((string) $discount->starts_on, 0, 7));
            }
        }

        $seen = [];
        $previous = [];

        foreach ($lines as $line) {
            if ($line->student === null || $line->feeType === null) {
                continue;
            }

            $key = $line->student['enrollment_id'].'|'.$line->feeType['id'];

            if (isset($seen[$key])) {
                $line->errors[] = "Siswa & jenis biaya sama dengan baris {$seen[$key]}. Satu siswa hanya punya satu potongan per jenis biaya.";

                continue;
            }

            $seen[$key] = $line->line;

            if (isset($existing[$key])) {
                $previous[$line->line] = $existing[$key];
                $line->warnings[] = "Sudah ada potongan {$existing[$key]}; akan diganti menjadi {$line->label()}.";
            }
        }

        // 4. Hasil + akibat "Terapkan ke tagihan yang sudah dibuat".
        $result = ['rows' => [], 'ready' => 0, 'warnings' => 0, 'errors' => 0, 'created' => 0, 'replaced' => 0, 'apply' => ['changes' => 0, 'difference' => 0, 'skipped' => 0, 'skipped_rows' => []]];
        $plans = [];

        foreach ($lines as $line) {
            $usable = $line->usable();
            $status = ! $usable ? 'SALAH' : ($line->warnings !== [] ? 'PERINGATAN' : 'SIAP');
            $messages = $status === 'SALAH' ? ($line->errors === [] ? ['Baris ini tidak bisa diproses.'] : $line->errors) : $line->warnings;

            $result['rows'][] = [
                'line' => $line->line,
                'identifier' => $line->identifier,
                'student' => $line->student['name'] ?? null,
                'class' => $line->student['class'] ?? null,
                'fee_type' => $line->feeType['name'] ?? null,
                'value' => $line->label(),
                'starts' => $line->startsOn === null ? null : substr($line->startsOn, 0, 7),
                'reason' => $line->reason,
                'previous' => $previous[$line->line] ?? null,
                'status' => $status,
                'messages' => $messages,
            ];

            if (! $usable) {
                $result['errors']++;

                continue;
            }

            $replaced = isset($previous[$line->line]);
            $result['ready']++;
            $result['warnings'] += $status === 'PERINGATAN' ? 1 : 0;
            $result[$replaced ? 'replaced' : 'created']++;

            $plan = $this->applier->plan($tenantId, $line->student['enrollment_id'], $line->feeType['id'], $year['id'], ['percent' => $line->percent, 'amount' => $line->amount], $line->startsOn);
            $result['apply']['changes'] += count($plan['changes']);
            $result['apply']['difference'] += $plan['difference'];
            $result['apply']['skipped'] += count($plan['skipped']);

            foreach ($plan['skipped'] as $skipped) {
                if (count($result['apply']['skipped_rows']) < self::SKIPPED_LISTED) {
                    $result['apply']['skipped_rows'][] = ['student' => $line->student['name'], 'description' => $skipped['description'], 'reason' => $skipped['reason']];
                }
            }

            $plans[] = [
                'enrollment_id' => $line->student['enrollment_id'],
                'fee_type_id' => $line->feeType['id'],
                'percent' => $line->percent,
                'amount' => $line->amount,
                'starts_on' => $line->startsOn,
                'reason' => $line->reason,
                'replaced' => $replaced,
            ];
        }

        return ['result' => $result, 'plans' => $plans];
    }

    /**
     * Isi satu baris (tanpa pencarian siswa).
     *
     * @param  RawRow  $row
     * @param  array<string, array{id: string, code: string, name: string, monthly: bool}>  $feeTypes
     * @param  array{id: string, name: string, start_date: string, end_date: string}  $year
     */
    private function parse(array $row, array $feeTypes, array $year): DiscountImportLine
    {
        $raw = fn (string $key): bool|DateTimeImmutable|float|int|string|null => $row['values'][$key] ?? null;
        $text = fn (string $key): ?string => ImportCell::text($raw($key));
        $errors = [];

        $identifier = mb_strtoupper((string) preg_replace('/\s+/u', '', (string) $text(DiscountImportColumns::STUDENT)));

        if ($identifier === '') {
            $errors[] = 'NIS atau NISN wajib diisi.';
        }

        $feeType = null;
        $code = mb_strtoupper(trim((string) $text(DiscountImportColumns::FEE_TYPE)));

        if ($code === '') {
            $errors[] = 'Kode jenis biaya wajib diisi.';
        } else {
            $feeType = $feeTypes[$code] ?? null;

            if ($feeType === null) {
                $errors[] = "Kode jenis biaya {$code} tidak dikenal atau nonaktif.";
            }
        }

        $percent = null;
        $amount = null;
        $kind = mb_strtoupper(trim((string) $text(DiscountImportColumns::KIND)));
        $value = $raw(DiscountImportColumns::VALUE);

        if ($kind !== ManageDiscounts::KIND_PERCENT && $kind !== ManageDiscounts::KIND_AMOUNT) {
            $errors[] = 'Jenis harus PERSEN atau NOMINAL.';
        } elseif (ImportCell::isEmpty($value)) {
            $errors[] = 'Besar potongan wajib diisi.';
        } elseif ($kind === ManageDiscounts::KIND_PERCENT) {
            $percent = self::percent($value);

            if ($percent === null) {
                $errors[] = 'Persen potongan harus angka bulat 1–100.';
            }
        } else {
            $amount = self::amount($value);

            if (is_string($amount)) {
                $errors[] = $amount;
                $amount = null;
            }
        }

        $startsOn = null;
        $startsRaw = $raw(DiscountImportColumns::STARTS);

        if (! ImportCell::isEmpty($startsRaw)) {
            $month = self::month($startsRaw);
            $firstMonth = substr($year['start_date'], 0, 7).'-01';

            if ($feeType !== null && ! $feeType['monthly']) {
                $errors[] = "Mulai berlaku hanya untuk jenis biaya bulanan; kosongkan untuk {$feeType['name']}.";
            } elseif ($month === null) {
                $errors[] = 'Mulai berlaku tidak dikenali. Pakai bulan seperti 2027-01 atau 01/2027.';
            } elseif ($month < $firstMonth || $month > $year['end_date']) {
                $errors[] = "Mulai berlaku harus di dalam tahun ajaran {$year['name']}.";
            } elseif ($month !== $firstMonth) {
                // Bulan pertama tahun ajaran = seluruh tahun (disimpan kosong, sama dengan form potongan).
                $startsOn = $month;
            }
        }

        $reason = trim((string) preg_replace('/\s+/u', ' ', (string) $text(DiscountImportColumns::REASON)));

        if ($reason === '') {
            $errors[] = 'Alasan wajib diisi.';
            $reason = null;
        } elseif (mb_strlen($reason) > ManageDiscounts::REASON_MAX_LENGTH) {
            $errors[] = 'Alasan maksimal '.ManageDiscounts::REASON_MAX_LENGTH.' karakter.';
            $reason = null;
        }

        return new DiscountImportLine(
            line: $row['line'],
            identifier: $identifier,
            numeric: ImportCell::isNumber($raw(DiscountImportColumns::STUDENT)),
            feeType: $feeType,
            percent: $percent,
            amount: $amount,
            startsOn: $startsOn,
            reason: $reason,
            errors: $errors,
        );
    }

    /**
     * Persen bulat 1–100 dari angka Excel ("50", 50, 50.0, "50%"); selain itu null.
     */
    private static function percent(bool|DateTimeImmutable|float|int|string|null $raw): ?int
    {
        if (is_float($raw) && floor($raw) === $raw) {
            $raw = (int) $raw;
        }

        $value = is_int($raw) ? (string) $raw : str_replace(['%', ' '], '', (string) ImportCell::text($raw));

        return preg_match('/^\d{1,3}$/', $value) === 1 && (int) $value >= 1 && (int) $value <= 100 ? (int) $value : null;
    }

    /**
     * Nominal rupiah bulat dari sel: angka Excel bulat, atau teks "100.000" / "Rp 100000" / "100000,00". Salah → pesan.
     */
    private static function amount(bool|DateTimeImmutable|float|int|string|null $raw): int|string
    {
        if (is_float($raw)) {
            if (floor($raw) !== $raw) {
                return 'Nominal potongan harus rupiah bulat (tanpa sen).';
            }

            $raw = (int) $raw;
        }

        $value = is_int($raw) ? $raw : (string) preg_replace('/[.,]00$/', '', (string) ImportCell::text($raw));

        try {
            return Rupiah::parse($value, 'value', 'nominal potongan', 1, ManageFeeRates::MAX_AMOUNT);
        } catch (FinanceException $exception) {
            return $exception->getMessage();
        }
    }

    /**
     * Bulan → tanggal 1 (Y-m-01): "2027-01", "01/2027", "1/2027", atau tanggal (sel tanggal Excel / YYYY-MM-DD /
     * DD/MM/YYYY) → bulannya. Selain itu null.
     */
    private static function month(bool|DateTimeImmutable|float|int|string|null $raw): ?string
    {
        $text = trim((string) ImportCell::text($raw));

        if (preg_match('/^(\d{4})-(\d{1,2})$/', $text, $match) === 1) {
            [$year, $month] = [(int) $match[1], (int) $match[2]];
        } elseif (preg_match('/^(\d{1,2})\/(\d{4})$/', $text, $match) === 1) {
            [$year, $month] = [(int) $match[2], (int) $match[1]];
        } else {
            $date = ImportCell::date($raw);

            if (! is_string($date)) {
                return null;
            }

            [$year, $month] = [(int) substr($date, 0, 4), (int) substr($date, 5, 2)];
        }

        return $month >= 1 && $month <= 12 ? sprintf('%04d-%02d-01', $year, $month) : null;
    }
}
