import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { useState } from 'react';
import { AssetCode } from '@/components/inventory/asset';

type AssetLabel = {
    id: string;
    code: string;
    name: string;
    organization: string;
    /** Alamat gambar QR (SVG dari server). */
    qr: string;
    /** Alamat cek publik yang tertanam di QR. */
    url: string;
};

type Props = {
    labels: AssetLabel[];
    /** Aset terpilih yang tidak dicetak (tidak aktif / di luar izin kelola). */
    skipped: number;
    backUrl: string;
};

type Paper = 'A4' | '58' | '80';

/*
 * Kertas A4 stiker 3 × 7 (63,5 × 38,1 mm; tata letak umum kertas label 21 per lembar). Ukuran & margin dalam mm.
 * [ASUMSI IV-2b] margin atas 15,15 mm, kiri 7,2 mm, jarak antarkolom 2,54 mm, tanpa jarak antarbaris.
 */
const COLUMNS = 3;
const ROWS = 7;
const PER_SHEET = COLUMNS * ROWS;
const LABEL_WIDTH = 63.5;
const LABEL_HEIGHT = 38.1;
const MARGIN_TOP = 15.15;
const MARGIN_LEFT = 7.2;
const COLUMN_GAP = 2.54;

const STORAGE_KEY = 'educore.inventory.label-paper';

const PAPERS: { value: Paper; label: string }[] = [
    { value: 'A4', label: 'A4 stiker 3 × 7' },
    { value: '58', label: 'Termal 58 mm' },
    { value: '80', label: 'Termal 80 mm' },
];

function storedPaper(): Paper {
    try {
        const value = window.localStorage.getItem(STORAGE_KEY);

        return value === '58' || value === '80' ? value : 'A4';
    } catch {
        return 'A4';
    }
}

function chunk<T>(items: T[], size: number): T[][] {
    const result: T[][] = [];

    for (let index = 0; index < items.length; index += size) {
        result.push(items.slice(index, index + size));
    }

    return result;
}

/**
 * Cetak label QR aset (PRD-013 §6.5): A4 stiker 3 × 7 dengan pilihan mulai di kotak (memakai sisa lembar), atau
 * printer termal 58/80 mm (label berurutan dengan garis potong). Pilihan kertas diingat di browser ini.
 */
export default function PrintAssetLabels({ labels, skipped, backUrl }: Props) {
    const [paper, setPaperState] = useState<Paper>(storedPaper);
    const [start, setStart] = useState(1);

    const setPaper = (next: Paper) => {
        setPaperState(next);

        try {
            window.localStorage.setItem(STORAGE_KEY, next);
        } catch {
            // Penyimpanan browser tidak tersedia: pilihan berlaku sampai halaman ditutup.
        }
    };

    // Kotak kosong di awal lembar pertama (stiker yang sudah terpakai).
    const cells: (AssetLabel | null)[] = [
        ...Array.from({ length: start - 1 }, () => null),
        ...labels,
    ];
    const sheets = chunk(cells, PER_SHEET);

    return (
        <>
            <Head title={`Label aset (${labels.length})`} />
            <style>
                {(paper === 'A4'
                    ? '@page { size: A4 portrait; margin: 0; }'
                    : '@page { margin: 0; }') +
                    ' * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }'}
            </style>

            <div className="mx-auto max-w-3xl space-y-3 p-4 print:hidden">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <Link
                        href={backUrl}
                        className="inline-flex items-center gap-1 text-sm font-medium underline underline-offset-4"
                    >
                        <ArrowLeft className="size-4" />
                        Kembali
                    </Link>
                    <button
                        type="button"
                        onClick={() => window.print()}
                        className="inline-flex h-12 items-center gap-2 rounded-md bg-primary px-6 text-base font-medium text-primary-foreground hover:bg-primary-active"
                    >
                        <Printer className="size-4" />
                        Cetak {labels.length} label
                    </button>
                </div>

                <div
                    role="radiogroup"
                    aria-label="Kertas label"
                    className="flex flex-wrap items-center gap-2 text-sm"
                >
                    <span className="text-neutral-600">Kertas:</span>
                    {PAPERS.map((option) => (
                        <button
                            key={option.value}
                            type="button"
                            role="radio"
                            aria-checked={paper === option.value}
                            onClick={() => setPaper(option.value)}
                            className={
                                paper === option.value
                                    ? 'rounded-md border border-primary bg-primary/10 px-3 py-1.5 font-medium text-primary'
                                    : 'rounded-md border px-3 py-1.5 text-neutral-700 hover:bg-neutral-100'
                            }
                        >
                            {option.label}
                        </button>
                    ))}
                </div>

                {paper === 'A4' ? (
                    <div className="space-y-2 text-sm">
                        <label className="flex flex-wrap items-center gap-2">
                            <span className="text-neutral-600">
                                Mulai di kotak
                            </span>
                            <select
                                value={start}
                                onChange={(event) =>
                                    setStart(Number(event.target.value))
                                }
                                className="h-9 rounded-md border px-2"
                            >
                                {Array.from(
                                    { length: PER_SHEET },
                                    (_, index) => index + 1,
                                ).map((cell) => (
                                    <option key={cell} value={cell}>
                                        {cell} (baris{' '}
                                        {Math.ceil(cell / COLUMNS)}, kolom{' '}
                                        {((cell - 1) % COLUMNS) + 1})
                                    </option>
                                ))}
                            </select>
                        </label>
                        <p className="text-neutral-600">
                            {sheets.length} lembar. Di dialog cetak pilih kertas
                            A4, margin <em>Tidak ada</em>, skala 100% (bukan
                            &quot;Sesuaikan halaman&quot;). Coba cetak satu
                            lembar di kertas biasa dulu untuk memastikan posisi.
                        </p>
                    </div>
                ) : (
                    <p className="text-sm text-neutral-600">
                        Di dialog cetak pilih printer termal dan ukuran
                        kertasnya ({paper} mm), margin <em>Tidak ada</em>, skala
                        100%. Potong di garis putus-putus.
                    </p>
                )}

                {skipped > 0 && (
                    <p className="text-sm text-amber-700">
                        {skipped} aset terpilih tidak dicetak (tidak aktif atau
                        di luar lembaga yang boleh Anda kelola).
                    </p>
                )}
            </div>

            {paper === 'A4' ? (
                <div className="flex flex-col items-center gap-6 pb-8 print:block print:gap-0 print:p-0">
                    {sheets.map((sheet, index) => (
                        <Sheet key={index}>
                            {sheet.map((label, position) =>
                                label === null ? (
                                    <div
                                        key={`kosong-${position}`}
                                        aria-hidden="true"
                                        className="outline outline-1 outline-neutral-200 outline-dashed print:outline-0"
                                    />
                                ) : (
                                    <StickerLabel
                                        key={label.id}
                                        label={label}
                                    />
                                ),
                            )}
                        </Sheet>
                    ))}
                </div>
            ) : (
                <div className="flex justify-center pb-8 print:block print:p-0">
                    <div
                        className={`bg-white font-sans text-black ${paper === '58' ? 'w-[48mm]' : 'w-[72mm]'}`}
                    >
                        {labels.map((label) => (
                            <ThermalLabel
                                key={label.id}
                                label={label}
                                paper={paper}
                            />
                        ))}
                    </div>
                </div>
            )}
        </>
    );
}

