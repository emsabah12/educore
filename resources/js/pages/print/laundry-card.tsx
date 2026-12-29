import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { CardLegend, CardTable } from '@/components/laundry/card-table';
import type { CardRow } from '@/components/laundry/card-table';

type Props = {
    tenantName: string;
    organization: string;
    partnerName: string;
    year: string;
    printedOn: string;
    months: string[];
    rows: CardRow[];
    backUrl: string;
};

/** Cetak Kartu Laundri, A4 lanskap (PRD-014 §10, LD-3). Kepala tabel berulang di tiap halaman. */
export default function PrintLaundryCard({
    tenantName,
    organization,
    partnerName,
    year,
    printedOn,
    months,
    rows,
    backUrl,
}: Props) {
    return (
        <>
            <Head title={`Kartu Laundri ${partnerName} ${year}`} />
            <style>
                {
                    '@page { size: A4 landscape; margin: 10mm; } @media print { thead { display: table-header-group; } tr { break-inside: avoid; } }'
                }
            </style>

            <div className="mx-auto max-w-[297mm] space-y-4 p-4 print:max-w-none print:p-0">
                <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-300 p-4 text-sm print:hidden">
                    <Link
                        href={backUrl}
                        className="inline-flex items-center gap-1 text-gray-600 hover:text-black"
                    >
                        <ArrowLeft className="size-4" />
                        Kembali ke kartu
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

                <article className="space-y-3 overflow-x-auto border border-gray-300 bg-white p-6 text-black print:overflow-visible print:border-0 print:p-0">
                    <header className="border-b-2 border-black pb-2 text-center">
                        <p className="font-semibold">{tenantName}</p>
                        <p className="text-base font-bold uppercase">
                            Kartu Laundri
                        </p>
                        <p className="text-sm">
                            {partnerName} · {organization} · Tahun ajaran {year}
                        </p>
                    </header>
                    {rows.length === 0 ? (
                        <p className="text-sm">
                            Tidak ada peserta pada tahun ajaran ini.
                        </p>
                    ) : (
                        <CardTable months={months} rows={rows} print />
                    )}
                    <div className="flex flex-wrap justify-between gap-2 text-xs">
                        <CardLegend print />
                        <span>
                            Dicetak{' '}
                            {new Date(
                                `${printedOn}T00:00:00`,
                            ).toLocaleDateString('id-ID', {
                                day: 'numeric',
                                month: 'long',
                                year: 'numeric',
                            })}
                        </span>
                    </div>
                </article>
            </div>
        </>
    );
}
