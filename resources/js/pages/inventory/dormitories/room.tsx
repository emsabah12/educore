import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ClipboardCheck, MapPinned, Printer } from 'lucide-react';
import { formatDate, formatNumber } from '@/components/inventory/format';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

type RoomAsset = {
    id: string;
    code: string;
    name: string;
    category: string;
    tracking: 'UNIT' | 'KOLEKTIF';
    quantity: number;
    good: number;
    minor: number;
    major: number;
    note: string;
};

type Props = {
    room: {
        id: string;
        code: string;
        name: string | null;
        dormitory: string;
        building: string;
        unified: boolean;
    };
    location: {
        id: string;
        name: string;
        path: string;
        pic: string | null;
        locationsUrl: string | null;
        kirUrl: string | null;
    } | null;
    assets: RoomAsset[];
    /** IV-10b: riwayat pemeriksaan & hak mengisi lembar cek. */
    checks: {
        id: string;
        checked_on: string;
        checker: string | null;
        item_count: number;
        problem_units: number;
        missing_units: number;
    }[];
    canCheck: boolean;
    backUrl: string;
};

function conditionText(asset: RoomAsset): string {
    return [
        asset.good > 0 ? `${asset.good} baik` : null,
        asset.minor > 0 ? `${asset.minor} rusak ringan` : null,
        asset.major > 0 ? `${asset.major} rusak berat` : null,
    ]
        .filter(Boolean)
        .join(' · ');
}

/**
 * Barang kamar asrama di Sarpras (PRD-013 IV-10 §14.3): isi ruangan yang tertaut ke kamar asrama, tanpa nilai rupiah.
 * Dibuka dari tab Inventaris kamar asrama dan Kamar saya.
 */
export default function DormitoryRoom({
    room,
    location,
    assets,
    checks,
    canCheck,
    backUrl,
}: Props) {
    const units = assets.reduce((sum, asset) => sum + asset.quantity, 0);

    return (
        <>
            <Head title={`Barang kamar ${room.code}`} />

            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-4">
                <Link
                    href={backUrl}
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali
                </Link>
                <Heading
                    title={`Barang kamar ${room.code}`}
                    description={`${room.dormitory} › ${room.building} › ${room.name ?? room.code}`}
                />

                {location === null ? (
                    <p className="rounded-xl border p-4 text-sm text-muted-foreground">
                        Kamar ini belum tertaut ke ruangan Sarpras. Minta Admin
                        Sarpras menjalankan “Buat lokasi dari asrama”.
                    </p>
                ) : (
                    <>
                        <section className="space-y-2 rounded-xl border p-4 text-sm">
                            <p>
                                <span className="text-muted-foreground">
                                    Ruangan Sarpras:
                                </span>{' '}
                                {location.path}
                            </p>
                            <p>
                                <span className="text-muted-foreground">
                                    PIC ruangan:
                                </span>{' '}
                                {location.pic ?? 'Belum ada'}
                            </p>
                            <p>
                                <span className="text-muted-foreground">
                                    Terakhir dicek:
                                </span>{' '}
                                {checks[0]
                                    ? `${formatDate(checks[0].checked_on)} oleh ${checks[0].checker ?? '-'}`
                                    : 'Belum pernah'}
                            </p>
                            {!room.unified && (
                                <p className="text-muted-foreground">
                                    Inventaris asrama ini belum disatukan;
                                    barang kamar masih dicatat di tab Inventaris
                                    kamar asrama.
                                </p>
                            )}
                            <div className="flex flex-wrap gap-2 pt-1">
                                {canCheck && (
                                    <Button asChild size="sm">
                                        <Link
                                            href={`/sarpras/kamar-asrama/${room.id}/cek`}
                                        >
                                            <ClipboardCheck />
                                            Cek barang kamar
                                        </Link>
                                    </Button>
                                )}
                                {location.locationsUrl && (
                                    <Button asChild size="sm" variant="outline">
                                        <Link href={location.locationsUrl}>
                                            <MapPinned />
                                            Buka di Lokasi & PIC ruangan
                                        </Link>
                                    </Button>
                                )}
                                {location.kirUrl && (
                                    <Button asChild size="sm" variant="outline">
                                        <a
                                            href={location.kirUrl}
                                            target="_blank"
                                            rel="noopener"
                                        >
                                            <Printer />
                                            Cetak kartu inventaris ruangan
                                        </a>
                                    </Button>
                                )}
                            </div>
                        </section>

                        <p className="text-sm text-muted-foreground">
                            {formatNumber(assets.length)} kode ·{' '}
                            {formatNumber(units)} barang
                        </p>

                        {assets.length === 0 ? (
                            <p className="rounded-xl border p-4 text-sm text-muted-foreground">
                                Belum ada barang tercatat di ruangan ini.
                            </p>
                        ) : (
                            <ul className="divide-y rounded-xl border">
                                {assets.map((asset) => (
                                    <li
                                        key={asset.id}
                                        className="space-y-0.5 px-4 py-3 text-sm"
                                    >
                                        <p className="flex flex-wrap items-center gap-1.5">
                                            <span className="font-medium break-words">
                                                {asset.name}
                                            </span>
                                            <Badge variant="secondary">
                                                {asset.quantity} unit
                                            </Badge>
                                            {asset.minor + asset.major > 0 && (
                                                <Badge className="bg-destructive text-white">
                                                    {asset.minor + asset.major}{' '}
                                                    rusak
                                                </Badge>
                                            )}
                                        </p>
                                        <p className="text-xs break-words text-muted-foreground">
                                            <span className="font-mono">
                                                {asset.code}
                                            </span>{' '}
                                            · {asset.category} ·{' '}
                                            {conditionText(asset)}
                                            {asset.note && ` · ${asset.note}`}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        )}

                        {checks.length > 0 && (
                            <section className="space-y-2">
                                <h2 className="text-base font-semibold">
                                    Riwayat pemeriksaan
                                </h2>
                                <ul className="divide-y rounded-xl border">
                                    {checks.map((check) => (
                                        <li key={check.id}>
                                            <Link
                                                href={`/sarpras/cek-kamar/${check.id}`}
                                                className="block px-4 py-3 text-sm hover:bg-muted/50"
                                            >
                                                <p className="font-medium">
                                                    {formatDate(
                                                        check.checked_on,
                                                    )}{' '}
                                                    · {check.checker ?? '-'}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {check.item_count} barang ·{' '}
                                                    {check.problem_units} unit
                                                    rusak
                                                    {check.missing_units > 0 &&
                                                        ` · ${check.missing_units} tidak ditemukan`}
                                                </p>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}
                    </>
                )}
            </div>
        </>
    );
}
