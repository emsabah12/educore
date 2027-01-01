import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import type { ReactNode } from 'react';

const longDate = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    timeZone: 'Asia/Jakarta',
});

/** Tanggal panjang Indonesia ("25 Desember 2026") untuk berita acara; tanggal saja (Y-m-d) dibaca apa adanya. */
export function longDateText(value: string | null): string {
    if (!value) {
        return '—';
    }

    return longDate.format(
        new Date(
            /^\d{4}-\d{2}-\d{2}$/.test(value)
                ? `${value}T12:00:00+07:00`
                : value,
        ),
    );
}

export function conditionParts(qty: {
    good: number;
    minor: number;
    major: number;
}): string {
    return [
        qty.good > 0 ? `${qty.good} Baik` : null,
        qty.minor > 0 ? `${qty.minor} Rusak ringan` : null,
        qty.major > 0 ? `${qty.major} Rusak berat` : null,
    ]
        .filter(Boolean)
        .join(', ');
}

/**
 * Kerangka halaman cetak berita acara A4 (pola berita acara penghapusan IV-7b): bilah atas Kembali + Cetak (tidak
 * ikut tercetak), kop yayasan, judul, nomor, dan kolom tanda tangan. Simpan PDF lewat dialog cetak browser.
 */
export function PrintReport({
    title,
    tenant,
    heading,
    subheading,
    backUrl,
    backLabel,
    signers,
    children,
}: {
    title: string;
    tenant: string;
    heading: string;
    subheading?: string;
    backUrl: string;
    backLabel: string;
    signers: { role: string; name: string | null }[];
    children: ReactNode;
}) {
    return (
        <>
            <Head title={title} />
            <style>
                {
                    '@page { size: A4; margin: 15mm; } @media print { [data-sonner-toaster] { display: none; } }'
                }
            </style>

            <div className="mx-auto max-w-[210mm] space-y-4 p-4 print:max-w-none print:p-0">
                <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-300 p-4 text-sm print:hidden">
                    <Link
                        href={backUrl}
                        className="inline-flex items-center gap-1 text-gray-600 hover:text-black"
                    >
                        <ArrowLeft className="size-4" />
                        {backLabel}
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
                            {heading}
                        </p>
                        {subheading && <p>{subheading}</p>}
                    </header>

                    {children}

                    <div
                        className="grid gap-6 pt-6 text-center"
                        style={{
                            gridTemplateColumns: `repeat(${signers.length}, minmax(0, 1fr))`,
                        }}
                    >
                        {signers.map((signer) => (
                            <div key={signer.role} className="space-y-16">
                                <p>{signer.role}</p>
                                <p className="min-h-[1.4em] border-t border-black pt-1 font-semibold">
                                    {signer.name ?? ''}
                                </p>
                            </div>
                        ))}
                    </div>
                </article>
            </div>
        </>
    );
}

export function ReportRow({ label, value }: { label: string; value: string }) {
    return (
        <tr className="align-top">
            <td className="w-40 py-0.5 pr-2">{label}</td>
            <td className="py-0.5 pr-1">:</td>
            <td className="py-0.5">{value}</td>
        </tr>
    );
}
