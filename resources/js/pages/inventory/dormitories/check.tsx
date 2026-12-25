import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, LoaderCircle } from 'lucide-react';
import { useState } from 'react';
import { formatDate, formatNumber } from '@/components/inventory/format';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type Counts = { good: number; minor: number; major: number };

type Row = {
    id: string;
    code: string;
    name: string;
    category: string;
    tracking: 'UNIT' | 'KOLEKTIF';
    total: number;
    checkable: Counts;
    locked: number;
    note: string;
    token: string;
};

type Entry = Counts & { missing: number };

type Props = {
    room: { id: string; code: string; dormitory: string; building: string };
    location: { id: string; name: string };
    rows: Row[];
    today: string;
    noteMax: number;
};

const UNIT_CHOICES: { key: keyof Entry; label: string }[] = [
    { key: 'good', label: 'Baik' },
    { key: 'minor', label: 'Rusak ringan' },
    { key: 'major', label: 'Rusak berat' },
    { key: 'missing', label: 'Tidak ada' },
];

const sum = (entry: Entry) =>
    entry.good + entry.minor + entry.major + entry.missing;
const checkableTotal = (row: Row) =>
    row.checkable.good + row.checkable.minor + row.checkable.major;

/**
 * Lembar cek kamar asrama (PRD-013 IV-10b §14.4, OD-IV-48): per barang Baik / Rusak ringan / Rusak berat / Tidak ada.
 * Total tiap baris tetap; yang dipinjam, dirawat, atau diajukan dihapus hanya keterangan.
 */
