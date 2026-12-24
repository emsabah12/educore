import { Head, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { formatDate, formatNumber } from '@/components/inventory/format';
import type { Period } from '@/components/inventory/report';
import {
    downloadHref,
    PeriodFilter,
    periodQuery,
    ReportNav,
} from '@/components/inventory/report';
import { Button } from '@/components/ui/button';
import { selectClass } from '@/components/native-select';

type Option = { value: string; label: string };
type Section = {
    key: string;
    title: string;
    summary: { label: string; value: string }[];
    columns: string[];
    rows: (string | number)[][];
    total_rows: number;
};

/**
 * Rekap kegiatan aset (PRD-013 §13.7, IV-9c): penerimaan, mutasi, peminjaman, kerusakan, perawatan, penghapusan,
 * opname dalam satu periode. Baris tanpa uraian/catatan/alasan; unduhan .xlsx memuat semua baris.
 */
export default function ActivityReportPage({
    filters,
    period,
    organizations,
    sections,
    screenLimit,
}: {
    filters: { lembaga: string | null };
    period: Period;
    organizations: Option[];
    sections: Section[];
    screenLimit: number;
}) {
    const query = { ...filters, ...periodQuery(period) };
    const visit = (next: Record<string, string | null>) =>
        router.get(
            '/sarpras/laporan/kegiatan',
            Object.fromEntries(
                Object.entries({ ...query, ...next }).filter(
                    ([, value]) => value,
                ),
            ) as Record<string, string>,
            { preserveScroll: true },
        );

    return (
        <>
            <Head title="Rekap kegiatan aset" />

            <div className="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-4 p-4">
                <ReportNav current="activity" />

                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            Rekap kegiatan aset
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {formatDate(period.dari)} –{' '}
                            {formatDate(period.sampai)}
                        </p>
                    </div>
                    <Button asChild>
                        <a
                            href={downloadHref(
                                '/sarpras/laporan/kegiatan/unduh',
                                query,
                            )}
                        >
                            <Download />
                            Unduh .xlsx
                        </a>
                    </Button>
                </div>

                <section className="grid gap-3 rounded-xl border p-4">
                    {organizations.length > 1 && (
                        <label className="grid max-w-sm gap-1 text-sm">
                            <span className="text-muted-foreground">
                                Lembaga
                            </span>
                            <select
                                className={selectClass}
                                value={filters.lembaga ?? ''}
                                onChange={(event) =>
                                    visit({
                                        lembaga: event.target.value || null,
                                    })
                                }
                            >
                                <option value="">Semua lembaga</option>
                                {organizations.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                    <PeriodFilter
                        period={period}
                        onApply={(next) =>
                            visit({
                                bulan: null,
                                dari: null,
                                sampai: null,
                                ...next,
                            })
                        }
                    />
                </section>

                {sections.map((section) => (
                    <section
                        key={section.key}
                        aria-labelledby={`bagian-${section.key}`}
                        className="rounded-xl border"
                    >
                        <div className="space-y-3 p-4">
                            <h2
                                id={`bagian-${section.key}`}
                                className="text-base font-semibold"
                            >
                                {section.title}
                            </h2>
                            <dl className="grid grid-cols-2 gap-x-4 gap-y-2 text-sm sm:grid-cols-3 lg:grid-cols-4">
                                {section.summary.map((item) => (
                                    <div key={item.label} className="min-w-0">
                                        <dt className="text-xs break-words text-muted-foreground">
                                            {item.label}
                                        </dt>
                                        <dd className="font-semibold break-words tabular-nums">
                                            {item.value}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </div>
                        {section.rows.length > 0 && (
                            <details className="border-t">
                                <summary className="cursor-pointer px-4 py-3 text-sm text-primary">
                                    Lihat rincian (
                                    {formatNumber(section.total_rows)})
                                </summary>
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-[640px] text-sm">
                                        <thead className="text-left text-xs text-muted-foreground">
                                            <tr className="border-y">
                                                {section.columns.map(
                                                    (column) => (
                                                        <th
                                                            key={column}
                                                            className="px-3 py-2 font-medium first:pl-4"
                                                        >
                                                            {column}
                                                        </th>
                                                    ),
                                                )}
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {section.rows.map(
                                                (row, rowIndex) => (
                                                    <tr
                                                        key={rowIndex}
                                                        className="align-top"
                                                    >
                                                        {row.map(
                                                            (cell, index) => (
                                                                <td
                                                                    key={index}
                                                                    className="px-3 py-2 break-words first:pl-4"
                                                                >
                                                                    {typeof cell ===
                                                                    'number'
                                                                        ? formatNumber(
                                                                              cell,
                                                                          )
                                                                        : cell}
                                                                </td>
                                                            ),
                                                        )}
                                                    </tr>
                                                ),
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                                {section.total_rows > screenLimit && (
                                    <p className="border-t px-4 py-3 text-sm text-muted-foreground">
                                        Menampilkan {formatNumber(screenLimit)}{' '}
                                        dari {formatNumber(section.total_rows)}{' '}
                                        baris; semuanya ada di unduhan .xlsx.
                                    </p>
                                )}
                            </details>
                        )}
                    </section>
                ))}
            </div>
        </>
    );
}
