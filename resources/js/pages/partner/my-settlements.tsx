import { Head, Link, router } from '@inertiajs/react';
import { HandCoins } from 'lucide-react';
import { ConfirmAction } from '@/components/confirm-action';
import Heading from '@/components/heading';
import { sumOf } from '@/components/partner/balance-parts';
import type {
    BalanceKey,
    BalanceRow,
} from '@/components/partner/balance-parts';
import {
    formatDate,
    formatRupiah,
    PageNav,
    SettlementList,
} from '@/components/partner/settlement-parts';
import type { SettlementPage } from '@/components/partner/settlement-parts';
import { Button } from '@/components/ui/button';

type Move = {
    date: string;
    amount_in: number;
    amount_out: number;
    count: number;
    balance: number;
    settlement_id: string | null;
    settlement: string | null;
};

type Props = {
    /** Saldo siap diambil per lembaga; `open` = nomor penarikan yang masih berjalan. */
    withdrawable: {
        organization_id: string;
        organization: string;
        count: number;
        amount: number;
        open: string | null;
    }[];
    balances: BalanceRow[];
    history: { rows: Move[]; total: number; page: number; last_page: number };
    settlements: SettlementPage;
};

/** Bagian yang belum bisa diambil, beserta sebabnya. */
const waiting: { key: BalanceKey; label: string; hint: string }[] = [
    {
        key: 'unpaid',
        label: 'Santri belum lunas',
        hint: 'Masuk saldo setelah tagihannya lunas.',
    },
    {
        key: 'later',
        label: 'Dibayar di muka',
        hint: 'Bisa diambil mulai tanggal 1 bulan tagihannya.',
    },
    {
        key: 'held',
        label: 'Ditahan',
        hint: 'Santrinya sudah berhenti; sedang diurus pesantren.',
    },
];

