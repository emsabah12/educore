import {
    PrintReport,
    ReportRow,
    conditionParts,
    longDateText,
} from '@/components/inventory/print-report';

type Item = {
    asset_id: string;
    code: string;
    name: string;
    tracking: string;
    organization: string;
    from_location: string;
    qty: { good: number; minor: number; major: number };
    new_asset: { id: string; code: string } | null;
};

type Transfer = {
    moved_on: string;
    to_location: string;
    to_path: string;
    to_pic: string | null;
    reason: string;
    actor: string | null;
};

/**
 * Berita acara mutasi ruangan (PRD-013 §16.3, OD-IV-56, IV-12b): tanggal pindah, ruangan tujuan & PIC-nya, alasan,
 * barang beserta ruangan asal. Tanpa nomor baru dan tanpa nilai rupiah (pola KIR).
 */
export default function PrintTransferReport({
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
            title={`Berita acara mutasi ${transfer.to_location}`}
            tenant={tenant}
            heading="Berita Acara Mutasi Aset"
            subheading={`Ke ${transfer.to_path} · ${longDateText(transfer.moved_on)}`}
            backUrl={backUrl}
            backLabel="Kembali ke mutasi"
            signers={[
                { role: 'Petugas Sarpras', name: transfer.actor },
                { role: 'PIC ruangan tujuan', name: transfer.to_pic },
                { role: 'Mengetahui', name: null },
            ]}
        >
            <p>
                Pada tanggal {longDateText(transfer.moved_on)}, aset berikut ini
                telah dipindahkan ke <strong>{transfer.to_path}</strong>.
                Lembaga pemilik aset tidak berubah.
            </p>

            <table className="w-full text-left">
                <tbody>
                    <ReportRow
                        label="Ruangan tujuan"
                        value={transfer.to_path}
                    />
                    <ReportRow
                        label="PIC ruangan tujuan"
                        value={transfer.to_pic ?? '—'}
                    />
                    <ReportRow label="Alasan" value={transfer.reason} />
                </tbody>
            </table>

            <table className="w-full border-collapse text-left text-[9.5pt]">
                <thead>
                    <tr className="border-y-2 border-black">
                        <th className="py-1 pr-2">No.</th>
                        <th className="py-1 pr-2">Kode & nama barang</th>
                        <th className="py-1 pr-2">Lembaga</th>
                        <th className="py-1 pr-2">Jumlah</th>
                        <th className="py-1">Ruangan asal</th>
                    </tr>
                </thead>
                <tbody>
                    {items.map((item, index) => {
                        const total =
                            item.qty.good + item.qty.minor + item.qty.major;

                        return (
                            <tr
                                key={item.asset_id}
                                className="border-b border-gray-400 align-top"
                            >
                                <td className="py-1 pr-2">{index + 1}</td>
                                <td className="py-1 pr-2">
                                    <span className="font-mono text-[8.5pt]">
                                        {item.new_asset?.code ?? item.code}
                                    </span>
                                    {item.new_asset && (
                                        <span className="text-[8.5pt]">
                                            {' '}
                                            (dari {item.code})
                                        </span>
                                    )}
                                    <br />
                                    {item.name}
                                </td>
                                <td className="py-1 pr-2">
                                    {item.organization}
                                </td>
                                <td className="py-1 pr-2">
                                    {total}
                                    <br />
                                    <span className="text-[8.5pt]">
                                        {item.tracking === 'KOLEKTIF'
                                            ? conditionParts(item.qty)
                                            : conditionParts(item.qty).replace(
                                                  /^1 /,
                                                  '',
                                              )}
                                    </span>
                                </td>
                                <td className="py-1">{item.from_location}</td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </PrintReport>
    );
}
