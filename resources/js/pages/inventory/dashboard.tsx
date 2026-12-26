import { Head, Link, router } from '@inertiajs/react';
import { FileBarChart } from 'lucide-react';
import { formatNumber, formatRupiah } from '@/components/inventory/format';
import type { GroupRow, Totals } from '@/components/inventory/report';
import {
    BarRow,
    ConditionBar,
    percent,
    StatCard,
} from '@/components/inventory/report';
import { Button } from '@/components/ui/button';
import { selectClass } from '@/components/native-select';

type Dashboard = {
    totals: Totals;
    loaned: number;
    late_loans: number;
    in_repair: number;
    pending_writeoff: number;
    low_stock: number;
    stocktakes: number;
    categories: GroupRow[];
    organizations: GroupRow[];
    activity: {
        receipts: number;
        received_items: number;
        transfers: number;
        loans: number;
        damages: number;
        maintenances: number;
        maintenance_cost: number;
        writeoffs: number;
        writeoff_value: number;
    };
};

type Option = { value: string; label: string };

/**
 * Dashboard Sarpras (PRD-013 §13.2, OD-IV-42): keadaan aset saat dibuka untuk lembaga dalam cakupan. Kartu menuju
 * daftar yang sudah ada; nilai = nilai perolehan, nilai buku = sesudah penyusutan (IV-14b).
 */
