import { Head, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import Heading from '@/components/heading';
import { formatDate } from '@/components/laundry/list-controls';
import { OptionSelect } from '@/components/laundry/option-select';
import type { Option } from '@/components/laundry/option-select';
import { Button } from '@/components/ui/button';

type Sums = {
    students: number;
    invoices: number;
    amount: number;
    paid: number;
    outstanding: number;
    overdue: number;
};

type Props = {
    filters: {
        organization: string | null;
        year: string | null;
        month: string | null;
    };
    options: { organizations: Option[]; years: Option[]; months: Option[] };
    report: {
        partners: (Sums & { partner_id: string; partner: string })[];
        total: Sums;
        overdue: {
            enrollment_id: string;
            name: string;
            student_number: string | null;
            partner_id: string;
            partner: string;
            months: string[];
            total: number;
        }[];
    } | null;
    today: string;
};

const number = new Intl.NumberFormat('id-ID');
const rupiah = (value: number) => `Rp ${number.format(value)}`;

/** Laundry → Laporan laundry (PRD-014 §10, LD-3). */
export default function LaundryReports({
    filters,
    options,
    report,
    today,
}: Props) {
    const query = {
        lembaga: filters.organization ?? '',
        tahun: filters.year ?? '',
        ...(filters.month ? { bulan: filters.month } : {}),
    };
    const visit = (values: Record<string, string>) =>
        router.get('/laundry/laporan', values, {
            preserveState: true,
            preserveScroll: true,
        });

    return (
        <>
            <Head title="Laporan laundry" />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <Heading
                        title="Laporan laundry"
                        description={`Tagihan dan tunggakan laundry per mitra, per ${formatDate(today)}.`}
                    />
                    {report && report.partners.length > 0 && (
                        <Button variant="outline" asChild>
                            <a
                                href={`/laundry/laporan/unduh?${new URLSearchParams(query).toString()}`}
                            >
                                <Download />
                                Unduh Excel
                            </a>
                        </Button>
                    )}
                </div>

                {!report ? (
                    <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                        Belum ada lembaga dengan usaha laundry dan tahun ajaran
                        dalam cakupan Anda.
                    </p>
                ) : (
                    <>
                        <div className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2 lg:grid-cols-3">
                            <OptionSelect
                                id="lembaga"
                                label="Lembaga"
                                value={filters.organization}
                                options={options.organizations}
                                onChange={(value) => visit({ lembaga: value })}
                            />
                            <OptionSelect
                                id="tahun"
                                label="Tahun ajaran"
                                value={filters.year}
                                options={options.years}
                                onChange={(value) =>
                                    visit({
                                        lembaga: query.lembaga,
                                        tahun: value,
                                    })
                                }
                            />
                            <OptionSelect
                                id="bulan"
                                label="Bulan tagihan"
                                value={filters.month}
                                options={options.months}
                                all="Semua bulan"
                                onChange={(value) =>
                                    visit({
                                        lembaga: query.lembaga,
                                        tahun: query.tahun,
                                        ...(value ? { bulan: value } : {}),
                                    })
                                }
                            />
                        </div>

                        {report.partners.length === 0 ? (
                            <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                                Belum ada tagihan laundry pada periode ini.
                            </p>
                        ) : (
                            <>
                                <section
                                    aria-labelledby="partners-title"
                                    className="space-y-3"
                                >
                                    <h2
                                        id="partners-title"
                                        className="font-medium"
                                    >
                                        Per mitra
                                    </h2>
                                    <div className="overflow-x-auto rounded-xl border">
                                        <table className="w-full text-sm">
                                            <thead>
                                                <tr className="border-b text-xs whitespace-nowrap text-muted-foreground">
                                                    <th className="p-3 text-left font-medium">
                                                        Mitra
                                                    </th>
                                                    {[
                                                        'Santri',
                                                        'Tagihan',
                                                        'Nominal',
                                                        'Dibayar',
                                                        'Belum dibayar',
                                                        'Tunggakan',
                                                    ].map((title) => (
                                                        <th
                                                            key={title}
                                                            className="p-3 text-right font-medium"
                                                        >
                                                            {title}
                                                        </th>
                                                    ))}
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {report.partners.map((row) => (
                                                    <SumRow
                                                        key={row.partner_id}
                                                        label={row.partner}
                                                        sums={row}
                                                    />
                                                ))}
                                            </tbody>
                                            <tfoot className="border-t font-semibold">
                                                <SumRow
                                                    label="Total"
                                                    sums={report.total}
                                                />
                                            </tfoot>
                                        </table>
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        Tunggakan adalah bagian dari yang belum
                                        dibayar dan sudah lewat jatuh tempo.
                                        Tagihan batal tidak dihitung.
                                    </p>
                                </section>

                                <section
                                    aria-labelledby="overdue-title"
                                    className="space-y-3"
                                >
                                    <h2
                                        id="overdue-title"
                                        className="font-medium"
                                    >
                                        Santri yang menunggak (
                                        {report.overdue.length})
                                    </h2>
                                    {report.overdue.length === 0 ? (
                                        <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                                            Tidak ada tunggakan pada periode
                                            ini.
                                        </p>
                                    ) : (
                                        <ul className="divide-y rounded-xl border">
                                            {report.overdue.map((row) => (
                                                <li
                                                    key={`${row.enrollment_id}-${row.partner_id}`}
                                                    className="flex flex-col gap-1 p-4 sm:flex-row sm:items-center sm:justify-between"
                                                >
                                                    <div className="min-w-0">
                                                        <p className="font-medium break-words">
                                                            {row.name}
                                                        </p>
                                                        <p className="text-sm break-words text-muted-foreground">
                                                            {[
                                                                row.student_number &&
                                                                    `NIS ${row.student_number}`,
                                                                row.partner,
                                                                row.months.join(
                                                                    ', ',
                                                                ),
                                                            ]
                                                                .filter(Boolean)
                                                                .join(' · ')}
                                                        </p>
                                                    </div>
                                                    <span className="font-semibold whitespace-nowrap tabular-nums">
                                                        {rupiah(row.total)}
                                                    </span>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </section>
                            </>
                        )}
                    </>
                )}
            </div>
        </>
    );
}

function SumRow({ label, sums }: { label: string; sums: Sums }) {
    return (
        <tr className="whitespace-nowrap">
            <th
                scope="row"
                className="min-w-40 p-3 text-left font-medium whitespace-normal"
            >
                {label}
            </th>
            <td className="p-3 text-right tabular-nums">{sums.students}</td>
            <td className="p-3 text-right tabular-nums">{sums.invoices}</td>
            {[sums.amount, sums.paid, sums.outstanding, sums.overdue].map(
                (value, index) => (
                    <td key={index} className="p-3 text-right tabular-nums">
                        {rupiah(value)}
                    </td>
                ),
            )}
        </tr>
    );
}
