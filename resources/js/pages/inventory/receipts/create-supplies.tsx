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
type Warehouse = Option & { owner: string };
type SupplyOption = Option & { unit: string };

type Props = {
    owners: Owner[];
    warehouses: Warehouse[];
    supplies: SupplyOption[];
    sources: Option[];
    today: string;
    limits: { lines: number; fileMb: number };
};

type Line = {
    key: number;
    supplyId: string;
    quantity: string;
    unitPrice: string;
};

let nextKey = 1;
const newLine = (): Line => ({
    key: nextKey++,
    supplyId: '',
    quantity: '',
    unitPrice: '',
});

const toInt = (value: string): number => {
    const parsed = Number.parseInt(value.replace(/\D/g, ''), 10);

    return Number.isFinite(parsed) ? parsed : 0;
};

const oneYearBefore = (today: string): string => {
    const date = new Date(`${today}T00:00:00`);
    date.setDate(date.getDate() - 365);

    return date.toISOString().slice(0, 10);
};

/**
 * Terima barang habis pakai (PRD-013 §8.3, IV-4a): satu nota, banyak baris barang dari katalog, masuk ke satu
 * gudang (ruangan berjenis Gudang, OD-IV-22). Harga satuan hanya catatan (OD-IV-24). Server memeriksa ulang semuanya.
 */
export default function InventorySupplyReceiptCreate({
    owners,
    warehouses,
    supplies,
    sources,
    today,
    limits,
}: Props) {
    const [ownerId, setOwnerId] = useState(owners[0]?.value ?? '');
    const [source, setSource] = useState(sources[0]?.value ?? '');
    // IV-13: pengeluaran Keuangan yang dipilih (opsional, hanya Pembelian).
    const [expense, setExpense] = useState<ExpenseSummary | null>(null);
    const [lines, setLines] = useState<Line[]>(() => [newLine()]);

    const owner = owners.find((item) => item.value === ownerId);
    const availableWarehouses = useMemo(
        () =>
            warehouses.filter(
                (warehouse) =>
                    owner?.ancestors.includes(warehouse.owner) ?? false,
            ),
        [warehouses, owner],
    );
    const unitOf = (id: string) =>
        supplies.find((supply) => supply.value === id)?.unit ?? '';
    const value = lines.reduce(
        (sum, line) =>
            sum +
            (line.unitPrice === ''
                ? 0
                : toInt(line.quantity) * toInt(line.unitPrice)),
        0,
    );
    const update = (key: number, patch: Partial<Line>) =>
        setLines((current) =>
            current.map((line) =>
                line.key === key ? { ...line, ...patch } : line,
            ),
        );

    return (
        <>
            <Head title="Terima barang habis pakai" />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/stok"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke stok
                </Link>

                <Heading
                    title="Terima barang habis pakai"
                    description="Catat satu nota sekaligus. Stok gudang bertambah saat disimpan."
                />

                {supplies.length === 0 && (
                    <p className="rounded-lg border border-amber-600/30 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                        Katalog barang habis pakai masih kosong. Tambahkan
                        barangnya dulu di{' '}
                        <Link
                            href="/sarpras/stok?tab=katalog"
                            className="font-medium underline"
                        >
                            Stok habis pakai → Katalog
                        </Link>
                        .
                    </p>
                )}

                <Form
                    action="/sarpras/penerimaan/habis-pakai"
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
                                        label="Gudang tujuan"
                                        error={errors.location_id}
                                        hint={
                                            availableWarehouses.length === 0
                                                ? 'Belum ada ruangan berjenis Gudang untuk lembaga ini. Tambahkan di Pengaturan → Lokasi & PIC ruangan.'
                                                : undefined
                                        }
                                    >
                                        <select
                                            key={ownerId}
                                            name="location_id"
                                            defaultValue={
                                                availableWarehouses.length === 1
                                                    ? availableWarehouses[0]
                                                          .value
                                                    : ''
                                            }
                                            className={selectClass}
                                            required
                                        >
                                            <option value="" disabled>
                                                Pilih gudang
                                            </option>
                                            {availableWarehouses.map(
                                                (warehouse) => (
                                                    <option
                                                        key={warehouse.value}
                                                        value={warehouse.value}
                                                    >
                                                        {warehouse.label}
                                                    </option>
                                                ),
                                            )}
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
                                <h2 className="text-base font-semibold">
                                    Barang ({lines.length} baris)
                                </h2>
                                <InputError message={errors.lines} />
                                <ol className="space-y-3">
                                    {lines.map((line, index) => {
                                        const err = (field: string) =>
                                            (
                                                errors as Record<
                                                    string,
                                                    string | undefined
                                                >
                                            )[`lines.${index}.${field}`];
                                        const unit = unitOf(line.supplyId);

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
                                                <div className="grid gap-3 sm:grid-cols-[2fr_1fr_1fr]">
                                                    <Field
                                                        label="Barang"
                                                        error={err('supply_id')}
                                                    >
                                                        <select
                                                            name={`lines[${index}][supply_id]`}
                                                            value={
                                                                line.supplyId
                                                            }
                                                            onChange={(event) =>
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
                                                                Pilih barang
                                                            </option>
                                                            {supplies.map(
                                                                (supply) => (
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
                                                    </Field>
                                                    <Field
                                                        label={
                                                            unit
                                                                ? `Jumlah (${unit})`
                                                                : 'Jumlah'
                                                        }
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
                                                        label="Harga satuan (opsional)"
                                                        error={err(
                                                            'unit_price',
                                                        )}
                                                    >
                                                        <Input
                                                            name={`lines[${index}][unit_price]`}
                                                            inputMode="numeric"
                                                            value={
                                                                line.unitPrice
                                                            }
                                                            onChange={(event) =>
                                                                update(
                                                                    line.key,
                                                                    {
                                                                        unitPrice:
                                                                            event
                                                                                .target
                                                                                .value,
                                                                    },
                                                                )
                                                            }
                                                            placeholder="Rp"
                                                        />
                                                    </Field>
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
                                            {formatNumber(lines.length)}
                                        </span>{' '}
                                        barang
                                        {value > 0
                                            ? ` · nilai catatan ${formatRupiah(value)}`
                                            : ''}
                                    </p>
                                    <InputError message={errors.form} />
                                </div>
                                <Button
                                    type="submit"
                                    disabled={
                                        processing ||
                                        availableWarehouses.length === 0 ||
                                        supplies.length === 0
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
