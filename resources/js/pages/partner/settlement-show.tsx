import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { ConfirmAction } from '@/components/confirm-action';
import { SettlementItems } from '@/components/partner/settlement-parts';
import type {
    SettlementItem,
    SettlementRow,
} from '@/components/partner/settlement-parts';
import { SettlementSummary } from '@/components/partner/settlement-summary';
import { Button } from '@/components/ui/button';

type Props = {
    settlement: SettlementRow & { cancel_reason: string | null };
    items: SettlementItem[];
    bank: { name: string; number: string; holder: string };
    canCancel: boolean;
};

const nextStep = {
    MENUNGGU:
        'Pengajuannya menunggu persetujuan di Keuangan → Pengeluaran. Pembuat settlement tidak bisa menyetujuinya sendiri.',
    DISETUJUI:
        'Sudah disetujui. Transfer uangnya, lalu catat lewat tombol Realisasi di Keuangan → Pengeluaran.',
    DIBAYAR: null,
    DIBATALKAN: null,
};

/** Detail settlement untuk petugas (PRD-015 §7, MT-2). */
export default function SettlementShow({
    settlement,
    items,
    bank,
    canCancel,
}: Props) {
    return (
        <>
            <Head title={settlement.number} />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <Link
                    href="/mitra/settlement"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke settlement
                </Link>
                <SettlementSummary
                    settlement={settlement}
                    extra={[
                        ['Rekening tujuan', `${bank.name} ${bank.number}`],
                        ['Atas nama', bank.holder],
                    ]}
                    actions={
                        canCancel && (
                            <ConfirmAction
                                trigger={
                                    <Button type="button" variant="outline">
                                        Batalkan settlement
                                    </Button>
                                }
                                title={`Batalkan ${settlement.number}?`}
                                description="Pengajuan pengeluarannya ikut dibatalkan. Haknya bisa masuk settlement berikutnya."
                                action={`/mitra/settlement/${settlement.id}/batalkan`}
                                confirmLabel="Batalkan settlement"
                                reason={{
                                    label: 'Alasan',
                                    max: 200,
                                    required: true,
                                }}
                                errorBag="cancel"
                            />
                        )
                    }
                >
                    {nextStep[settlement.status] && (
                        <p className="rounded-md bg-muted p-3 text-sm">
                            {nextStep[settlement.status]}
                        </p>
                    )}
                    {settlement.cancel_reason && (
                        <p className="text-sm text-destructive">
                            {settlement.cancel_reason}
                        </p>
                    )}
                </SettlementSummary>
                <SettlementItems items={items} total={settlement.total} />
            </div>
        </>
    );
}
