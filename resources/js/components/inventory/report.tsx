import { Link } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { formatNumber } from '@/components/inventory/format';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

/** Angka gabungan satu kelompok aset (PRD-013 §13.1). */
export type GroupRow = {
    key: string;
    label: string;
    codes: number;
    items: number;
    good: number;
    minor: number;
    major: number;
    value: number;
    no_value: number;
    /** Nilai buku sesudah penyusutan (IV-14b §18.7). */
    book: number;
};

export type Totals = Omit<GroupRow, 'key' | 'label'>;

/** Kartu angka dashboard; seluruh kartu bisa diklik menuju daftar terkait. */
export function StatCard({
    title,
    value,
    detail,
    href,
    tone = 'default',
    wide = false,
}: {
    title: string;
    value: ReactNode;
    detail?: ReactNode;
    href: string;
    tone?: 'default' | 'warning' | 'danger';
    /** Selebar dua kolom di HP (mis. angka rupiah yang panjang). */
    wide?: boolean;
}) {
    return (
        <Link
            href={href}
            className={cn(
                'flex min-w-0 flex-col gap-1 rounded-xl border p-4 transition-colors hover:bg-muted/40',
                wide && 'col-span-2 lg:col-span-1',
                tone === 'warning' &&
                    'border-amber-200 bg-amber-50/60 dark:border-amber-900 dark:bg-amber-950/30',
                tone === 'danger' && 'border-destructive/40 bg-destructive/5',
            )}
        >
            <span className="text-sm text-muted-foreground">{title}</span>
            <span className="text-2xl font-semibold break-words tabular-nums">
                {value}
            </span>
            {detail && (
                <span className="text-xs break-words text-muted-foreground">
                    {detail}
                </span>
            )}
        </Link>
    );
}