export default function RoomCheck({
    room,
    location,
    rows,
    today,
    noteMax,
}: Props) {
    const checkable = rows.filter((row) => checkableTotal(row) > 0);
    const [entries, setEntries] = useState<Record<string, Entry>>(() =>
        Object.fromEntries(
            checkable.map((row) => [row.id, { ...row.checkable, missing: 0 }]),
        ),
    );
    const wrong = checkable.filter(
        (row) => sum(entries[row.id]) !== checkableTotal(row),
    );

    const setUnit = (row: Row, key: keyof Entry) =>
        setEntries((current) => ({
            ...current,
            [row.id]: {
                good: 0,
                minor: 0,
                major: 0,
                missing: 0,
                [key]: 1,
            },
        }));
    const setCount = (row: Row, key: keyof Entry, value: string) =>
        setEntries((current) => ({
            ...current,
            [row.id]: {
                ...current[row.id],
                [key]: Math.max(0, Number.parseInt(value, 10) || 0),
            },
        }));

    return (
        <>
            <Head title={`Cek barang kamar ${room.code}`} />

            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-4">
                <Link
                    href={`/sarpras/kamar-asrama/${room.id}`}
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Barang kamar {room.code}
                </Link>
                <Heading
                    title={`Cek barang kamar ${room.code}`}
                    description={`${room.dormitory} › ${room.building} · ${location.name} · ${formatDate(today)}`}
                />
                <p className="text-sm text-muted-foreground">
                    Isi kondisi tiap barang yang ada di kamar. Barang yang tidak
                    ketemu tandai <strong>Tidak ada</strong>; jumlahnya tidak
                    langsung berkurang, petugas Sarpras yang menindaklanjuti.
                </p>

                <Form
                    action={`/sarpras/kamar-asrama/${room.id}/cek`}
                    method="post"
                    className="flex flex-col gap-3"
                >
                    {({ processing, errors }) => (
                        <>
                            <InputError message={errors.form} />
                            {rows.length === 0 && (
                                <p className="rounded-xl border p-4 text-sm text-muted-foreground">
                                    Belum ada barang tercatat di ruangan ini.
                                    Pemeriksaan tetap bisa disimpan.
                                </p>
                            )}
                            <ul className="grid gap-3">
                                {rows.map((row) => {
                                    const entry = entries[row.id];
                                    const total = checkableTotal(row);
                                    const fieldError = (
                                        errors as Record<
                                            string,
                                            string | undefined
                                        >
                                    )[`items.${row.id}`];

                                    return (
                                        <li
                                            key={row.id}
                                            className="space-y-2 rounded-xl border p-3"
                                        >
                                            <div className="min-w-0">
                                                <p className="flex flex-wrap items-center gap-1.5 text-sm">
                                                    <span className="font-medium break-words">
                                                        {row.name}
                                                    </span>
                                                    {row.tracking ===
                                                        'KOLEKTIF' && (
                                                        <Badge variant="secondary">
                                                            {row.total} unit
                                                        </Badge>
                                                    )}
                                                </p>
                                                <p className="text-xs break-words text-muted-foreground">
                                                    <span className="font-mono">
                                                        {row.code}
                                                    </span>{' '}
                                                    · {row.category}
                                                    {row.note &&
                                                        ` · ${row.note}`}
                                                </p>
                                            </div>

                                            {total === 0 ? (
                                                <p className="text-xs text-muted-foreground">
                                                    Sedang tidak di kamar
                                                    (dipinjam/dirawat/diajukan
                                                    dihapus); tidak dicek.
                                                </p>
                                            ) : (
                                                <>
                                                    <input
                                                        type="hidden"
                                                        name={`items[${row.id}][token]`}
                                                        value={row.token}
                                                    />
                                                    {(
                                                        [
                                                            'good',
                                                            'minor',
                                                            'major',
                                                            'missing',
                                                        ] as const
                                                    ).map((key) => (
                                                        <input
                                                            key={key}
                                                            type="hidden"
                                                            name={`items[${row.id}][${key}]`}
                                                            value={entry[key]}
                                                        />
                                                    ))}
                                                    {row.tracking === 'UNIT' ? (
                                                        <div
                                                            role="radiogroup"
                                                            aria-label={`Kondisi ${row.name}`}
                                                            className="grid grid-cols-2 gap-2 sm:grid-cols-4"
                                                        >
                                                            {UNIT_CHOICES.map(
                                                                (choice) => (
                                                                    <Button
                                                                        key={
                                                                            choice.key
                                                                        }
                                                                        type="button"
                                                                        role="radio"
                                                                        aria-checked={
                                                                            entry[
                                                                                choice
                                                                                    .key
                                                                            ] ===
                                                                            1
                                                                        }
                                                                        size="sm"
                                                                        variant={
                                                                            entry[
                                                                                choice
                                                                                    .key
                                                                            ] ===
                                                                            1
                                                                                ? choice.key ===
                                                                                  'missing'
                                                                                    ? 'destructive'
                                                                                    : 'default'
                                                                                : 'outline'
                                                                        }
                                                                        onClick={() =>
                                                                            setUnit(
                                                                                row,
                                                                                choice.key,
                                                                            )
                                                                        }
                                                                    >
                                                                        {
                                                                            choice.label
                                                                        }
                                                                    </Button>
                                                                ),
                                                            )}
                                                        </div>
                                                    ) : (
                                                        <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                                            {UNIT_CHOICES.map(
                                                                (choice) => (
                                                                    <label
                                                                        key={
                                                                            choice.key
                                                                        }
                                                                        className="grid gap-1 text-xs font-medium"
                                                                    >
                                                                        {
                                                                            choice.label
                                                                        }
                                                                        <Input
                                                                            type="number"
                                                                            inputMode="numeric"
                                                                            min={
                                                                                0
                                                                            }
                                                                            max={
                                                                                total
                                                                            }
                                                                            value={
                                                                                entry[
                                                                                    choice
                                                                                        .key
                                                                                ]
                                                                            }
                                                                            onChange={(
                                                                                event,
                                                                            ) =>
                                                                                setCount(
                                                                                    row,
                                                                                    choice.key,
                                                                                    event
                                                                                        .target
                                                                                        .value,
                                                                                )
                                                                            }
                                                                        />
                                                                    </label>
                                                                ),
                                                            )}
                                                        </div>
                                                    )}
                                                    {row.tracking ===
                                                        'KOLEKTIF' && (
                                                        <p
                                                            className={`text-xs ${sum(entry) === total ? 'text-muted-foreground' : 'text-destructive'}`}
                                                        >
                                                            Jumlah{' '}
                                                            {formatNumber(
                                                                sum(entry),
                                                            )}{' '}
                                                            dari{' '}
                                                            {formatNumber(
                                                                total,
                                                            )}
                                                            {row.locked > 0 &&
                                                                ` (${formatNumber(row.locked)} sedang tidak di kamar)`}
                                                        </p>
                                                    )}
                                                    <InputError
                                                        message={fieldError}
                                                    />
                                                </>
                                            )}
                                        </li>
                                    );
                                })}
                            </ul>

                            <label className="grid gap-1.5 text-sm font-medium">
                                Catatan (opsional)
                                <textarea
                                    name="note"
                                    maxLength={noteMax}
                                    className="min-h-20 w-full rounded-md border border-input bg-transparent px-3.5 py-2.5 text-base outline-none placeholder:text-muted-foreground focus-visible:border-primary focus-visible:ring-1 focus-visible:ring-primary md:text-sm"
                                    placeholder="Mis. kipas berbunyi keras, sudah dilaporkan."
                                />
                                <InputError message={errors.note} />
                            </label>

                            <div className="sticky bottom-[var(--bottom-nav-height,0px)] z-20 -mx-4 flex flex-col gap-2 border-t bg-background/95 px-4 py-3 backdrop-blur">
                                {wrong.length > 0 && (
                                    <p className="text-sm text-destructive">
                                        {wrong.length} barang jumlahnya belum
                                        sama dengan yang tercatat.
                                    </p>
                                )}
                                <Button
                                    type="submit"
                                    className="w-full sm:w-fit"
                                    disabled={processing || wrong.length > 0}
                                >
                                    {processing && (
                                        <LoaderCircle className="animate-spin" />
                                    )}
                                    Simpan pemeriksaan
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}
