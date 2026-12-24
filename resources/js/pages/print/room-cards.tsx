import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';

type CardItem = {
    code: string;
    name: string;
    brand_model: string | null;
    year: number;
    quantity: number;
    good: number;
    minor: number;
    major: number;
    note: string;
};

type Card = {
    id: string;
    name: string;
    path: string;
    owner: string;
    pic: string | null;
    codes: number;
    items: number;
    rows: CardItem[];
};

const longDate = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    timeZone: 'Asia/Jakarta',
});

/**
 * Kartu Inventaris Ruangan (PRD-013 §13.5, IV-9b): satu ruangan per halaman A4 berisi lokasi, PIC, daftar barang
 * dengan jumlah per kondisi & keterangan, dan kolom tanda tangan. Tanpa nilai rupiah karena ditempel di ruangan.
 */
export default function PrintRoomCards({
    tenant,
    cards,
    printedOn,
    backUrl,
}: {
    tenant: string;
    cards: Card[];
    printedOn: string;
    backUrl: string;
}) {
    const printedText = longDate.format(
        new Date(`${printedOn}T00:00:00+07:00`),
    );

    return (
        <>
            <Head title="Kartu inventaris ruangan" />
            <style>
                {
                    '@page { size: A4; margin: 12mm; } @media print { .kir-card { break-after: page; } .kir-card:last-child { break-after: auto; } thead { display: table-header-group; } tr { break-inside: avoid; } }'
                }
            </style>

            <div className="mx-auto max-w-[210mm] space-y-4 p-4 print:max-w-none print:p-0">
                <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-300 p-4 text-sm print:hidden">
                    <Link
                        href={backUrl}
                        className="inline-flex items-center gap-1 text-gray-600 hover:text-black"
                    >
                        <ArrowLeft className="size-4" />
                        Kembali
                    </Link>
                    <span className="text-gray-600">
                        {cards.length} ruangan · satu ruangan per halaman
                    </span>
                    <button
                        type="button"
                        onClick={() => window.print()}
                        className="inline-flex items-center gap-2 rounded-md bg-black px-4 py-2 font-medium text-white hover:bg-gray-800"
                    >
                        <Printer className="size-4" />
                        Cetak / simpan PDF
                    </button>
                </div>

                {cards.map((card) => (
                    <article
                        key={card.id}
                        className="kir-card space-y-4 border border-gray-300 bg-white p-6 text-[10pt] leading-snug text-black print:border-0 print:p-0"
                    >
                        <header className="space-y-0.5 border-b-2 border-black pb-2 text-center">
                            <p className="font-semibold">{tenant}</p>
                            <p className="text-base font-bold uppercase">
                                Kartu Inventaris Ruangan
                            </p>
                            <p className="text-[11pt] font-semibold">
                                {card.name}
                            </p>
                        </header>

                        <table className="w-full text-left">
                            <tbody>
                                <Meta label="Lokasi" value={card.path} />
                                <Meta label="Lembaga" value={card.owner} />
                                <Meta
                                    label="PIC ruangan"
                                    value={card.pic ?? '—'}
                                />
                                <Meta
                                    label="Jumlah"
                                    value={`${card.items} barang (${card.codes} kode)`}
                                />
                                <Meta
                                    label="Tanggal cetak"
                                    value={printedText}
                                />
                            </tbody>
                        </table>

                        <table className="w-full border-collapse text-left text-[9pt]">
                            <thead>
                                <tr className="border-y-2 border-black align-bottom">
                                    <th className="py-1 pr-2">No.</th>
                                    <th className="py-1 pr-2">Kode</th>
                                    <th className="py-1 pr-2">Nama barang</th>
                                    <th className="py-1 pr-2">Merek/tipe</th>
                                    <th className="py-1 pr-2 text-center">
                                        Tahun
                                    </th>
                                    <th className="py-1 pr-2 text-center">
                                        Jumlah
                                    </th>
                                    <th className="py-1 pr-1 text-center">B</th>
                                    <th className="py-1 pr-1 text-center">
                                        RR
                                    </th>
                                    <th className="py-1 pr-2 text-center">
                                        RB
                                    </th>
                                    <th className="py-1">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                {card.rows.length === 0 && (
                                    <tr className="border-b border-gray-400">
                                        <td
                                            className="py-2 text-center"
                                            colSpan={10}
                                        >
                                            Tidak ada barang tercatat.
                                        </td>
                                    </tr>
                                )}
                                {card.rows.map((row, index) => (
                                    <tr
                                        key={row.code}
                                        className="border-b border-gray-400 align-top"
                                    >
                                        <td className="py-1 pr-2">
                                            {index + 1}
                                        </td>
                                        <td className="py-1 pr-2 font-mono text-[8pt] break-all">
                                            {row.code}
                                        </td>
                                        <td className="py-1 pr-2">
                                            {row.name}
                                        </td>
                                        <td className="py-1 pr-2">
                                            {row.brand_model ?? ''}
                                        </td>
                                        <td className="py-1 pr-2 text-center">
                                            {row.year}
                                        </td>
                                        <td className="py-1 pr-2 text-center tabular-nums">
                                            {row.quantity}
                                        </td>
                                        <td className="py-1 pr-1 text-center tabular-nums">
                                            {row.good || ''}
                                        </td>
                                        <td className="py-1 pr-1 text-center tabular-nums">
                                            {row.minor || ''}
                                        </td>
                                        <td className="py-1 pr-2 text-center tabular-nums">
                                            {row.major || ''}
                                        </td>
                                        <td className="py-1">{row.note}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>

                        <p className="text-[8.5pt]">
                            B = Baik · RR = Rusak ringan · RB = Rusak berat.
                            Barang yang dipindah atau rusak dilaporkan ke
                            petugas sarpras; kartu ini dicetak ulang bila isinya
                            berubah.
                        </p>

                        <div className="grid break-inside-avoid grid-cols-2 gap-8 pt-4 text-center">
                            <Signer role="PIC ruangan" name={card.pic} />
                            <Signer
                                role="Admin Sarpras / Kepala lembaga"
                                name={null}
                            />
                        </div>
                    </article>
                ))}
            </div>
        </>
    );
}

function Meta({ label, value }: { label: string; value: string }) {
    return (
        <tr className="align-top">
            <td className="w-32 py-0.5 pr-2">{label}</td>
            <td className="py-0.5">: {value}</td>
        </tr>
    );
}

function Signer({ role, name }: { role: string; name: string | null }) {
    return (
        <div>
            <p>{role}</p>
            <div className="h-16" />
            <p className="border-t border-black pt-1">
                {name ?? '(.......................................)'}
            </p>
        </div>
    );
}