/** Batang komposisi kondisi Baik / Rusak ringan / Rusak berat (tanpa pustaka grafik, §13 [ASUMSI]). */
export function ConditionBar({ totals }: { totals: Totals }) {
    const total = totals.good + totals.minor + totals.major;
    const parts = [
        { label: 'Baik', value: totals.good, className: 'bg-emerald-500' },
        {
            label: 'Rusak ringan',
            value: totals.minor,
            className: 'bg-amber-400',
        },
        { label: 'Rusak berat', value: totals.major, className: 'bg-red-500' },
    ];

    if (total === 0) {
        return <p className="text-sm text-muted-foreground">Belum ada aset.</p>;
    }

    return (
        <div className="space-y-3">
            <div
                className="flex h-4 w-full overflow-hidden rounded-full bg-muted"
                role="img"
                aria-label={parts
                    .map(
                        (part) => `${part.label} ${percent(part.value, total)}`,
                    )
                    .join(', ')}
            >
                {parts.map((part) =>
                    part.value > 0 ? (
                        <div
                            key={part.label}
                            className={part.className}
                            style={{ width: `${(part.value / total) * 100}%` }}
                        />
                    ) : null,
                )}
            </div>
            <ul className="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                {parts.map((part) => (
                    <li key={part.label} className="flex items-center gap-1.5">
                        <span
                            className={cn(
                                'size-2.5 rounded-full',
                                part.className,
                            )}
                        />
                        {part.label}:{' '}
                        <span className="font-medium tabular-nums">
                            {formatNumber(part.value)}
                        </span>
                        <span className="text-muted-foreground">
                            ({percent(part.value, total)})
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}

/** Satu baris batang mendatar (mis. kategori menurut nilai). */
export function BarRow({
    label,
    value,
    max,
    text,
}: {
    label: string;
    value: number;
    max: number;
    text: string;
}) {
    return (
        <li className="space-y-1">
            <div className="flex items-baseline justify-between gap-3 text-sm">
                <span className="min-w-0 break-words">{label}</span>
                <span className="shrink-0 font-medium tabular-nums">
                    {text}
                </span>
            </div>
            <div className="h-2 w-full overflow-hidden rounded-full bg-muted">
                <div
                    className="h-full rounded-full bg-primary"
                    style={{
                        width: `${max > 0 ? Math.max(2, (value / max) * 100) : 0}%`,
                    }}
                />
            </div>
        </li>
    );
}

export function percent(value: number, total: number): string {
    if (total <= 0) {
        return '0%';
    }

    const result = (value / total) * 100;

    return `${result > 0 && result < 1 ? '<1' : formatNumber(Math.round(result))}%`;
}

/** Navigasi antar laporan Sarpras (PRD-013 §13). PIC ruangan tanpa izin lihat hanya punya KIR. */
export function ReportNav({
    current,
    canViewReports = true,
}: {
    current: 'summary' | 'supplies' | 'activity' | 'room-cards' | 'year-recap';
    canViewReports?: boolean;
}) {
    const items = [
        ...(canViewReports
            ? [
                  {
                      key: 'summary',
                      label: 'Ringkasan aset',
                      href: '/sarpras/laporan/ringkasan',
                  },
                  {
                      key: 'activity',
                      label: 'Kegiatan aset',
                      href: '/sarpras/laporan/kegiatan',
                  },
                  {
                      key: 'supplies',
                      label: 'Habis pakai',
                      href: '/sarpras/laporan/habis-pakai',
                  },
                  {
                      key: 'year-recap',
                      label: 'Per tahun perolehan',
                      href: '/sarpras/laporan/per-tahun',
                  },
              ]
            : []),
        {
            key: 'room-cards',
            label: 'Kartu inventaris ruangan',
            href: '/sarpras/laporan/kir',
        },
    ];

    if (items.length < 2) {
        return null;
    }

    return (
        <nav
            aria-label="Laporan Sarpras"
            className="flex gap-1 overflow-x-auto border-b"
        >
            {items.map((item) => (
                <Link
                    key={item.key}
                    href={item.href}
                    aria-current={current === item.key ? 'page' : undefined}
                    className={cn(
                        '-mb-px shrink-0 border-b-2 px-3 py-2 text-sm whitespace-nowrap',
                        current === item.key
                            ? 'border-primary font-medium text-primary'
                            : 'border-transparent text-muted-foreground hover:text-foreground',
                    )}
                >
                    {item.label}
                </Link>
            ))}
        </nav>
    );
}

export type Period = {
    bulan: string | null;
    dari: string;
    sampai: string;
    notice: string | null;
};

/** Ubah periode jadi parameter alamat (dipakai halaman & tautan unduh). */
export function periodQuery(period: Period): Record<string, string> {
    return period.bulan
        ? { bulan: period.bulan }
        : { dari: period.dari, sampai: period.sampai };
}

/** Pilihan periode rekap (PRD-013 §13.6–§13.7): satu bulan atau rentang tanggal maks. 12 bulan. */
export function PeriodFilter({
    period,
    onApply,
}: {
    period: Period;
    onApply: (query: Record<string, string>) => void;
}) {
    const [mode, setMode] = useState<'bulan' | 'rentang'>(
        period.bulan ? 'bulan' : 'rentang',
    );
    const [month, setMonth] = useState(
        period.bulan ?? period.sampai.slice(0, 7),
    );
    const [from, setFrom] = useState(period.dari);
    const [to, setTo] = useState(period.sampai);

    return (
        <div className="grid gap-2">
            <div className="flex flex-wrap items-end gap-2">
                <label className="grid gap-1 text-sm">
                    <span className="text-muted-foreground">Periode</span>
                    <select
                        className={selectClass}
                        value={mode}
                        onChange={(event) =>
                            setMode(event.target.value as 'bulan' | 'rentang')
                        }
                    >
                        <option value="bulan">Per bulan</option>
                        <option value="rentang">Rentang tanggal</option>
                    </select>
                </label>
                {mode === 'bulan' ? (
                    <label className="grid gap-1 text-sm">
                        <span className="text-muted-foreground">Bulan</span>
                        <Input
                            type="month"
                            value={month}
                            onChange={(event) => setMonth(event.target.value)}
                        />
                    </label>
                ) : (
                    <>
                        <label className="grid gap-1 text-sm">
                            <span className="text-muted-foreground">Dari</span>
                            <Input
                                type="date"
                                value={from}
                                onChange={(event) =>
                                    setFrom(event.target.value)
                                }
                            />
                        </label>
                        <label className="grid gap-1 text-sm">
                            <span className="text-muted-foreground">
                                Sampai
                            </span>
                            <Input
                                type="date"
                                value={to}
                                onChange={(event) => setTo(event.target.value)}
                            />
                        </label>
                    </>
                )}
                <Button
                    type="button"
                    variant="outline"
                    onClick={() =>
                        onApply(
                            mode === 'bulan'
                                ? { bulan: month }
                                : { dari: from, sampai: to },
                        )
                    }
                >
                    Terapkan
                </Button>
            </div>
            {period.notice && (
                <p className="text-sm text-amber-700 dark:text-amber-300">
                    {period.notice}
                </p>
            )}
        </div>
    );
}

/** Tautan unduh .xlsx dengan parameter alamat yang sama. */
export function downloadHref(
    path: string,
    query: Record<string, string | null | undefined>,
): string {
    const params = Object.entries(query)
        .filter(([, value]) => value)
        .map(([key, value]) => `${key}=${encodeURIComponent(String(value))}`)
        .join('&');

    return params ? `${path}?${params}` : path;
}
