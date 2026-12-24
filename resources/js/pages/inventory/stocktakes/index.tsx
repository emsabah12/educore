import { Head, Link, router } from '@inertiajs/react';
import { ClipboardCheck, Plus } from 'lucide-react';
import Heading from '@/components/heading';
import { formatDate } from '@/components/inventory/format';
import { Progress, StocktakeBadge } from '@/components/inventory/stocktake';
import { PageTabs } from '@/components/page-tabs';
import { Button } from '@/components/ui/button';

type Row = {
    id: string;
    number: string;
    title: string;
    organization: string;
    status: string;
    status_label: string;
    started_on: string;
    closed_at: string | null;
    rooms: number;
    rooms_done: number;
    items: number;
    checked: number;
};

/**
 * Sarpras → Stok opname (PRD-013 §12.4, IV-8a): tab Berjalan · Selesai. PIC ruangan melihat sesi yang memuat
 * ruangannya.
 */
export default function Stocktakes({
    tab,
    stocktakes,
    canCreate,
}: {
    tab: 'berjalan' | 'selesai';
    stocktakes: Row[];
    canCreate: boolean;
}) {
    return (
        <>
            <Head title="Stok opname" />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <Heading
                        title="Stok opname"
                        description="Cocokkan catatan aset dengan keadaan fisik per ruangan. Temuan diterapkan saat sesi ditutup."
                    />
                    {canCreate && (
                        <Button asChild>
                            <Link href="/sarpras/opname/buat">
                                <Plus />
                                Buat sesi opname
                            </Link>
                        </Button>
                    )}
                </div>

                <PageTabs
                    label="Bagian stok opname"
                    value={tab}
                    onChange={(next) =>
                        router.get(
                            '/sarpras/opname',
                            next === 'berjalan' ? {} : { tab: next },
                            { preserveState: true },
                        )
                    }
                    tabs={[
                        { value: 'berjalan', label: 'Berjalan' },
                        { value: 'selesai', label: 'Selesai' },
                    ]}
                />

                {stocktakes.length === 0 ? (
                    <p className="rounded-xl border p-6 text-center text-sm text-muted-foreground">
                        {tab === 'berjalan'
                            ? 'Tidak ada sesi opname yang berjalan.'
                            : 'Belum ada sesi opname yang selesai.'}
                    </p>
                ) : (
                    <ul className="grid gap-3 md:grid-cols-2">
                        {stocktakes.map((row) => (
                            <li key={row.id}>
                                <Link
                                    href={`/sarpras/opname/${row.id}`}
                                    className="block space-y-3 rounded-xl border p-4 hover:bg-muted/40"
                                >
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <p className="font-mono text-xs text-muted-foreground">
                                                {row.number}
                                            </p>
                                            <p className="font-semibold break-words">
                                                {row.title}
                                            </p>
                                            <p className="text-sm break-words text-muted-foreground">
                                                {row.organization} · mulai{' '}
                                                {formatDate(row.started_on)}
                                            </p>
                                        </div>
                                        <StocktakeBadge
                                            status={row.status}
                                            label={row.status_label}
                                        />
                                    </div>
                                    <Progress
                                        done={row.checked}
                                        total={row.items}
                                    />
                                    <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                        <ClipboardCheck className="size-4" />
                                        {row.rooms_done} dari {row.rooms}{' '}
                                        ruangan selesai dihitung
                                    </p>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}