export default function InventoryDashboard({
    filters,
    organizations,
    dashboard,
}: {
    filters: { lembaga: string | null };
    organizations: Option[];
    dashboard: Dashboard;
}) {
    const { totals, activity } = dashboard;
    const lembaga = filters.lembaga ? `lembaga=${filters.lembaga}` : '';
    const withOrg = (path: string, query = '') => {
        const params = [query, lembaga].filter(Boolean).join('&');

        return params ? `${path}?${params}` : path;
    };
    const maxCategory = Math.max(
        0,
        ...dashboard.categories.map((row) => row.value),
    );

    return (
        <>
            <Head title="Dashboard Sarpras" />

            <div className="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            Dashboard Sarpras
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Keadaan saat ini · nilai perolehan dan nilai buku
                        </p>
                    </div>
                    <div className="flex flex-wrap items-end gap-2">
                        {organizations.length > 1 && (
                            <label className="grid gap-1 text-sm">
                                <span className="text-muted-foreground">
                                    Lembaga
                                </span>
                                <select
                                    className={selectClass}
                                    value={filters.lembaga ?? ''}
                                    onChange={(event) =>
                                        router.get(
                                            '/sarpras/dashboard',
                                            event.target.value
                                                ? {
                                                      lembaga:
                                                          event.target.value,
                                                  }
                                                : {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <option value="">Semua lembaga</option>
                                    {organizations.map((option) => (
                                        <option
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        <Button variant="outline" asChild>
                            <Link href={withOrg('/sarpras/laporan/ringkasan')}>
                                <FileBarChart />
                                Ringkasan aset
                            </Link>
                        </Button>
                    </div>
                </div>

                <section
                    aria-label="Angka utama"
                    className="grid grid-cols-2 gap-3 lg:grid-cols-4"
                >
                    <StatCard
                        title="Nilai perolehan"
                        value={formatRupiah(totals.value)}
                        detail={`Nilai buku ${formatRupiah(totals.book)} · ${
                            totals.no_value > 0
                                ? `${formatNumber(totals.no_value)} kode tanpa nilai`
                                : 'semua kode bernilai'
                        }`}
                        href={withOrg('/sarpras/laporan/ringkasan')}
                        wide
                    />
                    <StatCard
                        title="Aset dimiliki"
                        value={`${formatNumber(totals.items)} barang`}
                        detail={`${formatNumber(totals.codes)} kode`}
                        href={withOrg('/sarpras/aset')}
                    />
                    <StatCard
                        title="Rusak"
                        value={`${formatNumber(totals.minor + totals.major)} barang`}
                        detail={`${formatNumber(totals.minor)} ringan · ${formatNumber(totals.major)} berat`}
                        href={withOrg('/sarpras/aset', 'kondisi=RUSAK_BERAT')}
                        tone={totals.major > 0 ? 'warning' : 'default'}
                    />
                    <StatCard
                        title="Dipinjam"
                        value={`${formatNumber(dashboard.loaned)} barang`}
                        detail={
                            dashboard.late_loans > 0
                                ? `${formatNumber(dashboard.late_loans)} peminjaman terlambat`
                                : 'Tidak ada yang terlambat'
                        }
                        href="/sarpras/peminjaman"
                        tone={dashboard.late_loans > 0 ? 'danger' : 'default'}
                    />
                    <StatCard
                        title="Dalam perbaikan"
                        value={`${formatNumber(dashboard.in_repair)} barang`}
                        href={withOrg(
                            '/sarpras/aset',
                            'status=DALAM_PERBAIKAN',
                        )}
                    />
                    <StatCard
                        title="Menunggu penghapusan"
                        value={`${formatNumber(dashboard.pending_writeoff)} barang`}
                        href="/sarpras/penghapusan"
                    />
                    <StatCard
                        title="Stok habis pakai menipis"
                        value={`${formatNumber(dashboard.low_stock)} barang`}
                        href="/sarpras/stok?menipis=1"
                        tone={dashboard.low_stock > 0 ? 'warning' : 'default'}
                    />
                    <StatCard
                        title="Opname berjalan"
                        value={`${formatNumber(dashboard.stocktakes)} sesi`}
                        href="/sarpras/opname"
                    />
                </section>

                <div className="grid gap-4 lg:grid-cols-2">
                    <section className="space-y-3 rounded-xl border p-5">
                        <h2 className="text-base font-semibold">
                            Kondisi barang
                        </h2>
                        <ConditionBar totals={totals} />
                    </section>

                    <section className="space-y-3 rounded-xl border p-5">
                        <h2 className="text-base font-semibold">
                            Kegiatan 30 hari terakhir
                        </h2>
                        <dl className="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                            <Activity
                                label="Barang masuk"
                                value={`${formatNumber(activity.received_items)} barang (${formatNumber(activity.receipts)} penerimaan)`}
                            />
                            <Activity
                                label="Mutasi"
                                value={`${formatNumber(activity.transfers)} kali`}
                            />
                            <Activity
                                label="Peminjaman"
                                value={`${formatNumber(activity.loans)} kali`}
                            />
                            <Activity
                                label="Kerusakan diterima"
                                value={`${formatNumber(activity.damages)} laporan`}
                            />
                            <Activity
                                label="Perawatan selesai"
                                value={`${formatNumber(activity.maintenances)} · ${formatRupiah(activity.maintenance_cost)}`}
                            />
                            <Activity
                                label="Penghapusan disetujui"
                                value={`${formatNumber(activity.writeoffs)} · ${formatRupiah(activity.writeoff_value)}`}
                            />
                        </dl>
                    </section>
                </div>

                <div className="grid gap-4 lg:grid-cols-2">
                    <section className="space-y-3 rounded-xl border p-5">
                        <h2 className="text-base font-semibold">
                            Kategori menurut nilai perolehan
                        </h2>
                        {dashboard.categories.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Belum ada aset.
                            </p>
                        ) : (
                            <ul className="space-y-3">
                                {dashboard.categories.map((row) => (
                                    <BarRow
                                        key={row.key}
                                        label={`${row.label} (${formatNumber(row.items)})`}
                                        value={row.value}
                                        max={maxCategory}
                                        text={formatRupiah(row.value)}
                                    />
                                ))}
                            </ul>
                        )}
                    </section>

                    <section className="rounded-xl border">
                        <h2 className="border-b px-5 py-3 text-base font-semibold">
                            Per lembaga
                        </h2>
                        {dashboard.organizations.length === 0 ? (
                            <p className="p-5 text-sm text-muted-foreground">
                                Belum ada aset.
                            </p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="text-left text-xs text-muted-foreground">
                                        <tr className="border-b">
                                            <th className="px-5 py-2 font-medium">
                                                Lembaga
                                            </th>
                                            <th className="px-2 py-2 text-right font-medium">
                                                Barang
                                            </th>
                                            <th className="px-2 py-2 text-right font-medium">
                                                Nilai
                                            </th>
                                            <th className="px-5 py-2 text-right font-medium">
                                                Rusak
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {dashboard.organizations.map((row) => (
                                            <tr key={row.key}>
                                                <td className="px-5 py-2">
                                                    <Link
                                                        href={`/sarpras/dashboard?lembaga=${row.key}`}
                                                        className="break-words text-primary hover:underline"
                                                    >
                                                        {row.label}
                                                    </Link>
                                                    <div className="text-xs text-muted-foreground">
                                                        {formatNumber(
                                                            row.codes,
                                                        )}{' '}
                                                        kode
                                                    </div>
                                                </td>
                                                <td className="px-2 py-2 text-right tabular-nums">
                                                    {formatNumber(row.items)}
                                                </td>
                                                <td className="px-2 py-2 text-right whitespace-nowrap tabular-nums">
                                                    {formatRupiah(row.value)}
                                                    <div className="text-xs text-muted-foreground">
                                                        buku{' '}
                                                        {formatRupiah(row.book)}
                                                    </div>
                                                </td>
                                                <td className="px-5 py-2 text-right tabular-nums">
                                                    {percent(
                                                        row.minor + row.major,
                                                        row.items,
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </section>
                </div>
            </div>
        </>
    );
}

function Activity({ label, value }: { label: string; value: string }) {
    return (
        <>
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="text-right font-medium break-words tabular-nums">
                {value}
            </dd>
        </>
    );
}
