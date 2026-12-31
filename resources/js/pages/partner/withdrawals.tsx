import { Head, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import { SettlementList } from '@/components/partner/settlement-parts';
import type { SettlementPage } from '@/components/partner/settlement-parts';

/** Mitra → Periksa penarikan (PRD-015 §7.2, MT-5): halaman kasir. */
export default function Withdrawals({
    settlements,
}: {
    settlements: SettlementPage;
}) {
    return (
        <>
            <Head title="Periksa penarikan" />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <Heading
                    title="Periksa penarikan"
                    description="Penarikan saldo yang diajukan mitra. Buka yang menunggu diperiksa, lalu cocokkan per santri."
                />
                <SettlementList
                    settlements={settlements}
                    baseUrl="/mitra/settlement"
                    showPartner
                    empty="Belum ada penarikan yang diajukan mitra."
                    onPage={(halaman) =>
                        router.get(
                            '/mitra/penarikan',
                            { halaman },
                            { preserveScroll: true },
                        )
                    }
                />
            </div>
        </>
    );
}
