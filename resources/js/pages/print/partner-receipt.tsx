import {
    longDateText,
    PrintReport,
    ReportRow,
} from '@/components/inventory/print-report';
import { formatRupiah } from '@/components/partner/settlement-parts';
import type { SettlementRow } from '@/components/partner/settlement-parts';

/** Tanda terima uang tunai penarikan mitra (PRD-015 §7.2 butir 5, MT-6), A4, ditandatangani kasir dan mitra. */
export default function PrintPartnerReceipt({
    tenant,
    settlement,
    words,
    kinds,
    date,
    payer,
    receiver,
}: {
    tenant: string;
    settlement: SettlementRow;
    /** Jumlah dalam huruf. */
    words: string;
    kinds: { label: string; count: number }[];
    date: string;
    payer: string | null;
    receiver: string;
}) {
    return (
        <PrintReport
            title={`Tanda terima ${settlement.number}`}
            tenant={tenant}
            heading="Tanda Terima Uang"
            subheading={`Nomor ${settlement.number}`}
            backUrl={`/mitra/settlement/${settlement.id}`}
            backLabel="Kembali ke penarikan"
            signers={[
                { role: 'Yang menyerahkan', name: payer },
                { role: 'Yang menerima', name: receiver },
            ]}
        >
            <table className="w-full">
                <tbody>
                    <ReportRow label="Tanggal" value={longDateText(date)} />
                    <ReportRow
                        label="Dibayarkan oleh"
                        value={`${tenant} — ${settlement.organization}`}
                    />
                    <ReportRow
                        label="Diterima oleh"
                        value={settlement.partner}
                    />
                    <ReportRow
                        label="Untuk"
                        value={`Hak mitra sampai ${longDateText(settlement.cutoff_on)}: ${kinds.map((kind) => `${kind.label} ${kind.count} tagihan`).join(', ')}`}
                    />
                    <ReportRow label="Cara bayar" value="Tunai" />
                </tbody>
            </table>

            <div className="border-2 border-black p-3">
                <p className="text-lg font-bold tabular-nums">
                    {formatRupiah(settlement.total)}
                </p>
                <p className="italic first-letter:uppercase">{words}</p>
            </div>

            <p>
                Uang tersebut sudah dihitung bersama dan diterima dalam jumlah
                yang cukup.
            </p>
        </PrintReport>
    );
}
