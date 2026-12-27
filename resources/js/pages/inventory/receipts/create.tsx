import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, Plus, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import type { Option } from '@/components/inventory/asset';
import { formatNumber, formatRupiah } from '@/components/inventory/format';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { ExpensePicker } from '@/components/inventory/expense-picker';
import type { ExpenseSummary } from '@/components/inventory/expense-picker';

type Owner = Option & { ancestors: string[] };
type Room = Option & { owner: string };

type Props = {
    owners: Owner[];
    rooms: Room[];
    categories: Option[];
    sources: Option[];
    fundSources: Option[];
    conditions: Option[];
    today: string;
    limits: { lines: number; assets: number; fileMb: number };
};

type Line = {
    key: number;
    tracking: 'UNIT' | 'KOLEKTIF';
    quantity: string;
    unitValue: string;
    serials: string;
};

const textareaClass =
    'w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none';

let nextKey = 1;
const newLine = (): Line => ({
    key: nextKey++,
    tracking: 'UNIT',
    quantity: '1',
    unitValue: '',
    serials: '',
});

const toInt = (value: string): number => {
    const parsed = Number.parseInt(value.replace(/\D/g, ''), 10);

    return Number.isFinite(parsed) ? parsed : 0;
};

/** Satu tahun ke belakang dari hari ini (PRD-013 §6.2: tanggal masuk ≤ hari ini dan ≥ 1 tahun lalu). */
const oneYearBefore = (today: string): string => {
    const date = new Date(`${today}T00:00:00`);
    date.setDate(date.getDate() - 365);

    return date.toISOString().slice(0, 10);
};

/**
 * Terima barang (PRD-013 §6.2, kanvas "Penerimaan barang"): form panjang di halaman sendiri (UX-3). Satu nota,
 * banyak baris. Per unit dengan jumlah N → N barang berkode sendiri; kolektif → 1 barang berjumlah N (OD-IV-02).
 * Ruangan disaring ke pohon milik lembaga terpilih atau induknya; server memeriksa ulang semuanya.
 */
