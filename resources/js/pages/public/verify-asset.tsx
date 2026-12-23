import { Head } from '@inertiajs/react';
import { CircleCheck, CircleX, SearchX, TriangleAlert } from 'lucide-react';
import { AssetCode } from '@/components/inventory/asset';
import { Button } from '@/components/ui/button';

type VerifiedAsset = {
    active: boolean;
    status_label: string;
    code: string;
    name: string;
    category: string;
    organization: string;
    tenant: string;
};

/**
 * Cek aset dari QR label (PRD-013 §6.5). Terbuka tanpa login; tanpa lokasi, PIC, nilai, dan nomor seri.
 */
export default function VerifyAsset({
    asset,
    reportUrl,
}: {
    asset: VerifiedAsset | null;
    /** IV-6a: hanya untuk pengguna yang sudah masuk; hak melapor dicek di halaman tujuan. */
    reportUrl?: string | null;
}) {
    if (asset === null) {
        return (
            <>
                <Head title="Aset tidak ditemukan">
                    <meta name="robots" content="noindex, nofollow" />
                </Head>
                <div className="space-y-3 text-center">
                    <SearchX className="mx-auto size-12 text-muted-foreground" />
                    <p className="text-lg font-semibold">
                        Aset tidak ditemukan
                    </p>
                    <p className="text-sm text-muted-foreground">
                        Kode pada QR ini tidak terdaftar. Label ini kemungkinan
                        bukan dari yayasan. Hubungi bagian sarana prasarana.
                    </p>
                </div>
            </>
        );
    }

    const Icon = asset.active ? CircleCheck : CircleX;

    return (
        <>
            <Head title="Cek aset">
                <meta name="robots" content="noindex, nofollow" />
            </Head>

            <div className="space-y-5">
                <div
                    className={`flex items-center gap-3 rounded-lg border p-4 ${
                        asset.active
                            ? 'border-green-600/40 bg-green-50 text-green-900 dark:bg-green-950 dark:text-green-100'
                            : 'border-destructive/40 bg-red-50 text-red-900 dark:bg-red-950 dark:text-red-100'
                    }`}
                >
                    <Icon className="size-8 shrink-0" />
                    <div>
                        <p className="text-lg font-bold">
                            {asset.active ? 'Terdaftar aktif' : 'Tidak aktif'}
                        </p>
                        <p className="text-sm">
                            {asset.active
                                ? 'Barang ini tercatat sebagai aset yayasan.'
                                : `Barang ini tidak lagi tercatat aktif (${asset.status_label.toLowerCase()}).`}
                        </p>
                    </div>
                </div>

                <dl className="grid grid-cols-[7.5rem_1fr] gap-x-3 gap-y-2 text-sm">
                    <dt className="text-muted-foreground">Kode</dt>
                    <dd className="font-mono font-medium break-words">
                        <AssetCode code={asset.code} />
                    </dd>
                    <dt className="text-muted-foreground">Barang</dt>
                    <dd className="font-medium">{asset.name}</dd>
                    <dt className="text-muted-foreground">Kategori</dt>
                    <dd>{asset.category}</dd>
                    <dt className="text-muted-foreground">Pemilik</dt>
                    <dd>
                        {asset.organization}
                        <span className="block text-xs text-muted-foreground">
                            {asset.tenant}
                        </span>
                    </dd>
                </dl>

                {reportUrl && (
                    <Button asChild className="w-full">
                        <a href={reportUrl}>
                            <TriangleAlert />
                            Laporkan kerusakan
                        </a>
                    </Button>
                )}

                <p className="text-xs text-muted-foreground">
                    Cocokkan kode di atas dengan kode pada label. Bila berbeda,
                    label itu tidak sah.
                </p>
            </div>
        </>
    );
}

VerifyAsset.layout = {
    title: 'Cek aset',
    description: 'Label inventaris sarana prasarana',
};
