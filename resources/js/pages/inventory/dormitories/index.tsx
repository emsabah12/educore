import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, MapPinned, PackageOpen } from 'lucide-react';
import { formatNumber } from '@/components/inventory/format';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

type DormitoryRow = {
    id: string;
    code: string;
    name: string;
    is_active: boolean;
    organization_id: string;
    organization: string;
    rooms: number;
    linked_rooms: number;
    items: number;
    unified_at: string | null;
};

/**
 * Sarpras → Asrama (PRD-013 IV-10 §14.2–§14.3): daftar asrama milik lembaga yang dikelola, langkah 1 buat/tautkan
 * lokasi, langkah 2 pindahkan inventaris kamar DM-12.
 */
export default function DormitoryIndex({
    dormitories,
}: {
    dormitories: DormitoryRow[];
}) {
    return (
        <>
            <Head title="Inventaris kamar asrama" />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/lokasi"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Lokasi & PIC ruangan
                </Link>
                <Heading
                    title="Inventaris kamar asrama"
                    description="Satukan barang kamar asrama ke Sarpras: buat lokasi dari asrama, lalu pindahkan barang yang tercatat di inventaris kamar."
                />

                {dormitories.length === 0 ? (
                    <p className="rounded-xl border p-4 text-sm text-muted-foreground">
                        Tidak ada asrama milik lembaga yang Anda kelola.
                    </p>
                ) : (
                    <ul className="grid gap-3">
                        {dormitories.map((row) => {
                            const allLinked =
                                row.rooms > 0 && row.linked_rooms >= row.rooms;

                            return (
                                <li
                                    key={row.id}
                                    className="space-y-3 rounded-xl border p-4"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <p className="font-semibold break-words">
                                                {row.name}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                {row.organization} · kode{' '}
                                                <span className="font-mono">
                                                    {row.code}
                                                </span>
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap gap-1.5">
                                            {!row.is_active && (
                                                <Badge variant="outline">
                                                    Nonaktif
                                                </Badge>
                                            )}
                                            {row.unified_at ? (
                                                <Badge className="bg-emerald-600 text-white">
                                                    <CheckCircle2 />
                                                    Disatukan
                                                </Badge>
                                            ) : (
                                                <Badge variant="secondary">
                                                    Belum disatukan
                                                </Badge>
                                            )}
                                        </div>
                                    </div>

                                    <ol className="grid gap-2 text-sm sm:grid-cols-2">
                                        <li className="rounded-lg bg-muted/50 p-3">
                                            <p className="font-medium">
                                                1. Lokasi
                                            </p>
                                            <p className="text-muted-foreground">
                                                {formatNumber(row.linked_rooms)}{' '}
                                                dari {formatNumber(row.rooms)}{' '}
                                                kamar aktif tertaut ke ruangan
                                                Sarpras.
                                            </p>
                                        </li>
                                        <li className="rounded-lg bg-muted/50 p-3">
                                            <p className="font-medium">
                                                2. Barang kamar
                                            </p>
                                            <p className="text-muted-foreground">
                                                {row.unified_at
                                                    ? 'Sudah dikelola di Sarpras.'
                                                    : `${formatNumber(row.items)} barang masih tercatat di inventaris kamar asrama.`}
                                            </p>
                                        </li>
                                    </ol>

                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            asChild
                                            variant={
                                                allLinked
                                                    ? 'outline'
                                                    : 'default'
                                            }
                                            size="sm"
                                        >
                                            <Link
                                                href={`/sarpras/asrama/${row.id}/lokasi`}
                                            >
                                                <MapPinned />
                                                Buat lokasi dari asrama
                                            </Link>
                                        </Button>
                                        {!row.unified_at && (
                                            <Button
                                                asChild
                                                size="sm"
                                                variant={
                                                    allLinked
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                            >
                                                <Link
                                                    href={`/sarpras/asrama/${row.id}/pindahkan`}
                                                >
                                                    <PackageOpen />
                                                    Pindahkan inventaris
                                                </Link>
                                            </Button>
                                        )}
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                )}
            </div>
        </>
    );
}
