import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { useMemo, useState } from 'react';
import { formatNumber } from '@/components/inventory/format';
import { ReportNav } from '@/components/inventory/report';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { selectClass } from '@/components/native-select';

type Room = {
    id: string;
    name: string;
    path: string;
    building_id: string;
    building: string;
    items: number;
    codes: number;
    pic: string | null;
};

const PRINT_URL = '/sarpras/laporan/kir/cetak';

function printUrl(ids: string[]): string {
    return `${PRINT_URL}?${ids.map((id) => `ruang[]=${encodeURIComponent(id)}`).join('&')}`;
}

/**
 * Sarpras → Laporan → Kartu Inventaris Ruangan (PRD-013 §13.5, IV-9b): pilih satu atau beberapa ruangan (maks. 50)
 * lalu cetak di tab baru. Daftar ruangan & isinya sudah disaring server sesuai hak lihat / PIC.
 */
export default function RoomCardsReport({
    rooms,
    max,
    canViewReports,
}: {
    rooms: Room[];
    max: number;
    canViewReports: boolean;
}) {
    const [building, setBuilding] = useState('');
    const [selected, setSelected] = useState<Set<string>>(() => new Set());
    const buildings = useMemo(() => {
        const seen = new Map<string, string>();
        rooms.forEach((room) => seen.set(room.building_id, room.building));

        return [...seen.entries()].map(([value, label]) => ({ value, label }));
    }, [rooms]);
    const visible = building
        ? rooms.filter((room) => room.building_id === building)
        : rooms;
    const groups = useMemo(() => {
        const map = new Map<string, Room[]>();
        visible.forEach((room) =>
            map.set(room.building, [...(map.get(room.building) ?? []), room]),
        );

        return [...map.entries()];
    }, [visible]);
    const chosen = rooms.filter((room) => selected.has(room.id));

    const toggle = (ids: string[], on: boolean) =>
        setSelected((current) => {
            const next = new Set(current);
            ids.forEach((id) => (on ? next.add(id) : next.delete(id)));

            return next;
        });

    return (
        <>
            <Head title="Kartu inventaris ruangan" />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                {canViewReports && (
                    <Link
                        href="/sarpras/dashboard"
                        className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                    >
                        <ArrowLeft className="size-4" />
                        Dashboard Sarpras
                    </Link>
                )}

                <ReportNav
                    current="room-cards"
                    canViewReports={canViewReports}
                />

                <div>
                    <h1 className="text-2xl font-semibold">
                        Kartu inventaris ruangan
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Daftar barang per ruangan untuk dicetak dan ditempel,
                        tanpa nilai rupiah. Pilih ruangan lalu cetak atau simpan
                        PDF.
                    </p>
                </div>

                {rooms.length === 0 ? (
                    <p className="rounded-xl border p-5 text-sm text-muted-foreground">
                        Belum ada ruangan yang bisa dicetak.
                    </p>
                ) : (
                    <>
                        {buildings.length > 1 && (
                            <label className="grid max-w-xs gap-1 text-sm">
                                <span className="text-muted-foreground">
                                    Gedung
                                </span>
                                <select
                                    className={selectClass}
                                    value={building}
                                    onChange={(event) =>
                                        setBuilding(event.target.value)
                                    }
                                >
                                    <option value="">Semua gedung</option>
                                    {buildings.map((option) => (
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

                        {groups.map(([name, list]) => {
                            const ids = list.map((room) => room.id);
                            const all = ids.every((id) => selected.has(id));

                            return (
                                <section
                                    key={name}
                                    className="rounded-xl border"
                                >
                                    <div className="flex items-center justify-between gap-3 border-b px-4 py-3">
                                        <h2 className="min-w-0 font-semibold break-words">
                                            {name}
                                        </h2>
                                        <label className="flex shrink-0 items-center gap-2 text-sm">
                                            <Checkbox
                                                checked={all}
                                                onCheckedChange={(value) =>
                                                    toggle(ids, value === true)
                                                }
                                                aria-label={`Pilih semua ruangan ${name}`}
                                            />
                                            Pilih semua
                                        </label>
                                    </div>
                                    <ul className="divide-y">
                                        {list.map((room) => (
                                            <li
                                                key={room.id}
                                                className="flex items-center gap-3 px-4 py-3"
                                            >
                                                <Checkbox
                                                    checked={selected.has(
                                                        room.id,
                                                    )}
                                                    onCheckedChange={(value) =>
                                                        toggle(
                                                            [room.id],
                                                            value === true,
                                                        )
                                                    }
                                                    aria-label={`Pilih ${room.path}`}
                                                />
                                                <div className="min-w-0 flex-1">
                                                    <p className="font-medium break-words">
                                                        {room.path.replace(
                                                            `${room.building} › `,
                                                            '',
                                                        )}
                                                    </p>
                                                    <p className="text-xs break-words text-muted-foreground">
                                                        {formatNumber(
                                                            room.items,
                                                        )}{' '}
                                                        barang ·{' '}
                                                        {formatNumber(
                                                            room.codes,
                                                        )}{' '}
                                                        kode
                                                        {room.pic
                                                            ? ` · PIC ${room.pic}`
                                                            : ' · tanpa PIC'}
                                                    </p>
                                                </div>
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="ghost"
                                                >
                                                    <a
                                                        href={printUrl([
                                                            room.id,
                                                        ])}
                                                        target="_blank"
                                                        rel="noopener"
                                                        aria-label={`Cetak KIR ${room.path}`}
                                                    >
                                                        <Printer />
                                                        Cetak
                                                    </a>
                                                </Button>
                                            </li>
                                        ))}
                                    </ul>
                                </section>
                            );
                        })}

                        <div className="sticky bottom-[var(--bottom-nav-height,0px)] z-20 flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-background p-4 shadow-sm">
                            <p className="text-sm text-muted-foreground">
                                {chosen.length === 0
                                    ? 'Belum ada ruangan dipilih.'
                                    : `${chosen.length} ruangan dipilih`}
                                {chosen.length > max &&
                                    ` — maks. ${max} sekali cetak.`}
                            </p>
                            <div className="flex gap-2">
                                {chosen.length > 0 && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        onClick={() => setSelected(new Set())}
                                    >
                                        Kosongkan
                                    </Button>
                                )}
                                <Button
                                    type="button"
                                    disabled={
                                        chosen.length === 0 ||
                                        chosen.length > max
                                    }
                                    onClick={() =>
                                        window.open(
                                            printUrl(
                                                chosen.map((room) => room.id),
                                            ),
                                            '_blank',
                                            'noopener',
                                        )
                                    }
                                >
                                    <Printer />
                                    Cetak KIR ({chosen.length})
                                </Button>
                            </div>
                        </div>
                    </>
                )}
            </div>
        </>
    );
}
