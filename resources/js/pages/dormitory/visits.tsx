import { Head, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Empty } from '@/components/dormitory/facility-forms';
import type {
    ScheduleRow,
    VisitOptions,
    VisitRow,
} from '@/components/dormitory/visit-forms';
import {
    VisitEndButton,
    VisitRecordDialog,
    VisitSummary,
} from '@/components/dormitory/visit-forms';
import Heading from '@/components/heading';
import { selectClass } from '@/components/native-select';
import { PageTabs } from '@/components/page-tabs';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

type Tab = 'berlangsung' | 'riwayat';

type Props = {
    tab: Tab;
    dormitories: { value: string; label: string }[];
    dormitory: string | null;
    visits: {
        data: VisitRow[];
        total: number;
        page: number;
        last_page: number;
    };
    canRecord: boolean;
    schedules: Record<string, ScheduleRow[]>;
    scheduleOpen: Record<string, boolean | null>;
    options: VisitOptions;
};

/**
 * Kunjungan wali santri (PRD-010 DM-10): tab Berlangsung (belum dicatat pulang) dan Riwayat.
 */
export default function Visits(props: Props) {
    const [adding, setAdding] = useState(false);
    const go = (params: {
        tab?: Tab;
        asrama?: string | null;
        halaman?: number;
    }) =>
        router.get(
            '/asrama/kunjungan',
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
    const shown = props.dormitories.filter(
        (option) =>
            (props.dormitory === null || option.value === props.dormitory) &&
            (props.schedules[option.value] ?? []).length > 0,
    );

    return (
        <>
            <Head title="Kunjungan wali santri" />

            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-4 p-4">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <Heading
                        title="Kunjungan wali santri"
                        description="Buku tamu kunjungan: catat saat pengunjung datang, lalu Pulang saat mereka keluar."
                    />
                    {props.canRecord && (
                        <Button onClick={() => setAdding(true)}>
                            <Plus />
                            Catat kunjungan
                        </Button>
                    )}
                </div>

                <PageTabs
                    label="Bagian kunjungan"
                    tabs={[
                        {
                            value: 'berlangsung',
                            label:
                                props.tab === 'berlangsung' &&
                                props.visits.total > 0
                                    ? `Berlangsung (${props.visits.total})`
                                    : 'Berlangsung',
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

                {shown.length > 0 && (
                    <div className="space-y-1 text-sm text-muted-foreground">
                        {shown.map((option) => (
                            <p key={option.value}>
                                <span className="font-medium text-foreground">
                                    Jadwal kunjungan {option.label}:
                                </span>{' '}
                                {(props.schedules[option.value] ?? [])
                                    .map((row) => row.label)
                                    .join(' · ')}
                                {props.scheduleOpen[option.value] === false &&
                                    ' (sekarang di luar jadwal)'}
                            </p>
                        ))}
                    </div>
                )}

                {props.visits.data.length === 0 ? (
                    <Empty>
                        {props.tab === 'berlangsung'
                            ? 'Tidak ada kunjungan yang sedang berlangsung.'
                            : 'Belum ada riwayat kunjungan.'}
                    </Empty>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {props.visits.data.map((row) => (
                            <li key={row.id} className="space-y-2 p-3">
                                <div className="min-w-0">
                                    <p className="font-medium">{row.name}</p>
                                    <p className="text-xs text-muted-foreground">
                                        {row.dormitory} · kamar {row.room}
                                    </p>
                                </div>
                                <VisitSummary row={row} />
                                {row.can_end && <VisitEndButton row={row} />}
                            </li>
                        ))}
                    </ul>
                )}

                {props.visits.last_page > 1 && (
                    <div className="flex items-center justify-between text-sm">
                        <span className="text-muted-foreground">
                            Halaman {props.visits.page} dari{' '}
                            {props.visits.last_page} · {props.visits.total}{' '}
                            kunjungan
                        </span>
                        <div className="flex gap-2">
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={props.visits.page <= 1}
                                onClick={() =>
                                    go({ halaman: props.visits.page - 1 })
                                }
                            >
                                Sebelumnya
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={
                                    props.visits.page >= props.visits.last_page
                                }
                                onClick={() =>
                                    go({ halaman: props.visits.page + 1 })
                                }
                            >
                                Berikutnya
                            </Button>
                        </div>
                    </div>
                )}
            </div>

            {props.canRecord && (
                <VisitRecordDialog
                    open={adding}
                    onOpenChange={setAdding}
                    options={props.options}
                    schedules={props.schedules}
                    scheduleOpen={props.scheduleOpen}
                />
            )}
        </>
    );
}
