import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { ConfirmAction } from '@/components/confirm-action';
import { RejectedItems } from '@/components/partner/rejected-items';
import { SettlementItems } from '@/components/partner/settlement-parts';
import type {
    SettlementItem,
    SettlementRow,
} from '@/components/partner/settlement-parts';
import { SettlementSummary } from '@/components/partner/settlement-summary';
import { WithdrawalCheck } from '@/components/partner/withdrawal-check';
import { Button } from '@/components/ui/button';

type Props = {
    settlement: SettlementRow & { cancel_reason: string | null };
    items: SettlementItem[];
    bank: { name: string; number: string; holder: string };
    canCancel: boolean;
    /** Kasir boleh memeriksa penarikan ini sekarang. */
    canCheck: boolean;
    backUrl: string;
    reasonMax: number;
};

const nextStep = {
    DIAJUKAN:
        'Diajukan mitra. Kasir memeriksanya per santri dulu, lalu Bendahara atau Admin Keuangan menyetujuinya.',
    MENUNGGU:
        'Menunggu persetujuan Bendahara atau Admin Keuangan di Keuangan → Pengeluaran. Yang memeriksa atau membuatnya tidak bisa menyetujui sendiri.',
    DISETUJUI:
        'Sudah disetujui. Tunai: kasir membayarnya dari Sesi kasir. Transfer: catat lewat tombol Realisasi di Keuangan → Pengeluaran, oleh orang yang bukan penyetujunya.',
    DIBAYAR: null,
    DIBATALKAN: null,
};

/** Detail penarikan untuk petugas (PRD-015 §7, §7.2; MT-2, MT-5), termasuk pemeriksaan kasir. */
export default function SettlementShow({
    settlement,
    items,
    bank,
    canCancel,
    canCheck,
    backUrl,
    reasonMax,
}: Props) {
    const accepted = items.filter((item) => !item.reject_reason);
    return (
        <>
            <Head title={settlement.number} />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <Link
                    href={backUrl}
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke penarikan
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
                                        Batalkan penarikan
                                    </Button>
                                }
                                title={`Batalkan ${settlement.number}?`}
                                description="Haknya kembali ke saldo mitra. Pengajuan pengeluarannya, bila sudah ada, ikut dibatalkan."
                                action={`/mitra/settlement/${settlement.id}/batalkan`}
                                confirmLabel="Batalkan penarikan"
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
                {canCheck ? (
                    <WithdrawalCheck
                        action={`/mitra/settlement/${settlement.id}/periksa`}
                        items={items}
                        reasonMax={reasonMax}
                    />
                ) : (
                    accepted.length > 0 && (
                        <SettlementItems
                            items={accepted}
                            total={settlement.total}
                        />
                    )
                )}
                <RejectedItems
                    items={items.filter((item) => item.reject_reason)}
                />
            </div>
        </>
    );
}
