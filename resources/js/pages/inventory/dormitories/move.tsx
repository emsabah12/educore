import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, LoaderCircle, TriangleAlert } from 'lucide-react';
import { useMemo, useState } from 'react';
import { formatNumber } from '@/components/inventory/format';
import InputError from '@/components/input-error';
import Heading from '@/components/heading';
import { selectClass } from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

type Row = {
    id: string;
    room_id: string;
    room: string;
    location: string | null;
    name: string;
    code: string | null;
    good: number;
    minor: number;
    major: number;
    lost: number;
    problem: string | null;
};

type Preview = { rows: Row[]; missing_rooms: string[]; too_many: boolean };

type Option = { value: string; label: string };

function countsText(row: Row): string {
    return [
        row.good > 0 ? `${row.good} baik` : null,
        row.minor > 0 ? `${row.minor} rusak ringan` : null,
        row.major > 0 ? `${row.major} rusak berat` : null,
    ]
        .filter(Boolean)
        .join(' · ');
}

/**
 * Pindahkan inventaris kamar asrama ke Sarpras (PRD-013 IV-10 §14.3, OD-IV-47): pilih kategori tiap barang, lalu simpan
 * semua atau tidak. Jumlah Hilang menjadi aset terpisah yang langsung diajukan penghapusan alasan Hilang.
 */
