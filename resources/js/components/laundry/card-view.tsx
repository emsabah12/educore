import { Head, Link, router } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import Heading from '@/components/heading';
import { CardLegend, CardTable } from '@/components/laundry/card-table';
import type { CardRow } from '@/components/laundry/card-table';
import { OptionSelect } from '@/components/laundry/option-select';
import type { Option } from '@/components/laundry/option-select';
import { Button } from '@/components/ui/button';

/** Isi halaman Kartu Laundri, dipakai petugas dan mitra (PRD-014 §10, LD-3). */
export function CardView({
    url,
    description,
    selects,
    noData,
    months,
    rows,
}: {
    url: string;
    description: string;
    /** `param` = nama isian di alamat halaman. */
    selects: {
        param: string;
        label: string;
        value: string | null;
        options: Option[];
    }[];
    /** Pesan bila belum ada mitra atau peserta sama sekali. */
    noData: string;
    months: string[];
    rows: CardRow[];
}) {
    const query = Object.fromEntries(
        selects
            .filter((select) => select.value)
            .map((select) => [select.param, select.value ?? '']),
    );
    const ready = selects.every((select) => select.value);

    return (
        <>
            <Head title="Kartu Laundri" />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <Heading title="Kartu Laundri" description={description} />
                    {ready && rows.length > 0 && (
                        <Button variant="outline" asChild>
                            <Link
                                href={`${url}/cetak?${new URLSearchParams(query).toString()}`}
                            >
                                <Printer />
                                Cetak
                            </Link>
                        </Button>
                    )}
                </div>

                {!ready ? (
                    <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                        {noData}
                    </p>
                ) : (
                    <>
                        <div className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2 lg:grid-cols-3">
                            {selects.map((select) => (
                                <OptionSelect
                                    key={select.param}
                                    id={select.param}
                                    label={select.label}
                                    value={select.value}
                                    options={select.options}
                                    onChange={(value) =>
                                        router.get(
                                            url,
                                            {
                                                ...query,
                                                [select.param]: value,
                                            },
                                            {
                                                preserveState: true,
                                                preserveScroll: true,
                                            },
                                        )
                                    }
                                />
                            ))}
                        </div>
                        {rows.length === 0 ? (
                            <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                                Tidak ada peserta pada tahun ajaran ini.
                            </p>
                        ) : (
                            <>
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <p className="text-sm text-muted-foreground">
                                        {rows.length} santri
                                    </p>
                                    <CardLegend />
                                </div>
                                <CardTable months={months} rows={rows} />
                            </>
                        )}
                    </>
                )}
            </div>
        </>
    );
}
