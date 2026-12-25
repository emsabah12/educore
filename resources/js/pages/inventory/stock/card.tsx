import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, Gauge } from 'lucide-react';
import { useState } from 'react';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import {
    formatDate,
    formatNumber,
    formatRupiah,
} from '@/components/inventory/format';
import { LowStockBadge } from '@/components/inventory/stock-activity';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type Movement = {
    id: string;
    type: string;
    type_label: string;
    quantity: number;
    balance_after: number;
    happened_on: string;
    unit_price: number | null;
    receipt: { id: string; document_number: string | null } | null;
    issue_id: string | null;
    /** IV-11: penyesuaian dari sesi hitung stok. */
    supply_count: { id: string; number: string } | null;
    actor: string | null;
};

type Props = {
    balance: {
        id: string;
        supply: string;
        unit: string;
        category: string;
        warehouse: string;
        organization: string;
        quantity: number;
        minimum: number | null;
        low: boolean;
    };
    movements: Movement[];
    canManage: boolean;
};

/**
 * Kartu stok (PRD-013 §8.2): satu barang di satu gudang, riwayat terbaru dulu dengan saldo sesudah setiap
 * kejadian. Riwayat tidak bisa diubah; koreksi lewat pembatalan transaksinya. IV-4c: stok minimum (petugas mengatur
 * lewat pop-up) dan tanda Menipis.
 */
export default function InventoryStockCard({
    balance,
    movements,
    canManage,
}: Props) {
    const [editing, setEditing] = useState(false);

    return (
        <>
            <Head title={`Kartu stok ${balance.supply}`} />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/stok"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke stok
                </Link>

                <section className="flex flex-wrap items-end justify-between gap-4 rounded-xl border p-5">
                    <div className="min-w-0">
                        <p className="text-sm text-muted-foreground">
                            Kartu stok · {balance.category}
                        </p>
                        <h1 className="text-2xl font-semibold break-words">
                            {balance.supply}
                        </h1>
                        <p className="text-sm break-words text-muted-foreground">
                            {balance.warehouse} · {balance.organization}
                        </p>
                    </div>
                    <div className="text-right">
                        <p className="text-sm text-muted-foreground">
                            Saldo sekarang
                        </p>
                        <p className="text-3xl font-semibold">
                            {formatNumber(balance.quantity)}{' '}
                            <span className="text-base font-normal text-muted-foreground">
                                {balance.unit}
                            </span>
                        </p>
                        <div className="mt-1 flex flex-wrap items-center justify-end gap-2 text-sm text-muted-foreground">
                            {balance.low && <LowStockBadge />}
                            <span>
                                {balance.minimum === null
                                    ? 'Tanpa stok minimum'
                                    : `Minimum ${formatNumber(balance.minimum)} ${balance.unit}`}
                            </span>
                        </div>
                        {canManage && (
                            <Button
                                variant="outline"
                                size="sm"
                                className="mt-2"
                                onClick={() => setEditing(true)}
                            >
                                <Gauge />
                                Atur minimum
                            </Button>
                        )}
                    </div>
                </section>

                {canManage && (
                    <FormDialog
                        open={editing}
                        onOpenChange={setEditing}
                        title="Atur stok minimum"
                        description={`${balance.supply} di ${balance.warehouse}. Saat stok turun ke angka ini atau di bawahnya, barang ditandai Menipis dan petugas mendapat email.`}
                    >
                        <Form
                            action={`/sarpras/stok/${balance.id}/minimum`}
                            method="post"
                            errorBag="minimum"
                            options={{ preserveScroll: true }}
                            onSuccess={() => setEditing(false)}
                            className="grid gap-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-1.5">
                                        <label className="grid gap-1.5 text-sm font-medium">
                                            Stok minimum ({balance.unit})
                                            <Input
                                                name="minimum"
                                                type="number"
                                                inputMode="numeric"
                                                min={0}
                                                max={1000000}
                                                defaultValue={
                                                    balance.minimum ?? ''
                                                }
                                                placeholder="Kosongkan bila tanpa minimum"
                                            />
                                        </label>
                                        <InputError message={errors.minimum} />
                                    </div>
                                    <div className="flex justify-end gap-2">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => setEditing(false)}
                                        >
                                            Batal
                                        </Button>
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            Simpan
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </FormDialog>
                )}

                <section className="rounded-xl border">
                    <h2 className="p-4 text-base font-semibold">Riwayat</h2>
                    {movements.length === 0 ? (
                        <p className="border-t p-6 text-center text-sm text-muted-foreground">
                            Belum ada riwayat.
                        </p>
                    ) : (
                        <ul className="divide-y border-t">
                            {movements.map((movement) => (
                                <li
                                    key={movement.id}
                                    className="flex items-start justify-between gap-3 p-4"
                                >
                                    <div className="min-w-0 space-y-0.5">
                                        <p className="font-medium">
                                            {movement.type_label}
                                            {movement.receipt && (
                                                <>
                                                    {' · '}
                                                    <Link
                                                        href={`/sarpras/penerimaan/${movement.receipt.id}`}
                                                        className="font-normal text-primary hover:underline"
                                                    >
                                                        {movement.receipt
                                                            .document_number ??
                                                            'penerimaan'}
                                                    </Link>
                                                </>
                                            )}
                                            {movement.issue_id && (
                                                <>
                                                    {' · '}
                                                    <Link
                                                        href={`/sarpras/keluar/${movement.issue_id}`}
                                                        className="font-normal text-primary hover:underline"
                                                    >
                                                        lihat catatan
                                                    </Link>
                                                </>
                                            )}
                                            {movement.supply_count && (
                                                <>
                                                    {' · '}
                                                    <Link
                                                        href={`/sarpras/hitung-stok/${movement.supply_count.id}`}
                                                        className="font-normal text-primary hover:underline"
                                                    >
                                                        {
                                                            movement
                                                                .supply_count
                                                                .number
                                                        }
                                                    </Link>
                                                </>
                                            )}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {formatDate(movement.happened_on)}
                                            {movement.actor
                                                ? ` · ${movement.actor}`
                                                : ''}
                                            {movement.unit_price !== null
                                                ? ` · ${formatRupiah(movement.unit_price)}/${balance.unit}`
                                                : ''}
                                        </p>
                                    </div>
                                    <div className="shrink-0 text-right">
                                        <p
                                            className={`font-semibold ${movement.quantity < 0 ? 'text-destructive' : 'text-emerald-700 dark:text-emerald-400'}`}
                                        >
                                            {movement.quantity > 0 ? '+' : '−'}
                                            {formatNumber(
                                                Math.abs(movement.quantity),
                                            )}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            saldo{' '}
                                            {formatNumber(
                                                movement.balance_after,
                                            )}
                                        </p>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}
