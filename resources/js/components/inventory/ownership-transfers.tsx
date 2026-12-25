import { Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Landmark } from 'lucide-react';
import type { Option } from '@/components/inventory/asset';
import { formatDate, formatNumber } from '@/components/inventory/format';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

export type OwnershipTransferStatus =
    | 'DIAJUKAN'
    | 'DITERIMA'
    | 'DITOLAK'
    | 'DIBATALKAN';

export type OwnershipTransferRow = {
    id: string;
    number: string;
    from: string;
    to: string;
    items: number;
    quantity: number;
    total_value: number;
    status: OwnershipTransferStatus;
    status_label: string;
    submitter: string | null;
    created_at: string;
    awaiting_me: boolean;
};

export type OwnershipTabData = {
    status: string | null;
    rows: OwnershipTransferRow[];
    page: { current: number; last: number; total: number };
    pending: number;
    statuses: Option[];
};

const BASE = '/sarpras/mutasi';

/** Lencana status pengajuan pindah kepemilikan. */
export function OwnershipStatusBadge({
    status,
    label,
}: {
    status: OwnershipTransferStatus;
    label: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap',
                status === 'DIAJUKAN'
                    ? 'bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-200'
                    : status === 'DITERIMA'
                      ? 'bg-emerald-100 text-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-200'
                      : 'bg-muted text-muted-foreground',
            )}
        >
            {label}
        </span>
    );
}

/**
 * Tab "Pindah kepemilikan" di Sarpras → Mutasi (PRD-013 §16.5): pengajuan yang melibatkan lembaga saya (asal atau
 * tujuan), terbaru dulu. Yang menunggu diterima lembaga saya disorot.
 */
export function OwnershipTransfersTab({ data }: { data: OwnershipTabData }) {
    const visit = (next: { pk_status?: string | null; pk_hal?: number }) =>
        router.get(
            BASE,
            Object.fromEntries(
                Object.entries({
                    tab: 'kepemilikan',
                    pk_status: data.status,
                    ...next,
                }).filter(
                    ([key, value]) =>
                        value !== null &&
                        value !== '' &&
                        !(key === 'pk_hal' && value === 1),
                ),
            ),
            { preserveState: true, preserveScroll: true },
        );

    return (
        <section className="rounded-xl border">
            <div className="grid gap-3 p-4 sm:grid-cols-2">
                <label className="grid gap-1.5 text-sm font-medium">
                    Status
                    <select
                        className={selectClass}
                        value={data.status ?? ''}
                        onChange={(event) =>
                            visit({
                                pk_status: event.target.value || null,
                                pk_hal: 1,
                            })
                        }
                    >
                        <option value="">Semua status</option>
                        {data.statuses.map((status) => (
                            <option key={status.value} value={status.value}>
                                {status.label}
                            </option>
                        ))}
                    </select>
                </label>
            </div>

            {data.rows.length === 0 ? (
                <p className="border-t p-6 text-center text-sm text-muted-foreground">
                    {data.status
                        ? 'Tidak ada pengajuan yang cocok dengan saringan.'
                        : 'Belum ada pengajuan pindah kepemilikan. Ajukan dari halaman Aset.'}
                </p>
            ) : (
                <ul className="divide-y border-t">
                    {data.rows.map((row) => (
                        <li key={row.id}>
                            <Link
                                href={`${BASE}/kepemilikan/${row.id}`}
                                className={cn(
                                    'flex items-start gap-3 p-4 hover:bg-muted/40',
                                    row.awaiting_me &&
                                        'bg-amber-50/60 dark:bg-amber-950/20',
                                )}
                            >
                                <div className="grid size-10 shrink-0 place-items-center rounded-md bg-accent text-accent-foreground">
                                    <Landmark
                                        className="size-5"
                                        aria-hidden="true"
                                    />
                                </div>
                                <div className="min-w-0 flex-1 space-y-1">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <span className="font-mono text-sm font-medium text-primary">
                                            {row.number}
                                        </span>
                                        <OwnershipStatusBadge
                                            status={row.status}
                                            label={row.status_label}
                                        />
                                    </div>
                                    <p className="font-medium break-words">
                                        {row.from} → {row.to}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        {formatNumber(row.items)} barang ·{' '}
                                        {formatNumber(row.quantity)} buah
                                        {row.awaiting_me &&
                                            ' · menunggu keputusan Anda'}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {formatDate(
                                            row.created_at.slice(0, 10),
                                        )}
                                        {row.submitter
                                            ? ` · ${row.submitter}`
                                            : ''}
                                    </p>
                                </div>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}

            {data.page.last > 1 && (
                <nav
                    aria-label="Halaman pindah kepemilikan"
                    className="flex flex-wrap items-center justify-between gap-3 border-t p-4 text-sm"
                >
                    <span className="text-muted-foreground">
                        Halaman {data.page.current} dari {data.page.last} ·{' '}
                        {formatNumber(data.page.total)} pengajuan
                    </span>
                    <div className="flex gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            disabled={data.page.current <= 1}
                            onClick={() =>
                                visit({ pk_hal: data.page.current - 1 })
                            }
                        >
                            <ChevronLeft />
                            Sebelumnya
                        </Button>
                        <Button
                            variant="outline"
                            size="sm"
                            disabled={data.page.current >= data.page.last}
                            onClick={() =>
                                visit({ pk_hal: data.page.current + 1 })
                            }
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
