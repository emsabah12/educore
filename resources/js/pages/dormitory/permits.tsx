import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Empty } from '@/components/dormitory/facility-forms';
import type {
    PermitOptions,
    PermitRow,
} from '@/components/dormitory/permit-forms';
import {
    PermitActions,
    PermitBadges,
    PermitDetails,
    PermitRequestDialog,
} from '@/components/dormitory/permit-forms';
import Heading from '@/components/heading';
import { selectClass } from '@/components/native-select';
import { PageTabs } from '@/components/page-tabs';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

type Tab = 'menunggu' | 'berjalan' | 'riwayat';

type Props = {
    tab: Tab;
    dormitories: { value: string; label: string }[];
    dormitory: string | null;
    permits: {
        data: PermitRow[];
        total: number;
        page: number;
        last_page: number;
    };
    counts: { pending: number; overdue: number };
    canRequest: boolean;
    options: PermitOptions;
};

/**
 * Perizinan santri (PRD-010 DM-9): tab Menunggu persetujuan, Berjalan (disetujui/sedang keluar), Riwayat.
 */
export default function Permits(props: Props) {
    const [adding, setAdding] = useState(false);
    const go = (params: {
        tab?: Tab;
        asrama?: string | null;
        halaman?: number;
    }) =>
        router.get(
            '/asrama/izin',
            {
                tab: params.tab ?? props.tab,
                asrama:
                    (params.asrama === undefined
                        ? props.dormitory
                        : params.asrama) ?? undefined,
                halaman: params.halaman,
            },
            { preserveScroll: true },
        );
    const empty: Record<Tab, string> = {
        menunggu: 'Tidak ada izin yang menunggu persetujuan.',
        berjalan: 'Tidak ada santri yang sedang izin.',
        riwayat: 'Belum ada riwayat izin.',
    };

    return (
        <>
            <Head title="Perizinan santri" />

            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-4 p-4">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <Heading
                        title="Perizinan santri"
                        description="Izin keluar (kembali hari ini) dan izin pulang. Dicatat pengurus/wali kamar, disetujui Kepala Asrama."
                    />
                    {props.canRequest && (
                        <Button onClick={() => setAdding(true)}>
                            <Plus />
                            Catat izin
                        </Button>
                    )}
                </div>

                <PageTabs
                    label="Bagian perizinan"
                    tabs={[
                        {
                            value: 'berjalan',
                            label: `Berjalan${props.counts.overdue > 0 ? ` (${props.counts.overdue} terlambat)` : ''}`,
                        },
                        {
                            value: 'menunggu',
                            label: `Menunggu persetujuan${props.counts.pending > 0 ? ` (${props.counts.pending})` : ''}`,
                        },
                        { value: 'riwayat', label: 'Riwayat' },
                    ]}
                    value={props.tab}
                    onChange={(tab) => go({ tab, halaman: 1 })}
                />

                {props.dormitories.length > 1 && (
                    <div className="grid gap-1.5 sm:max-w-sm">
                        <Label htmlFor="asrama">Asrama</Label>
                        <select
                            id="asrama"
                            className={selectClass}
                            value={props.dormitory ?? ''}
                            onChange={(event) =>
                                go({
                                    asrama: event.target.value || null,
                                    halaman: 1,
                                })
                            }
                        >
                            <option value="">Semua asrama</option>
                            {props.dormitories.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>
                )}

                {props.permits.data.length === 0 ? (
                    <Empty>{empty[props.tab]}</Empty>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {props.permits.data.map((row) => (
                            <li key={row.id} className="space-y-2 p-3">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div className="min-w-0">
                                        <p className="font-medium">
                                            {row.name}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {row.dormitory} · kamar {row.room}
                                        </p>
                                    </div>
                                    <PermitBadges row={row} />
                                </div>
                                <PermitDetails row={row} />
                                <PermitActions
                                    row={row}
                                    noteMax={props.options.noteMax}
                                />
                            </li>
                        ))}
                    </ul>
                )}

                {props.permits.last_page > 1 && (
                    <div className="flex items-center justify-between text-sm">
                        <span className="text-muted-foreground">
                            Halaman {props.permits.page} dari{' '}
                            {props.permits.last_page} · {props.permits.total}{' '}
                            izin
                        </span>
                        <div className="flex gap-2">
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={props.permits.page <= 1}
                                onClick={() =>
                                    go({ halaman: props.permits.page - 1 })
                                }
                            >
                                Sebelumnya
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={
                                    props.permits.page >=
                                    props.permits.last_page
                                }
                                onClick={() =>
                                    go({ halaman: props.permits.page + 1 })
                                }
                            >
                                Berikutnya
                            </Button>
                        </div>
                    </div>
                )}

                <p className="text-xs text-muted-foreground">
                    Selama izin berjalan, absen asrama santri otomatis Izin.
                    Absen yang sudah disimpan tidak berubah.{' '}
                    <Link href="/asrama/absen" className="underline">
                        Absen asrama
                    </Link>
                </p>
            </div>

            {props.canRequest && (
                <PermitRequestDialog
                    open={adding}
                    onOpenChange={setAdding}
                    options={props.options}
                />
            )}
        </>
    );
}
