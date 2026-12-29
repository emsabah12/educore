import { Head, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import {
    formatRupiah,
    SettlementList,
} from '@/components/partner/settlement-parts';
import type { SettlementPage } from '@/components/partner/settlement-parts';

type Props = {
    ready: {
        organization_id: string;
        organization: string;
        ready_count: number;
        ready: number;
        later: number;
    }[];
    settlements: SettlementPage;
};

/** Usaha saya → Hak & pembayaran (PRD-015 §6.3, MT-2): penanggung jawab mitra, hanya lihat. */
export default function MySettlements({ ready, settlements }: Props) {
    return (
        <>
            <Head title="Hak & pembayaran" />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <Heading
                    title="Hak & pembayaran"
                    description="Hak usaha Anda dari tagihan santri yang sudah lunas, dan pembayarannya oleh pesantren."
                />

                <section aria-labelledby="ready-title" className="space-y-3">
                    <h2 id="ready-title" className="font-medium">
                        Belum dibayarkan
                    </h2>
                    {ready.length === 0 ? (
                        <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                            Tidak ada hak yang menunggu dibayarkan.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-xl border">
                            {ready.map((row) => (
                                <li
                                    key={row.organization_id}
                                    className="flex flex-col gap-1 p-4 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <span className="font-medium break-words">
                                        {row.organization}
                                    </span>
                                    <div className="sm:text-right">
                                        <p className="font-semibold tabular-nums">
                                            {formatRupiah(row.ready)}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {row.ready_count} tagihan
                                            {row.later > 0 &&
                                                ` · ${formatRupiah(row.later)} menunggu bulannya`}
                                        </p>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section aria-labelledby="history-title" className="space-y-3">
                    <h2 id="history-title" className="font-medium">
                        Settlement
                    </h2>
                    <SettlementList
                        settlements={settlements}
                        baseUrl="/usaha-saya/settlement"
                        showPartner={false}
                        empty="Belum ada settlement."
                        onPage={(page) =>
                            router.get('/usaha-saya/settlement', {
                                halaman: page,
                            })
                        }
                    />
                </section>
            </div>
        </>
    );
}