export default function InventoryReceiptCreate({
    owners,
    rooms,
    categories,
    sources,
    fundSources,
    conditions,
    today,
    limits,
}: Props) {
    const [ownerId, setOwnerId] = useState(owners[0]?.value ?? '');
    const [source, setSource] = useState(sources[0]?.value ?? '');
    // IV-13: pengeluaran Keuangan yang dipilih (opsional, hanya Pembelian).
    const [expense, setExpense] = useState<ExpenseSummary | null>(null);
    const [lines, setLines] = useState<Line[]>(() => [newLine()]);

    const owner = owners.find((item) => item.value === ownerId);
    const availableRooms = useMemo(
        () =>
            rooms.filter(
                (room) => owner?.ancestors.includes(room.owner) ?? false,
            ),
        [rooms, owner],
    );

    const totals = lines.reduce(
        (sum, line) => {
            const quantity = toInt(line.quantity);
            const value = line.unitValue === '' ? 0 : toInt(line.unitValue);

            return {
                assets: sum.assets + (line.tracking === 'UNIT' ? quantity : 1),
                value: sum.value + quantity * value,
            };
        },
        { assets: 0, value: 0 },
    );

    const update = (key: number, patch: Partial<Line>) =>
        setLines((current) =>
            current.map((line) =>
                line.key === key ? { ...line, ...patch } : line,
            ),
        );

    return (
        <>
            <Head title="Terima aset tetap" />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/penerimaan"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke penerimaan
                </Link>

                <Heading
                    title="Terima aset tetap"
                    description="Catat satu nota atau dokumen sekaligus. Kode aset dibuat otomatis saat disimpan."
                />

                <Form
                    action="/sarpras/penerimaan"
                    method="post"
                    className="flex flex-col gap-4"
                    options={{ preserveScroll: true }}
                >
                    {({ processing, errors }) => (
                        <>
                            <section className="space-y-4 rounded-xl border p-5">
                                <h2 className="text-base font-semibold">
                                    Dokumen
                                </h2>
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <Field
                                        label="Lembaga pemilik"
                                        error={errors.organization_id}
                                    >
                                        <select
                                            name="organization_id"
                                            value={ownerId}
                                            onChange={(event) => {
                                                setOwnerId(event.target.value);
                                                setExpense(null);
                                            }}
                                            className={selectClass}
                                            required
                                        >
                                            {owners.map((item) => (
                                                <option
                                                    key={item.value}
                                                    value={item.value}
                                                >
                                                    {item.label}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                    <Field
                                        label="Ruangan tujuan"
                                        error={errors.location_id}
                                        hint={
                                            availableRooms.length === 0
                                                ? 'Belum ada ruangan untuk lembaga ini. Tambahkan di Pengaturan → Lokasi & PIC ruangan.'
                                                : undefined
                                        }
                                    >
                                        <select
                                            key={ownerId}
                                            name="location_id"
                                            defaultValue=""
                                            className={selectClass}
                                            required
                                        >
                                            <option value="" disabled>
                                                Pilih ruangan
                                            </option>
                                            {availableRooms.map((room) => (
                                                <option
                                                    key={room.value}
                                                    value={room.value}
                                                >
                                                    {room.label}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                    <Field
                                        label="Tanggal masuk"
                                        error={errors.received_on}
                                    >
                                        <Input
                                            type="date"
                                            name="received_on"
                                            defaultValue={today}
                                            min={oneYearBefore(today)}
                                            max={today}
                                            required
                                        />
                                    </Field>
                                    <Field
                                        label="Sumber perolehan"
                                        error={errors.source}
                                    >
                                        <select
                                            name="source"
                                            value={source}
                                            onChange={(event) =>
                                                setSource(event.target.value)
                                            }
                                            className={selectClass}
                                        >
                                            {sources.map((item) => (
                                                <option
                                                    key={item.value}
                                                    value={item.value}
                                                >
                                                    {item.label}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                    {/* IV-17a §21.2: dari mana uangnya (berbeda dari sumber perolehan). */}
                                    <Field
                                        label="Sumber dana (opsional)"
                                        error={errors.fund_source_id}
                                    >
                                        <select
                                            name="fund_source_id"
                                            defaultValue=""
                                            className={selectClass}
                                        >
                                            <option value="">
                                                — Tidak diisi —
                                            </option>
                                            {fundSources.map((item) => (
                                                <option
                                                    key={item.value}
                                                    value={item.value}
                                                >
                                                    {item.label}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                    <Field
                                        label={
                                            source === 'PEMBELIAN'
                                                ? 'Nomor nota'
                                                : 'Nomor dokumen (opsional)'
                                        }
                                        error={errors.document_number}
                                    >
                                        <Input
                                            name="document_number"
                                            maxLength={60}
                                            required={source === 'PEMBELIAN'}
                                            placeholder={
                                                source === 'PEMBELIAN'
                                                    ? 'mis. INV/2026/0412'
                                                    : 'mis. BA hibah'
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label={
                                            source === 'PEMBELIAN'
                                                ? 'Pemasok (opsional)'
                                                : 'Pemberi (opsional)'
                                        }
                                        error={errors.supplier}
                                    >
                                        <Input
                                            name="supplier"
                                            maxLength={150}
                                        />
                                    </Field>
                                    {source === 'PEMBELIAN' && (
                                        <div className="sm:col-span-2">
                                            <div className="grid gap-1.5">
                                                <p className="text-sm font-medium">
                                                    Pengeluaran Keuangan
                                                    (opsional)
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    Tautkan ke pengeluaran yang
                                                    sudah direalisasi agar nota
                                                    ini tidak dianggap pembelian
                                                    lain.
                                                </p>
                                                <ExpensePicker
                                                    key={ownerId}
                                                    organizationId={ownerId}
                                                    value={expense}
                                                    onChange={setExpense}
                                                    name="expense_id"
                                                    error={errors.expense_id}
                                                />
                                            </div>
                                        </div>
                                    )}
                                    <Field
                                        label="File nota (opsional)"
                                        error={errors.file}
                                        hint={`PDF, JPG, atau PNG, maks. ${limits.fileMb} MB.`}
                                    >
                                        <Input
                                            type="file"
                                            name="file"
                                            accept="application/pdf,image/jpeg,image/png"
                                        />
                                    </Field>
                                    <Field
                                        label="Catatan (opsional)"
                                        error={errors.note}
                                    >
                                        <Input name="note" maxLength={300} />
                                    </Field>
                                </div>
                            </section>

                            <section className="space-y-4 rounded-xl border p-5">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <h2 className="text-base font-semibold">
                                        Barang ({lines.length} baris)
                                    </h2>
                                    <p className="text-sm text-muted-foreground">
                                        Per unit: tiap buah dapat kode & label
                                        sendiri. Kolektif: satu kode untuk
                                        banyak buah sejenis (mis. kursi).
                                    </p>
                                </div>
                                <InputError message={errors.lines} />

                                <ol className="space-y-4">
                                    {lines.map((line, index) => {
                                        const err = (field: string) =>
                                            (
                                                errors as Record<
                                                    string,
                                                    string | undefined
                                                >
                                            )[`lines.${index}.${field}`];
                                        const quantity = toInt(line.quantity);
                                        const serials = line.serials
                                            .split('\n')
                                            .map((serial) => serial.trim())
                                            .filter((serial) => serial !== '');

                                        return (
                                            <li
                                                key={line.key}
                                                className="space-y-3 rounded-lg border p-4"
                                            >
                                                <div className="flex items-center justify-between gap-2">
                                                    <span className="text-sm font-semibold">
                                                        Baris {index + 1}
                                                    </span>
                                                    {lines.length > 1 && (
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="sm"
                                                            onClick={() =>
                                                                setLines(
                                                                    (current) =>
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
                                                            Hapus baris
                                                        </Button>
                                                    )}
                                                </div>

                                                <div className="grid gap-3 sm:grid-cols-2">
                                                    <Field
                                                        label="Nama barang"
                                                        error={err('name')}
                                                    >
                                                        <Input
                                                            name={`lines[${index}][name]`}
                                                            maxLength={150}
                                                            required
                                                            placeholder="mis. Laptop guru"
                                                        />
                                                    </Field>
                                                    <Field
                                                        label="Kategori"
                                                        error={err(
                                                            'category_id',
                                                        )}
                                                    >
                                                        <select
                                                            name={`lines[${index}][category_id]`}
                                                            defaultValue=""
                                                            className={
                                                                selectClass
                                                            }
                                                            required
                                                        >
                                                            <option
                                                                value=""
                                                                disabled
                                                            >
                                                                Pilih kategori
                                                            </option>
                                                            {categories.map(
                                                                (category) => (
                                                                    <option
                                                                        key={
                                                                            category.value
                                                                        }
                                                                        value={
                                                                            category.value
                                                                        }
                                                                    >
                                                                        {
                                                                            category.label
                                                                        }
                                                                    </option>
                                                                ),
                                                            )}
                                                        </select>
                                                    </Field>
                                                    <Field
                                                        label="Merek / tipe (opsional)"
                                                        error={err(
                                                            'brand_model',
                                                        )}
                                                    >
                                                        <Input
                                                            name={`lines[${index}][brand_model]`}
                                                            maxLength={100}
                                                        />
                                                    </Field>
                                                    <Field
                                                        label="Cara catat"
                                                        error={err('tracking')}
                                                    >
                                                        <select
                                                            name={`lines[${index}][tracking]`}
                                                            value={
                                                                line.tracking
                                                            }
                                                            onChange={(event) =>
                                                                update(
                                                                    line.key,
                                                                    {
                                                                        tracking:
                                                                            event
                                                                                .target
                                                                                .value as Line['tracking'],
                                                                        quantity:
                                                                            event
                                                                                .target
                                                                                .value ===
                                                                                'KOLEKTIF' &&
                                                                            quantity <
                                                                                2
                                                                                ? '2'
                                                                                : line.quantity,
                                                                    },
                                                                )
                                                            }
                                                            className={
                                                                selectClass
                                                            }
                                                        >
                                                            <option value="UNIT">
                                                                Per unit
                                                            </option>
                                                            <option value="KOLEKTIF">
                                                                Kolektif
                                                            </option>
                                                        </select>
                                                    </Field>
                                                    <Field
                                                        label="Jumlah"
                                                        error={err('quantity')}
                                                    >
                                                        <Input
                                                            name={`lines[${index}][quantity]`}
                                                            inputMode="numeric"
                                                            value={
                                                                line.quantity
                                                            }
                                                            onChange={(event) =>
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
                                                    </Field>
                                                    <Field
                                                        label="Nilai satuan (Rp, opsional)"
                                                        error={err(
                                                            'unit_value',
                                                        )}
                                                        hint={
                                                            line.unitValue !==
                                                                '' &&
                                                            quantity > 0
                                                                ? `Subtotal ${formatRupiah(quantity * toInt(line.unitValue))}`
                                                                : undefined
                                                        }
                                                    >
                                                        <Input
                                                            name={`lines[${index}][unit_value]`}
                                                            inputMode="numeric"
                                                            value={
                                                                line.unitValue
                                                            }
                                                            onChange={(event) =>
                                                                update(
                                                                    line.key,
                                                                    {
                                                                        unitValue:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    },
                                                                )
                                                            }
                                                            placeholder="mis. 7850000"
                                                        />
                                                    </Field>

                                                    {line.tracking ===
                                                    'UNIT' ? (
                                                        <>
                                                            <Field
                                                                label="Kondisi"
                                                                error={err(
                                                                    'condition',
                                                                )}
                                                            >
                                                                <select
                                                                    name={`lines[${index}][condition]`}
                                                                    defaultValue="BAIK"
                                                                    className={
                                                                        selectClass
                                                                    }
                                                                >
                                                                    {conditions.map(
                                                                        (
                                                                            condition,
                                                                        ) => (
                                                                            <option
                                                                                key={
                                                                                    condition.value
                                                                                }
                                                                                value={
                                                                                    condition.value
                                                                                }
                                                                            >
                                                                                {
                                                                                    condition.label
                                                                                }
                                                                            </option>
                                                                        ),
                                                                    )}
                                                                </select>
                                                            </Field>
                                                            <Field
                                                                label="Nomor seri (opsional, satu per baris)"
                                                                error={err(
                                                                    'serials',
                                                                )}
                                                                hint={`${serials.length} dari ${formatNumber(quantity)} terisi`}
                                                            >
                                                                <textarea
                                                                    rows={Math.min(
                                                                        Math.max(
                                                                            quantity,
                                                                            2,
                                                                        ),
                                                                        6,
                                                                    )}
                                                                    value={
                                                                        line.serials
                                                                    }
                                                                    onChange={(
                                                                        event,
                                                                    ) =>
                                                                        update(
                                                                            line.key,
                                                                            {
                                                                                serials:
                                                                                    event
                                                                                        .target
                                                                                        .value,
                                                                            },
                                                                        )
                                                                    }
                                                                    className={
                                                                        textareaClass
                                                                    }
                                                                />
                                                                {serials.map(
                                                                    (
                                                                        serial,
                                                                        position,
                                                                    ) => (
                                                                        <input
                                                                            key={
                                                                                position
                                                                            }
                                                                            type="hidden"
                                                                            name={`lines[${index}][serials][${position}]`}
                                                                            value={
                                                                                serial
                                                                            }
                                                                        />
                                                                    ),
                                                                )}
                                                            </Field>
                                                        </>
                                                    ) : (
                                                        <div className="grid grid-cols-2 gap-3 sm:col-span-2">
                                                            <Field
                                                                label="Rusak ringan"
                                                                error={err(
                                                                    'qty_minor',
                                                                )}
                                                            >
                                                                <Input
                                                                    name={`lines[${index}][qty_minor]`}
                                                                    inputMode="numeric"
                                                                    defaultValue="0"
                                                                />
                                                            </Field>
                                                            <Field
                                                                label="Rusak berat"
                                                                error={err(
                                                                    'qty_major',
                                                                )}
                                                                hint="Sisanya dihitung Baik."
                                                            >
                                                                <Input
                                                                    name={`lines[${index}][qty_major]`}
                                                                    inputMode="numeric"
                                                                    defaultValue="0"
                                                                />
                                                            </Field>
                                                        </div>
                                                    )}

                                                    <Field
                                                        label="Ukuran (opsional)"
                                                        error={err('size')}
                                                    >
                                                        <Input
                                                            name={`lines[${index}][size]`}
                                                            maxLength={50}
                                                            placeholder='mis. 14" / 120×60 cm'
                                                        />
                                                    </Field>
                                                    <Field
                                                        label="Bahan (opsional)"
                                                        error={err('material')}
                                                    >
                                                        <Input
                                                            name={`lines[${index}][material]`}
                                                            maxLength={50}
                                                            placeholder="mis. Kayu, Besi"
                                                        />
                                                    </Field>
                                                    <div className="sm:col-span-2">
                                                        <Field
                                                            label="Spesifikasi (opsional)"
                                                            error={err(
                                                                'specification',
                                                            )}
                                                        >
                                                            <textarea
                                                                name={`lines[${index}][specification]`}
                                                                rows={2}
                                                                maxLength={1000}
                                                                className={
                                                                    textareaClass
                                                                }
                                                            />
                                                        </Field>
                                                    </div>
                                                </div>
                                            </li>
                                        );
                                    })}
                                </ol>

                                {lines.length < limits.lines && (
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
                                        Tambah baris
                                    </Button>
                                )}
                            </section>

                            <section className="sticky bottom-[var(--bottom-nav-height,0px)] z-20 flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-background p-4 shadow-sm">
                                <div className="text-sm">
                                    <p>
                                        <span className="font-semibold">
                                            {formatNumber(totals.assets)}
                                        </span>{' '}
                                        barang akan dibuat · nilai{' '}
                                        {formatRupiah(totals.value)}
                                    </p>
                                    {totals.assets > limits.assets && (
                                        <p className="text-destructive">
                                            Melebihi {limits.assets} barang.
                                            Pecah menjadi beberapa penerimaan.
                                        </p>
                                    )}
                                    <InputError message={errors.form} />
                                </div>
                                <Button
                                    type="submit"
                                    disabled={
                                        processing ||
                                        totals.assets > limits.assets ||
                                        availableRooms.length === 0
                                    }
                                >
                                    Simpan penerimaan
                                </Button>
                            </section>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

function Field({
    label,
    error,
    hint,
    children,
}: {
    label: string;
    error?: string;
    hint?: string;
    children: React.ReactNode;
}) {
    return (
        <div className="grid content-start gap-1.5">
            <label className="grid gap-1.5 text-sm font-medium">
                {label}
                {children}
            </label>
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}
