import { Head, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';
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
import { cn } from '@/lib/utils';

type Option = { value: string; label: string };
type Filters = {
    lembaga: string | null;
    gudang: string | null;
    kategori: string | null;
};
type SupplyRow = {
    organization: string;
    warehouse: string;
    supply: string;
    category: string;
    unit: string;
    opening: number;
    in: number;
    out: number;
    /** IV-11: penyesuaian opname (+/−). */
    adjust: number;
    closing: number;
    minimum: number | null;
    low: boolean;
};
type UsageRow = {
    organization: string;
    recipient: string;
    supply: string;
    unit: string;
    quantity: number;
    issues: number;
};
type MovementRow = {
    date: string;
    organization: string;
    warehouse: string;
    supply: string;
    unit: string;
    type: string;
    quantity: number;
    balance_after: number;
    document: string;
};

const TABS = [
    { key: 'rekap', label: 'Rekap' },
    { key: 'pemakaian', label: 'Pemakaian' },
    { key: 'rincian', label: 'Rincian' },
] as const;

/**
 * Rekap barang habis pakai (PRD-013 §13.6, IV-9c): saldo awal, masuk, keluar, saldo akhir per barang per gudang
 * dalam periode; pemakaian per penerima; rincian gerakan. Unduhan .xlsx memuat semua baris.
 */
export default function SuppliesReport({
    filters,
    period,
    options,
    report,
    screenLimit,
}: {
    filters: Filters;
    period: Period;
    options: {
        organizations: Option[];
        warehouses: Option[];
        categories: Option[];
    };
    report: {
        rows: SupplyRow[];
        totals: { in: number; out: number; adjust: number };
        usage: UsageRow[];
        movements: MovementRow[];
        movement_count: number;
    };
    screenLimit: number;
}) {
    const [tab, setTab] = useState<(typeof TABS)[number]['key']>('rekap');
    const query = { ...filters, ...periodQuery(period) };
    const visit = (next: Record<string, string | null>) =>
        router.get(
            '/sarpras/laporan/habis-pakai',
            Object.fromEntries(
                Object.entries({ ...query, ...next }).filter(
                    ([, value]) => value,
                ),
            ) as Record<string, string>,
            { preserveScroll: true },
        );

    return (
        <>
            <Head title="Rekap barang habis pakai" />

            <div className="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-4 p-4">
                <ReportNav current="supplies" />

                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            Rekap barang habis pakai
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {formatDate(period.dari)} –{' '}
                            {formatDate(period.sampai)}
                        </p>
                    </div>
                    <Button asChild>
                        <a
                            href={downloadHref(
                                '/sarpras/laporan/habis-pakai/unduh',
                                query,
                            )}
                        >
                            <Download />
                            Unduh .xlsx
                        </a>
                    </Button>
                </div>

                <section className="grid gap-3 rounded-xl border p-4">
                    <div className="grid gap-3 sm:grid-cols-3">
                        <Select
                            label="Lembaga"
                            value={filters.lembaga}
                            empty="Semua lembaga"
                            options={options.organizations}
                            onChange={(value) =>
                                visit({ lembaga: value || null, gudang: null })
                            }
                        />
                        <Select
                            label="Gudang"
                            value={filters.gudang}
                            empty="Semua gudang"
                            options={options.warehouses}
                            onChange={(value) =>
                                visit({ gudang: value || null })
                            }
                        />
                        <Select
                            label="Kategori"
                            value={filters.kategori}
                            empty="Semua kategori"
                            options={options.categories}
                            onChange={(value) =>
                                visit({ kategori: value || null })
                            }
                        />
                    </div>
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

                <section
                    aria-label="Jumlah"
                    className="grid grid-cols-2 gap-3 sm:grid-cols-4"
                >
                    <Figure
                        label="Baris barang × gudang"
                        value={formatNumber(report.rows.length)}
                    />
                    <Figure
                        label="Masuk"
                        value={formatNumber(report.totals.in)}
                    />
                    <Figure
                        label="Keluar"
                        value={formatNumber(report.totals.out)}
                    />
                    <Figure
                        label="Menipis"
                        value={formatNumber(
                            report.rows.filter((row) => row.low).length,
                        )}
                    />
                </section>

                <section className="rounded-xl border">
                    <div
                        role="tablist"
                        aria-label="Bagian rekap"
                        className="flex gap-1 overflow-x-auto border-b p-2"
                    >
                        {TABS.map((item) => (
                            <button
                                key={item.key}
                                type="button"
                                role="tab"
                                aria-selected={tab === item.key}
                                onClick={() => setTab(item.key)}
                                className={cn(
                                    'shrink-0 rounded-md px-3 py-1.5 text-sm whitespace-nowrap',
                                    tab === item.key
                                        ? 'bg-primary text-primary-foreground'
                                        : 'hover:bg-muted',
                                )}
                            >
                                {item.label}
                            </button>
                        ))}
                    </div>

                    {tab === 'rekap' && (
                        <Table
                            empty="Tidak ada gerakan atau saldo pada periode ini."
                            headings={[
                                'Barang',
                                'Gudang',
                                'Saldo awal',
                                'Masuk',
                                'Keluar',
                                'Penyesuaian',
                                'Saldo akhir',
                            ]}
                            rows={report.rows.map((row) => [
                                <span key="n" className="break-words">
                                    {row.supply}
                                    <span className="block text-xs text-muted-foreground">
                                        {row.category} · {row.organization}
                                    </span>
                                </span>,
                                row.warehouse,
                                `${formatNumber(row.opening)} ${row.unit}`,
                                formatNumber(row.in),
                                formatNumber(row.out),
                                row.adjust > 0
                                    ? `+${formatNumber(row.adjust)}`
                                    : formatNumber(row.adjust),
                                <span
                                    key="c"
                                    className={cn(
                                        row.low &&
                                            'font-semibold text-amber-700 dark:text-amber-300',
                                    )}
                                >
                                    {formatNumber(row.closing)} {row.unit}
                                    {row.low && (
                                        <span className="block text-xs">
                                            Menipis (min.{' '}
                                            {formatNumber(row.minimum ?? 0)})
                                        </span>
                                    )}
                                </span>,
                            ])}
                        />
                    )}

                    {tab === 'pemakaian' && (
                        <Table
                            empty="Tidak ada barang keluar pada periode ini."
                            headings={[
                                'Penerima',
                                'Barang',
                                'Jumlah',
                                'Kali keluar',
                            ]}
                            rows={report.usage.map((row) => [
                                <span key="r" className="break-words">
                                    {row.recipient}
                                    <span className="block text-xs text-muted-foreground">
                                        {row.organization}
                                    </span>
                                </span>,
                                row.supply,
                                `${formatNumber(row.quantity)} ${row.unit}`,
                                formatNumber(row.issues),
                            ])}
                        />
                    )}

                    {tab === 'rincian' && (
                        <>
                            <Table
                                empty="Tidak ada gerakan pada periode ini."
                                headings={[
                                    'Tanggal',
                                    'Barang',
                                    'Jenis',
                                    'Jumlah',
                                    'Saldo',
                                    'Dokumen',
                                ]}
                                rows={report.movements.map((row) => [
                                    formatDate(row.date),
                                    <span key="s" className="break-words">
                                        {row.supply}
                                        <span className="block text-xs text-muted-foreground">
                                            {row.warehouse}
                                        </span>
                                    </span>,
                                    row.type,
                                    `${row.quantity > 0 ? '+' : ''}${formatNumber(row.quantity)}`,
                                    formatNumber(row.balance_after),
                                    row.document,
                                ])}
                            />
                            {report.movement_count > screenLimit && (
                                <p className="border-t px-4 py-3 text-sm text-muted-foreground">
                                    Menampilkan {formatNumber(screenLimit)} dari{' '}
                                    {formatNumber(report.movement_count)}{' '}
                                    gerakan; semuanya ada di unduhan .xlsx.
                                </p>
                            )}
                        </>
                    )}
                </section>
            </div>
        </>
    );
}

function Select({
    label,
    value,
    empty,
    options,
    onChange,
}: {
    label: string;
    value: string | null;
    empty: string;
    options: Option[];
    onChange: (value: string) => void;
}) {
    return (
        <label className="grid min-w-0 gap-1 text-sm">
            <span className="text-muted-foreground">{label}</span>
            <select
                className={selectClass}
                value={value ?? ''}
                onChange={(event) => onChange(event.target.value)}
            >
                <option value="">{empty}</option>
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </label>
    );
}

function Figure({ label, value }: { label: string; value: string }) {
    return (
        <div className="min-w-0 rounded-xl border p-4">
            <p className="text-sm text-muted-foreground">{label}</p>
            <p className="text-xl font-semibold break-words tabular-nums">
                {value}
            </p>
        </div>
    );
}

function Table({
    headings,
    rows,
    empty,
}: {
    headings: string[];
    rows: React.ReactNode[][];
    empty: string;
}) {
    if (rows.length === 0) {
        return <p className="p-5 text-sm text-muted-foreground">{empty}</p>;
    }

    return (
        <div className="overflow-x-auto">
            <table className="w-full min-w-[600px] text-sm">
                <thead className="text-left text-xs text-muted-foreground">
                    <tr className="border-b">
                        {headings.map((heading, index) => (
                            <th
                                key={heading}
                                className={cn(
                                    'px-3 py-2 font-medium',
                                    index === 0 && 'pl-4',
                                    index > 1 && 'text-right',
                                )}
                            >
                                {heading}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {rows.map((cells, rowIndex) => (
                        <tr key={rowIndex} className="align-top">
                            {cells.map((cell, index) => (
                                <td
                                    key={index}
                                    className={cn(
                                        'px-3 py-2',
                                        index === 0 && 'pl-4',
                                        index > 1 && 'text-right tabular-nums',
                                    )}
                                >
                                    {cell}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
