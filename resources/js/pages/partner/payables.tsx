import { Head } from '@inertiajs/react';
import { CircleAlert, CircleCheck } from 'lucide-react';
import Heading from '@/components/heading';
import { sumOf } from '@/components/partner/balance-parts';
import type {
    BalanceKey,
    BalanceRow,
} from '@/components/partner/balance-parts';
import {
    formatDate,
    formatRupiah,
} from '@/components/partner/settlement-parts';

type LedgerState = 'BELUM_MULAI' | 'MENYUSUN' | 'SIAP';

type Group = {
    organization_id: string;
    organization: string;
    rows: BalanceRow[];
    payable: number;
    /** Saldo akun Utang mitra; null = pembukuan belum bisa dibandingkan. */
    ledger: number | null;
};

type Props = { groups: Group[]; ledgerState: LedgerState; asOf: string };

const columns: { key: BalanceKey; label: string }[] = [
    { key: 'ready', label: 'Siap diambil' },
    { key: 'in_process', label: 'Diproses' },
    { key: 'unpaid', label: 'Santri belum lunas' },
    { key: 'held', label: 'Ditahan' },
    { key: 'payable', label: 'Total utang' },
    { key: 'later', label: 'Dibayar di muka' },
    { key: 'paid_out', label: 'Sudah diambil' },
];

const ledgerNotes: Record<LedgerState, string | null> = {
    BELUM_MULAI:
        'Pembukuan belum dimulai, jadi daftar ini belum bisa dicocokkan dengan neraca.',
    MENYUSUN:
        'Jurnal masih disusun. Muat ulang halaman ini sebentar lagi untuk mencocokkannya dengan neraca.',
    SIAP: null,
};

function LedgerCheck({ payable, ledger }: { payable: number; ledger: number }) {
    const difference = ledger - payable;

    return difference === 0 ? (
        <p className="flex items-start gap-2 text-sm text-muted-foreground">
            <CircleCheck className="mt-0.5 size-4 shrink-0 text-primary" />
            <span>{`Cocok dengan Utang mitra di neraca (${formatRupiah(ledger)}).`}</span>
        </p>
    ) : (
        <p
            role="alert"
            className="flex items-start gap-2 text-sm text-destructive"
        >
            <CircleAlert className="mt-0.5 size-4 shrink-0" />
            <span>
                {`Utang mitra di neraca ${formatRupiah(ledger)}, berbeda ${formatRupiah(Math.abs(difference))}. Periksa jurnal akun Utang mitra di Pembukuan.`}
            </span>
        </p>
    );
}

/** Mitra → Daftar utang mitra (PRD-015 §7.2, MT-4). */
export default function PartnerPayables({ groups, ledgerState, asOf }: Props) {
    const note = ledgerNotes[ledgerState];

    return (
        <>
            <Head title="Daftar utang mitra" />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <Heading
                    title="Daftar utang mitra"
                    description={`Rincian Utang mitra di neraca per ${formatDate(asOf)}. Tagihan bulan mendatang belum dihitung sebagai utang.`}
                />

                {note !== null && (
                    <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">
                        {note}
                    </p>
                )}

                {groups.length === 0 ? (
                    <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                        Belum ada utang ke mitra. Utang muncul setelah tagihan
                        usahanya, misalnya laundry, diterbitkan.
                    </p>
                ) : (
                    groups.map((group) => (
                        <section
                            key={group.organization_id}
                            aria-labelledby={`org-${group.organization_id}`}
                            className="space-y-3"
                        >
                            <h2
                                id={`org-${group.organization_id}`}
                                className="font-medium break-words"
                            >
                                {group.organization}
                            </h2>
                            <div className="overflow-x-auto rounded-xl border">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b text-xs whitespace-nowrap text-muted-foreground">
                                            <th className="p-3 text-left font-medium">
                                                Mitra
                                            </th>
                                            {columns.map(({ key, label }) => (
                                                <th
                                                    key={key}
                                                    className="p-3 text-right font-medium"
                                                >
                                                    {label}
                                                </th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {group.rows.map((row) => (
                                            <tr key={row.partner_id}>
                                                <th
                                                    scope="row"
                                                    className="min-w-32 p-3 text-left font-medium break-words"
                                                >
                                                    {row.partner}
                                                </th>
                                                {columns.map(({ key }) => (
                                                    <td
                                                        key={key}
                                                        className={`p-3 text-right whitespace-nowrap tabular-nums ${key === 'payable' ? 'font-semibold' : ''}`}
                                                    >
                                                        {formatRupiah(row[key])}
                                                    </td>
                                                ))}
                                            </tr>
                                        ))}
                                    </tbody>
                                    <tfoot>
                                        <tr className="border-t font-semibold">
                                            <th
                                                scope="row"
                                                className="p-3 text-left"
                                            >
                                                Total
                                            </th>
                                            {columns.map(({ key }) => (
                                                <td
                                                    key={key}
                                                    className="p-3 text-right whitespace-nowrap tabular-nums"
                                                >
                                                    {formatRupiah(
                                                        sumOf(group.rows, key),
                                                    )}
                                                </td>
                                            ))}
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                            {group.ledger !== null && (
                                <LedgerCheck
                                    payable={group.payable}
                                    ledger={group.ledger}
                                />
                            )}
                        </section>
                    ))
                )}

                {groups.length > 0 && (
                    <p className="text-xs text-muted-foreground">
                        Total utang = siap diambil + diproses + santri belum
                        lunas + ditahan. Dibayar di muka dan sudah diambil tidak
                        termasuk utang di neraca hari ini.
                    </p>
                )}
            </div>
        </>
    );
}
