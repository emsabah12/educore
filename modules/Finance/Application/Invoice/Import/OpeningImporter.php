<?php

namespace Modules\Finance\Application\Invoice\Import;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Academic\Contracts\EnrolledStudents;
use Modules\Core\Application\Audit\AuditLogger;
use Modules\Core\Support\BusinessClock;
use Modules\Core\Support\Import\ImportCell;
use Modules\Finance\Application\Audit\FinanceAuditAction;
use Modules\Finance\Application\Fee\Rupiah;
use Modules\Finance\Application\Invoice\InvoiceScopes;
use Modules\Finance\Application\Invoice\ManageOpeningInvoices;
use Modules\Finance\Application\Ledger\LedgerLock;
use Modules\Finance\Domain\Fee\Exceptions\FinanceException;
use Throwable;

/**
 * Impor tunggakan awal massal dari template (PRD-003 §23, FN-9b), pola impor pembayaran FN-8a: pratinjau
 * Siap/Peringatan/Salah tanpa menulis apa pun; simpan semua baris dalam satu transaksi atau tidak sama sekali.
 *
 * Aturan per baris sama dengan Tambah tunggakan awal di Kasir (FN-9a, `ManageOpeningInvoices`).
 *
 * @phpstan-type RawRow array{line: int, values: array<string, bool|DateTimeImmutable|float|int|string|null>}
 * @phpstan-type ResultRow array{line: int, identifier: string, student: string|null, class: string|null, fee_type: string|null, description: string|null, amount: int|null, billed_on: string|null, due_date: string|null, status: 'SIAP'|'PERINGATAN'|'SALAH', messages: list<string>}
 * @phpstan-type ImportResult array{rows: list<ResultRow>, ready: int, warnings: int, errors: int, total: int}
 */
final class OpeningImporter
{
    public function __construct(
        private readonly EnrolledStudents $students,
        private readonly ManageOpeningInvoices $openings,
        private readonly LedgerLock $lock,
        private readonly AuditLogger $audit,
        private readonly InvoiceScopes $scopes,
    ) {}

    /**
     * @param  list<RawRow>  $rows
     * @return ImportResult
     */
    public function preview(string $tenantId, string $organizationId, array $rows): array
    {
        return $this->check($tenantId, $organizationId, $rows)['result'];
    }

