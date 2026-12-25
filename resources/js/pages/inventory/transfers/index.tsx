import { Head, Link, router } from '@inertiajs/react';
import { ArrowRightLeft, ChevronLeft, ChevronRight } from 'lucide-react';
import { OwnershipTransfersTab } from '@/components/inventory/ownership-transfers';
import type { OwnershipTabData } from '@/components/inventory/ownership-transfers';
import { PageTabs, usePageTab } from '@/components/page-tabs';
import Heading from '@/components/heading';
import type { Option } from '@/components/inventory/asset';
import { formatDate, formatNumber } from '@/components/inventory/format';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type TransferRow = {
    id: string;
    moved_on: string;
    to_location: string;
    items: number;
    actor: string | null;
    reason: string;
};

type Props = {
    filters: { bulan: string | null; ruangan: string | null };
    transfers: TransferRow[];
    page: { current: number; last: number; total: number };
    rooms: Option[];
    /** IV-12a: tab Pindah kepemilikan. */
    ownership: OwnershipTabData;
};

const BASE = '/sarpras/mutasi';
const TABS = ['ruangan', 'kepemilikan'] as const;

/**
 * Sarpras → Mutasi (PRD-013 §7.4): riwayat pindah ruangan, terbaru dulu. Mutasi dicatat dari halaman Aset
 * (Pindahkan); di sini hanya dilihat. Mutasi tidak bisa dibatalkan (salah pindah → pindahkan lagi).
 * IV-12a (§16.5): tab Pindah kepemilikan, lencana = menunggu diterima lembaga saya.
 */
export default function InventoryTransfers({
    filters,
    transfers,
    page,
    rooms,
    ownership,
}: Props) {
    const [tab, setTab] = usePageTab(TABS, 'ruangan', 'tab');
    const visit = (next: Partial<Props['filters']> & { page?: number }) =>
        router.get(
            BASE,
            Object.fromEntries(
                Object.entries({ ...filters, ...next }).filter(
                    ([, value]) => value !== null && value !== '',
                ),
            ),
            { preserveState: true, preserveScroll: true },
        );

    return (
        <>
            <Head title="Mutasi aset" />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <Heading
                        title="Mutasi aset"
                        description={
                            tab === 'ruangan'
                                ? 'Riwayat pindah ruangan. Untuk memindahkan barang, buka Aset lalu pilih Pindahkan.'
                                : 'Pindah pemilik antar lembaga. Diajukan dari Aset (Pindah kepemilikan), diterima lembaga tujuan.'
                        }
                    />
                    <Button asChild variant="outline">
                        <Link href="/sarpras/aset">Ke daftar aset</Link>
                    </Button>
                </div>

                <PageTabs
                    label="Jenis mutasi"
                    value={tab}
                    onChange={setTab}
                    tabs={[
                        { value: 'ruangan', label: 'Pindah ruangan' },
                        {
                            value: 'kepemilikan',
                            label: 'Pindah kepemilikan',
                            badge: ownership.pending,
                        },
                    ]}
                />

                {tab === 'kepemilikan' ? (
                    <OwnershipTransfersTab data={ownership} />
                ) : (
                    <section className="rounded-xl border">
                        <div className="grid gap-3 p-4 sm:grid-cols-2">
                            <label className="grid gap-1.5 text-sm font-medium">
                                Bulan
                                <Input
                                    type="month"
                                    value={filters.bulan ?? ''}
                                    onChange={(event) =>
                                        visit({
                                            bulan: event.target.value || null,
                                            page: 1,
                                        })
                                    }
                                />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">
                                Ruangan (asal atau tujuan)
                                <select
                                    className={selectClass}
                                    value={filters.ruangan ?? ''}
                                    onChange={(event) =>
                                        visit({
                                            ruangan: event.target.value || null,
                                            page: 1,
                                        })
                                    }
                                >
                                    <option value="">Semua ruangan</option>
                                    {rooms.map((room) => (
                                        <option
                                            key={room.value}
                                            value={room.value}
                                        >
                                            {room.label}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        </div>

                        {transfers.length === 0 ? (
                            <p className="border-t p-6 text-center text-sm text-muted-foreground">
                                {filters.bulan || filters.ruangan
                                    ? 'Tidak ada mutasi yang cocok dengan saringan.'
                                    : 'Belum ada mutasi.'}
                            </p>
                        ) : (
                            <ul className="divide-y border-t">
                                {transfers.map((transfer) => (
                                    <li key={transfer.id}>
                                        <Link
                                            href={`${BASE}/${transfer.id}`}
                                            className="flex items-start gap-3 p-4 hover:bg-muted/40"
                                        >
                                            <div className="grid size-10 shrink-0 place-items-center rounded-md bg-accent text-accent-foreground">
                                                <ArrowRightLeft
                                                    className="size-5"
                                                    aria-hidden="true"
                                                />
                                            </div>
                                            <div className="min-w-0 flex-1 space-y-1">
                                                <p className="font-medium break-words">
                                                    {formatNumber(
                                                        transfer.items,
                                                    )}{' '}
                                                    barang ke{' '}
                                                    {transfer.to_location}
                                                </p>
                                                <p className="text-sm break-words text-muted-foreground">
                                                    {transfer.reason}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {formatDate(
                                                        transfer.moved_on,
                                                    )}
                                                    {transfer.actor
                                                        ? ` · ${transfer.actor}`
                                                        : ''}
                                                </p>
                                            </div>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}

                        {page.last > 1 && (
                            <nav
                                aria-label="Halaman mutasi"
                                className="flex flex-wrap items-center justify-between gap-3 border-t p-4 text-sm"
                            >
                                <span className="text-muted-foreground">
                                    Halaman {page.current} dari {page.last} ·{' '}
                                    {formatNumber(page.total)} mutasi
                                </span>
                                <div className="flex gap-2">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        disabled={page.current <= 1}
                                        onClick={() =>
                                            visit({ page: page.current - 1 })
                                        }
                                    >
                                        <ChevronLeft />
                                        Sebelumnya
                                    </Button>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        disabled={page.current >= page.last}
                                        onClick={() =>
                                            visit({ page: page.current + 1 })
                                        }
                                    >
                                        Berikutnya
                                        <ChevronRight />
                                    </Button>
                                </div>
                            </nav>
                        )}
                    </section>
                )}
            </div>
        </>
    );
}
