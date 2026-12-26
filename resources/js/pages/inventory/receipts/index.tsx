import { Head, Link, router } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    Package,
    PackagePlus,
    Plus,
} from 'lucide-react';
import { useState } from 'react';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import {
    formatDate,
    formatNumber,
    formatRupiah,
} from '@/components/inventory/format';
import { Button } from '@/components/ui/button';

type ReceiptRow = {
    id: string;
    received_on: string;
    document_number: string | null;
    source_label: string;
    supplier: string | null;
    organization: string;
    items: number;
    value: number;
    voided: boolean;
    /** IV-13: bertaut ke pengeluaran Keuangan; null = bukan pembelian. */
    linked: boolean | null;
    kind: 'ASET' | 'HABIS_PAKAI';
    kind_label: string;
};

type Props = {
    receipts: ReceiptRow[];
    page: { current: number; last: number; total: number };
    canReceive: boolean;
    unlinkedOnly: boolean;
};

/**
 * Sarpras → Penerimaan (PRD-013 §6.2): daftar nota penerimaan barang, terbaru dulu.
 */
export default function InventoryReceipts({
    receipts,
    page,
    canReceive,
    unlinkedOnly,
}: Props) {
    const [choosing, setChoosing] = useState(false);
    const go = (target: number, unlinked = unlinkedOnly) =>
        router.get(
            '/sarpras/penerimaan',
            {
                ...(target > 1 ? { page: target } : {}),
                ...(unlinked ? { tautan: 'belum' } : {}),
            },
            { preserveScroll: true },
        );

    return (
        <>
            <Head title="Penerimaan barang" />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <Heading
                        title="Penerimaan barang"
                        description="Setiap nota atau dokumen penerimaan aset tetap dan barang habis pakai. Penerimaan tidak diubah; yang salah dibatalkan."
                    />
                    {canReceive && (
                        <Button type="button" onClick={() => setChoosing(true)}>
                            <Plus />
                            Terima barang
                        </Button>
                    )}
                </div>

                <label className="flex w-fit items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        className="size-4"
                        checked={unlinkedOnly}
                        onChange={(event) => go(1, event.target.checked)}
                    />
                    Hanya pembelian yang belum bertaut ke pengeluaran
                </label>

                <section className="rounded-xl border">
                    {receipts.length === 0 ? (
                        <p className="p-6 text-center text-sm text-muted-foreground">
                            {unlinkedOnly
                                ? 'Semua penerimaan pembelian sudah bertaut ke pengeluaran.'
                                : 'Belum ada penerimaan barang.'}
                        </p>
                    ) : (
                        <ul className="divide-y">
                            {receipts.map((receipt) => (
                                <li key={receipt.id}>
                                    <Link
                                        href={`/sarpras/penerimaan/${receipt.id}`}
                                        className="flex flex-wrap items-start justify-between gap-3 p-4 hover:bg-muted/40"
                                    >
                                        <div className="min-w-0 space-y-1">
                                            <p className="font-medium break-words">
                                                {receipt.document_number ??
                                                    'Tanpa nomor'}{' '}
                                                <span className="font-normal text-muted-foreground">
                                                    · {receipt.kind_label} ·{' '}
                                                    {receipt.source_label}
                                                </span>
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                {formatDate(
                                                    receipt.received_on,
                                                )}{' '}
                                                · {receipt.organization}
                                                {receipt.supplier
                                                    ? ` · ${receipt.supplier}`
                                                    : ''}
                                            </p>
                                        </div>
                                        <div className="text-right text-sm">
                                            {receipt.voided ? (
                                                <span className="rounded-full bg-foreground px-2.5 py-0.5 text-xs font-medium text-background">
                                                    Dibatalkan
                                                </span>
                                            ) : (
                                                <>
                                                    <p className="font-semibold">
                                                        {formatRupiah(
                                                            receipt.value,
                                                        )}
                                                    </p>
                                                    <p className="text-muted-foreground">
                                                        {formatNumber(
                                                            receipt.items,
                                                        )}{' '}
                                                        barang
                                                    </p>
                                                    {receipt.linked !==
                                                        null && (
                                                        <p
                                                            className={
                                                                receipt.linked
                                                                    ? 'text-xs text-emerald-700 dark:text-emerald-400'
                                                                    : 'text-xs text-amber-700 dark:text-amber-400'
                                                            }
                                                        >
                                                            {receipt.linked
                                                                ? 'Bertaut'
                                                                : 'Belum bertaut'}
                                                        </p>
                                                    )}
                                                </>
                                            )}
                                        </div>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                    {page.last > 1 && (
                        <nav
                            aria-label="Halaman penerimaan"
                            className="flex flex-wrap items-center justify-between gap-3 border-t p-4 text-sm"
                        >
                            <span className="text-muted-foreground">
                                Halaman {page.current} dari {page.last}
                            </span>
                            <div className="flex gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={page.current <= 1}
                                    onClick={() => go(page.current - 1)}
                                >
                                    <ChevronLeft />
                                    Sebelumnya
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={page.current >= page.last}
                                    onClick={() => go(page.current + 1)}
                                >
                                    Berikutnya
                                    <ChevronRight />
                                </Button>
                            </div>
                        </nav>
                    )}
                </section>
            </div>
            <FormDialog
                open={choosing}
                onOpenChange={setChoosing}
                title="Terima barang apa?"
                description="Aset tetap mendapat kode & label sendiri. Barang habis pakai menambah stok gudang."
            >
                <div className="grid gap-3 sm:grid-cols-2">
                    {(
                        [
                            [
                                '/sarpras/penerimaan/baru',
                                Package,
                                'Aset tetap',
                                'Laptop, meja, proyektor, kursi…',
                            ],
                            [
                                '/sarpras/penerimaan/baru-habis-pakai',
                                PackagePlus,
                                'Habis pakai',
                                'ATK, bahan praktik, kebersihan…',
                            ],
                        ] as const
                    ).map(([href, Icon, title, hint]) => (
                        <Link
                            key={href}
                            href={href}
                            className="flex items-start gap-3 rounded-lg border p-4 hover:border-primary hover:bg-primary/5"
                        >
                            <Icon
                                className="mt-0.5 size-5 shrink-0 text-primary"
                                aria-hidden="true"
                            />
                            <span>
                                <span className="block font-medium">
                                    {title}
                                </span>
                                <span className="block text-sm text-muted-foreground">
                                    {hint}
                                </span>
                            </span>
                        </Link>
                    ))}
                </div>
            </FormDialog>
        </>
    );
}
