import { Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import type { Option } from '@/components/inventory/asset';
import { formatDate, formatNumber } from '@/components/inventory/format';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

export type IssueRow = {
    id: string;
    issued_on: string;
    warehouse: string;
    organization: string;
    recipient: string;
    purpose: string;
    lines: number;
    from_request: boolean;
    voided: boolean;
};

export type IssuePage = {
    rows: IssueRow[];
    page: { current: number; last: number; total: number };
};

export type RequestRow = {
    id: string;
    created_at: string | null;
    status: string;
    status_label: string;
    requester: string;
    organization: string;
    lines: number;
};

export type RequestDetail = {
    id: string;
    status: string;
    status_label: string;
    organization: string;
    requester: string;
    note: string | null;
    created_at: string | null;
    decided_by: string | null;
    decided_at: string | null;
    reject_reason: string | null;
    issue_id: string | null;
};

export type RequestLine = {
    id: string;
    supply_id: string;
    supply: string;
    unit: string;
    quantity: number;
    quantity_given: number | null;
};

const STATUS_TONE: Record<string, string> = {
    DIAJUKAN:
        'bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-200',
    DISERAHKAN:
        'bg-emerald-100 text-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-200',
    DITOLAK: 'bg-red-100 text-red-900 dark:bg-red-950/60 dark:text-red-200',
    DIBATALKAN: 'bg-muted text-muted-foreground',
};

/** Lencana "Menipis": saldo ≤ stok minimum (§8.6). */
export function LowStockBadge() {
    return (
        <span className="inline-flex shrink-0 items-center rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900 dark:bg-amber-950/60 dark:text-amber-200">
            Menipis
        </span>
    );
}

/** Lencana status permintaan barang (§8.5). */
export function RequestStatusBadge({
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
                STATUS_TONE[status] ?? STATUS_TONE.DIBATALKAN,
            )}
        >
            {label}
        </span>
    );
}

/**
 * Tab "Keluar" di Stok habis pakai (PRD-013 §8.4, IV-4b): catatan barang keluar terbaru, 25 per halaman (`?hk=`).
 */
