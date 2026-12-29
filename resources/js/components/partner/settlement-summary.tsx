import type { ReactNode } from 'react';
import {
    formatDate,
    formatRupiah,
    SettlementBadge,
} from '@/components/partner/settlement-parts';
import type { SettlementRow } from '@/components/partner/settlement-parts';

/** Kepala detail settlement, dipakai halaman petugas dan halaman mitra. */
export function SettlementSummary({
    settlement,
    extra = [],
    actions,
    children,
}: {
    settlement: SettlementRow;
    extra?: [string, string][];
    actions?: ReactNode;
    children?: ReactNode;
}) {
    const facts: [string, string][] = [
        ['Mitra', settlement.partner],
        ['Lembaga', settlement.organization],
        ['Hak sampai tanggal', formatDate(settlement.cutoff_on)],
        ['Dibuat', formatDate(settlement.created_on)],
        ...(settlement.paid_on
            ? ([['Dibayar', formatDate(settlement.paid_on)]] as [
                  string,
                  string,
              ][])
            : []),
        ...extra,
    ];

    return (
        <section className="space-y-4 rounded-xl border p-5">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div className="space-y-1.5">
                    <h1 className="text-xl font-semibold">
                        {settlement.number}
                    </h1>
                    <SettlementBadge
                        status={settlement.status}
                        label={settlement.status_label}
                    />
                    <p className="text-2xl font-semibold tabular-nums">
                        {formatRupiah(settlement.total)}
                    </p>
                </div>
                {actions && (
                    <div className="flex flex-wrap gap-2">{actions}</div>
                )}
            </div>
            <dl className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                {facts.map(([label, value]) => (
                    <div key={label} className="min-w-0">
                        <dt className="text-xs text-muted-foreground">
                            {label}
                        </dt>
                        <dd className="text-sm break-words">{value}</dd>
                    </div>
                ))}
            </dl>
            {children}
        </section>
    );
}
