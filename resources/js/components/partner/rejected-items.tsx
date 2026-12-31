import { formatRupiah } from '@/components/partner/settlement-parts';
import type { SettlementItem } from '@/components/partner/settlement-parts';

/** Hak yang tidak lolos pemeriksaan kasir, beserta alasannya (PRD-015 §7.2, MT-5). */
export function RejectedItems({ items }: { items: SettlementItem[] }) {
    if (items.length === 0) {
        return null;
    }

    return (
        <section aria-labelledby="rejected-title" className="space-y-3">
            <div>
                <h2 id="rejected-title" className="font-medium">
                    Tidak lolos pemeriksaan
                </h2>
                <p className="text-sm text-muted-foreground">
                    Haknya kembali ke saldo dan bisa diajukan lagi.
                </p>
            </div>
            <ul className="divide-y rounded-xl border">
                {items.map((item) => (
                    <li
                        key={item.id}
                        className="flex items-start justify-between gap-4 p-4 text-sm"
                    >
                        <div className="min-w-0">
                            <p className="break-words">{item.description}</p>
                            <p className="break-words text-destructive">
                                {item.reject_reason}
                            </p>
                        </div>
                        <span className="whitespace-nowrap tabular-nums">
                            {formatRupiah(item.net)}
                        </span>
                    </li>
                ))}
            </ul>
        </section>
    );
}