export function IssuesTab({ issues }: { issues: IssuePage }) {
    const go = (page: number) =>
        router.get(
            '/sarpras/stok',
            { tab: 'keluar', ...(page > 1 ? { hk: page } : {}) },
            { preserveState: true, preserveScroll: true },
        );

    return (
        <section className="rounded-xl border">
            {issues.rows.length === 0 ? (
                <p className="p-6 text-center text-sm text-muted-foreground">
                    Belum ada barang keluar.
                </p>
            ) : (
                <ul className="divide-y">
                    {issues.rows.map((row) => (
                        <li key={row.id}>
                            <Link
                                href={`/sarpras/keluar/${row.id}`}
                                className="flex items-start justify-between gap-3 p-4 hover:bg-muted/40"
                            >
                                <div className="min-w-0 space-y-1">
                                    <p
                                        className={cn(
                                            'font-semibold break-words',
                                            row.voided &&
                                                'text-muted-foreground line-through',
                                        )}
                                    >
                                        {row.recipient}
                                    </p>
                                    <p className="text-sm break-words text-muted-foreground">
                                        {row.purpose}
                                    </p>
                                    <p className="text-xs break-words text-muted-foreground">
                                        {formatDate(row.issued_on)} ·{' '}
                                        {row.warehouse} · {row.organization}
                                    </p>
                                </div>
                                <div className="flex shrink-0 flex-col items-end gap-1 text-right">
                                    <span className="text-sm font-semibold">
                                        {formatNumber(row.lines)} barang
                                    </span>
                                    {row.voided ? (
                                        <span className="rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground">
                                            Dibatalkan
                                        </span>
                                    ) : (
                                        row.from_request && (
                                            <span className="rounded-full bg-primary/10 px-2 py-0.5 text-xs text-primary">
                                                Dari permintaan
                                            </span>
                                        )
                                    )}
                                </div>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}

            {issues.page.last > 1 && (
                <nav
                    aria-label="Halaman barang keluar"
                    className="flex flex-wrap items-center justify-between gap-3 border-t p-4 text-sm"
                >
                    <span className="text-muted-foreground">
                        Halaman {issues.page.current} dari {issues.page.last}
                    </span>
                    <div className="flex gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            disabled={issues.page.current <= 1}
                            onClick={() => go(issues.page.current - 1)}
                        >
                            <ChevronLeft />
                            Sebelumnya
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            disabled={issues.page.current >= issues.page.last}
                            onClick={() => go(issues.page.current + 1)}
                        >
                            Berikutnya
                            <ChevronRight />
                        </Button>
                    </div>
                </nav>
            )}
        </section>
    );
}

/**
 * Tab "Permintaan" di Stok habis pakai (PRD-013 §8.5, IV-4b): antrean permintaan pegawai untuk petugas, Diajukan
 * paling atas. Saring status lewat `?status=`.
 */
export function RequestsTab({
    requests,
    status,
    statuses,
}: {
    requests: RequestRow[];
    status: string | null;
    statuses: Option[];
}) {
    return (
        <section className="rounded-xl border">
            <div className="flex flex-wrap items-center justify-between gap-3 p-4">
                <p className="text-sm text-muted-foreground">
                    Permintaan dari pegawai lembaga yang Anda kelola.
                </p>
                <select
                    aria-label="Status permintaan"
                    className={cn(selectClass, 'sm:w-48')}
                    value={status ?? ''}
                    onChange={(event) =>
                        router.get(
                            '/sarpras/stok',
                            {
                                tab: 'permintaan',
                                ...(event.target.value
                                    ? { status: event.target.value }
                                    : {}),
                            },
                            { preserveState: true, preserveScroll: true },
                        )
                    }
                >
                    <option value="">Semua status</option>
                    {statuses.map((item) => (
                        <option key={item.value} value={item.value}>
                            {item.label}
                        </option>
                    ))}
                </select>
            </div>
            {requests.length === 0 ? (
                <p className="border-t p-6 text-center text-sm text-muted-foreground">
                    {status === null
                        ? 'Belum ada permintaan barang.'
                        : 'Tidak ada permintaan dengan status ini.'}
                </p>
            ) : (
                <ul className="divide-y border-t">
                    {requests.map((row) => (
                        <li key={row.id}>
                            <Link
                                href={`/sarpras/permintaan/${row.id}`}
                                className="flex items-start justify-between gap-3 p-4 hover:bg-muted/40"
                            >
                                <div className="min-w-0 space-y-1">
                                    <p className="font-semibold break-words">
                                        {row.requester}
                                    </p>
                                    <p className="text-sm break-words text-muted-foreground">
                                        {formatNumber(row.lines)} barang ·{' '}
                                        {row.organization}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        Diajukan {formatDate(row.created_at)}
                                    </p>
                                </div>
                                <RequestStatusBadge
                                    status={row.status}
                                    label={row.status_label}
                                />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

/** Ringkasan permintaan (dipakai petugas & pengaju). */
export function RequestSummary({
    request,
    children,
}: {
    request: RequestDetail;
    children?: React.ReactNode;
}) {
    return (
        <section className="space-y-4 rounded-xl border p-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0 space-y-1">
                    <p className="text-sm text-muted-foreground">
                        Permintaan barang · {formatDate(request.created_at)}
                    </p>
                    <h1 className="text-2xl font-semibold break-words">
                        {request.requester}
                    </h1>
                    <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                        <RequestStatusBadge
                            status={request.status}
                            label={request.status_label}
                        />
                        <span className="break-words">
                            {request.organization}
                        </span>
                    </div>
                </div>
                {children && (
                    <div className="flex flex-wrap gap-2">{children}</div>
                )}
            </div>
            {(request.note || request.decided_at || request.reject_reason) && (
                <dl className="grid gap-3 text-sm sm:grid-cols-2">
                    {request.note && (
                        <div className="min-w-0">
                            <dt className="text-muted-foreground">Catatan</dt>
                            <dd className="font-medium break-words">
                                {request.note}
                            </dd>
                        </div>
                    )}
                    {request.decided_at && (
                        <div className="min-w-0">
                            <dt className="text-muted-foreground">Diproses</dt>
                            <dd className="font-medium break-words">
                                {formatDate(request.decided_at)}
                                {request.decided_by
                                    ? ` · ${request.decided_by}`
                                    : ''}
                            </dd>
                        </div>
                    )}
                    {request.reject_reason && (
                        <div className="min-w-0 sm:col-span-2">
                            <dt className="text-muted-foreground">
                                Alasan ditolak
                            </dt>
                            <dd className="font-medium break-words">
                                {request.reject_reason}
                            </dd>
                        </div>
                    )}
                </dl>
            )}
        </section>
    );
}

/** Daftar baris permintaan: diminta & (bila sudah diserahkan) diberikan. */
export function RequestLines({ lines }: { lines: RequestLine[] }) {
    return (
        <section className="rounded-xl border">
            <h2 className="p-4 text-base font-semibold">
                Barang ({lines.length})
            </h2>
            <ul className="divide-y border-t">
                {lines.map((line) => (
                    <li
                        key={line.id}
                        className="flex items-start justify-between gap-3 p-4"
                    >
                        <span className="min-w-0 font-medium break-words">
                            {line.supply}
                        </span>
                        <span className="shrink-0 text-right text-sm">
                            <span className="block">
                                Diminta{' '}
                                <span className="font-semibold">
                                    {formatNumber(line.quantity)}
                                </span>{' '}
                                {line.unit}
                            </span>
                            {line.quantity_given !== null && (
                                <span className="block text-muted-foreground">
                                    Diberikan{' '}
                                    <span className="font-semibold text-foreground">
                                        {formatNumber(line.quantity_given)}
                                    </span>
                                </span>
                            )}
                        </span>
                    </li>
                ))}
            </ul>
        </section>
    );
}
