import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { AssetCode } from '@/components/inventory/asset';
import { formatDate, formatNumber } from '@/components/inventory/format';
import { Button } from '@/components/ui/button';

type Item = {
    asset_id: string;
    code: string;
    name: string;
    tracking: string;
    organization: string;
    from_location: string;
    qty: { good: number; minor: number; major: number };
    new_asset: { id: string; code: string } | null;
};

type Props = {
    transfer: {
        id: string;
        moved_on: string;
        to_location: string;
        reason: string;
        actor: string | null;
        created_at: string | null;
    };
    items: Item[];
};

function quantityText(item: Item): string | null {
    if (item.tracking !== 'KOLEKTIF') {
        return null;
    }

    const parts = [
        item.qty.good > 0 && `${item.qty.good} baik`,
        item.qty.minor > 0 && `${item.qty.minor} rusak ringan`,
        item.qty.major > 0 && `${item.qty.major} rusak berat`,
    ].filter(Boolean);
    const total = item.qty.good + item.qty.minor + item.qty.major;

    return `${formatNumber(total)} buah (${parts.join(', ')})`;
}

/**
 * Detail mutasi (PRD-013 §7.4): tujuan, tanggal, alasan, petugas, dan barang beserta ruangan asalnya. Hanya barang
 * milik lembaga yang boleh dilihat pengguna yang tampil.
 */
export default function InventoryTransferShow({ transfer, items }: Props) {
    return (
        <>
            <Head title={`Mutasi ${formatDate(transfer.moved_on)}`} />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/mutasi"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke mutasi
                </Link>

                <section className="space-y-4 rounded-xl border p-5">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="min-w-0">
                            <p className="text-sm text-muted-foreground">
                                Mutasi aset
                            </p>
                            <h1 className="text-2xl font-semibold break-words">
                                Ke {transfer.to_location}
                            </h1>
                        </div>
                        <Button variant="outline" asChild>
                            <a
                                href={`/sarpras/mutasi/${transfer.id}/berita-acara`}
                            >
                                <Printer />
                                Cetak berita acara
                            </a>
                        </Button>
                    </div>
                    <dl className="grid gap-3 sm:grid-cols-3">
                        {(
                            [
                                [
                                    'Tanggal pindah',
                                    formatDate(transfer.moved_on),
                                ],
                                ['Dicatat oleh', transfer.actor ?? '—'],
                                ['Jumlah barang', formatNumber(items.length)],
                            ] as const
                        ).map(([label, text]) => (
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
                    <p className="text-sm">
                        <span className="text-muted-foreground">Alasan: </span>
                        {transfer.reason}
                    </p>
                </section>

                <section className="rounded-xl border">
                    <h2 className="p-4 text-base font-semibold">Barang</h2>
                    <ul className="divide-y border-t">
                        {items.map((item) => {
                            const quantity = quantityText(item);

                            return (
                                <li
                                    key={item.asset_id}
                                    className="space-y-1 p-4"
                                >
                                    <Link
                                        href={`/sarpras/aset/${item.new_asset?.id ?? item.asset_id}`}
                                        className="font-mono text-[13px] font-medium break-words text-primary hover:underline"
                                    >
                                        <AssetCode
                                            code={
                                                item.new_asset?.code ??
                                                item.code
                                            }
                                        />
                                    </Link>
                                    <p className="font-medium break-words">
                                        {item.name}
                                    </p>
                                    <p className="text-sm break-words text-muted-foreground">
                                        Dari {item.from_location} ·{' '}
                                        {item.organization}
                                        {quantity ? ` · ${quantity}` : ''}
                                    </p>
                                    {item.new_asset && (
                                        <p className="text-xs text-muted-foreground">
                                            Pecahan dari{' '}
                                            <Link
                                                href={`/sarpras/aset/${item.asset_id}`}
                                                className="font-mono text-primary hover:underline"
                                            >
                                                <AssetCode code={item.code} />
                                            </Link>
                                        </p>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                </section>
            </div>
        </>
    );
}
