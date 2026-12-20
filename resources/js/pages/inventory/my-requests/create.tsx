import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import type { Option } from '@/components/inventory/asset';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type SupplyOption = Option & { unit: string };

type Props = {
    organizations: Option[];
    supplies: SupplyOption[];
    maxLines: number;
};

type Line = { key: number; supplyId: string; quantity: string };

let nextKey = 1;
const newLine = (): Line => ({ key: nextKey++, supplyId: '', quantity: '' });

/**
 * Ajukan permintaan barang (PRD-013 §8.5): lembaga penempatan aktif, barang dari katalog aktif & jumlah, catatan
 * opsional. Saldo gudang tidak ditampilkan ke pengaju; petugas yang menentukan jumlah yang diberikan.
 */
export default function MySupplyRequestCreate({
    organizations,
    supplies,
    maxLines,
}: Props) {
    const [lines, setLines] = useState<Line[]>(() => [newLine()]);
    const unitOf = (id: string) =>
        supplies.find((supply) => supply.value === id)?.unit ?? '';
    const update = (key: number, patch: Partial<Line>) =>
        setLines((current) =>
            current.map((line) =>
                line.key === key ? { ...line, ...patch } : line,
            ),
        );

    return (
        <>
            <Head title="Ajukan permintaan barang" />

            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-4">
                <Link
                    href="/permintaan-barang"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke permintaan saya
                </Link>

                <Heading
                    title="Ajukan permintaan barang"
                    description="Petugas sarpras lembaga yang dipilih akan menyerahkan atau menolak permintaan ini."
                />

                <Form
                    action="/permintaan-barang"
                    method="post"
                    errorBag="request"
                    className="flex flex-col gap-4"
                    options={{ preserveScroll: true }}
                >
                    {({ processing, errors }) => {
                        const fieldErrors = errors as Record<
                            string,
                            string | undefined
                        >;

                        return (
                            <>
                                <section className="space-y-4 rounded-xl border p-5">
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="grid content-start gap-1.5">
                                            <label className="grid gap-1.5 text-sm font-medium">
                                                Lembaga
                                                <select
                                                    name="organization_id"
                                                    defaultValue={
                                                        organizations.length ===
                                                        1
                                                            ? organizations[0]
                                                                  .value
                                                            : ''
                                                    }
                                                    className={selectClass}
                                                    required
                                                >
                                                    <option value="" disabled>
                                                        Pilih lembaga
                                                    </option>
                                                    {organizations.map(
                                                        (item) => (
                                                            <option
                                                                key={item.value}
                                                                value={
                                                                    item.value
                                                                }
                                                            >
                                                                {item.label}
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                            </label>
                                            <InputError
                                                message={errors.organization_id}
                                            />
                                        </div>
                                        <div className="grid content-start gap-1.5">
                                            <label className="grid gap-1.5 text-sm font-medium">
                                                Catatan (opsional)
                                                <Input
                                                    name="note"
                                                    maxLength={300}
                                                    placeholder="mis. Untuk ujian semester"
                                                />
                                            </label>
                                            <InputError message={errors.note} />
                                        </div>
                                    </div>
                                </section>

                                <section className="space-y-4 rounded-xl border p-5">
                                    <h2 className="text-base font-semibold">
                                        Barang ({lines.length})
                                    </h2>
                                    <InputError message={errors.lines} />
                                    {supplies.length === 0 ? (
                                        <p className="text-sm text-muted-foreground">
                                            Katalog barang masih kosong. Hubungi
                                            petugas sarpras.
                                        </p>
                                    ) : (
                                        <ol className="space-y-3">
                                            {lines.map((line, index) => {
                                                const unit = unitOf(
                                                    line.supplyId,
                                                );
                                                const taken = new Set(
                                                    lines
                                                        .filter(
                                                            (other) =>
                                                                other.key !==
                                                                line.key,
                                                        )
                                                        .map(
                                                            (other) =>
                                                                other.supplyId,
                                                        ),
                                                );

                                                return (
                                                    <li
                                                        key={line.key}
                                                        className="grid gap-3 rounded-lg border p-4 sm:grid-cols-[2fr_1fr_auto] sm:items-start"
                                                    >
                                                        <div className="grid gap-1.5">
                                                            <label className="grid gap-1.5 text-sm font-medium">
                                                                Barang
                                                                <select
                                                                    name={`lines[${index}][supply_id]`}
                                                                    value={
                                                                        line.supplyId
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        update(
                                                                            line.key,
                                                                            {
                                                                                supplyId:
                                                                                    event
                                                                                        .target
                                                                                        .value,
                                                                            },
                                                                        )
                                                                    }
                                                                    className={
                                                                        selectClass
                                                                    }
                                                                    required
                                                                >
                                                                    <option
                                                                        value=""
                                                                        disabled
                                                                    >
                                                                        Pilih
                                                                        barang
                                                                    </option>
                                                                    {supplies
                                                                        .filter(
                                                                            (
                                                                                supply,
                                                                            ) =>
                                                                                !taken.has(
                                                                                    supply.value,
                                                                                ),
                                                                        )
                                                                        .map(
                                                                            (
                                                                                supply,
                                                                            ) => (
                                                                                <option
                                                                                    key={
                                                                                        supply.value
                                                                                    }
                                                                                    value={
                                                                                        supply.value
                                                                                    }
                                                                                >
                                                                                    {
                                                                                        supply.label
                                                                                    }{' '}
                                                                                    (
                                                                                    {
                                                                                        supply.unit
                                                                                    }
                                                                                    )
                                                                                </option>
                                                                            ),
                                                                        )}
                                                                </select>
                                                            </label>
                                                            <InputError
                                                                message={
                                                                    fieldErrors[
                                                                        `lines.${index}.supply_id`
                                                                    ]
                                                                }
                                                            />
                                                        </div>
                                                        <div className="grid gap-1.5">
                                                            <label className="grid gap-1.5 text-sm font-medium">
                                                                {unit
                                                                    ? `Jumlah (${unit})`
                                                                    : 'Jumlah'}
                                                                <Input
                                                                    type="number"
                                                                    inputMode="numeric"
                                                                    min={1}
                                                                    max={100000}
                                                                    name={`lines[${index}][quantity]`}
                                                                    value={
                                                                        line.quantity
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        update(
                                                                            line.key,
                                                                            {
                                                                                quantity:
                                                                                    event
                                                                                        .target
                                                                                        .value,
                                                                            },
                                                                        )
                                                                    }
                                                                    required
                                                                />
                                                            </label>
                                                            <InputError
                                                                message={
                                                                    fieldErrors[
                                                                        `lines.${index}.quantity`
                                                                    ]
                                                                }
                                                            />
                                                        </div>
                                                        {lines.length > 1 && (
                                                            <Button
                                                                type="button"
                                                                variant="ghost"
                                                                size="sm"
                                                                className="sm:mt-7"
                                                                onClick={() =>
                                                                    setLines(
                                                                        (
                                                                            current,
                                                                        ) =>
                                                                            current.filter(
                                                                                (
                                                                                    item,
                                                                                ) =>
                                                                                    item.key !==
                                                                                    line.key,
                                                                            ),
                                                                    )
                                                                }
                                                            >
                                                                <Trash2 />
                                                                Hapus
                                                            </Button>
                                                        )}
                                                    </li>
                                                );
                                            })}
                                        </ol>
                                    )}
                                    {lines.length <
                                        Math.min(maxLines, supplies.length) && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() =>
                                                setLines((current) => [
                                                    ...current,
                                                    newLine(),
                                                ])
                                            }
                                        >
                                            <Plus />
                                            Tambah barang
                                        </Button>
                                    )}
                                </section>

                                <section className="sticky bottom-[var(--bottom-nav-height,0px)] z-20 flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-background p-4 shadow-sm">
                                    <InputError message={errors.form} />
                                    <Button
                                        type="submit"
                                        className="ml-auto"
                                        disabled={
                                            processing || supplies.length === 0
                                        }
                                    >
                                        Ajukan permintaan
                                    </Button>
                                </section>
                            </>
                        );
                    }}
                </Form>
            </div>
        </>
    );
}
