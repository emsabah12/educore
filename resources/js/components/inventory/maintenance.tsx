import { Link } from '@inertiajs/react';
import { AssetCode } from '@/components/inventory/asset';
import { formatDate, formatNumber } from '@/components/inventory/format';
import { cn } from '@/lib/utils';

/** Satu baris perawatan (PRD-013 §10.2, IV-6b). */
export type MaintenanceRow = {
    id: string;
    code: string;
    asset: string;
    tracking: string;
    organization: string;
    location: string;
    kind: string;
    kind_label: string;
    quantity: number;
    handled_by: string;
    status: string;
    status_label: string;
    started_on: string;
    finished_on: string | null;
};

export type ConditionCount = { good: number; minor: number; major: number };

export type MaintenanceDetail = MaintenanceRow & {
    asset_id: string;
    report_id: string | null;
    qty: ConditionCount;
    result: ConditionCount | null;
    cost: number | null;
    document_number: string | null;
    has_invoice: boolean;
    note: string | null;
    cancel_reason: string | null;
    creator: string | null;
    finisher: string | null;
};

const TONE: Record<string, string> = {
    BERJALAN:
        'bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-200',
    SELESAI:
        'bg-emerald-100 text-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-200',
};

export function MaintenanceStatusBadge({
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

/** "2 Rusak ringan · 1 Rusak berat" (kosong dilewati). */
export function conditionText(count: ConditionCount): string {
    return [
        count.good > 0 ? `${formatNumber(count.good)} Baik` : null,
        count.minor > 0 ? `${formatNumber(count.minor)} Rusak ringan` : null,
        count.major > 0 ? `${formatNumber(count.major)} Rusak berat` : null,
    ]
        .filter(Boolean)
        .join(' · ');
}

export function MaintenanceList({
    rows,
    empty,
}: {
    rows: MaintenanceRow[];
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
                        href={`/sarpras/perawatan/${row.id}`}
                        className="flex items-start justify-between gap-3 p-4 hover:bg-muted/40"
                    >
                        <div className="min-w-0 space-y-1">
                            <p className="font-mono text-xs text-muted-foreground">
                                <AssetCode code={row.code} />
                            </p>
                            <p className="font-semibold break-words">
                                {row.asset}
                            </p>
                            <p className="text-sm break-words text-muted-foreground">
                                {row.kind_label}
                                {row.tracking === 'KOLEKTIF' &&
                                    ` · ${formatNumber(row.quantity)} buah`}{' '}
                                · {row.handled_by}
                            </p>
                            <p className="text-xs break-words text-muted-foreground">
                                {row.location}
                            </p>
                        </div>
                        <div className="flex shrink-0 flex-col items-end gap-1 text-right">
                            <MaintenanceStatusBadge
                                status={row.status}
                                label={row.status_label}
                            />
                            <span className="text-xs text-muted-foreground">
                                {formatDate(row.finished_on ?? row.started_on)}
                            </span>
                        </div>
                    </Link>
                </li>
            ))}
        </ul>
    );
}