export default function DormitoryMove({
    dormitory,
    preview,
    categories,
    max,
}: {
    dormitory: { id: string; name: string; unified_at: string | null };
    preview: Preview | null;
    categories: Option[];
    max: number;
}) {
    const rows = useMemo(() => preview?.rows ?? [], [preview]);
    const [chosen, setChosen] = useState<Record<string, string>>({});
    const [bulk, setBulk] = useState('');
    const groups = useMemo(() => {
        const map = new Map<string, Row[]>();
        rows.forEach((row) =>
            map.set(row.room, [...(map.get(row.room) ?? []), row]),
        );

        return [...map.entries()];
    }, [rows]);
    const missing = rows.filter((row) => !chosen[row.id]).length;
    const problems = rows.filter((row) => row.problem !== null).length;
    const lostUnits = rows.reduce((sum, row) => sum + row.lost, 0);
    const blocked =
        preview === null ||
        preview.too_many ||
        problems > 0 ||
        (rows.length > 0 && missing > 0);

    const applyBulk = () => {
        if (!bulk) {
            return;
        }

        setChosen((current) => {
            const next = { ...current };
            rows.forEach((row) => {
                if (!next[row.id]) {
                    next[row.id] = bulk;
                }
            });

            return next;
        });
    };

    return (
        <>
            <Head title={`Pindahkan inventaris ${dormitory.name}`} />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/asrama"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Inventaris kamar asrama
                </Link>
                <Heading
                    title={`Pindahkan inventaris ${dormitory.name}`}
                    description="Barang kamar menjadi aset Sarpras (sumber Inventarisasi awal, tanpa nilai). Sesudah disimpan, inventaris kamar di Asrama menjadi baca saja dan barangnya dikelola di Sarpras."
                />

                {preview === null ? (
                    <p className="rounded-xl border p-4 text-sm text-muted-foreground">
                        Inventaris asrama ini sudah disatukan ke Sarpras.
                    </p>
                ) : (
                    <>
                        {preview.missing_rooms.length > 0 && (
                            <div className="flex gap-2 rounded-xl border border-destructive/40 bg-destructive/5 p-3 text-sm">
                                <TriangleAlert className="mt-0.5 size-4 shrink-0 text-destructive" />
                                <p>
                                    Kamar berikut belum tertaut ke ruangan
                                    Sarpras: {preview.missing_rooms.join(', ')}.{' '}
                                    <Link
                                        href={`/sarpras/asrama/${dormitory.id}/lokasi`}
                                        className="text-primary underline"
                                    >
                                        Buat lokasi dari asrama
                                    </Link>{' '}
                                    dulu.
                                </p>
                            </div>
                        )}
                        {preview.too_many && (
                            <p className="rounded-xl border border-destructive/40 bg-destructive/5 p-3 text-sm">
                                Paling banyak {formatNumber(max)} barang per
                                asrama. Hapus dulu barang inventaris kamar yang
                                sudah tidak ada.
                            </p>
                        )}

                        <p className="text-sm text-muted-foreground">
                            {formatNumber(rows.length)} barang
                            {lostUnits > 0 &&
                                ` · ${formatNumber(lostUnits)} unit hilang akan diajukan penghapusan (alasan Hilang)`}
                        </p>

                        {rows.length > 0 && (
                            <div className="flex flex-wrap items-end gap-2 rounded-xl border p-3">
                                <div className="grid min-w-56 flex-1 gap-1.5">
                                    <Label htmlFor="bulk-category">
                                        Kategori untuk baris yang belum diisi
                                    </Label>
                                    <select
                                        id="bulk-category"
                                        className={selectClass}
                                        value={bulk}
                                        onChange={(event) =>
                                            setBulk(event.target.value)
                                        }
                                    >
                                        <option value="">Pilih kategori</option>
                                        {categories.map((option) => (
                                            <option
                                                key={option.value}
                                                value={option.value}
                                            >
                                                {option.label}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={applyBulk}
                                    disabled={!bulk}
                                >
                                    Terapkan
                                </Button>
                            </div>
                        )}

                        <Form
                            action={`/sarpras/asrama/${dormitory.id}/pindahkan`}
                            method="post"
                            className="flex flex-col gap-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    {groups.map(([room, items]) => (
                                        <section
                                            key={room}
                                            className="space-y-2 rounded-xl border p-4"
                                        >
                                            <p className="font-semibold break-words">
                                                Kamar {room}
                                                {items[0].location && (
                                                    <span className="font-normal text-muted-foreground">
                                                        {' '}
                                                        → {items[0].location}
                                                    </span>
                                                )}
                                            </p>
                                            <ul className="divide-y rounded-lg border">
                                                {items.map((row) => (
                                                    <li
                                                        key={row.id}
                                                        className="grid gap-2 p-3 sm:grid-cols-[minmax(0,1fr)_16rem] sm:items-start"
                                                    >
                                                        <div className="min-w-0 space-y-0.5 text-sm">
                                                            <p className="flex flex-wrap items-center gap-1.5">
                                                                <span className="font-medium break-words">
                                                                    {row.name}
                                                                </span>
                                                                {row.lost >
                                                                    0 && (
                                                                    <Badge className="bg-destructive text-white">
                                                                        {
                                                                            row.lost
                                                                        }{' '}
                                                                        hilang
                                                                    </Badge>
                                                                )}
                                                            </p>
                                                            <p className="text-xs text-muted-foreground">
                                                                {countsText(
                                                                    row,
                                                                ) ||
                                                                    'Semua unit hilang'}
                                                                {row.code &&
                                                                    ` · No. ${row.code}`}
                                                            </p>
                                                            {row.problem && (
                                                                <p className="text-xs text-destructive">
                                                                    {
                                                                        row.problem
                                                                    }
                                                                </p>
                                                            )}
                                                            <InputError
                                                                message={
                                                                    errors[
                                                                        `categories.${row.id}`
                                                                    ]
                                                                }
                                                            />
                                                        </div>
                                                        <select
                                                            aria-label={`Kategori ${row.name}`}
                                                            name={`categories[${row.id}]`}
                                                            className={
                                                                selectClass
                                                            }
                                                            value={
                                                                chosen[
                                                                    row.id
                                                                ] ?? ''
                                                            }
                                                            onChange={(event) =>
                                                                setChosen(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [row.id]:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    }),
                                                                )
                                                            }
                                                        >
                                                            <option value="">
                                                                Pilih kategori
                                                            </option>
                                                            {categories.map(
                                                                (option) => (
                                                                    <option
                                                                        key={
                                                                            option.value
                                                                        }
                                                                        value={
                                                                            option.value
                                                                        }
                                                                    >
                                                                        {
                                                                            option.label
                                                                        }
                                                                    </option>
                                                                ),
                                                            )}
                                                        </select>
                                                    </li>
                                                ))}
                                            </ul>
                                        </section>
                                    ))}

                                    {rows.length === 0 && (
                                        <p className="rounded-xl border p-4 text-sm text-muted-foreground">
                                            Tidak ada barang aktif di inventaris
                                            kamar asrama ini. Satukan tetap bisa
                                            dilakukan supaya kamar-kamarnya
                                            memakai Sarpras.
                                        </p>
                                    )}

                                    <div className="sticky bottom-[var(--bottom-nav-height,0px)] z-20 -mx-4 flex flex-col gap-2 border-t bg-background/95 px-4 py-3 backdrop-blur">
                                        <InputError message={errors.form} />
                                        {rows.length > 0 && missing > 0 && (
                                            <p className="text-sm text-muted-foreground">
                                                {missing} barang belum
                                                berkategori.
                                            </p>
                                        )}
                                        <Button
                                            type="submit"
                                            className="w-full sm:w-fit"
                                            disabled={processing || blocked}
                                        >
                                            {processing && (
                                                <LoaderCircle className="animate-spin" />
                                            )}
                                            {rows.length === 0
                                                ? 'Satukan ke Sarpras'
                                                : `Pindahkan ${formatNumber(rows.length)} barang`}
                                        </Button>
                                        <p className="text-xs text-muted-foreground">
                                            Penyatuan tidak bisa dibatalkan dari
                                            aplikasi.
                                        </p>
                                    </div>
                                </>
                            )}
                        </Form>
                    </>
                )}
            </div>
        </>
    );
}
