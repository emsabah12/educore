import { Link } from '@inertiajs/react';
import { formatDate, formatRupiah } from '@/components/inventory/format';
import { cn } from '@/lib/utils';

/** Satu baris pengajuan penghapusan (PRD-013 §11, IV-7a). */
export type WriteoffRow = {
    id: string;
    number: string;
    organization: string;
    reason: string;
    reason_label: string;
    items: number;
    first_item: string;
    total_value: number;
    status: string;
    status_label: string;
    submitter: string | null;
    created_at: string;
    can_decide: boolean;
};

const TONE: Record<string, string> = {
    DIAJUKAN:
        'bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-200',
    MENUNGGU_YAYASAN:
        'bg-orange-100 text-orange-900 dark:bg-orange-950/60 dark:text-orange-200',
    DISETUJUI:
        'bg-emerald-100 text-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-200',
    DITOLAK: 'bg-red-100 text-red-900 dark:bg-red-950/60 dark:text-red-200',
};

export function WriteoffStatusBadge({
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

export function WriteoffList({
    rows,
    empty,
}: {
    rows: WriteoffRow[];
    empty: string;
}) {
    if (rows.length === 0) {
        return (
            <p className="p-6 text-center text-sm text-muted-foreground">
                {empty}
            </p>
        );
    }

    return (
        <ul className="divide-y">
            {rows.map((row) => (
                <li key={row.id}>
                    <Link
                        href={`/sarpras/penghapusan/${row.id}`}
                        className="flex items-start justify-between gap-3 p-4 hover:bg-muted/40"
                    >
                        <div className="min-w-0 space-y-1">
                            <p className="font-mono text-xs text-muted-foreground">
                                {row.number}
                            </p>
                            <p className="font-semibold break-words">
                                {row.first_item}
                                {row.items > 1 &&
                                    ` + ${row.items - 1} barang lain`}
                            </p>
                            <p className="text-sm break-words text-muted-foreground">
                                {row.reason_label} ·{' '}
                                {formatRupiah(row.total_value)}
                            </p>
                            <p className="text-xs break-words text-muted-foreground">
                                {row.organization}
                                {row.submitter &&
                                    ` · diajukan ${row.submitter}`}
                            </p>
                        </div>
                        <div className="flex shrink-0 flex-col items-end gap-1 text-right">
                            <WriteoffStatusBadge
                                status={row.status}
                                label={row.status_label}
                            />
                            {row.can_decide && (
                                <span className="text-xs font-medium text-primary">
                                    Perlu keputusan Anda
                                </span>
                            )}
                            <span className="text-xs text-muted-foreground">
                                {formatDate(row.created_at)}
                            </span>
                        </div>
                    </Link>
                </li>
            ))}
        </ul>
    );
}
