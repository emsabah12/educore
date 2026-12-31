import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { SettlementItems } from '@/components/partner/settlement-parts';
import type {
    SettlementItem,
    SettlementRow,
} from '@/components/partner/settlement-parts';
import { SettlementSummary } from '@/components/partner/settlement-summary';

type Props = { settlement: SettlementRow; items: SettlementItem[] };

/** Detail settlement untuk penanggung jawab mitra (PRD-015 §6.3, MT-2). */
export default function MySettlementShow({ settlement, items }: Props) {
    return (
        <>
            <Head title={settlement.number} />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <Link
                    href="/usaha-saya/settlement"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke saldo & pembayaran
                </Link>
                <SettlementSummary settlement={settlement} />
                <SettlementItems items={items} total={settlement.total} />
            </div>
        </>
    );
}
