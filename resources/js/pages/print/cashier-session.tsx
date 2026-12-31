import {
    differenceText,
    formatDay,
    formatNumber,
    formatRupiah,
    signedRupiah,
} from '@/components/finance/cashier-session-parts';
import type {
    SessionDetail,
    SessionMove,
} from '@/components/finance/cashier-session-parts';
import { PrintReport, ReportRow } from '@/components/inventory/print-report';

/** Laporan harian kasir (PRD-017 §9, TK-2): satu sesi, A4, dengan tanda tangan kasir dan bendahara. */
export default function PrintCashierSession({
    tenant,
    cashierSession: session,
    moves,
}: {
    tenant: string;
    cashierSession: SessionDetail;
    moves: SessionMove[];
}) {
    const cash = moves.filter((move) => move.cash);
    const other = moves.filter((move) => !move.cash);
    const expected = session.expected_amount ?? 0;
    const correction = (session.current_expected ?? expected) - expected;
    const summary: [string, string, boolean?][] = [
        ['Saldo awal', formatRupiah(session.opening_amount)],
        ['+ Penerimaan tunai', formatRupiah(session.cash_in ?? 0)],
        ['− Pengeluaran tunai', formatRupiah(session.cash_out ?? 0)],
        ['= Seharusnya di laci', formatRupiah(expected), true],
        [
            'Uang fisik (hitungan kasir)',
            formatRupiah(session.counted_amount ?? 0),
        ],
        ['Selisih saat ditutup', differenceText(session.difference ?? 0), true],
    ];

    if (correction !== 0) {
        summary.push(['Koreksi sesudah ditutup', signedRupiah(correction)]);
    }

    if (session.verified_amount !== null) {
        summary.push(
            ['Diterima bendahara', formatRupiah(session.verified_amount)],
            [
                'Selisih akhir',
                differenceText(session.final_difference ?? 0),
                true,
            ],
        );
    }

    return (
        <PrintReport
            title={`Laporan kasir ${session.date}`}
            tenant={tenant}
            heading="Laporan Harian Kasir"
            subheading={`${session.organization} — ${formatDay(session.date)}`}
            backUrl={`/keuangan/sesi-kasir/${session.id}`}
            backLabel="Kembali ke sesi"
            signers={[
                { role: 'Kasir', name: session.cashier },
                { role: 'Bendahara', name: session.verified_by },
            ]}
        >
            <table className="w-full text-left">
                <tbody>
                    <ReportRow label="Kasir" value={session.cashier} />
                    <ReportRow
                        label="Jam"
                        value={`${session.opened_time}–${session.closed_time ?? ''}`}
                    />
                    <ReportRow
                        label="Status"
                        value={
                            session.verified_on === null
                                ? session.status_label
                                : `Diperiksa ${formatDay(session.verified_on)}`
                        }
                    />
                    {session.difference_note !== null && (
                        <ReportRow
                            label="Alasan selisih"
                            value={session.difference_note}
                        />
                    )}
                    {session.verified_note !== null && (
                        <ReportRow
                            label="Catatan bendahara"
                            value={session.verified_note}
                        />
                    )}
                </tbody>
            </table>

            <div className="grid gap-5 sm:grid-cols-2 print:grid-cols-2">
                <section className="break-inside-avoid space-y-1">
                    <h2 className="font-bold">Ringkasan</h2>
                    <table className="w-full border-collapse text-[9.5pt]">
                        <tbody>
                            {summary.map(([label, value, strong]) => (
                                <tr
                                    key={label}
                                    className={`border-b border-gray-400 ${strong ? 'font-bold' : ''}`}
                                >
                                    <td className="py-1 pr-2">{label}</td>
                                    <td className="py-1 text-right whitespace-nowrap tabular-nums">
                                        {value}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </section>
                <section className="break-inside-avoid space-y-1">
                    <h2 className="font-bold">Pecahan uang</h2>
                    {session.counts.length === 0 ? (
                        <p className="text-[9.5pt]">Laci kosong.</p>
                    ) : (
                        <table className="w-full border-collapse text-[9.5pt]">
                            <tbody>
                                {session.counts.map((count) => (
                                    <tr
                                        key={count.value}
                                        className="border-b border-gray-400 tabular-nums"
                                    >
                                        <td className="py-1 pr-2">
                                            {`${formatRupiah(count.value)} × ${formatNumber(count.pieces)}`}
                                        </td>
                                        <td className="py-1 text-right whitespace-nowrap">
                                            {formatRupiah(
                                                count.value * count.pieces,
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </section>
            </div>

            <MoveTable title="Transaksi tunai" moves={cash} />
            {other.length > 0 && (
                <MoveTable title="Bukan tunai (tidak dihitung)" moves={other} />
            )}
        </PrintReport>
    );
}

function MoveTable({ title, moves }: { title: string; moves: SessionMove[] }) {
    return (
        <section className="space-y-1">
            <h2 className="font-bold">{title}</h2>
            {moves.length === 0 ? (
                <p className="text-[9.5pt]">Tidak ada transaksi.</p>
            ) : (
                <table className="w-full border-collapse text-left text-[9.5pt]">
                    <thead>
                        <tr className="border-y-2 border-black">
                            <th className="py-1 pr-2">Jam</th>
                            <th className="py-1 pr-2">Jenis & nomor</th>
                            <th className="py-1 pr-2">Nama atau uraian</th>
                            <th className="py-1 text-right">Jumlah</th>
                        </tr>
                    </thead>
                    <tbody>
                        {moves.map((move) => (
                            <tr
                                key={move.id}
                                className="break-inside-avoid border-b border-gray-400 align-top"
                            >
                                <td className="py-1 pr-2 tabular-nums">
                                    {move.time}
                                </td>
                                <td className="py-1 pr-2">
                                    {move.label}
                                    {!move.cash && ` · ${move.method}`}
                                    {move.number !== null && (
                                        <>
                                            <br />
                                            <span className="text-[8.5pt]">
                                                {move.number}
                                            </span>
                                        </>
                                    )}
                                </td>
                                <td className="py-1 pr-2 break-words">
                                    {move.name}
                                    {move.status === 'BATAL' && (
                                        <span className="block text-[8.5pt] italic">
                                            {move.corrected
                                                ? 'Dibatalkan sesudah ditutup'
                                                : 'Batal, tidak dihitung'}
                                        </span>
                                    )}
                                </td>
                                <td
                                    className={`py-1 text-right whitespace-nowrap tabular-nums ${move.status === 'BATAL' ? 'line-through' : ''}`}
                                >
                                    {signedRupiah(move.amount)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
        </section>
    );
}
