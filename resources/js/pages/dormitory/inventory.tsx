import { Head, Link, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { Empty } from '@/components/dormitory/facility-forms';
import { inventoryDate } from '@/components/dormitory/inventory-forms';
import Heading from '@/components/heading';
import { selectClass } from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

type RoomSummary = {
    room_id: string;
    room: string;
    building: string;
    dormitory_id: string;
    dormitory: string;
    items: number;
    units: number;
    problem_units: number;
    last_checked_on: string | null;
};

type Props = {
    dormitories: { value: string; label: string }[];
    dormitory: string | null;
    problemsOnly: boolean;
    rooms: RoomSummary[];
    /** PRD-013 IV-10: asrama yang barang kamarnya sudah dikelola di Sarpras. */
    unifiedDormitories: { value: string; label: string }[];
};

/**
 * Ringkasan inventaris kamar per asrama (PRD-010 DM-12): barang, unit, unit rusak/hilang, terakhir dicek; unduh .xlsx.
 */
export default function Inventory({
    dormitories,
    dormitory,
    problemsOnly,
    rooms,
    unifiedDormitories,
}: Props) {
    const go = (params: { asrama?: string | null; bermasalah?: boolean }) =>
        router.get(
            '/asrama/inventaris',
            {
                asrama:
                    (params.asrama === undefined ? dormitory : params.asrama) ??
                    undefined,
                bermasalah: (params.bermasalah ?? problemsOnly) ? 1 : undefined,
            },
            { preserveScroll: true },
        );
    const totals = rooms.reduce(
        (sum, row) => ({
            items: sum.items + row.items,
            units: sum.units + row.units,
            problems: sum.problems + row.problem_units,
        }),
        { items: 0, units: 0, problems: 0 },
    );
    const exportUrl = `/asrama/inventaris/unduh${dormitory ? `?asrama=${dormitory}` : ''}`;
    let lastDormitory = '';

    return (
        <>
            <Head title="Inventaris kamar" />

            <div className="flex w-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <Heading
                        title="Inventaris kamar"
                        description="Aset milik asrama di tiap kamar. Barang ditambah & dicek dari tab Inventaris di halaman kamar."
                    />
                    <Button asChild variant="outline">
                        <a href={exportUrl}>
                            <Download />
                            Unduh .xlsx
                        </a>
                    </Button>
                </div>

                <div className="grid gap-3 sm:grid-cols-[minmax(0,20rem)_auto] sm:items-end">
                    {dormitories.length > 1 && (
                        <div className="grid gap-1.5">
                            <Label htmlFor="asrama">Asrama</Label>
                            <select
                                id="asrama"
                                className={selectClass}
                                value={dormitory ?? ''}
                                onChange={(event) =>
                                    go({ asrama: event.target.value || null })
                                }
                            >
                                <option value="">Semua asrama</option>
                                {dormitories.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}
                    <label className="flex min-h-10 items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="size-4 accent-primary"
                            checked={problemsOnly}
                            onChange={(event) =>
                                go({ bermasalah: event.target.checked })
                            }
                        />
                        Hanya kamar dengan barang rusak/hilang
                    </label>
                </div>

                {unifiedDormitories.length > 0 && (
                    <p className="rounded-xl border border-primary/30 bg-primary/5 p-3 text-sm">
                        <span className="font-medium">
                            Dikelola di Sarpras:
                        </span>{' '}
                        {unifiedDormitories.map((row) => row.label).join(', ')}.
                        Barang kamarnya tidak lagi tercatat di sini; buka tab
                        Inventaris di halaman kamar untuk menuju Sarpras.
                    </p>
                )}

                <p className="text-sm text-muted-foreground">
                    {rooms.length} kamar · {totals.items} barang ·{' '}
                    {totals.units} unit ·{' '}
                    <span
                        className={
                            totals.problems > 0 ? 'text-destructive' : ''
                        }
                    >
                        {totals.problems} unit rusak/hilang
                    </span>
                </p>

                {rooms.length === 0 ? (
                    <Empty>
                        {problemsOnly
                            ? 'Tidak ada kamar dengan barang rusak/hilang.'
                            : 'Belum ada barang inventaris. Tambahkan dari tab Inventaris di halaman kamar.'}
                    </Empty>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {rooms.map((row) => {
                            const header = row.dormitory !== lastDormitory;
                            lastDormitory = row.dormitory;

                            return (
                                <li key={row.room_id}>
                                    {header && (
                                        <p className="bg-muted/50 px-3 py-1.5 text-xs font-semibold text-muted-foreground">
                                            {row.dormitory}
                                        </p>
                                    )}
                                    <Link
                                        href={`/asrama/kamar/${row.room_id}?tab=inventaris`}
                                        className="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-sm hover:bg-muted"
                                    >
                                        <span>
                                            <span className="font-medium">
                                                Kamar {row.room}
                                            </span>
                                            <span className="block text-xs text-muted-foreground">
                                                {row.building} · {row.items}{' '}
                                                barang · {row.units} unit ·{' '}
                                                {row.last_checked_on
                                                    ? `dicek ${inventoryDate(row.last_checked_on)}`
                                                    : 'belum pernah dicek'}
                                            </span>
                                        </span>
                                        {row.problem_units > 0 && (
                                            <Badge className="bg-destructive text-white">
                                                {row.problem_units} rusak/hilang
                                            </Badge>
                                        )}
                                    </Link>
                                </li>
                            );
                        })}
                    </ul>
                )}
            </div>
        </>
    );
}
