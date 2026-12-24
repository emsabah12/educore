import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { formatNumber } from '@/components/inventory/format';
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
    current: 'summary' | 'room-cards';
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
