import { Head, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { Fragment } from 'react';
import { formatNumber } from '@/components/inventory/format';
import { downloadHref, ReportNav } from '@/components/inventory/report';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type Option = { value: string; label: string };
type Filters = {
    lembaga: string | null;
    kategori: string | null;
    dari: number | null;
    sampai: number | null;
};
type RecapRow = { name: string; counts: Record<string, number>; total: number };
type Recap = {
    years: number[];
    groups: {
        category: string;
        rows: RecapRow[];
        totals: Record<string, number>;
        total: number;
    }[];
    totals: Record<string, number>;
    total: number;
    first_year: number | null;
};

const BASE = '/sarpras/laporan/per-tahun';

/**
 * Jumlah barang inventaris per tahun perolehan (PRD-013 §21.5, OD-IV-76): satu lembaga, baris = nama barang per
 * kategori, kolom = tahun masuk. Tabel bergeser mendatar di HP; unduhan .xlsx memuat isi yang sama.
 */
export default function YearRecapReport({
    filters,
    recap,
    options,
    maxYears,
}: {
    filters: Filters;
    recap: Recap | null;
    options: { organizations: Option[]; categories: Option[] };
    maxYears: number;
}) {
    const query = Object.fromEntries(
        Object.entries(filters)
            .filter(([, value]) => value !== null && value !== '')
            .map(([key, value]) => [key, String(value)]),
    ) as Record<string, string>;
    const visit = (next: Record<string, string | null>) =>
        router.get(
            BASE,
            Object.fromEntries(
                Object.entries({ ...query, ...next }).filter(
                    ([, value]) => value,
                ),
            ) as Record<string, string>,
            { preserveScroll: true },
        );

    return (
        <>
            <Head title="Jumlah barang per tahun perolehan" />

            <div className="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-4 p-4">
                <ReportNav current="year-recap" />

                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            Jumlah barang per tahun perolehan
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Jumlah barang dimiliki per nama barang dan tahun
                            masuk, untuk laporan inventaris dinas/BOS.
                        </p>
                    </div>
                    {recap && (
                        <Button asChild>
                            <a href={downloadHref(`${BASE}/unduh`, query)}>
                                <Download />
                                Unduh .xlsx
                            </a>
                        </Button>
                    )}
                </div>

                <section className="grid gap-3 rounded-xl border p-4 sm:grid-cols-4">
                    <label className="grid gap-1 text-sm sm:col-span-2">
                        <span className="text-muted-foreground">Lembaga</span>
                        <select
                            className={selectClass}
                            value={filters.lembaga ?? ''}
                            onChange={(event) =>
                                visit({
                                    lembaga: event.target.value || null,
                                    kategori: null,
                                })
                            }
                        >
                            <option value="">— Pilih lembaga —</option>
                            {options.organizations.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </label>
                    <label className="grid gap-1 text-sm sm:col-span-2">
                        <span className="text-muted-foreground">Kategori</span>
                        <select
                            className={selectClass}
                            value={filters.kategori ?? ''}
                            disabled={!filters.lembaga}
                            onChange={(event) =>
                                visit({ kategori: event.target.value || null })
                            }
                        >
                            <option value="">Semua kategori</option>
                            {options.categories.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </label>
                    <form
                        className="flex flex-wrap items-end gap-2 sm:col-span-4"
                        onSubmit={(event) => {
                            event.preventDefault();
                            const data = new FormData(event.currentTarget);
                            const text = (key: string): string | null => {
                                const value = data.get(key);

                                return typeof value === 'string' && value !== ''
                                    ? value
                                    : null;
                            };
                            visit({
                                dari: text('dari'),
                                sampai: text('sampai'),
                            });
                        }}
                    >
                        <label className="grid gap-1 text-sm">
                            <span className="text-muted-foreground">
                                Dari tahun
                            </span>
                            <Input
                                name="dari"
                                type="number"
                                min={1950}
                                max={2100}
                                className="w-28"
                                defaultValue={
                                    filters.dari ?? recap?.years[0] ?? ''
                                }
                                disabled={!filters.lembaga}
                            />
                        </label>
                        <label className="grid gap-1 text-sm">
                            <span className="text-muted-foreground">
                                Sampai tahun
                            </span>
                            <Input
                                name="sampai"
                                type="number"
                                min={1950}
                                max={2100}
                                className="w-28"
                                defaultValue={
                                    filters.sampai ?? recap?.years.at(-1) ?? ''
                                }
                                disabled={!filters.lembaga}
                            />
                        </label>
                        <Button
                            type="submit"
                            variant="outline"
                            disabled={!filters.lembaga}
                        >
                            Terapkan
                        </Button>
                        <span className="text-xs text-muted-foreground">
                            Maks. {maxYears} tahun.
                            {recap?.first_year &&
                                ` Barang tertua masuk ${recap.first_year}.`}
                        </span>
                    </form>
                </section>

                {!recap ? (
                    <p className="rounded-xl border p-5 text-sm text-muted-foreground">
                        Pilih lembaga dulu.
                    </p>
                ) : recap.groups.length === 0 ? (
                    <p className="rounded-xl border p-5 text-sm text-muted-foreground">
                        Belum ada aset di rentang tahun ini.
                    </p>
                ) : (
                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full min-w-max border-collapse text-sm">
                            <thead className="bg-muted/50">
                                <tr>
                                    <th className="sticky left-0 bg-muted px-3 py-2 text-left font-medium">
                                        Nama barang
                                    </th>
                                    {recap.years.map((year) => (
                                        <th
                                            key={year}
                                            className="px-2 py-2 text-right font-medium tabular-nums"
                                        >
                                            {year}
                                        </th>
                                    ))}
                                    <th className="px-3 py-2 text-right font-medium">
                                        Jumlah
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {recap.groups.map((group) => (
                                    <Fragment key={group.category}>
                                        <tr className="border-t bg-muted/20">
                                            <td
                                                colSpan={recap.years.length + 2}
                                                className="sticky left-0 px-3 py-1.5 font-semibold"
                                            >
                                                {group.category}
                                            </td>
                                        </tr>
                                        {group.rows.map((row) => (
                                            <tr
                                                key={row.name}
                                                className="border-t"
                                            >
                                                <td className="sticky left-0 bg-background px-3 py-1.5">
                                                    {row.name}
                                                </td>
                                                {recap.years.map((year) => (
                                                    <td
                                                        key={year}
                                                        className="px-2 py-1.5 text-right tabular-nums"
                                                    >
                                                        {row.counts[year]
                                                            ? formatNumber(
                                                                  row.counts[
                                                                      year
                                                                  ],
                                                              )
                                                            : ''}
                                                    </td>
                                                ))}
                                                <td className="px-3 py-1.5 text-right font-medium tabular-nums">
                                                    {formatNumber(row.total)}
                                                </td>
                                            </tr>
                                        ))}
                                    </Fragment>
                                ))}
                                <tr className="border-t-2 font-semibold">
                                    <td className="sticky left-0 bg-background px-3 py-2">
                                        Jumlah seluruhnya
                                    </td>
                                    {recap.years.map((year) => (
                                        <td
                                            key={year}
                                            className="px-2 py-2 text-right tabular-nums"
                                        >
                                            {formatNumber(
                                                recap.totals[year] ?? 0,
                                            )}
                                        </td>
                                    ))}
                                    <td className="px-3 py-2 text-right tabular-nums">
                                        {formatNumber(recap.total)}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </>
    );
}
