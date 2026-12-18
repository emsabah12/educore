<?php

namespace Modules\Finance\Application\Import\Mutation;

use DateTimeImmutable;
use Modules\Core\Support\Import\ImportFileException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Comment\TextRun;
use OpenSpout\Reader\XLSX\Options as XlsxOptions;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;

/**
 * Membaca file mutasi (PRD-003 §22.2, FN-8b). Sumber dikenali dari **isi** file, bukan ekstensinya (unduhan BJB
 * berekstensi .xls tetapi isinya .xlsx):
 *
 * - **Bank BJB** "Account Activity": kepala Period/Account, lalu tabel `No | Posting Date | … | Narasi | Debit
 *   Transaction | Credit Transaction | Balance` (sel bergabung). Tanggal "01 Nov 2026", nominal "50,000.00".
 * - **Sitrendi** "Laporan Buku Besar": `TANGGAL TRANSAKSI | KODE | NO.BUKTI | DESKRIPSI | DEBIT | KREDIT | SALDO`, baris
 *   akhir JUMLAH. Tanggal "2026-12-12 04:21:45", nominal "1.000.000". Hanya uang masuk ke **Rekening SPP** (OD-FN-14).
 *
 * Yang dikembalikan hanya baris uang masuk yang bisa menjadi pembayaran; uang keluar & penarikan cukup dihitung.
 */
final class MutationFileReader
{
    public const MAX_ROWS = 2000;

