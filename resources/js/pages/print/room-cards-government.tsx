import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import type { ReactNode } from 'react';

type Row = {
    name: string;
    brand_model: string | null;
    serial: string | null;
    size: string | null;
    material: string | null;
    year: number;
    quantity: number;
    unit_value: number | null;
    total: number | null;
    good: number;
    minor: number;
    major: number;
    note: string;
};

type Profile = {
    title: string;
    header_lines: { label: string; value: string }[];
    location_code: string;
    city: string;
    left_title: string;
    left_name: string;
    left_number: string;
    right_title: string;
    right_name: string;
    right_number: string;
    footer_note: string;
};

type Card = {
    id: string;
    path: string;
    owner: string;
    profile: Profile;
    rows: Row[];
    items: number;
    total: number;
    unvalued: number;
};

const longDate = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    timeZone: 'Asia/Jakarta',
});

const number = new Intl.NumberFormat('id-ID');

const HEADINGS = [
    'No.',
    'Jenis barang / nama barang',
    'Merk / model',
    'No. seri pabrik',
    'Ukuran',
    'Bahan',
    'Tahun pembuatan / pembelian',
    'No. kode barang',
    'Jumlah barang / register',
    'Harga beli / perolehan (Rp)',
    'Jumlah (Rp)',
] as const;

/**
 * KIR format pemerintah (PRD-013 §21.4, OD-IV-73): A4 mendatar, satu ruangan per bagian, kepala dari identitas cetak
 * lembaga (§21.3), tabel 15 kolom bernomor dengan nilai perolehan dan keadaan B/KB/RB berupa angka, baris jumlah harga,
 * kalimat kaki dan dua penanda tangan. Kolom No. kode barang sengaja kosong (OD-IV-74).
 */
