import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Download } from 'lucide-react';
import { useState } from 'react';
import { formatNumber, formatRupiah } from '@/components/inventory/format';
import type { GroupRow, Totals } from '@/components/inventory/report';
import { ReportNav } from '@/components/inventory/report';
import { Button } from '@/components/ui/button';
import { selectClass } from '@/components/native-select';
import { cn } from '@/lib/utils';

type Option = { value: string; label: string };
type Filters = {
    lembaga: string | null;
    kategori: string | null;
    gedung: string | null;
};

/**
 * Ringkasan aset (PRD-013 §13.3): jumlah kode, barang, kondisi, dan nilai perolehan per lembaga, kategori, lokasi,
 * sumber, dan tahun masuk; bisa diunduh .xlsx dengan saringan yang sama.
 */
export default function AssetSummaryReport({
    filters,
    groups,
    options,
    summary,
    today,
}: {
    filters: Filters;
    groups: Option[];
    options: {
        organizations: Option[];
        categories: Option[];
        buildings: Option[];
    };
    summary: { totals: Totals; groups: Record<string, GroupRow[]> };
    today: string;
}) {
    const [group, setGroup] = useState(groups[0]?.value ?? 'lembaga');
    const rows = summary.groups[group] ?? [];
    const query = Object.entries(filters)
        .filter(([, value]) => value)
        .map(([key, value]) => `${key}=${encodeURIComponent(String(value))}`)
        .join('&');

    const apply = (key: keyof Filters, value: string) => {
        const next = { ...filters, [key]: value || null };

        // Gedung & kategori bergantung pada lembaga; dikosongkan saat lembaga berganti.
        if (key === 'lembaga') {
            next.kategori = null;
            next.gedung = null;
        }

        router.get(
            '/sarpras/laporan/ringkasan',
            Object.fromEntries(
                Object.entries(next).filter(([, item]) => item),
            ) as Record<string, string>,
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Ringkasan aset" />

            <div className="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/dashboard"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Dashboard Sarpras
                </Link>

                <ReportNav current="summary" />

                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            Ringkasan aset
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Aset dimiliki per{' '}
                            {today.split('-').reverse().join('/')} · nilai
                            perolehan dan nilai buku
                        </p>
                    </div>
                    <Button asChild>
                        <a
                            href={`/sarpras/laporan/ringkasan/unduh${query ? `?${query}` : ''}`}
                        >
                            <Download />
                            Unduh .xlsx
                        </a>
                    </Button>
                </div>

                <section className="grid gap-3 rounded-xl border p-4 sm:grid-cols-3">
                    <FilterSelect
                        label="Lembaga"
                        value={filters.lembaga}
                        empty="Semua lembaga"
                        options={options.organizations}
                        onChange={(value) => apply('lembaga', value)}
                    />
                    <FilterSelect
                        label="Kategori"
                        value={filters.kategori}
                        empty="Semua kategori"
                        options={options.categories}
                        onChange={(value) => apply('kategori', value)}
                    />
                    <FilterSelect
                        label="Gedung"
                        value={filters.gedung}
                        empty="Semua gedung"
                        options={options.buildings}
                        onChange={(value) => apply('gedung', value)}
                    />
                </section>

                <section
                    aria-label="Jumlah"
                    className="grid grid-cols-2 gap-3 sm:grid-cols-4"
                >
                    <Figure
                        label="Barang"
                        value={formatNumber(summary.totals.items)}
                        detail={`${formatNumber(summary.totals.codes)} kode`}
                    />
                    <Figure
                        wide
                        label="Nilai perolehan"
                        value={formatRupiah(summary.totals.value)}
                        detail={[
                            `Nilai buku ${formatRupiah(summary.totals.book)}`,
                            summary.totals.no_value > 0
                                ? `${formatNumber(summary.totals.no_value)} kode tanpa nilai`
                                : null,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    />
                    <Figure
                        label="Rusak ringan"
                        value={formatNumber(summary.totals.minor)}
                    />
                    <Figure
                        label="Rusak berat"
                        value={formatNumber(summary.totals.major)}
                    />
                </section>

                <section className="rounded-xl border">
                    <div
                        role="tablist"
                        aria-label="Pengelompokan"
                        className="flex gap-1 overflow-x-auto border-b p-2"
                    >
                        {groups.map((option) => (
                            <button
                                key={option.value}
                                type="button"
                                role="tab"
                                aria-selected={group === option.value}
                                onClick={() => setGroup(option.value)}
                                className={cn(
                                    'shrink-0 rounded-md px-3 py-1.5 text-sm whitespace-nowrap',
                                    group === option.value
                                        ? 'bg-primary text-primary-foreground'
                                        : 'hover:bg-muted',
                                )}
                            >
                                {option.label}
                            </button>
                        ))}
                    </div>

                    {rows.length === 0 ? (
                        <p className="p-5 text-sm text-muted-foreground">
                            Tidak ada aset dengan saringan ini.
                        </p>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[640px] text-sm">
                                <thead className="text-left text-xs text-muted-foreground">
                                    <tr className="border-b">
                                        <th className="px-4 py-2 font-medium">
                                            {columnLabel(groups, group)}
                                        </th>
                                        <Th>Kode</Th>
                                        <Th>Barang</Th>
                                        <Th>Baik</Th>
                                        <Th>Rusak ringan</Th>
                                        <Th>Rusak berat</Th>
                                        <Th>Nilai perolehan</Th>
                                        <Th>Nilai buku</Th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {rows.map((row) => (
                                        <SummaryRow
                                            key={row.key}
                                            label={row.label}
                                            row={row}
                                        />
                                    ))}
                                </tbody>
                                <tfoot className="border-t-2 font-semibold">
                                    <SummaryRow
                                        label="Jumlah"
                                        row={summary.totals}
                                    />
                                </tfoot>
                            </table>
                        </div>
                    )}
                </section>
            </div>
        </>
    );
}

/** Judul kolom pertama: "Per lembaga" → "Lembaga". */
function columnLabel(groups: Option[], group: string): string {
    const label = (
        groups.find((item) => item.value === group)?.label ?? ''
    ).replace(/^Per /, '');

    return label.charAt(0).toUpperCase() + label.slice(1);
}

function FilterSelect({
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

function Figure({
    label,
    value,
    detail,
    wide = false,
}: {
    label: string;
    value: string;
    detail?: string;
    /** Selebar dua kolom di HP agar angka rupiah tidak terpotong. */
    wide?: boolean;
}) {
    return (
        <div
            className={cn(
                'min-w-0 rounded-xl border p-4',
                wide && 'col-span-2 sm:col-span-1',
            )}
        >
            <p className="text-sm text-muted-foreground">{label}</p>
            <p className="text-xl font-semibold break-words tabular-nums">
                {value}
            </p>
            {detail && (
                <p className="text-xs text-muted-foreground">{detail}</p>
            )}
        </div>
    );
}

function Th({ children }: { children: string }) {
    return <th className="px-3 py-2 text-right font-medium">{children}</th>;
}

function SummaryRow({ label, row }: { label: string; row: Totals }) {
    return (
        <tr>
            <td className="px-4 py-2 break-words">{label}</td>
            <td className="px-3 py-2 text-right tabular-nums">
                {formatNumber(row.codes)}
            </td>
            <td className="px-3 py-2 text-right tabular-nums">
                {formatNumber(row.items)}
            </td>
            <td className="px-3 py-2 text-right tabular-nums">
                {formatNumber(row.good)}
            </td>
            <td className="px-3 py-2 text-right tabular-nums">
                {formatNumber(row.minor)}
            </td>
            <td className="px-3 py-2 text-right tabular-nums">
                {formatNumber(row.major)}
            </td>
            <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">
                {formatRupiah(row.value)}
            </td>
            <td className="px-3 py-2 text-right whitespace-nowrap tabular-nums">
                {formatRupiah(row.book)}
            </td>
        </tr>
    );
}
