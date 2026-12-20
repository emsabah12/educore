import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { formatDate, formatNumber } from '@/components/inventory/format';
import type { ReturnItem } from '@/components/inventory/loan';
import {
    LateBadge,
    LoanStatusBadge,
    ReturnDialog,
} from '@/components/inventory/loan';
import { Button } from '@/components/ui/button';

type Item = ReturnItem & {
    asset_id: string;
    returned_on: string | null;
    returned: { good: number; minor: number; major: number } | null;
    note: string | null;
};

type Props = {
    loan: {
        id: string;
        borrower: string;
        borrower_kind_label: string;
        responsible: string | null;
        organization: string;
        loaned_on: string | null;
        due_on: string;
        finished_on: string | null;
        status: string;
        status_label: string;
        late: boolean;
        purpose: string;
        created_by: string | null;
    };
    items: Item[];
    canManage: boolean;
    today: string;
};

/**
 * Detail peminjaman (PRD-013 §9.4): peminjam, penanggung jawab, barang & status kembalinya. Petugas mengembalikan
 * per barang atau semua sekaligus (pop-up kondisi). Catatan peminjaman tidak bisa diubah atau dihapus.
 */
export default function InventoryLoanShow({
    loan,
    items,
    canManage,
    today,
}: Props) {
    const outstanding = items.filter((item) => item.returned_on === null);
    const [returning, setReturning] = useState<ReturnItem[] | null>(null);
    const canReturn = canManage && loan.status === 'DIPINJAM';

    return (
        <>
            <Head title={`Peminjaman ${loan.borrower}`} />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/peminjaman"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke peminjaman
                </Link>

                <section className="space-y-4 rounded-xl border p-5">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="min-w-0 space-y-1">
                            <p className="text-sm text-muted-foreground">
                                Peminjaman · {loan.borrower_kind_label}
                            </p>
                            <h1 className="text-2xl font-semibold break-words">
                                {loan.borrower}
                            </h1>
                            <div className="flex flex-wrap items-center gap-2">
                                <LoanStatusBadge
                                    status={loan.status}
                                    label={loan.status_label}
                                />
                                {loan.late && <LateBadge />}
                            </div>
                        </div>
                        {canReturn && outstanding.length > 1 && (
                            <Button onClick={() => setReturning(outstanding)}>
                                <Undo2 />
                                Kembalikan semua
                            </Button>
                        )}
                    </div>
                    <dl className="grid gap-3 text-sm sm:grid-cols-2">
                        <Detail label="Untuk kegiatan" value={loan.purpose} />
                        <Detail
                            label="Lembaga pemilik"
                            value={loan.organization}
                        />
                        <Detail
                            label="Tanggal serah"
                            value={formatDate(loan.loaned_on)}
                        />
                        <Detail
                            label={
                                loan.status === 'SELESAI'
                                    ? 'Batas kembali (selesai)'
                                    : 'Batas kembali'
                            }
                            value={
                                loan.status === 'SELESAI'
                                    ? `${formatDate(loan.due_on)} (${formatDate(loan.finished_on)})`
                                    : formatDate(loan.due_on)
                            }
                        />
                        {loan.responsible && (
                            <Detail
                                label="Penanggung jawab"
                                value={loan.responsible}
                            />
                        )}
                        <Detail
                            label="Dicatat oleh"
                            value={loan.created_by ?? '—'}
                        />
                    </dl>
                </section>

                <section className="rounded-xl border">
                    <h2 className="p-4 text-base font-semibold">
                        Barang ({items.length})
                    </h2>
                    <ul className="divide-y border-t">
                        {items.map((item) => (
                            <li
                                key={item.id}
                                className="flex flex-wrap items-start justify-between gap-3 p-4"
                            >
                                <div className="min-w-0 space-y-0.5">
                                    <Link
                                        href={`/sarpras/aset/${item.asset_id}`}
                                        className="font-mono text-xs text-primary hover:underline"
                                    >
                                        {item.code}
                                    </Link>
                                    <p className="font-medium break-words">
                                        {item.name}
                                        {item.tracking === 'KOLEKTIF' &&
                                            ` · ${formatNumber(item.quantity)} buah`}
                                    </p>
                                    {item.returned && (
                                        <p className="text-sm text-muted-foreground">
                                            Kembali{' '}
                                            {formatDate(item.returned_on)}:{' '}
                                            {conditionSummary(item.returned)}
                                            {item.note ? ` · ${item.note}` : ''}
                                        </p>
                                    )}
                                </div>
                                {item.returned_on === null ? (
                                    canReturn ? (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            onClick={() => setReturning([item])}
                                        >
                                            Kembalikan
                                        </Button>
                                    ) : (
                                        <span className="text-sm text-muted-foreground">
                                            Belum kembali
                                        </span>
                                    )
                                ) : (
                                    <span className="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-200">
                                        Sudah kembali
                                    </span>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            </div>

            {canReturn && loan.loaned_on && returning && (
                <ReturnDialog
                    key={returning.map((item) => item.id).join(',')}
                    loanId={loan.id}
                    items={returning}
                    open
                    onOpenChange={(open) => !open && setReturning(null)}
                    today={today}
                    loanedOn={loan.loaned_on}
                />
            )}
        </>
    );
}

function conditionSummary(returned: {
    good: number;
    minor: number;
    major: number;
}): string {
    return (
        [
            [returned.good, 'Baik'],
            [returned.minor, 'Rusak ringan'],
            [returned.major, 'Rusak berat'],
        ] as const
    )
        .filter(([count]) => count > 0)
        .map(([count, label]) => `${formatNumber(count)} ${label}`)
        .join(', ');
}

function Detail({ label, value }: { label: string; value: React.ReactNode }) {
    return (
        <div className="min-w-0">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium break-words">{value}</dd>
        </div>
    );
}