function Sheet({ children }: { children: React.ReactNode }) {
    return (
        <div
            className="overflow-hidden bg-white shadow print:break-after-page print:shadow-none print:last:break-after-auto"
            style={{
                width: '210mm',
                height: '297mm',
                paddingTop: `${MARGIN_TOP}mm`,
                paddingLeft: `${MARGIN_LEFT}mm`,
                boxSizing: 'border-box',
            }}
        >
            <div
                className="grid"
                style={{
                    gridTemplateColumns: `repeat(${COLUMNS}, ${LABEL_WIDTH}mm)`,
                    gridAutoRows: `${LABEL_HEIGHT}mm`,
                    columnGap: `${COLUMN_GAP}mm`,
                }}
            >
                {children}
            </div>
        </div>
    );
}

/** Satu stiker 63,5 × 38,1 mm: QR di kiri, lembaga · kode · nama di kanan. Garis tepi hanya di layar. */
function StickerLabel({ label }: { label: AssetLabel }) {
    return (
        <div
            className="flex items-center gap-[2mm] overflow-hidden outline outline-1 outline-neutral-300 print:outline-0"
            style={{ padding: '2.5mm' }}
        >
            <img
                src={label.qr}
                alt={`QR ${label.code}`}
                className="shrink-0"
                style={{ width: '28mm', height: '28mm' }}
            />
            <div className="min-w-0 space-y-[1mm] leading-tight">
                <p className="line-clamp-2 text-[6.5pt] text-neutral-700">
                    {label.organization}
                </p>
                <p className="font-mono text-[7.5pt] font-bold break-words">
                    <AssetCode code={label.code} />
                </p>
                <p className="line-clamp-3 text-[7.5pt]">{label.name}</p>
            </div>
        </div>
    );
}

/** Label di gulungan termal: lebar area cetak 48 mm (kertas 58) / 72 mm (kertas 80), dipisah garis potong. */
function ThermalLabel({
    label,
    paper,
}: {
    label: AssetLabel;
    paper: '58' | '80';
}) {
    const narrow = paper === '58';

    return (
        <div className="break-inside-avoid border-b border-dashed border-black py-[3mm] last:border-b-0">
            <div className="flex items-center gap-[2mm]">
                <img
                    src={label.qr}
                    alt={`QR ${label.code}`}
                    className="shrink-0"
                    style={{
                        width: narrow ? '20mm' : '26mm',
                        height: narrow ? '20mm' : '26mm',
                    }}
                />
                <div
                    className={`min-w-0 space-y-[1mm] leading-tight ${narrow ? 'text-[7pt]' : 'text-[9pt]'}`}
                >
                    <p className="line-clamp-2 text-neutral-700">
                        {label.organization}
                    </p>
                    <p className="font-mono font-bold break-words">
                        <AssetCode code={label.code} />
                    </p>
                    <p className="line-clamp-3">{label.name}</p>
                </div>
            </div>
        </div>
    );
}
