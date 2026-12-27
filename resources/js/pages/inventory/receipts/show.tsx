import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, Download, Link2 } from 'lucide-react';
import { useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import {
    AssetCode,
    ConditionBadges,
    StatusBadge,
} from '@/components/inventory/asset';
import type { AssetRow } from '@/components/inventory/asset';
import {
    ExpenseCard,
    ExpensePicker,
} from '@/components/inventory/expense-picker';
import type { ExpenseSummary } from '@/components/inventory/expense-picker';
import { PrintLabelsForm } from '@/components/inventory/print-labels-form';
import { FormDialog } from '@/components/form-dialog';
import {
    formatDate,
    formatNumber,
    formatRupiah,
} from '@/components/inventory/format';
import { Button } from '@/components/ui/button';

type Props = {
    receipt: {
        id: string;
        received_on: string;
        source_label: string;
        source: string;
        document_number: string | null;
        supplier: string | null;
        fund_source: string | null;
        note: string | null;
        organization: string;
        organization_id: string;
        location: string;
        file_name: string | null;
        created_by: string | null;
        voided: boolean;
        voided_at: string | null;
        voided_by: string | null;
        void_reason: string | null;
        kind: 'ASET' | 'HABIS_PAKAI';
        kind_label: string;
    };
    assets: AssetRow[];
    /** Baris penerimaan habis pakai (IV-4a); kosong untuk penerimaan aset. */
    supplyLines: {
        supply: string;
        unit: string;
        quantity: number;
        unit_price: number | null;
        balance_id: string | null;
    }[];
    canManage: boolean;
    csrfToken: string;
    /** IV-13: pengeluaran Keuangan bertaut (ringkas), tautan ke Keuangan bila berhak, nilai penerimaan, hak menautkan. */
    expense: ExpenseSummary | null;
    expenseFinanceUrl: string | null;
    receiptValue: number;
    canLinkExpense: boolean;
};

/**
 * Detail penerimaan (PRD-013 §6.2): dokumen + barang yang dibuat. Tidak bisa diubah; yang salah dibatalkan
 * (semua barangnya ikut berstatus Dibatalkan) selama barangnya belum dipakai transaksi lain.
 */
export default function InventoryReceiptShow({
    receipt,
    assets,
    supplyLines,
    canManage,
    csrfToken,
    expense,
    expenseFinanceUrl,
    receiptValue,
    canLinkExpense,
}: Props) {
    const [linking, setLinking] = useState(false);
    const [chosen, setChosen] = useState<ExpenseSummary | null>(null);
    const isPurchase = receipt.source === 'PEMBELIAN';
    const isSupply = receipt.kind === 'HABIS_PAKAI';
    const total = isSupply
        ? supplyLines.reduce(
              (sum, line) => sum + (line.unit_price ?? 0) * line.quantity,
              0,
          )
        : assets.reduce(
              (sum, asset) => sum + (asset.unit_value ?? 0) * asset.quantity,
              0,
          );
    const fields: [string, string][] = [
        ['Tanggal masuk', formatDate(receipt.received_on)],
        ['Sumber', receipt.source_label],
        ...(receipt.fund_source
            ? ([['Sumber dana', receipt.fund_source]] as [string, string][])
            : []),
        ['Lembaga pemilik', receipt.organization],
        ['Jenis', receipt.kind_label],
        [isSupply ? 'Gudang' : 'Ruangan', receipt.location],
        ['Pemasok / pemberi', receipt.supplier ?? '—'],
        ['Dicatat oleh', receipt.created_by ?? '—'],
    ];

    return (
        <>
            <Head
                title={`Penerimaan ${receipt.document_number ?? ''}`.trim()}
            />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/penerimaan"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke penerimaan
                </Link>

                {receipt.voided && (
                    <div
                        role="status"
                        className="rounded-xl border border-foreground/30 bg-muted p-4 text-sm"
                    >
                        <p className="font-semibold">
                            Penerimaan ini dibatalkan
                        </p>
                        <p className="text-muted-foreground">
                            {receipt.voided_by ?? 'Petugas'}
                            {receipt.voided_at
                                ? `, ${formatDate(receipt.voided_at.slice(0, 10))}`
                                : ''}
                            : {receipt.void_reason}
                        </p>
                    </div>
                )}

                <section className="space-y-4 rounded-xl border p-5">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p className="text-sm text-muted-foreground">
                                Penerimaan barang
                            </p>
                            <h1 className="text-2xl font-semibold break-words">
                                {receipt.document_number ??
                                    'Tanpa nomor dokumen'}
                            </h1>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {receipt.file_name && (
                                <Button asChild variant="outline">
                                    <a
                                        href={`/sarpras/penerimaan/${receipt.id}/nota`}
                                    >
                                        <Download />
                                        Unduh nota
                                    </a>
                                </Button>
                            )}
                            {canManage && !isSupply && (
                                <PrintLabelsForm
                                    assetIds={assets.map((asset) => asset.id)}
                                    csrfToken={csrfToken}
                                    back={`/sarpras/penerimaan/${receipt.id}`}
                                    label={`Cetak ${assets.length} label`}
                                />
                            )}
                            {canManage && (
                                <ConfirmAction
                                    trigger={
                                        <Button type="button" variant="outline">
                                            Batalkan penerimaan
                                        </Button>
                                    }
                                    title="Batalkan penerimaan ini?"
                                    description={`Semua ${formatNumber(assets.length)} barang dari penerimaan ini ikut berstatus Dibatalkan. Kode asetnya tidak dipakai ulang.`}
                                    action={`/sarpras/penerimaan/${receipt.id}/batalkan`}
                                    confirmLabel="Batalkan penerimaan"
                                    errorBag={`void-${receipt.id}`}
                                    reason={{
                                        label: 'Alasan pembatalan',
                                        max: 300,
                                        required: true,
                                        placeholder:
                                            'mis. Salah pilih lembaga pemilik',
                                    }}
                                />
                            )}
                        </div>
                    </div>
                    <dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {fields.map(([label, text]) => (
                            <div key={label} className="rounded-lg border p-3">
                                <dt className="text-xs text-muted-foreground">
                                    {label}
                                </dt>
                                <dd className="text-sm font-medium break-words">
                                    {text}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    {receipt.note && (
                        <p className="text-sm">
                            <span className="text-muted-foreground">
                                Catatan:{' '}
                            </span>
                            {receipt.note}
                        </p>
                    )}
                </section>

                {isPurchase && !receipt.voided && (
                    <section className="space-y-3 rounded-xl border p-5">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-base font-semibold">
                                Pengeluaran Keuangan
                            </h2>
                            {!expense && (
                                <span className="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-900 dark:bg-amber-950/60 dark:text-amber-200">
                                    Belum bertaut
                                </span>
                            )}
                        </div>
                        {expense ? (
                            <ExpenseCard
                                expense={expense}
                                receiptValue={receiptValue}
                            />
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                Pembelian ini belum ditautkan ke pengeluaran
                                yang sudah direalisasi di Keuangan.
                            </p>
                        )}
                        <div className="flex flex-wrap gap-2">
                            {expenseFinanceUrl && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={expenseFinanceUrl}>
                                        Buka di Keuangan
                                    </Link>
                                </Button>
                            )}
                            {canLinkExpense && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => {
                                        setChosen(null);
                                        setLinking(true);
                                    }}
                                >
                                    <Link2 />
                                    {expense
                                        ? 'Ganti pengeluaran'
                                        : 'Tautkan pengeluaran'}
                                </Button>
                            )}
                            {canLinkExpense && expense && (
                                <ConfirmAction
                                    trigger={
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                        >
                                            Lepas tautan
                                        </Button>
                                    }
                                    title="Lepas tautan pengeluaran?"
                                    description="Sisa pengeluaran di Keuangan bertambah kembali. Penerimaan tetap tersimpan."
                                    action={`/sarpras/penerimaan/${receipt.id}/lepas-pengeluaran`}
                                    confirmLabel="Lepas tautan"
                                    errorBag="expense"
                                />
                            )}
                        </div>
                    </section>
                )}

                {canLinkExpense && (
                    <FormDialog
                        open={linking}
                        onOpenChange={setLinking}
                        title="Tautkan pengeluaran"
                        description={`Pilih pengeluaran yang sudah direalisasi. Nilai penerimaan ${formatRupiah(receiptValue)} tidak boleh melebihi sisa pengeluaran.`}
                    >
                        <Form
                            action={`/sarpras/penerimaan/${receipt.id}/pengeluaran`}
                            method="post"
                            errorBag="expense"
                            onSuccess={() => setLinking(false)}
                            className="space-y-3"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <ExpensePicker
                                        organizationId={receipt.organization_id}
                                        value={chosen}
                                        onChange={setChosen}
                                        name="expense_id"
                                        error={errors.expense_id}
                                    />
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="submit"
                                            disabled={processing || !chosen}
                                        >
                                            Simpan tautan
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => setLinking(false)}
                                        >
                                            Batal
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </FormDialog>
                )}

                {isSupply && (
                    <section className="rounded-xl border">
                        <div className="flex flex-wrap items-center justify-between gap-2 p-4">
                            <h2 className="text-base font-semibold">
                                Barang habis pakai (
                                {formatNumber(supplyLines.length)})
                            </h2>
                            {total > 0 && (
                                <p className="text-sm text-muted-foreground">
                                    Nilai catatan {formatRupiah(total)}
                                </p>
                            )}
                        </div>
                        <ul className="divide-y border-t">
                            {supplyLines.map((line) => (
                                <li
                                    key={line.supply}
                                    className="flex items-start justify-between gap-3 p-4"
                                >
                                    <div className="min-w-0">
                                        {line.balance_id ? (
                                            <Link
                                                href={`/sarpras/stok/${line.balance_id}`}
                                                className="font-medium break-words text-primary hover:underline"
                                            >
                                                {line.supply}
                                            </Link>
                                        ) : (
                                            <p className="font-medium break-words">
                                                {line.supply}
                                            </p>
                                        )}
                                        {line.unit_price !== null && (
                                            <p className="text-xs text-muted-foreground">
                                                {formatRupiah(line.unit_price)}/
                                                {line.unit}
                                            </p>
                                        )}
                                    </div>
                                    <p className="shrink-0 font-semibold">
                                        {formatNumber(line.quantity)}{' '}
                                        <span className="font-normal text-muted-foreground">
                                            {line.unit}
                                        </span>
                                    </p>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {!isSupply && (
                    <section className="rounded-xl border">
                        <div className="flex flex-wrap items-center justify-between gap-2 p-4">
                            <h2 className="text-base font-semibold">
                                Barang ({formatNumber(assets.length)})
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Nilai perolehan {formatRupiah(total)}
                            </p>
                        </div>
                        <ul className="divide-y border-t">
                            {assets.map((asset) => (
                                <li key={asset.id}>
                                    <Link
                                        href={`/sarpras/aset/${asset.id}`}
                                        className="flex flex-wrap items-start justify-between gap-3 p-4 hover:bg-muted/40"
                                    >
                                        <div className="min-w-0 space-y-1">
                                            <p className="font-mono text-[13px] font-medium break-words text-primary">
                                                <AssetCode code={asset.code} />
                                            </p>
                                            <p className="font-medium">
                                                {asset.name}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                {asset.category}
                                                {asset.tracking === 'KOLEKTIF'
                                                    ? ` · Kolektif ${formatNumber(asset.quantity)}`
                                                    : asset.serial_number
                                                      ? ` · SN ${asset.serial_number}`
                                                      : ''}
                                                {asset.unit_value !== null
                                                    ? ` · ${formatRupiah(asset.unit_value)}`
                                                    : ''}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <ConditionBadges qty={asset.qty} />
                                            <StatusBadge
                                                status={asset.status}
                                                label={asset.status_label}
                                            />
                                        </div>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}
