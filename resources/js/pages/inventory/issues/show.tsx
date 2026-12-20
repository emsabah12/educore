import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { ConfirmAction } from '@/components/confirm-action';
import { formatDate, formatNumber } from '@/components/inventory/format';
import { Button } from '@/components/ui/button';

type Props = {
    issue: {
        id: string;
        issued_on: string;
        warehouse: string;
        organization: string;
        recipient: string;
        recipient_is_employee: boolean;
        purpose: string;
        request_id: string | null;
        created_by: string | null;
        voided: boolean;
        voided_at: string | null;
        voided_by: string | null;
        void_reason: string | null;
    };
    lines: {
        supply: string;
        unit: string;
        quantity: number;
        balance_id: string | null;
    }[];
    canManage: boolean;
};

/**
 * Detail barang keluar (PRD-013 §8.4, IV-4b). Tidak bisa diubah; salah catat → Batalkan (alasan), stok kembali.
 * Bila berasal dari permintaan, pembatalan mengembalikan permintaan ke Diajukan agar bisa diserahkan ulang.
 */
export default function InventoryIssueShow({ issue, lines, canManage }: Props) {
    return (
        <>
            <Head title={`Barang keluar ${formatDate(issue.issued_on)}`} />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/stok?tab=keluar"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke barang keluar
                </Link>

                {issue.voided && (
                    <div className="rounded-lg border border-destructive/30 bg-destructive/5 px-4 py-3 text-sm">
                        <p className="font-semibold">Dibatalkan</p>
                        <p className="text-muted-foreground">
                            {formatDate(issue.voided_at)}
                            {issue.voided_by ? ` oleh ${issue.voided_by}` : ''}
                            {issue.void_reason ? ` · ${issue.void_reason}` : ''}
                            . Stok sudah dikembalikan.
                        </p>
                    </div>
                )}

                <section className="space-y-4 rounded-xl border p-5">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="min-w-0">
                            <p className="text-sm text-muted-foreground">
                                Barang keluar · {formatDate(issue.issued_on)}
                            </p>
                            <h1 className="text-2xl font-semibold break-words">
                                {issue.recipient}
                            </h1>
                            <p className="text-sm text-muted-foreground">
                                {issue.recipient_is_employee
                                    ? 'Pegawai'
                                    : 'Penerima bukan pegawai'}
                            </p>
                        </div>
                        {canManage && !issue.voided && (
                            <ConfirmAction
                                trigger={
                                    <Button variant="outline">Batalkan</Button>
                                }
                                title="Batalkan barang keluar?"
                                description={
                                    issue.request_id
                                        ? 'Stok dikembalikan ke gudang dan permintaan terkait kembali berstatus Diajukan.'
                                        : 'Stok dikembalikan ke gudang. Catatan tetap tersimpan sebagai dibatalkan.'
                                }
                                action={`/sarpras/keluar/${issue.id}/batalkan`}
                                confirmLabel="Batalkan barang keluar"
                                errorBag={`void-${issue.id}`}
                                reason={{
                                    label: 'Alasan pembatalan',
                                    max: 300,
                                    placeholder: 'mis. Salah catat jumlah',
                                    required: true,
                                }}
                            />
                        )}
                    </div>
                    <dl className="grid gap-3 text-sm sm:grid-cols-2">
                        <Detail label="Keperluan" value={issue.purpose} />
                        <Detail
                            label="Gudang"
                            value={`${issue.warehouse} · ${issue.organization}`}
                        />
                        <Detail
                            label="Dicatat oleh"
                            value={issue.created_by ?? '—'}
                        />
                        {issue.request_id && (
                            <Detail
                                label="Asal"
                                value={
                                    canManage ? (
                                        <Link
                                            href={`/sarpras/permintaan/${issue.request_id}`}
                                            className="text-primary hover:underline"
                                        >
                                            Permintaan barang
                                        </Link>
                                    ) : (
                                        'Permintaan barang'
                                    )
                                }
                            />
                        )}
                    </dl>
                </section>

                <section className="rounded-xl border">
                    <h2 className="p-4 text-base font-semibold">
                        Barang ({lines.length})
                    </h2>
                    <ul className="divide-y border-t">
                        {lines.map((line) => (
                            <li
                                key={line.supply}
                                className="flex items-center justify-between gap-3 p-4"
                            >
                                {line.balance_id ? (
                                    <Link
                                        href={`/sarpras/stok/${line.balance_id}`}
                                        className="min-w-0 font-medium break-words text-primary hover:underline"
                                    >
                                        {line.supply}
                                    </Link>
                                ) : (
                                    <span className="min-w-0 font-medium break-words">
                                        {line.supply}
                                    </span>
                                )}
                                <span className="shrink-0 font-semibold">
                                    {formatNumber(line.quantity)}{' '}
                                    <span className="font-normal text-muted-foreground">
                                        {line.unit}
                                    </span>
                                </span>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </>
    );
}

function Detail({ label, value }: { label: string; value: React.ReactNode }) {
    return (
        <div className="min-w-0">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium break-words">{value}</dd>
        </div>
    );
}