    /**
     * @param  list<RawRow>  $rows
     * @return array{result: ImportResult, import_id: string|null, failure: string|null}
     */
    public function save(string $tenantId, string $organizationId, array $rows, string $fileName, ?string $membershipId, bool $confirmWarnings): array
    {
        ['result' => $result, 'lines' => $lines, 'years' => $years] = $this->check($tenantId, $organizationId, $rows);

        if ($result['errors'] > 0) {
            return ['result' => $result, 'import_id' => null, 'failure' => "Ada {$result['errors']} baris salah. Perbaiki file lalu unggah ulang."];
        }

        if ($lines === []) {
            return ['result' => $result, 'import_id' => null, 'failure' => 'File tidak berisi baris tunggakan awal.'];
        }

        if ($result['warnings'] > 0 && ! $confirmWarnings) {
            return ['result' => $result, 'import_id' => null, 'failure' => "Ada {$result['warnings']} baris berperingatan. Periksa lalu centang konfirmasi sebelum menyimpan."];
        }

        $importId = (string) Str::uuid7();

        try {
            DB::transaction(function () use ($tenantId, $organizationId, $lines, $years, $result, $fileName, $membershipId, $importId): void {
                $now = now();

                DB::table('fn_invoice_imports')->insert([
                    'id' => $importId,
                    'tenant_id' => $tenantId,
                    'organization_id' => $organizationId,
                    'file_name' => mb_substr($fileName, 0, 200),
                    'row_count' => count($lines),
                    'invoice_count' => count($lines),
                    'total_amount' => $result['total'],
                    'imported_by_membership_id' => $membershipId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $ids = [];

                foreach ($lines as $line) {
                    $ids[] = $this->openings->insert(
                        $tenantId,
                        $organizationId,
                        $line['enrollment_id'],
                        $years[$line['billed_on']],
                        $line['fee_type_id'],
                        $line['description'],
                        $line['amount'],
                        $line['billed_on'],
                        $line['due_date'],
                        $membershipId,
                        $importId,
                    );
                }

                // Sekolah/kelas & asrama/kamar santri pada tanggal tagihan (FN-10b, §25.4).
                $this->scopes->record($tenantId, $ids);

                // Keterangan tidak dicatat (bisa memuat keadaan pribadi).
                $this->audit->record(
                    FinanceAuditAction::OPENING_INVOICES_IMPORTED,
                    FinanceAuditAction::SUBJECT_INVOICE_IMPORT,
                    $importId,
                    ['file' => mb_substr($fileName, 0, 200), 'baris' => count($lines), 'total' => $result['total']],
                    organizationId: $organizationId,
                    tenantId: $tenantId,
                );
            });
        } catch (Throwable $exception) {
            // Mis. periode dikunci bersamaan (trigger PB-4) atau siswa diubah di antara pemeriksaan dan penyimpanan.
            report($exception);

            return ['result' => $result, 'import_id' => null, 'failure' => 'Tidak ada yang disimpan: data berubah saat menyimpan (mis. periode baru saja dikunci). Muat ulang halaman untuk memeriksa ulang file.'];
        }

        return ['result' => $result, 'import_id' => $importId, 'failure' => null];
    }

    /**
     * @param  list<RawRow>  $rows
     * @return array{result: ImportResult, lines: list<array{enrollment_id: string, fee_type_id: string, description: string, amount: int, billed_on: string, due_date: string}>, years: array<string, string>}
     */
    private function check(string $tenantId, string $organizationId, array $rows): array
    {
        $feeTypes = [];

        foreach (DB::table('fn_fee_types')->where('tenant_id', $tenantId)->whereNull('audience')->get(['id', 'code', 'name', 'kind']) as $type) {
            $feeTypes[mb_strtoupper((string) $type->code)] = ['id' => (string) $type->id, 'code' => (string) $type->code, 'name' => (string) $type->name, 'kind' => (string) $type->kind];
        }

        $today = BusinessClock::todayString();
        $earliest = ManageOpeningInvoices::earliestBilledOn();

        // 1. Isian tiap baris.
        $lines = [];

        foreach ($rows as $row) {
            $lines[] = $this->parse($tenantId, $row, $feeTypes, $today, $earliest);
        }

        // 2. Siswa (NISN / nomor induk persis; termasuk yang sudah keluar).
        $identifiers = [];

        foreach ($lines as $line) {
            if ($line->identifier !== '') {
                $identifiers[] = $line->identifier;
            }
        }

        $found = $this->students->findByIdentifiers($tenantId, $organizationId, array_values(array_unique($identifiers)));

        foreach ($lines as $line) {
            if ($line->identifier === '') {
                continue;
            }

            $matches = $found[$line->identifier] ?? [];

            if ($matches === []) {
                $line->errors[] = "Siswa dengan NIS/NISN {$line->identifier} tidak ditemukan di lembaga ini."
                    .($line->numeric ? ' Sel ini berupa angka di Excel; angka 0 di depan bisa hilang — ubah kolom menjadi Teks lalu ketik ulang.' : '');
            } elseif (count($matches) > 1) {
                $line->errors[] = "NIS/NISN {$line->identifier} dipakai ".count($matches).' siswa di lembaga ini. Pakai NISN, atau catat lewat Kasir.';
            } else {
                $match = $matches[0];
                $line->student = ['enrollment_id' => $match['enrollment_id'], 'name' => $match['name'], 'class' => $match['class'], 'active' => $match['active']];

                if (! $match['active']) {
                    $line->warnings[] = 'Siswa sudah keluar dari lembaga ini.';
                }
            }
        }

        // 3. Tahun ajaran per tanggal tagihan (kolom wajib di database).
        $years = [];

        foreach ($lines as $line) {
            if ($line->billedOn === null || array_key_exists($line->billedOn, $years)) {
                continue;
            }

            $years[$line->billedOn] = $this->openings->yearFor($tenantId, $organizationId, $line->billedOn);
        }

        // 4. Kemungkinan dobel: sama dengan tunggakan awal yang sudah ada, atau dengan baris lain di file.
        $seen = [];

        foreach ($lines as $line) {
            if (! $line->usable()) {
                continue;
            }

            if (($years[$line->billedOn] ?? null) === null) {
                $line->errors[] = 'Lembaga ini belum punya tahun ajaran di kalender akademik.';

                continue;
            }

            $key = $line->student['enrollment_id'].'|'.$line->feeType['id'].'|'.$line->amount;

            if (isset($seen[$key])) {
                $line->warnings[] = "Siswa, jenis biaya, dan nominal sama dengan baris {$seen[$key]} (kemungkinan dobel).";
            } else {
                $seen[$key] = $line->line;
            }

            if ($this->openings->similarCount($tenantId, $line->student['enrollment_id'], $line->feeType['id'], $line->amount) > 0) {
                $line->warnings[] = "Siswa ini sudah punya tunggakan awal {$line->feeType['name']} dengan nominal yang sama (kemungkinan dobel).";
            }
        }

        // 5. Hasil.
        $result = ['rows' => [], 'ready' => 0, 'warnings' => 0, 'errors' => 0, 'total' => 0];
        $plans = [];
        $resolvedYears = [];

        foreach ($lines as $line) {
            $usable = $line->usable() && ($years[$line->billedOn] ?? null) !== null;
            $status = ! $usable ? 'SALAH' : ($line->warnings !== [] ? 'PERINGATAN' : 'SIAP');
            $messages = $status === 'SALAH' ? $line->errors : $line->warnings;

            if ($status === 'SALAH' && $messages === []) {
                $messages = ['Baris ini tidak bisa diproses.'];
            }

            $result['rows'][] = [
                'line' => $line->line,
                'identifier' => $line->identifier,
                'student' => $line->student['name'] ?? null,
                'class' => $line->student['class'] ?? null,
                'fee_type' => $line->feeType['name'] ?? null,
                'description' => $line->description,
                'amount' => $line->amount,
                'billed_on' => $line->billedOn,
                'due_date' => $line->dueDate,
                'status' => $status,
                'messages' => $messages,
            ];

            // `$usable` sudah memuat `$line->usable()`; Larastan mengingat hasilnya, jadi isian baris di bawah pasti terisi.
            if (! $usable) {
                $result['errors']++;

                continue;
            }

            $yearId = $years[$line->billedOn] ?? null;

            if ($yearId === null) {
                continue;
            }

            $resolvedYears[$line->billedOn] = $yearId;
            $result['ready']++;
            $result['total'] += $line->amount;
            $result['warnings'] += $status === 'PERINGATAN' ? 1 : 0;
            $plans[] = [
                'enrollment_id' => $line->student['enrollment_id'],
                'fee_type_id' => $line->feeType['id'],
                'description' => $line->description,
                'amount' => $line->amount,
                'billed_on' => $line->billedOn,
                'due_date' => $line->dueDate,
            ];
        }

        return ['result' => $result, 'lines' => $plans, 'years' => $resolvedYears];
    }

    /**
     * Isi satu baris (tanpa pencarian siswa).
     *
     * @param  RawRow  $row
     * @param  array<string, array{id: string, code: string, name: string, kind: string}>  $feeTypes
     */
    private function parse(string $tenantId, array $row, array $feeTypes, string $today, string $earliest): OpeningImportLine
    {
        $raw = fn (string $key): bool|DateTimeImmutable|float|int|string|null => $row['values'][$key] ?? null;
        $text = fn (string $key): ?string => ImportCell::text($raw($key));
        $errors = [];

        // Nomor induk disimpan Akademik dalam huruf besar; NISN hanya angka. Spasi dibuang.
        $identifier = mb_strtoupper((string) preg_replace('/\s+/u', '', (string) $text(OpeningImportColumns::STUDENT)));

        if ($identifier === '') {
            $errors[] = 'NIS atau NISN wajib diisi.';
        }

        $feeType = null;
        $code = mb_strtoupper(trim((string) $text(OpeningImportColumns::FEE_TYPE)));

        if ($code === '') {
            $errors[] = 'Kode jenis biaya wajib diisi.';
        } else {
            $feeType = $feeTypes[$code] ?? null;

            if ($feeType === null) {
                $errors[] = "Kode jenis biaya {$code} tidak dikenal.";
            }
        }

        $description = trim((string) preg_replace('/\s+/u', ' ', (string) $text(OpeningImportColumns::DESCRIPTION)));

        if ($description === '') {
            $errors[] = 'Keterangan wajib diisi.';
            $description = null;
        } elseif (mb_strlen($description) > ManageOpeningInvoices::DESCRIPTION_MAX_LENGTH) {
            $errors[] = 'Keterangan maksimal '.ManageOpeningInvoices::DESCRIPTION_MAX_LENGTH.' karakter.';
            $description = null;
        }

        $amount = self::amount($raw(OpeningImportColumns::AMOUNT));

        if (is_string($amount)) {
            $errors[] = $amount;
            $amount = null;
        }

        $billedOn = null;
        $billedRaw = ImportCell::date($raw(OpeningImportColumns::BILLED_ON));

        if ($billedRaw === null) {
            $errors[] = 'Tanggal tagihan wajib diisi.';
        } elseif ($billedRaw === false) {
            $errors[] = 'Tanggal tagihan tidak dikenali. Pakai YYYY-MM-DD atau DD/MM/YYYY.';
        } elseif ($billedRaw > $today) {
            $errors[] = 'Tanggal tagihan tidak boleh di masa depan.';
        } elseif ($billedRaw < $earliest) {
            $errors[] = 'Tanggal tagihan paling lama '.ManageOpeningInvoices::MAX_YEARS_BACK.' tahun ke belakang.';
        } elseif ($this->lock->isLocked($tenantId, $billedRaw)) {
            $errors[] = 'Tanggal '.$billedRaw.' sudah masuk periode tutup buku. Minta pengelola pembukuan Yayasan membuka kuncinya.';
        } else {
            $billedOn = $billedRaw;
        }

        $dueDate = $billedOn;
        $dueRaw = ImportCell::date($raw(OpeningImportColumns::DUE_DATE));

        if ($dueRaw === false) {
            $errors[] = 'Jatuh tempo tidak dikenali. Pakai YYYY-MM-DD atau DD/MM/YYYY, atau kosongkan.';
            $dueDate = null;
        } elseif ($dueRaw !== null) {
            if ($billedOn !== null && $dueRaw < $billedOn) {
                $errors[] = 'Jatuh tempo tidak boleh sebelum tanggal tagihan.';
                $dueDate = null;
            } else {
                $dueDate = $dueRaw;
            }
        }

        return new OpeningImportLine(
            line: $row['line'],
            identifier: $identifier,
            // Sel angka Excel: angka 0 di depan NISN bisa hilang, jadi pesan "tidak ditemukan" diberi petunjuk.
            numeric: ImportCell::isNumber($raw(OpeningImportColumns::STUDENT)),
            feeType: $feeType,
            description: $description,
            amount: $amount,
            billedOn: $billedOn,
            dueDate: $dueDate,
            errors: $errors,
        );
    }

    /**
     * Nominal rupiah bulat dari sel: angka Excel bulat, atau teks "600.000" / "Rp 600000" / "600000,00". Salah → pesan.
     */
    private static function amount(bool|DateTimeImmutable|float|int|string|null $raw): int|string
    {
        if (ImportCell::isEmpty($raw)) {
            return 'Nominal wajib diisi.';
        }

        if (is_float($raw)) {
            if (floor($raw) !== $raw) {
                return 'Nominal harus rupiah bulat (tanpa sen).';
            }

            $raw = (int) $raw;
        }

        $value = is_int($raw) ? $raw : (string) preg_replace('/[.,]00$/', '', (string) ImportCell::text($raw));

        try {
            return Rupiah::parse($value, 'amount', 'nominal', 1, ManageOpeningInvoices::MAX_AMOUNT);
        } catch (FinanceException $exception) {
            return $exception->getMessage();
        }
    }
}