    private const MONTHS = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'mei' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'agu' => 8, 'agt' => 8, 'sep' => 9, 'oct' => 10, 'okt' => 10, 'nov' => 11, 'dec' => 12, 'des' => 12];

    /**
     * @throws ImportFileException
     */
    public function read(string $path): MutationFile
    {
        $head = @file_get_contents($path, length: 4);

        // .xlsx (juga unduhan BJB berekstensi .xls) adalah arsip zip.
        if ($head !== 'PK'."\x03\x04") {
            throw new ImportFileException('File mutasi harus file Excel unduhan internet banking BJB (Account Activity) atau Sitrendi (Laporan Buku Besar). File .csv atau .xls lama tidak didukung; buka di Excel lalu simpan sebagai .xlsx.');
        }

        try {
            $lines = $this->lines($path);
        } catch (ImportFileException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw ImportFileException::unreadable();
        }

        foreach ($lines as $index => [, $cells]) {
            $labels = array_map(fn (string $value): string => self::label($value), $cells);

            if (in_array('posting date', $labels, true) && in_array('narasi', $labels, true) && in_array('credit transaction', $labels, true)) {
                return $this->bjb($lines, $index, $labels);
            }

            if (in_array('tanggal transaksi', $labels, true) && in_array('no.bukti', $labels, true) && in_array('kredit', $labels, true)) {
                return $this->sitrendi($lines, $index, $labels);
            }
        }

        throw new ImportFileException('Format file tidak dikenali. Gunakan unduhan "Account Activity" internet banking BJB atau "Laporan Buku Besar" Sitrendi tanpa diubah susunannya.');
    }

    /**
     * Nama orang dirapikan untuk dicocokkan & diingat: huruf besar, spasi tunggal.
     */
    public static function normalizeName(string $value): string
    {
        return mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', $value)));
    }

    /**
     * @param  list<array{0: int, 1: array<int, string>}>  $lines
     * @param  array<int, string>  $labels
     */
    private function bjb(array $lines, int $headerIndex, array $labels): MutationFile
    {
        $column = array_flip($labels);
        [$account, $period] = [$this->headerValue($lines, $headerIndex, 'account'), $this->headerValue($lines, $headerIndex, 'period')];
        $rows = [];
        $keys = [];
        [$skippedCount, $skippedAmount] = [0, 0];

        foreach (array_slice($lines, $headerIndex + 1) as [$line, $cells]) {
            $date = self::englishDate($cells[$column['posting date']] ?? '');

            if ($date === null) {
                continue;
            }

            $debit = self::amount($cells[$column['debit transaction']] ?? '', ',');
            $credit = self::amount($cells[$column['credit transaction']] ?? '', ',');

            if ($debit > 0 || $credit <= 0) {
                $skippedCount += $debit > 0 ? 1 : 0;
                $skippedAmount += $debit;

                continue;
            }

            $narasi = trim((string) preg_replace('/\s+/u', ' ', $cells[$column['narasi']] ?? ''));
            $reference = (string) strtok($narasi, ' ');
            $payer = null;
            $virtualAccount = null;
            $nonStudent = null;

            if (preg_match('/TRF DARI [A-Z0-9]+\/(.+?) NO REK (\d{6,})/u', $narasi, $match) === 1) {
                [$payer, $virtualAccount] = [self::normalizeName($match[1]), $match[2]];
            } elseif (preg_match('/PAY VA MBL (\d{6,})\//u', $narasi, $match) === 1) {
                $virtualAccount = $match[1];
            } elseif (preg_match('/TRF DARI [A-Z0-9]+\/(.+)$/u', $narasi, $match) === 1) {
                $payer = self::normalizeName($match[1]);
                $nonStudent = 'Transfer tanpa nomor VA';
            } else {
                $nonStudent = match (true) {
                    str_contains($narasi, 'SETOR TUNAI') => 'Setor tunai',
                    str_contains($narasi, 'RTGS') => 'Transfer RTGS',
                    (bool) preg_match('/\bBunga\b/iu', $narasi) => 'Bunga bank',
                    default => 'Transaksi lain',
                };
            }

            $rows[] = new MutationRow(
                key: self::uniqueKey($keys, $reference !== '' ? $reference : 'BARIS-'.$line, $line),
                line: $line,
                reference: mb_substr($reference !== '' ? $reference : 'BJB-'.$date.'-'.$line, 0, 60),
                date: $date,
                amount: $credit,
                description: mb_substr($narasi, 0, 200),
                payer: $payer,
                studentName: null,
                virtualAccount: $virtualAccount,
                account: null,
                nonStudent: $nonStudent,
            );
        }

        return new MutationFile(MutationFile::SOURCE_BJB, $account, $period, $this->limit($rows), $skippedCount, $skippedAmount);
    }

    /**
     * @param  list<array{0: int, 1: array<int, string>}>  $lines
     * @param  array<int, string>  $labels
     */
    private function sitrendi(array $lines, int $headerIndex, array $labels): MutationFile
    {
        $column = array_flip($labels);
        $period = null;

        foreach (array_slice($lines, 0, $headerIndex) as [, $cells]) {
            foreach ($cells as $value) {
                if (str_starts_with(mb_strtoupper(trim($value)), 'PERIODE')) {
                    $period = trim(mb_substr(trim($value), 7));
                }
            }
        }

        $rows = [];
        $keys = [];
        [$skippedCount, $skippedAmount] = [0, 0];

        foreach (array_slice($lines, $headerIndex + 1) as [$line, $cells]) {
            $first = trim($cells[$column['tanggal transaksi']] ?? '');

            if ($first === '' || mb_strtoupper($first) === 'JUMLAH') {
                continue;
            }

            $date = preg_match('/^(\d{4}-\d{2}-\d{2})/', $first, $match) === 1 && checkdate((int) substr($match[1], 5, 2), (int) substr($match[1], 8, 2), (int) substr($match[1], 0, 4))
                ? $match[1]
                : null;
            $debit = self::amount($cells[$column['debit']] ?? '', '.');
            $credit = self::amount($cells[$column['kredit']] ?? '', '.');
            $description = trim((string) preg_replace('/\s+/u', ' ', $cells[$column['deskripsi']] ?? ''));

            // Hanya uang masuk ke Rekening SPP (OD-FN-14); penarikan & rekening lain cukup dihitung.
            $toSpp = preg_match('/ke Rekening SPP - a\.n\s*(.+)$/iu', $description, $spp) === 1;
            $deposit = preg_match('/^Setoran \[[^\]]*\]\s*(\d+)\s*\(\s*\d+\s*-\s*SPP\s*\)\s*-\s*a\.n\s*(.+)$/iu', $description, $setoran) === 1;

            if ($date === null || $credit <= 0 || ! ($toSpp || $deposit)) {
                if ($debit > 0 || $credit > 0) {
                    $skippedCount++;
                    $skippedAmount += max($debit, $credit);
                }

                continue;
            }

            $payer = preg_match('/Top Up - a\.n\s*(.+?), ke Rekening/iu', $description, $from) === 1 ? self::normalizeName($from[1]) : null;
            $reference = trim($cells[$column['no.bukti']] ?? '');

            $rows[] = new MutationRow(
                key: self::uniqueKey($keys, $reference !== '' ? $reference : 'BARIS-'.$line, $line),
                line: $line,
                reference: mb_substr($reference !== '' ? $reference : 'SIT-'.$date.'-'.$line, 0, 60),
                date: $date,
                amount: $credit,
                description: mb_substr($description, 0, 200),
                payer: $payer,
                studentName: self::normalizeName($toSpp ? $spp[1] : $setoran[2]),
                virtualAccount: null,
                account: $deposit ? $setoran[1] : null,
                nonStudent: null,
            );
        }

        return new MutationFile(MutationFile::SOURCE_SITRENDI, null, $period, $this->limit($rows), $skippedCount, $skippedAmount);
    }

    /**
     * Semua baris lembar pertama sebagai teks per indeks kolom.
     *
     * @return list<array{0: int, 1: array<int, string>}>
     */
    private function lines(string $path): array
    {
        $reader = new XlsxReader(new XlsxOptions(SHOULD_PRESERVE_EMPTY_ROWS: true));
        $reader->open($path);
        $lines = [];

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $line = 0;

                foreach ($sheet->getRowIterator() as $row) {
                    $line++;
                    $cells = [];

                    foreach ($row->cells as $index => $cell) {
                        $text = self::text($cell);

                        if ($text !== '') {
                            $cells[(int) $index] = $text;
                        }
                    }

                    if ($cells !== []) {
                        $lines[] = [$line, $cells];
                    }

                    if ($line > self::MAX_ROWS + 50) {
                        throw new ImportFileException('File berisi lebih dari '.self::MAX_ROWS.' baris transaksi. Unduh mutasi untuk rentang tanggal yang lebih pendek.');
                    }
                }

                break; // Hanya lembar pertama.
            }
        } finally {
            $reader->close();
        }

        return $lines;
    }

    private static function text(Cell $cell): string
    {
        if ($cell instanceof Cell\TextRunCell) {
            return trim(implode('', array_map(fn (TextRun $run): string => $run->text, $cell->getValue())));
        }

        $value = $cell instanceof Cell\FormulaCell ? ($cell->getComputedValue() ?? $cell->getValue()) : $cell->getValue();

        return match (true) {
            $value instanceof DateTimeImmutable => $value->format('Y-m-d H:i:s'),
            is_string($value) => trim($value),
            is_int($value) => (string) $value,
            is_float($value) => floor($value) === $value ? sprintf('%.0f', $value) : (string) $value,
            default => '',
        };
    }

    /**
     * Judul kolom dirapikan: huruf kecil, spasi tunggal.
     */
    private static function label(string $value): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $value)));
    }

    /**
     * Nilai di kepala file BJB: sel berisi $label (mis. "Account") → sel berisi berikutnya di baris yang sama.
     *
     * @param  list<array{0: int, 1: array<int, string>}>  $lines
     */
    private function headerValue(array $lines, int $headerIndex, string $label): ?string
    {
        foreach (array_slice($lines, 0, $headerIndex) as [, $cells]) {
            $found = false;

            foreach ($cells as $value) {
                if ($found) {
                    return mb_substr($value, 0, 120);
                }

                $found = self::label($value) === $label;
            }
        }

        return null;
    }

    /**
     * Nominal rupiah: angka Excel, "50,000.00" (pemisah ribuan ",") atau "1.000.000" (pemisah ribuan "."). Sen
     * dibulatkan. Kosong / tidak terbaca → 0.
     */
    private static function amount(string $value, string $thousands): int
    {
        $value = trim(str_ireplace(['Rp', ' '], '', $value));

        if ($value === '') {
            return 0;
        }

        $decimal = $thousands === ',' ? '.' : ',';
        $plain = str_replace([$thousands, $decimal], ['', '.'], $value);

        return is_numeric($plain) ? max(0, (int) round((float) $plain)) : 0;
    }

    /**
     * "01 Nov 2026" → "2026-11-01"; juga menerima "2026-11-01". Tidak terbaca → null.
     */
    private static function englishDate(string $value): ?string
    {
        $value = trim($value);

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $match) === 1) {
            [$year, $month, $day] = [(int) $match[1], (int) $match[2], (int) $match[3]];
        } elseif (preg_match('/^(\d{1,2})[\s\-]+([A-Za-z]{3})[A-Za-z]*[\s\-]+(\d{4})$/', $value, $match) === 1 && isset(self::MONTHS[mb_strtolower($match[2])])) {
            [$year, $month, $day] = [(int) $match[3], self::MONTHS[mb_strtolower($match[2])], (int) $match[1]];
        } else {
            return null;
        }

        return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }

    /**
     * @param  array<string, true>  $keys
     */
    private static function uniqueKey(array &$keys, string $key, int $line): string
    {
        $key = isset($keys[$key]) ? $key.'#'.$line : $key;
        $keys[$key] = true;

        return $key;
    }

    /**
     * @param  list<MutationRow>  $rows
     * @return list<MutationRow>
     *
     * @throws ImportFileException
     */
    private function limit(array $rows): array
    {
        if ($rows === []) {
            throw new ImportFileException('Tidak ada uang masuk yang bisa diimpor di file ini.');
        }

        if (count($rows) > self::MAX_ROWS) {
            throw ImportFileException::tooManyRows(self::MAX_ROWS, 'transaksi');
        }

        return $rows;
    }
}
