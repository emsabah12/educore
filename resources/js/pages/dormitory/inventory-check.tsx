import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import type {
    ConditionKey,
    Counts,
    InventoryItem,
    LastCheck,
} from '@/components/dormitory/inventory-forms';
import {
    LastCheckLine,
    inventoryDate,
} from '@/components/dormitory/inventory-forms';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Props = {
    room: { id: string; code: string; dormitory: string };
    items: InventoryItem[];
    lastCheck: LastCheck | null;
    conditions: { value: ConditionKey; label: string }[];
    noteMax: number;
    today: string;
    backUrl: string;
};

const sum = (counts: Counts) =>
    counts.good + counts.minor + counts.major + counts.lost;

/**
 * Lembar cek inventaris kamar (PRD-010 DM-12, OD-DA-18): kondisi semua barang ditandai sekaligus. Total tiap barang
 * tetap; menambah/mengurangi unit lewat Ubah barang (pengurus).
 */
export default function InventoryCheck({
    room,
    items,
    lastCheck,
    conditions,
    noteMax,
    today,
    backUrl,
}: Props) {
    const [values, setValues] = useState<Record<string, Counts>>(() =>
        Object.fromEntries(
            items.map((item) => [
                item.id,
                {
                    good: item.good,
                    minor: item.minor,
                    major: item.major,
                    lost: item.lost,
                },
            ]),
        ),
    );
    const set = (id: string, key: ConditionKey, raw: string) => {
        const number = Math.max(0, Number.parseInt(raw || '0', 10) || 0);

        setValues((current) => ({
            ...current,
            [id]: { ...current[id], [key]: number },
        }));
    };
    const mismatched = items.filter(
        (item) => sum(values[item.id]) !== item.total,
    );

    return (
        <>
            <Head title={`Cek inventaris ${room.code}`} />

            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-4">
                <div>
                    <Button asChild variant="ghost" size="sm">
                        <Link href={backUrl}>
                            <ArrowLeft />
                            Kembali
                        </Link>
                    </Button>
                </div>
                <Heading
                    title={`Cek inventaris kamar ${room.code}`}
                    description={`${room.dormitory} · ${inventoryDate(today)}. Isi jumlah per kondisi untuk setiap barang; total tiap barang harus tetap.`}
                />
                <LastCheckLine check={lastCheck} />

                {items.length === 0 ? (
                    <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                        Kamar ini belum punya barang inventaris.
                    </p>
                ) : (
                    <Form
                        action={`/asrama/kamar/${room.id}/cek-inventaris`}
                        method="post"
                        className="space-y-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <ul className="space-y-3">
                                    {items.map((item) => {
                                        const current = values[item.id];
                                        const off = sum(current) !== item.total;

                                        return (
                                            <li
                                                key={item.id}
                                                className="space-y-2 rounded-xl border p-3"
                                            >
                                                <p className="flex flex-wrap items-baseline justify-between gap-2">
                                                    <span className="font-medium">
                                                        {item.name}
                                                        {item.code && (
                                                            <span className="text-xs font-normal text-muted-foreground">
                                                                {' '}
                                                                · No.{' '}
                                                                {item.code}
                                                            </span>
                                                        )}
                                                    </span>
                                                    <span
                                                        className={`text-sm ${off ? 'font-medium text-destructive' : 'text-muted-foreground'}`}
                                                    >
                                                        {sum(current)} dari{' '}
                                                        {item.total} unit
                                                    </span>
                                                </p>
                                                <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                                                    {conditions.map(
                                                        (condition) => (
                                                            <div
                                                                key={
                                                                    condition.value
                                                                }
                                                                className="grid gap-1"
                                                            >
                                                                <Label
                                                                    htmlFor={`${item.id}-${condition.value}`}
                                                                    className="text-xs"
                                                                >
                                                                    {
                                                                        condition.label
                                                                    }
                                                                </Label>
                                                                <Input
                                                                    id={`${item.id}-${condition.value}`}
                                                                    name={`items[${item.id}][${condition.value}]`}
                                                                    type="number"
                                                                    inputMode="numeric"
                                                                    min={0}
                                                                    max={
                                                                        item.total
                                                                    }
                                                                    value={
                                                                        current[
                                                                            condition
                                                                                .value
                                                                        ]
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        set(
                                                                            item.id,
                                                                            condition.value,
                                                                            event
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                />
                                                            </div>
                                                        ),
                                                    )}
                                                </div>
                                                <InputError
                                                    message={
                                                        errors[
                                                            `items.${item.id}`
                                                        ]
                                                    }
                                                />
                                            </li>
                                        );
                                    })}
                                </ul>

                                <div className="grid gap-2">
                                    <Label htmlFor="check-note">
                                        Catatan pemeriksaan (opsional)
                                    </Label>
                                    <Input
                                        id="check-note"
                                        name="note"
                                        maxLength={noteMax}
                                        placeholder="mis. Kipas kedua bunyi saat dinyalakan"
                                    />
                                    <InputError message={errors.note} />
                                </div>

                                <InputError message={errors.form} />
                                {mismatched.length > 0 && (
                                    <p className="text-sm text-destructive">
                                        Jumlah{' '}
                                        {mismatched
                                            .map((item) => item.name)
                                            .join(', ')}{' '}
                                        belum sama dengan totalnya.
                                    </p>
                                )}
                                <div className="sticky bottom-[var(--bottom-nav-height,0px)] -mx-4 border-t bg-background/95 px-4 py-3 backdrop-blur">
                                    <Button
                                        type="submit"
                                        className="w-full sm:w-auto"
                                        disabled={
                                            processing || mismatched.length > 0
                                        }
                                    >
                                        {processing
                                            ? 'Menyimpan…'
                                            : 'Simpan pemeriksaan'}
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                )}
            </div>
        </>
    );
}
