import {
    PrintReport,
    ReportRow,
    conditionParts,
    longDateText,
} from '@/components/inventory/print-report';

type Item = {
    asset_id: string;
    old_code: string;
    name: string;
    tracking: string;
    qty: { good: number; minor: number; major: number };
    quantity: number;
    value: number | null;
    new_code: string | null;
};

type Transfer = {
    number: string;
    from: string;
    to: string;
    reason: string;
    total_value: number;
    submitter: string | null;
    decider: string | null;
    received_on: string | null;
    to_location: string | null;
};

const rupiah = new Intl.NumberFormat('id-ID');
const money = (value: number) => `Rp${rupiah.format(value)}`;

/**
 * Berita acara serah terima pindah kepemilikan aset (PRD-013 §16.3, OD-IV-56, IV-12b): nomor, tanggal terima,
 * lembaga asal & tujuan, ruangan, alasan, barang (kode lama → kode baru), nilai, tanda tangan.
 */
export default function PrintOwnershipTransferReport({
    tenant,
    transfer,
    items,
    backUrl,
}: {
    tenant: string;
    transfer: Transfer;
    items: Item[];
    backUrl: string;
}) {
    return (
        <PrintReport
            title={`Berita acara ${transfer.number}`}
            tenant={tenant}
            heading="Berita Acara Serah Terima Aset"
            subheading={`Nomor ${transfer.number}`}
            backUrl={backUrl}
            backLabel="Kembali ke pengajuan"
            signers={[
                { role: 'Yang menyerahkan', name: transfer.submitter },
                { role: 'Yang menerima', name: transfer.decider },
                { role: 'Mengetahui', name: null },
            ]}
        >
            <p>
                Pada tanggal {longDateText(transfer.received_on)}, aset milik{' '}
                <strong>{transfer.from}</strong> berikut ini telah diserahkan
                kepada dan diterima oleh <strong>{transfer.to}</strong>. Sejak
                tanggal tersebut aset tercatat sebagai milik {transfer.to}{' '}
                dengan kode baru.
            </p>

            <table className="w-full text-left">
                <tbody>
                    <ReportRow label="Lembaga asal" value={transfer.from} />
                    <ReportRow label="Lembaga tujuan" value={transfer.to} />
                    <ReportRow
                        label="Ruangan tujuan"
                        value={transfer.to_location ?? '—'}
                    />
                    <ReportRow label="Alasan" value={transfer.reason} />
                </tbody>
            </table>

            <table className="w-full border-collapse text-left text-[9.5pt]">
                <thead>
                    <tr className="border-y-2 border-black">
                        <th className="py-1 pr-2">No.</th>
                        <th className="py-1 pr-2">Kode lama → kode baru</th>
                        <th className="py-1 pr-2">Nama barang</th>
                        <th className="py-1 pr-2">Jumlah</th>
                        <th className="py-1 text-right">Nilai perolehan</th>
                    </tr>
                </thead>
                <tbody>
                    {items.map((item, index) => (
                        <tr
                            key={item.asset_id}
                            className="border-b border-gray-400 align-top"
                        >
                            <td className="py-1 pr-2">{index + 1}</td>
                            <td className="py-1 pr-2 font-mono text-[8.5pt]">
                                {item.old_code}
                                <br />→ {item.new_code ?? '—'}
                            </td>
                            <td className="py-1 pr-2">{item.name}</td>
                            <td className="py-1 pr-2">
                                {item.quantity}
                                {item.tracking === 'KOLEKTIF' && (
                                    <>
                                        <br />
                                        <span className="text-[8.5pt]">
                                            {conditionParts(item.qty)}
                                        </span>
                                    </>
                                )}
                                {item.tracking !== 'KOLEKTIF' && (
                                    <>
                                        <br />
                                        <span className="text-[8.5pt]">
                                            {conditionParts(item.qty).replace(
                                                /^1 /,
                                                '',
                                            )}
                                        </span>
                                    </>
                                )}
                            </td>
                            <td className="py-1 text-right tabular-nums">
                                {item.value === null ? '—' : money(item.value)}
                            </td>
                        </tr>
                    ))}
                    <tr className="border-b-2 border-black font-bold">
                        <td className="py-1" colSpan={4}>
                            Total nilai perolehan
                        </td>
                        <td className="py-1 text-right tabular-nums">
                            {money(transfer.total_value)}
                        </td>
                    </tr>
                </tbody>
            </table>

            <p>
                Label lama perlu diganti dengan label berkode baru. Riwayat
                barang tetap tersimpan di aplikasi.
            </p>
        </PrintReport>
    );
}
