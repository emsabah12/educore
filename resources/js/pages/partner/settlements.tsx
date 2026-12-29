import { Head, Link, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import { selectClass } from '@/components/native-select';
import {
    formatRupiah,
    SettlementList,
} from '@/components/partner/settlement-parts';
import type { SettlementPage } from '@/components/partner/settlement-parts';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

type Option = { value: string; label: string };

type ReadyRow = {
    partner_id: string;
    partner: string;
    organization_id: string;
    organization: string;
    ready_count: number;
    ready: number;
    later: number;
    can_create: boolean;
};

type Props = {
    ready: ReadyRow[];
    settlements: SettlementPage;
    filters: { partner: string | null; status: string | null };
    options: { partners: Option[]; statuses: Option[] };
};

/** Mitra → Settlement mitra (PRD-015 §7, MT-2). */
export default function Settlements({
    ready,
    settlements,
    filters,
    options,
}: Props) {
    const visit = (overrides: Record<string, string | null>) => {
        const query: Record<string, string | null> = {
            mitra: filters.partner,
            status: filters.status,
            ...overrides,
        };

        router.get(
            '/mitra/settlement',
            Object.fromEntries(
                Object.entries(query).filter(([, value]) => value),
            ),
            { preserveScroll: true, preserveState: true },
        );
    };

    return (
        <>
            <Head title="Settlement mitra" />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <Heading
                    title="Settlement mitra"
                    description="Bayarkan hak mitra dari tagihan yang sudah lunas. Setiap settlement diajukan otomatis ke Pengeluaran."
                />

                <section aria-labelledby="ready-title" className="space-y-3">
                    <h2 id="ready-title" className="font-medium">
                        Hak yang belum dibayarkan
                    </h2>
                    {ready.length === 0 ? (
                        <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                            Tidak ada. Hak mitra muncul di sini setelah tagihan
                            santrinya lunas.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-xl border">
                            {ready.map((row) => (
                                <li
                                    key={`${row.partner_id}-${row.organization_id}`}
                                    className="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <div className="min-w-0">
                                        <p className="font-medium break-words">
                                            {row.partner}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {row.organization}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-3 sm:justify-end">
                                        <div className="sm:text-right">
                                            <p className="font-semibold tabular-nums">
                                                {formatRupiah(row.ready)}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {row.ready_count} hak siap
                                                dibayarkan
                                                {row.later > 0 &&
                                                    ` · ${formatRupiah(row.later)} menunggu bulannya`}
                                            </p>
                                        </div>
                                        {row.can_create && (
                                            <Button variant="outline" asChild>
                                                <Link
                                                    href={`/mitra/settlement/buat?mitra=${row.partner_id}&lembaga=${row.organization_id}`}
                                                >
                                                    Buat settlement
                                                </Link>
                                            </Button>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section aria-labelledby="history-title" className="space-y-3">
                    <h2 id="history-title" className="font-medium">
                        Riwayat settlement
                    </h2>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="mitra">Mitra</Label>
                            <select
                                id="mitra"
                                className={selectClass}
                                value={filters.partner ?? ''}
                                onChange={(event) =>
                                    visit({ mitra: event.target.value })
                                }
                            >
                                <option value="">Semua mitra</option>
                                {options.partners.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="status">Status</Label>
                            <select
                                id="status"
                                className={selectClass}
                                value={filters.status ?? ''}
                                onChange={(event) =>
                                    visit({ status: event.target.value })
                                }
                            >
                                <option value="">Semua status</option>
                                {options.statuses.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                    </div>
                    <SettlementList
                        settlements={settlements}
                        baseUrl="/mitra/settlement"
                        showPartner
                        empty={
                            filters.partner || filters.status
                                ? 'Tidak ada settlement dengan saringan ini.'
                                : 'Belum ada settlement.'
                        }
                        onPage={(page) => visit({ halaman: String(page) })}
                    />
                </section>
            </div>
        </>
    );
}