/** Usaha saya → Saldo & penarikan (PRD-015 §6.3, §7.2; MT-2, MT-4, MT-5): penanggung jawab mitra. */
export default function MySettlements({
    withdrawable,
    balances,
    history,
    settlements,
}: Props) {
    const open = (query: { halaman?: number; riwayat?: number }) =>
        router.get(
            '/usaha-saya/settlement',
            {
                halaman: settlements.page,
                riwayat: history.page,
                ...query,
            },
            { preserveScroll: true, preserveState: true },
        );
    const visibleWaiting = waiting.filter(
        ({ key }) => sumOf(balances, key) !== 0,
    );

    return (
        <>
            <Head title="Saldo & penarikan" />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <Heading
                    title="Saldo & penarikan"
                    description="Hak usaha Anda dari tagihan santri yang sudah lunas, dan penarikannya dari pesantren."
                />

                <section aria-labelledby="balance-title" className="space-y-3">
                    <h2 id="balance-title" className="sr-only">
                        Saldo
                    </h2>
                    <dl className="grid gap-3 sm:grid-cols-3">
                        <div className="rounded-xl border bg-card p-4">
                            <dt className="text-sm text-muted-foreground">
                                Siap diambil
                            </dt>
                            <dd className="mt-1 text-2xl font-semibold break-words text-primary tabular-nums">
                                {formatRupiah(sumOf(balances, 'ready'))}
                            </dd>
                        </div>
                        <div className="rounded-xl border bg-card p-4">
                            <dt className="text-sm text-muted-foreground">
                                Sedang diproses
                            </dt>
                            <dd className="mt-1 text-2xl font-semibold break-words tabular-nums">
                                {formatRupiah(sumOf(balances, 'in_process'))}
                            </dd>
                        </div>
                        <div className="rounded-xl border bg-card p-4">
                            <dt className="text-sm text-muted-foreground">
                                Sudah diambil
                            </dt>
                            <dd className="mt-1 text-2xl font-semibold break-words tabular-nums">
                                {formatRupiah(sumOf(balances, 'paid_out'))}
                            </dd>
                        </div>
                    </dl>

                    {balances.length > 1 && (
                        <ul className="divide-y rounded-xl border">
                            {balances.map((row) => (
                                <li
                                    key={row.organization_id}
                                    className="flex flex-col gap-1 p-4 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <span className="font-medium break-words">
                                        {row.organization}
                                    </span>
                                    <div className="sm:text-right">
                                        <p className="font-semibold tabular-nums">
                                            {formatRupiah(row.ready)}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {`Diproses ${formatRupiah(row.in_process)} · sudah diambil ${formatRupiah(row.paid_out)}`}
                                        </p>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                {withdrawable.length > 0 && (
                    <section
                        aria-labelledby="withdraw-title"
                        className="space-y-3"
                    >
                        <h2 id="withdraw-title" className="font-medium">
                            Ajukan penarikan
                        </h2>
                        <ul className="divide-y rounded-xl border">
                            {withdrawable.map((row) => (
                                <li
                                    key={row.organization_id}
                                    className="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <div className="min-w-0">
                                        <p className="font-medium break-words">
                                            {row.organization}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {row.open
                                                ? `${formatRupiah(row.amount)} menunggu. Bisa diajukan setelah ${row.open} selesai.`
                                                : `${formatRupiah(row.amount)} dari ${row.count} tagihan lunas`}
                                        </p>
                                    </div>
                                    {row.open === null && (
                                        <ConfirmAction
                                            trigger={
                                                <Button type="button">
                                                    <HandCoins />
                                                    Ajukan penarikan
                                                </Button>
                                            }
                                            title={`Tarik ${formatRupiah(row.amount)}?`}
                                            description={`Semua saldo siap diambil di ${row.organization} diajukan sekaligus. Kasir memeriksanya per santri, lalu pesantren menyetujuinya sebelum uangnya keluar.`}
                                            action="/usaha-saya/settlement"
                                            confirmLabel="Ajukan"
                                            destructive={false}
                                            errorBag="withdraw"
                                            hidden={{
                                                organization_id:
                                                    row.organization_id,
                                                expected_total: String(
                                                    row.amount,
                                                ),
                                            }}
                                        />
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {visibleWaiting.length > 0 && (
                    <section
                        aria-labelledby="waiting-title"
                        className="space-y-3"
                    >
                        <h2 id="waiting-title" className="font-medium">
                            Belum bisa diambil
                        </h2>
                        <ul className="divide-y rounded-xl border">
                            {visibleWaiting.map(({ key, label, hint }) => (
                                <li
                                    key={key}
                                    className="flex items-start justify-between gap-4 p-4"
                                >
                                    <div className="min-w-0">
                                        <p className="font-medium">{label}</p>
                                        <p className="text-sm text-muted-foreground">
                                            {hint}
                                        </p>
                                    </div>
                                    <span className="font-semibold whitespace-nowrap tabular-nums">
                                        {formatRupiah(sumOf(balances, key))}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <section aria-labelledby="moves-title" className="space-y-3">
                    <h2 id="moves-title" className="font-medium">
                        Riwayat saldo
                    </h2>
                    {history.rows.length === 0 ? (
                        <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                            Belum ada. Hak Anda muncul di sini setelah tagihan
                            santri lunas.
                        </p>
                    ) : (
                        <>
                            <ul className="divide-y rounded-xl border">
                                {history.rows.map((move) => (
                                    <li
                                        key={`${move.date}-${move.settlement_id ?? 'masuk'}`}
                                        className="flex items-start justify-between gap-4 p-4"
                                    >
                                        <div className="min-w-0">
                                            {move.settlement_id === null ? (
                                                <p className="font-medium">
                                                    {`Hak dari ${move.count} tagihan lunas`}
                                                </p>
                                            ) : (
                                                <p className="font-medium break-words">
                                                    {'Dibayar '}
                                                    <Link
                                                        href={`/usaha-saya/settlement/${move.settlement_id}`}
                                                        className="text-primary hover:underline"
                                                    >
                                                        {move.settlement}
                                                    </Link>
                                                </p>
                                            )}
                                            <p className="text-sm text-muted-foreground">
                                                {formatDate(move.date)}
                                            </p>
                                        </div>
                                        <div className="text-right whitespace-nowrap tabular-nums">
                                            <p className="font-semibold">
                                                {move.settlement_id === null
                                                    ? `+ ${formatRupiah(move.amount_in)}`
                                                    : `− ${formatRupiah(move.amount_out)}`}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {`Saldo ${formatRupiah(move.balance)}`}
                                            </p>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                            <p className="text-xs text-muted-foreground">
                                Saldo di riwayat = siap diambil + sedang
                                diproses.
                            </p>
                            <PageNav
                                label="Halaman riwayat saldo"
                                page={history.page}
                                lastPage={history.last_page}
                                onPage={(page) => open({ riwayat: page })}
                            />
                        </>
                    )}
                </section>

                <section aria-labelledby="history-title" className="space-y-3">
                    <h2 id="history-title" className="font-medium">
                        Daftar penarikan
                    </h2>
                    <SettlementList
                        settlements={settlements}
                        baseUrl="/usaha-saya/settlement"
                        showPartner={false}
                        empty="Belum ada penarikan."
                        onPage={(page) => open({ halaman: page })}
                    />
                </section>
            </div>
        </>
    );
}
