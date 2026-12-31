import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { RejectedItems } from '@/components/partner/rejected-items';
import { SettlementItems } from '@/components/partner/settlement-parts';
import type {
    SettlementItem,
    SettlementRow,
} from '@/components/partner/settlement-parts';
import { SettlementSummary } from '@/components/partner/settlement-summary';

type Props = { settlement: SettlementRow; items: SettlementItem[] };

const nextStep = {
    DIAJUKAN: 'Menunggu diperiksa kasir pesantren, per santri.',
    MENUNGGU: 'Sudah diperiksa. Menunggu persetujuan pesantren.',
    DISETUJUI: 'Sudah disetujui. Menunggu uangnya dikeluarkan pesantren.',
    DIBAYAR: null,
    DIBATALKAN: 'Dibatalkan pesantren. Haknya kembali ke saldo Anda.',
};

/** Detail penarikan untuk penanggung jawab mitra (PRD-015 §6.3, §7.2; MT-2, MT-5). */
export default function MySettlementShow({ settlement, items }: Props) {
    const accepted = items.filter((item) => !item.reject_reason);

    return (
        <>
            <Head title={settlement.number} />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <Link
                    href="/usaha-saya/settlement"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke saldo & penarikan
                </Link>
                <SettlementSummary settlement={settlement}>
                    {nextStep[settlement.status] && (
                        <p className="rounded-md bg-muted p-3 text-sm">
                            {nextStep[settlement.status]}
                        </p>
                    )}
                </SettlementSummary>
                {accepted.length > 0 && (
                    <SettlementItems
                        items={accepted}
                        total={settlement.total}
                    />
                )}
                <RejectedItems
                    items={items.filter((item) => item.reject_reason)}
                />
            </div>
        </>
    );
}
