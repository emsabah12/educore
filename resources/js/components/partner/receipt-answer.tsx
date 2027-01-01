import { CheckCircle2 } from 'lucide-react';
import { ConfirmAction } from '@/components/confirm-action';
import {
    formatDate,
    formatRupiah,
} from '@/components/partner/settlement-parts';
import type { SettlementRow } from '@/components/partner/settlement-parts';
import { Button } from '@/components/ui/button';

/** Mitra menjawab apakah uang penarikannya sudah diterima (PRD-015 §7.2 butir 6, MT-6). */
export function ReceiptAnswer({
    settlement,
    reasonMax,
}: {
    settlement: SettlementRow;
    reasonMax: number;
}) {
    if (settlement.status !== 'DIBAYAR' || settlement.receipt === 'DITERIMA') {
        return null;
    }

    const action = `/usaha-saya/settlement/${settlement.id}/konfirmasi`;
    const amount = formatRupiah(settlement.total);

    return (
        <section
            aria-labelledby="receipt-title"
            className="space-y-3 rounded-xl border p-5"
        >
            <h2 id="receipt-title" className="font-medium">
                {settlement.receipt === 'BELUM'
                    ? 'Anda melapor uangnya belum diterima'
                    : `Apakah ${amount} sudah Anda terima?`}
            </h2>
            <p className="text-sm break-words text-muted-foreground">
                {settlement.receipt === 'BELUM'
                    ? `Dilaporkan ${settlement.receipt_on ? formatDate(settlement.receipt_on) : ''}: ${settlement.receipt_note}. Pesantren sedang memeriksanya. Bila uangnya sudah sampai, konfirmasi di sini.`
                    : 'Hitung uangnya atau cek rekening Anda dulu, lalu pilih salah satu.'}
            </p>
            <div className="flex flex-col gap-2 sm:flex-row">
                <ConfirmAction
                    trigger={
                        <Button type="button">
                            <CheckCircle2 />
                            Uang sudah diterima
                        </Button>
                    }
                    title={`Konfirmasi terima ${amount}?`}
                    description="Setelah dikonfirmasi, jawaban ini tidak bisa diubah."
                    action={action}
                    confirmLabel="Ya, sudah diterima"
                    destructive={false}
                    errorBag="receipt"
                    hidden={{ answer: 'DITERIMA' }}
                />
                {settlement.receipt === null && (
                    <ConfirmAction
                        trigger={
                            <Button type="button" variant="outline">
                                Belum diterima
                            </Button>
                        }
                        title="Laporkan uang belum diterima?"
                        description="Bendahara pesantren diberi tahu dan memeriksa bukti bayarnya."
                        action={action}
                        confirmLabel="Kirim laporan"
                        reason={{
                            label: 'Apa yang terjadi?',
                            max: reasonMax,
                            placeholder: 'Mis. transfer belum masuk',
                        }}
                        errorBag="receipt"
                        hidden={{ answer: 'BELUM' }}
                    />
                )}
            </div>
        </section>
    );
}
