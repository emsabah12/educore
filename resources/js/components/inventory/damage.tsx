import { Link } from '@inertiajs/react';
import { AssetCode } from '@/components/inventory/asset';
import { formatDate, formatNumber } from '@/components/inventory/format';
import { cn } from '@/lib/utils';

/** Satu baris laporan kerusakan (PRD-013 §10.1, IV-6a). */
export type DamageRow = {
    id: string;
    code: string;
    asset: string;
    tracking: string;
    organization: string;
    location: string;
    reporter: string;
    severity: string;
    severity_label: string;
    quantity: number;
    status: string;
    status_label: string;
    created_at: string;
    decided_at: string | null;
};

export type DamageDetail = DamageRow & {
    asset_id: string;
    organization_id: string;
    description: string;
    reject_reason: string | null;
    accepted_severity_label: string | null;
    accepted_quantity: number | null;
    decider: string | null;
    asset_qty: { good: number; minor: number; major: number };
    asset_loaned: number;
    asset_status: string;
    asset_status_label: string;
};

export type DamagePhoto = { id: string; position: number };

const STATUS_TONE: Record<string, string> = {
    DILAPORKAN:
        'bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-200',
    DITERIMA:
        'bg-emerald-100 text-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-200',
    DITOLAK: 'bg-red-100 text-red-900 dark:bg-red-950/60 dark:text-red-200',
};

export function DamageStatusBadge({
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
                STATUS_TONE[status] ?? 'bg-muted text-muted-foreground',
            )}
        >
            {label}
        </span>
    );
}

/** "Rusak berat · 5 buah" (kolektif) atau "Rusak ringan" (per unit). */
export function severityText(row: {
    severity_label: string;
    quantity: number;
    tracking: string;
}): string {
    return row.tracking === 'KOLEKTIF'
        ? `${row.severity_label} · ${formatNumber(row.quantity)} buah`
        : row.severity_label;
}

/** Daftar laporan (kartu satu kolom, nyaman di HP). */
export function DamageList({
    rows,
    href,
    showReporter = true,
    empty,
}: {
    rows: DamageRow[];
    href: (row: DamageRow) => string;
    showReporter?: boolean;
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
                        href={href(row)}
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
                                {severityText(row)} · {row.location}
                            </p>
                            {showReporter && (
                                <p className="text-xs break-words text-muted-foreground">
                                    Pelapor: {row.reporter}
                                </p>
                            )}
                        </div>
                        <div className="flex shrink-0 flex-col items-end gap-1 text-right">
                            <DamageStatusBadge
                                status={row.status}
                                label={row.status_label}
                            />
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

/** Ringkasan satu laporan: barang, tingkat, uraian, foto, hasil verifikasi. */
export function DamageSummary({
    report,
    photos,
    children,
}: {
    report: DamageDetail;
    photos: DamagePhoto[];
    children?: React.ReactNode;
}) {
    const photoUrl = (photo: DamagePhoto) =>
        `/sarpras/kerusakan/${report.id}/foto/${photo.id}`;

    return (
        <section className="space-y-4 rounded-xl border p-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0 space-y-1">
                    <p className="text-sm text-muted-foreground">
                        Laporan kerusakan · {formatDate(report.created_at)}
                    </p>
                    <h1 className="text-2xl font-semibold break-words">
                        {report.asset}
                    </h1>
                    <p className="font-mono text-sm text-muted-foreground">
                        <AssetCode code={report.code} />
                    </p>
                    <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                        <DamageStatusBadge
                            status={report.status}
                            label={report.status_label}
                        />
                        <span className="break-words">
                            {report.organization}
                        </span>
                    </div>
                </div>
                {children && (
                    <div className="flex flex-wrap gap-2">{children}</div>
                )}
            </div>

            <dl className="grid gap-3 text-sm sm:grid-cols-2">
                <Field label="Tingkat yang dilaporkan">
                    {severityText(report)}
                </Field>
                <Field label="Lokasi">{report.location}</Field>
                <Field label="Pelapor">{report.reporter}</Field>
                {report.decided_at && (
                    <Field label="Diproses">
                        {formatDate(report.decided_at)}
                        {report.decider ? ` · ${report.decider}` : ''}
                    </Field>
                )}
                {report.accepted_severity_label && (
                    <Field label="Hasil pengecekan">
                        {report.tracking === 'KOLEKTIF'
                            ? `${report.accepted_severity_label} · ${formatNumber(report.accepted_quantity ?? 0)} buah`
                            : report.accepted_severity_label}
                    </Field>
                )}
                {report.reject_reason && (
                    <Field label="Alasan ditolak" wide>
                        {report.reject_reason}
                    </Field>
                )}
                <Field label="Uraian kerusakan" wide>
                    <span className="whitespace-pre-line">
                        {report.description}
                    </span>
                </Field>
            </dl>

            {photos.length > 0 && (
                <div className="grid grid-cols-3 gap-2 sm:max-w-md">
                    {photos.map((photo) => (
                        <a
                            key={photo.id}
                            href={photoUrl(photo)}
                            target="_blank"
                            rel="noreferrer"
                            className="block aspect-square overflow-hidden rounded-lg border bg-muted"
                        >
                            <img
                                src={photoUrl(photo)}
                                alt={`Foto kerusakan ${photo.position}`}
                                loading="lazy"
                                className="size-full object-cover"
                            />
                        </a>
                    ))}
                </div>
            )}
        </section>
    );
}

function Field({
    label,
    wide = false,
    children,
}: {
    label: string;
    wide?: boolean;
    children: React.ReactNode;
}) {
    return (
        <div className={cn('min-w-0', wide && 'sm:col-span-2')}>
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium break-words">{children}</dd>
        </div>
    );
}