export default function PrintRoomCardsGovernment({
    cards,
    printedOn,
    backUrl,
}: {
    cards: Card[];
    printedOn: string;
    backUrl: string;
}) {
    const printedText = longDate.format(
        new Date(`${printedOn}T00:00:00+07:00`),
    );

    return (
        <>
            <Head title="Kartu inventaris ruangan (format pemerintah)" />
            <style>
                {
                    '@page { size: A4 landscape; margin: 10mm; } @media print { .kir-card { break-after: page; } .kir-card:last-child { break-after: auto; } thead { display: table-header-group; } tr { break-inside: avoid; } }'
                }
            </style>

            <div className="mx-auto max-w-[297mm] space-y-4 p-4 print:max-w-none print:p-0">
                <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-300 p-4 text-sm print:hidden">
                    <Link
                        href={backUrl}
                        className="inline-flex items-center gap-1 text-gray-600 hover:text-black"
                    >
                        <ArrowLeft className="size-4" />
                        Kembali
                    </Link>
                    <span className="text-gray-600">
                        {cards.length} ruangan · format pemerintah · A4 mendatar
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
                        className="kir-card space-y-3 overflow-x-auto border border-gray-300 bg-white p-5 text-[9pt] leading-snug text-black print:overflow-visible print:border-0 print:p-0"
                    >
                        <header className="space-y-0.5 text-center">
                            <p className="font-semibold uppercase">
                                {card.profile.title}
                            </p>
                            <p className="text-[12pt] font-bold uppercase">
                                Kartu Inventaris Ruangan
                            </p>
                            <p className="font-semibold uppercase">
                                Per {printedText}
                            </p>
                        </header>

                        <div className="flex flex-wrap items-end justify-between gap-x-6 gap-y-2">
                            <table className="text-left">
                                <tbody>
                                    {card.profile.header_lines.map((line) => (
                                        <Meta
                                            key={line.label}
                                            label={line.label}
                                            value={line.value}
                                        />
                                    ))}
                                    <Meta label="Ruangan" value={card.path} />
                                </tbody>
                            </table>
                            <p className="font-semibold">
                                No. Kode Lokasi:{' '}
                                {card.profile.location_code || '…………'}
                            </p>
                        </div>

                        <table className="w-full min-w-[260mm] border-collapse text-[8pt] print:min-w-0">
                            <thead>
                                <tr className="align-middle">
                                    {HEADINGS.map((heading) => (
                                        <th
                                            key={heading}
                                            rowSpan={2}
                                            className="border border-black px-1 py-1 text-center font-semibold"
                                        >
                                            {heading}
                                        </th>
                                    ))}
                                    <th
                                        colSpan={3}
                                        className="border border-black px-1 py-1 text-center font-semibold"
                                    >
                                        Keadaan barang
                                    </th>
                                    <th
                                        rowSpan={2}
                                        className="border border-black px-1 py-1 text-center font-semibold"
                                    >
                                        Keterangan mutasi dll.
                                    </th>
                                </tr>
                                <tr>
                                    {['B', 'KB', 'RB'].map((label) => (
                                        <th
                                            key={label}
                                            className="w-8 border border-black px-1 py-1 text-center font-semibold"
                                        >
                                            {label}
                                        </th>
                                    ))}
                                </tr>
                                <tr className="bg-gray-100">
                                    {Array.from({ length: 15 }, (_, index) => (
                                        <th
                                            key={index}
                                            className="border border-black px-1 text-center font-normal"
                                        >
                                            {index + 1}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {card.rows.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={15}
                                            className="border border-black px-2 py-3 text-center text-gray-600"
                                        >
                                            Belum ada barang tercatat di ruangan
                                            ini.
                                        </td>
                                    </tr>
                                ) : (
                                    card.rows.map((row, index) => (
                                        <tr key={index} className="align-top">
                                            <Cell center>{index + 1}</Cell>
                                            <Cell>{row.name}</Cell>
                                            <Cell>{row.brand_model ?? ''}</Cell>
                                            <Cell>{row.serial ?? ''}</Cell>
                                            <Cell>{row.size ?? ''}</Cell>
                                            <Cell>{row.material ?? ''}</Cell>
                                            <Cell center>{row.year}</Cell>
                                            <Cell />
                                            <Cell center>
                                                {number.format(row.quantity)}
                                            </Cell>
                                            <Cell right>
                                                {row.unit_value === null
                                                    ? '-'
                                                    : number.format(
                                                          row.unit_value,
                                                      )}
                                            </Cell>
                                            <Cell right>
                                                {row.total === null
                                                    ? '-'
                                                    : number.format(row.total)}
                                            </Cell>
                                            <Cell center>{row.good || ''}</Cell>
                                            <Cell center>
                                                {row.minor || ''}
                                            </Cell>
                                            <Cell center>
                                                {row.major || ''}
                                            </Cell>
                                            <Cell>{row.note}</Cell>
                                        </tr>
                                    ))
                                )}
                                <tr className="font-semibold">
                                    <td
                                        colSpan={8}
                                        className="border border-black px-1 py-1 text-right"
                                    >
                                        Jumlah
                                    </td>
                                    <Cell center>
                                        {number.format(card.items)}
                                    </Cell>
                                    <Cell />
                                    <Cell right>
                                        {number.format(card.total)}
                                    </Cell>
                                    <td
                                        colSpan={4}
                                        className="border border-black"
                                    />
                                </tr>
                            </tbody>
                        </table>

                        {card.unvalued > 0 && (
                            <p className="text-[8pt]">
                                {number.format(card.unvalued)} barang belum
                                bernilai (tertulis "-") tidak ikut dijumlah.
                            </p>
                        )}

                        <footer className="space-y-4 pt-1">
                            <p className="text-[8pt] italic">
                                {card.profile.footer_note}
                            </p>
                            <div className="grid grid-cols-2 gap-8 text-center">
                                <Signature
                                    caption="Mengetahui"
                                    title={card.profile.left_title}
                                    name={card.profile.left_name}
                                    number={card.profile.left_number}
                                />
                                <Signature
                                    caption={`${card.profile.city || '…………'}, ${printedText}`}
                                    title={card.profile.right_title}
                                    name={card.profile.right_name}
                                    number={card.profile.right_number}
                                />
                            </div>
                        </footer>
                    </article>
                ))}
            </div>
        </>
    );
}

function Meta({ label, value }: { label: string; value: string }) {
    return (
        <tr className="align-top">
            <td className="pr-2 font-semibold whitespace-nowrap uppercase">
                {label}
            </td>
            <td className="pr-1">:</td>
            <td>{value}</td>
        </tr>
    );
}

function Cell({
    children,
    center = false,
    right = false,
}: {
    children?: ReactNode;
    center?: boolean;
    right?: boolean;
}) {
    return (
        <td
            className={`border border-black px-1 py-0.5 break-words ${center ? 'text-center' : ''} ${right ? 'text-right tabular-nums' : ''}`}
        >
            {children}
        </td>
    );
}

function Signature({
    caption,
    title,
    name,
    number,
}: {
    caption: string;
    title: string;
    name: string;
    number: string;
}) {
    return (
        <div className="space-y-0.5">
            <p>{caption}</p>
            <p className="font-semibold uppercase">{title}</p>
            <div className="h-14" />
            <p className="font-semibold underline">
                {name || '(............................................)'}
            </p>
            <p>NIP/NIY {number || '..............................'}</p>
        </div>
    );
}
