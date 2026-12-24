import { cn } from '@/lib/utils';

/** Satu baris lembar opname (PRD-013 §12.1, IV-8a). */
export type SheetItem = {
    id: string;
    asset_id: string;
    code: string;
    name: string;
    tracking: string;
    room_id: string;
    room: string;
    expected: { good: number; minor: number; major: number };
    result: 'BELUM' | 'ADA' | 'TIDAK_ADA' | 'DI_RUANG_LAIN';
    result_label: string;
    found_room_id: string | null;
    counted: { good: number; minor: number; major: number } | null;
    note: string | null;
    by_qr: boolean;
    outcome: string | null;
};

const TONE: Record<string, string> = {
    BERJALAN:
        'bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-200',
    DITUTUP:
        'bg-emerald-100 text-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-200',
    ADA: 'bg-emerald-100 text-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-200',
    DI_RUANG_LAIN:
        'bg-sky-100 text-sky-900 dark:bg-sky-950/60 dark:text-sky-200',
    TIDAK_ADA: 'bg-red-100 text-red-900 dark:bg-red-950/60 dark:text-red-200',
};

export function StocktakeBadge({
    status,
    label,
}: {
    status: string;
    label: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex shrink-0 items-center rounded-full px-2 py-0.5 text-xs font-medium',
                TONE[status] ?? 'bg-muted text-muted-foreground',
            )}
        >
            {label}
        </span>
    );
}

export function Progress({ done, total }: { done: number; total: number }) {
    const percent = total === 0 ? 0 : Math.round((done / total) * 100);

    return (
        <div className="space-y-1">
            <div
                className="h-2 overflow-hidden rounded-full bg-muted"
                role="progressbar"
                aria-valuenow={percent}
                aria-valuemin={0}
                aria-valuemax={100}
            >
                <div
                    className="h-full rounded-full bg-primary transition-all"
                    style={{ width: `${percent}%` }}
                />
            </div>
            <p className="text-xs text-muted-foreground">
                {done} dari {total} barang dicek ({percent}%)
            </p>
        </div>
    );
}

/** "36 Baik · 2 Rusak ringan" (kosong dilewati). */
export function countText(count: {
    good: number;
    minor: number;
    major: number;
}): string {
    return (
        [
            count.good > 0 ? `${count.good} Baik` : null,
            count.minor > 0 ? `${count.minor} Rusak ringan` : null,
            count.major > 0 ? `${count.major} Rusak berat` : null,
        ]
            .filter(Boolean)
            .join(' · ') || '0'
    );
}
