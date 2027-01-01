import { Paperclip } from 'lucide-react';
import type { SettlementPayment } from '@/components/partner/settlement-parts';

/** Tautan bukti bayar; pembayaran sebelum MT-6 mungkin tidak punya bukti. */
export function ProofLink({
    payment,
    href,
}: {
    payment: SettlementPayment;
    href: string;
}) {
    if (payment === null) {
        return null;
    }

    const method = payment.method === 'TUNAI' ? 'Tunai' : 'Transfer';

    return (
        <p className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
            <span>
                {payment.paid_by
                    ? `${method}, dicatat ${payment.paid_by}.`
                    : `Dibayar ${method.toLowerCase()}.`}
            </span>
            {payment.has_proof ? (
                <a
                    href={href}
                    className="inline-flex items-center gap-1 text-primary underline underline-offset-4"
                >
                    <Paperclip className="size-3.5" />
                    Unduh bukti bayar
                </a>
            ) : (
                <span className="text-muted-foreground">
                    Bukti bayarnya tidak diunggah.
                </span>
            )}
        </p>
    );
}
