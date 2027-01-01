import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { ConfirmAction } from '@/components/confirm-action';
import { ProofLink } from '@/components/partner/proof-link';
import { RejectedItems } from '@/components/partner/rejected-items';
import { SettlementItems } from '@/components/partner/settlement-parts';
import type {
    SettlementItem,
    SettlementPayment,
    SettlementRow,
} from '@/components/partner/settlement-parts';
import { SettlementSummary } from '@/components/partner/settlement-summary';
import { WithdrawalCheck } from '@/components/partner/withdrawal-check';
import { Button } from '@/components/ui/button';

type Props = {
    settlement: SettlementRow & { cancel_reason: string | null };
    items: SettlementItem[];
    bank: { name: string; number: string; holder: string };
    payment: SettlementPayment;
    /** Tanda terima tunai: sejak disetujui, atau sesudah dibayar tunai. */
    canPrintReceipt: boolean;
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
        'Sudah disetujui. Tunai: cetak tanda terima, minta mitra menandatanganinya, lalu kasir membayar dari Sesi kasir dan mengunggah fotonya. Transfer: catat lewat tombol Realisasi di Keuangan → Pengeluaran, oleh orang yang bukan penyetujunya.',
    DIBAYAR: null,
    DIBATALKAN: null,
};

/** Detail penarikan untuk petugas (PRD-015 §7, §7.2; MT-2, MT-5, MT-6), termasuk pemeriksaan kasir. */
export default function SettlementShow({
    settlement,
    items,
    bank,
    payment,
    canPrintReceipt,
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
                        <>
                            {canPrintReceipt && (
                                <Button asChild variant="outline">
                                    <Link
                                        href={`/mitra/settlement/${settlement.id}/tanda-terima`}
                                    >
                                        <Printer />
                                        Cetak tanda terima
                                    </Link>
                                </Button>
                            )}
                            {canCancel && (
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
                            )}
                        </>
                    }
                >
                    {nextStep[settlement.status] && (
                        <p className="rounded-md bg-muted p-3 text-sm">
                            {nextStep[settlement.status]}
                        </p>
                    )}
                    <ProofLink
                        payment={payment}
                        href={`/mitra/settlement/${settlement.id}/bukti`}
                    />
                    {settlement.receipt === 'BELUM' && (
                        <div
                            role="alert"
                            className="space-y-1 rounded-md border border-destructive/40 p-3 text-sm"
                        >
                            <p className="font-medium text-destructive">
                                Mitra melapor uangnya belum diterima
                            </p>
                            <p className="break-words">
                                {settlement.receipt_note}
                            </p>
                            <p className="text-muted-foreground">
                                Periksa bukti bayarnya dan hubungi mitra. Bila
                                memang belum dibayar, batalkan realisasinya di
                                Keuangan → Pengeluaran, lalu bayar ulang. Bila
                                sudah sampai, mitra mengonfirmasinya sendiri.
                            </p>
                        </div>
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
