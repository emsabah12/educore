import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, ClipboardList, LoaderCircle } from 'lucide-react';
import { useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { formatDate, formatNumber } from '@/components/inventory/format';
import type { SupplyCountRow } from '@/components/inventory/supply-count';
import { CountStatusBadge } from '@/components/inventory/supply-count';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

type ReviewItem = {
    id: string;
    supply: string;
    unit: string;
    counted_qty: number | null;
    system_qty: number | null;
    difference: number | null;
    current: number;
    after: number;
    capped: boolean;
    adjustment: number | null;
};

type Props = {
    count: SupplyCountRow;
    canManage: boolean;
    canFill: boolean;
    review: ReviewItem[] | null;
};

const signed = (value: number) =>
    value > 0 ? `+${formatNumber(value)}` : formatNumber(value);

/**
 * Detail sesi hitung stok (PRD-013 IV-11 §15.4): progres, tinjauan petugas (saldo saat dihitung, jumlah fisik,
 * selisih, saldo sesudah), tutup & terapkan, batalkan; sesudah ditutup berisi hasil per barang.
 */
export default function SupplyCountShow({
    count,
    canManage,
    canFill,
    review,
}: Props) {
    const [cancelling, setCancelling] = useState(false);
    const running = count.status === 'BERJALAN';
    const rows = review ?? [];
    const summary = {
        same: rows.filter((row) => row.difference === 0).length,
        more: rows.filter((row) => (row.difference ?? 0) > 0).length,
        less: rows.filter((row) => (row.difference ?? 0) < 0).length,
        uncounted: rows.filter((row) => row.counted_qty === null).length,
    };

    return (
        <>
            <Head title={`Hitung stok ${count.number}`} />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/stok?tab=hitung"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Hitung stok
                </Link>
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <Heading
                        title={`Hitung stok ${count.warehouse}`}
                        description={`${count.number} · ${count.organization} · mulai ${formatDate(count.started_on)}`}
                    />
                    <CountStatusBadge status={count.status} />
                </div>
                {count.note && <p className="text-sm">{count.note}</p>}
                {count.cancel_reason && (
                    <p className="rounded-xl border p-3 text-sm">
                        Dibatalkan: {count.cancel_reason}
                    </p>
                )}

                <section className="flex flex-wrap items-center gap-2 rounded-xl border p-4 text-sm">
                    <span>
                        {formatNumber(count.counted)} dari{' '}
                        {formatNumber(count.items)} barang dihitung
                    </span>
                    {count.done && (
                        <Badge variant="secondary">Selesai dihitung</Badge>
                    )}
                    <div className="ml-auto flex flex-wrap gap-2">
                        {canFill && (
                            <Button asChild size="sm">
                                <Link
                                    href={`/sarpras/hitung-stok/${count.id}/lembar`}
                                >
                                    <ClipboardList />
                                    Buka lembar hitung
                                </Link>
                            </Button>
                        )}
                        {canManage && running && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => setCancelling(true)}
                            >
                                Batalkan
                            </Button>
                        )}
                    </div>
                </section>

                {review !== null && (
                    <section className="space-y-3">
                        <h2 className="text-base font-semibold">
                            {running ? 'Tinjauan sebelum ditutup' : 'Hasil'}
                        </h2>
                        <div className="flex flex-wrap gap-2 text-sm">
                            <Badge variant="secondary">
                                {summary.same} sesuai
                            </Badge>
                            <Badge variant="secondary">
                                {summary.more} lebih
                            </Badge>
                            <Badge variant="secondary">
                                {summary.less} kurang
                            </Badge>
                            <Badge variant="outline">
                                {summary.uncounted} belum dihitung
                            </Badge>
                        </div>
                        <ul className="divide-y rounded-xl border">
                            {rows.map((row) => (
                                <li
                                    key={row.id}
                                    className="space-y-0.5 px-4 py-3 text-sm"
                                >
                                    <p className="flex flex-wrap items-center gap-1.5 font-medium">
                                        <span className="break-words">
                                            {row.supply}
                                        </span>
                                        {row.difference !== null &&
                                            row.difference !== 0 && (
                                                <Badge
                                                    className={
                                                        row.difference < 0
                                                            ? 'bg-destructive text-white'
                                                            : 'bg-emerald-600 text-white'
                                                    }
                                                >
                                                    {signed(row.difference)}{' '}
                                                    {row.unit}
                                                </Badge>
                                            )}
                                        {row.capped && (
                                            <Badge variant="outline">
                                                Dibatasi sampai 0
                                            </Badge>
                                        )}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {row.counted_qty === null
                                            ? 'Belum dihitung · tidak diubah'
                                            : `Saldo saat dihitung ${formatNumber(row.system_qty ?? 0)} · fisik ${formatNumber(row.counted_qty)}`}
                                        {running
                                            ? ` · saldo sekarang ${formatNumber(row.current)} → ${formatNumber(row.after)} ${row.unit}`
                                            : row.adjustment !== null
                                              ? ` · disesuaikan ${signed(row.adjustment)} ${row.unit}`
                                              : ''}
                                    </p>
                                </li>
                            ))}
                        </ul>

                        {running && canManage && (
                            <div className="sticky bottom-[var(--bottom-nav-height,0px)] z-20 -mx-4 border-t bg-background/95 px-4 py-3 backdrop-blur">
                                <ConfirmAction
                                    trigger={
                                        <Button
                                            type="button"
                                            className="w-full sm:w-fit"
                                        >
                                            Tutup & terapkan
                                        </Button>
                                    }
                                    title={`Tutup ${count.number}?`}
                                    description={`${summary.more + summary.less} barang berselisih akan disesuaikan lewat Penyesuaian opname; ${summary.uncounted} barang belum dihitung tidak diubah. Sesi tidak bisa diubah lagi.`}
                                    action={`/sarpras/hitung-stok/${count.id}/tutup`}
                                    confirmLabel="Tutup & terapkan"
                                    errorBag="supply-count-close"
                                />
                            </div>
                        )}
                    </section>
                )}

                <FormDialog
                    open={cancelling}
                    onOpenChange={setCancelling}
                    title={`Batalkan ${count.number}?`}
                    description="Stok tidak berubah. Sesi yang dibatalkan tidak bisa dibuka lagi."
                >
                    <Form
                        action={`/sarpras/hitung-stok/${count.id}/batalkan`}
                        method="post"
                        errorBag="supply-count-cancel"
                        onSuccess={() => setCancelling(false)}
                        className="grid gap-3"
                    >
                        {({ processing, errors }) => (
                            <>
                                <textarea
                                    name="reason"
                                    aria-label="Alasan pembatalan"
                                    maxLength={300}
                                    required
                                    className="min-h-20 w-full rounded-md border border-input bg-transparent px-3.5 py-2.5 text-base md:text-sm"
                                    placeholder="Alasan pembatalan (5–300 karakter)"
                                />
                                <InputError
                                    message={errors.reason ?? errors.form}
                                />
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    disabled={processing}
                                >
                                    {processing && (
                                        <LoaderCircle className="animate-spin" />
                                    )}
                                    Batalkan sesi
                                </Button>
                            </>
                        )}
                    </Form>
                </FormDialog>
            </div>
        </>
    );
}
