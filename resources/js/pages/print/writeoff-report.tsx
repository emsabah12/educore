import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';

type Item = {
    asset_id: string;
    code: string;
    name: string;
    tracking: string;
    location: string;
    qty: { good: number; minor: number; major: number };
    quantity: number;
    unit_value: number | null;
    value: number;
};

type Writeoff = {
    number: string;
    organization: string;
    reason_label: string;
    explanation: string;
    method_label: string | null;
    proceeds: number | null;
    total_value: number;
    submitter: string | null;
    created_at: string;
    first_decider: string | null;
    first_decided_at: string | null;
    decider: string | null;
    decided_at: string | null;
    item_list: Item[];
};

const rupiah = new Intl.NumberFormat('id-ID');
const longDate = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    timeZone: 'Asia/Jakarta',
});

function money(value: number): string {
    return `Rp${rupiah.format(value)}`;
}

function dateText(value: string | null): string {
    return value ? longDate.format(new Date(value)) : '—';
}

function conditionText(qty: Item['qty']): string {
    return [
        qty.good > 0 ? `${qty.good} Baik` : null,
        qty.minor > 0 ? `${qty.minor} Rusak ringan` : null,
        qty.major > 0 ? `${qty.major} Rusak berat` : null,
    ]
        .filter(Boolean)
        .join(', ');
}

/**
 * Berita acara penghapusan aset (PRD-013 §11.4, OD-IV-36, IV-7b): satu halaman A4 berisi nomor, daftar barang,
 * alasan, cara, dan kolom tanda tangan pengaju & penyetuju. Cetak atau simpan PDF lewat dialog cetak browser.
 */
export default function PrintWriteoffReport({
    tenant,
    writeoff,
    backUrl,
}: {
    tenant: string;
    writeoff: Writeoff;
    backUrl: string;
}) {
    const signers = [
        { role: 'Diajukan oleh', name: writeoff.submitter },
        ...(writeoff.first_decider
            ? [{ role: 'Disetujui (lembaga)', name: writeoff.first_decider }]
            : []),
        {
            role: writeoff.first_decider
                ? 'Disetujui (Yayasan)'
                : 'Disetujui oleh',
            name: writeoff.decider,
        },
    ];

    return (
        <>
            <Head title={`Berita acara ${writeoff.number}`} />
            <style>{'@page { size: A4; margin: 15mm; }'}</style>

            <div className="mx-auto max-w-[210mm] space-y-4 p-4 print:max-w-none print:p-0">
                <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-300 p-4 text-sm print:hidden">
                    <Link
                        href={backUrl}
                        className="inline-flex items-center gap-1 text-gray-600 hover:text-black"
                    >
                        <ArrowLeft className="size-4" />
                        Kembali ke pengajuan
                    </Link>
                    <button
                        type="button"
                        onClick={() => window.print()}
                        className="inline-flex items-center gap-2 rounded-md bg-black px-4 py-2 font-medium text-white hover:bg-gray-800"
                    >
                        <Printer className="size-4" />
                        Cetak / simpan PDF
                    </button>
                </div>

                <article className="space-y-5 border border-gray-300 bg-white p-6 text-[10.5pt] leading-snug text-black print:border-0 print:p-0">
                    <header className="space-y-0.5 border-b-2 border-black pb-2 text-center">
                        <p className="font-semibold">{tenant}</p>
                        <p className="text-base font-bold uppercase">
                            Berita Acara Penghapusan Aset
                        </p>
                        <p>Nomor {writeoff.number}</p>
                    </header>

                    <p>
                        Pada tanggal {dateText(writeoff.decided_at)}, telah
                        disetujui penghapusan aset milik{' '}
                        <strong>{writeoff.organization}</strong> dari daftar
                        inventaris dengan rincian sebagai berikut.
                    </p>

                    <table className="w-full text-left">
                        <tbody>
                            <Row label="Alasan" value={writeoff.reason_label} />
                            <Row
                                label="Cara penghapusan"
                                value={
                                    writeoff.method_label
                                        ? `${writeoff.method_label}${writeoff.proceeds !== null ? ` (hasil ${money(writeoff.proceeds)})` : ''}`
                                        : 'Barang hilang'
                                }
                            />
                            <Row label="Uraian" value={writeoff.explanation} />
                            <Row
                                label="Tanggal pengajuan"
                                value={dateText(writeoff.created_at)}
                            />
                        </tbody>
                    </table>

                    <table className="w-full border-collapse text-left text-[9.5pt]">
                        <thead>
                            <tr className="border-y-2 border-black">
                                <th className="py-1 pr-2">No.</th>
                                <th className="py-1 pr-2">
                                    Kode & nama barang
                                </th>
                                <th className="py-1 pr-2">Lokasi</th>
                                <th className="py-1 pr-2">Jumlah</th>
                                <th className="py-1 text-right">
                                    Nilai perolehan
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {writeoff.item_list.map((item, index) => (
                                <tr
                                    key={item.asset_id}
                                    className="border-b border-gray-400 align-top"
                                >
                                    <td className="py-1 pr-2">{index + 1}</td>
                                    <td className="py-1 pr-2">
                                        <span className="font-mono text-[8.5pt]">
                                            {item.code}
                                        </span>
                                        <br />
                                        {item.name}
                                    </td>
                                    <td className="py-1 pr-2">
                                        {item.location}
                                    </td>
                                    <td className="py-1 pr-2">
                                        {item.quantity}
                                        {item.tracking === 'KOLEKTIF' && (
                                            <>
                                                <br />
                                                <span className="text-[8.5pt]">
                                                    {conditionText(item.qty)}
                                                </span>
                                            </>
                                        )}
                                    </td>
                                    <td className="py-1 text-right tabular-nums">
                                        {money(item.value)}
                                    </td>
                                </tr>
                            ))}
                            <tr className="border-b-2 border-black font-bold">
                                <td className="py-1" colSpan={4}>
                                    Total nilai perolehan
                                </td>
                                <td className="py-1 text-right tabular-nums">
                                    {money(writeoff.total_value)}
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <p>
                        Dengan disetujuinya berita acara ini, barang di atas
                        tidak lagi tercatat sebagai aset aktif. Riwayatnya tetap
                        tersimpan di aplikasi.
                    </p>

                    <div
                        className="grid gap-6 pt-6 text-center"
                        style={{
                            gridTemplateColumns: `repeat(${signers.length}, minmax(0, 1fr))`,
                        }}
                    >
                        {signers.map((signer) => (
                            <div key={signer.role} className="space-y-16">
                                <p>{signer.role}</p>
                                <p className="border-t border-black pt-1 font-semibold">
                                    {signer.name ?? '—'}
                                </p>
                            </div>
                        ))}
                    </div>
                </article>
            </div>
        </>
    );
}

function Row({ label, value }: { label: string; value: string }) {
    return (
        <tr className="align-top">
            <td className="w-40 py-0.5 pr-2">{label}</td>
            <td className="py-0.5 pr-1">:</td>
            <td className="py-0.5">{value}</td>
        </tr>
    );
}
