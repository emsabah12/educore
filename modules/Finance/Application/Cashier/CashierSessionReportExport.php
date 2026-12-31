<?php

namespace Modules\Finance\Application\Cashier;

use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Unduhan laporan harian kasir .xlsx (PRD-017 §9, TK-2): satu lembar per sesi, isinya sama dengan lembar cetak.
 *
 * Teks selalu ditulis sebagai StringCell, supaya nama atau catatan yang diawali "=" tidak dibaca Excel sebagai rumus.
 *
 * @phpstan-import-type SessionDetail from CashierSessions
 * @phpstan-import-type SessionMove from CashierSessions
 */
final class CashierSessionReportExport
{
    private const MONEY_FORMAT = '#,##0';

    /**
     * @param  SessionDetail  $session
     * @param  list<SessionMove>  $moves
     */
    public function write(array $session, array $moves, string $tenant, string $path): void
    {
        $writer = new Writer;
        $writer->openToFile($path);
        $bold = (new Style)->withFontBold(true);

        try {
            $sheet = $writer->getCurrentSheet();
            $sheet->setName('Laporan kasir');

            foreach ([26, 18, 26, 34, 14, 18, 30] as $index => $width) {
                $sheet->setColumnWidth($width, $index + 1);
            }

            $text = fn (string $value, ?Style $style = null): StringCell => new StringCell($value, $style ?? new Style);
            $line = fn (string $label, string $value) => $writer->addRow(new Row([$text($label), $text($value)]));
            $money = fn (string $label, int $value, bool $strong = false) => $writer->addRow(new Row([$text($label, $strong ? $bold : null), new NumericCell($value, ($strong ? $bold : new Style)->withFormat(self::MONEY_FORMAT))]));
            $heading = fn (string ...$cells) => $writer->addRow(new Row(array_map(fn (string $cell): StringCell => $text($cell, $bold->withBackgroundColor('DDEBF7')), array_values($cells))));
            $blank = fn () => $writer->addRow(new Row([]));

            $writer->addRow(new Row([$text("Laporan harian kasir — {$tenant}", $bold)]));
            $line('Lembaga', $session['organization']);
            $line('Tanggal', $session['date']);
            $line('Kasir', $session['cashier']);
            $line('Jam', "{$session['opened_time']}–".($session['closed_time'] ?? ''));
            $line('Status', $session['status_label']);
            $blank();

            $heading('Ringkasan', 'Rp');
            $money('Saldo awal', $session['opening_amount']);
            $money('Penerimaan tunai', $session['cash_in'] ?? 0);
            $money('Pengeluaran tunai', -($session['cash_out'] ?? 0));
            $money('Seharusnya di laci', $session['expected_amount'] ?? 0, true);
            $money('Uang fisik (kasir)', $session['counted_amount'] ?? 0);
            $money('Selisih saat ditutup', $session['difference'] ?? 0, true);

            if ($session['difference_note'] !== null) {
                $line('Alasan selisih', $session['difference_note']);
            }

            $correction = ($session['current_expected'] ?? 0) - ($session['expected_amount'] ?? 0);

            if ($correction !== 0) {
                $money('Koreksi sesudah ditutup', $correction);
            }

            if ($session['verified_amount'] !== null) {
                $money('Diterima bendahara', $session['verified_amount']);
                $money('Selisih akhir', $session['final_difference'] ?? 0, true);
                $line('Diperiksa oleh', "{$session['verified_by']}, {$session['verified_on']}");
            }

            if ($session['verified_note'] !== null) {
                $line('Catatan bendahara', $session['verified_note']);
            }

            $blank();
            $heading('Pecahan', 'Jumlah', 'Nilai (Rp)');

            foreach ($session['counts'] as $count) {
                $writer->addRow(new Row([new NumericCell($count['value'], (new Style)->withFormat(self::MONEY_FORMAT)), new NumericCell($count['pieces']), new NumericCell($count['value'] * $count['pieces'], (new Style)->withFormat(self::MONEY_FORMAT))]));
            }

            foreach (['Transaksi tunai' => true, 'Bukan tunai (tidak dihitung)' => false] as $title => $cash) {
                $rows = array_filter($moves, fn (array $move): bool => $move['cash'] === $cash);

                if ($rows === [] && ! $cash) {
                    continue;
                }

                $blank();
                $heading($title, 'Jam', 'Nomor', 'Nama atau uraian', 'Cara', 'Jumlah (Rp)', 'Keterangan');

                foreach ($rows as $move) {
                    $writer->addRow(new Row([
                        $text($move['label']), $text($move['time']), $text($move['number'] ?? ''), $text($move['name']), $text($move['method']),
                        new NumericCell($move['amount'], (new Style)->withFormat(self::MONEY_FORMAT)),
                        $text($move['status'] === 'SAH' ? '' : ($move['corrected'] ? 'Dibatalkan sesudah ditutup' : 'Batal, tidak dihitung')),
                    ]));
                }
            }
        } finally {
            $writer->close();
        }
    }
}
