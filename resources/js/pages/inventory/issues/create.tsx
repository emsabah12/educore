import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, Plus, Search, Trash2 } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import type { Option } from '@/components/inventory/asset';
import { formatNumber } from '@/components/inventory/format';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

type Owner = Option & { ancestors: string[] };
type Warehouse = Option & { owner: string };
type SupplyOption = Option & { unit: string };
type Candidate = { membership_id: string; name: string };

type Props = {
    owners: Owner[];
    warehouses: Warehouse[];
    supplies: SupplyOption[];
    /** Saldo > 0: "lembaga|gudang" → barang → jumlah. */
    stock: Record<string, Record<string, number>>;
    today: string;
    backdateDays: number;
    maxLines: number;
};

type Line = { key: number; supplyId: string; quantity: string };

let nextKey = 1;
const newLine = (): Line => ({ key: nextKey++, supplyId: '', quantity: '' });

const daysBefore = (today: string, days: number): string => {
    const date = new Date(`${today}T00:00:00Z`);
    date.setUTCDate(date.getUTCDate() - days);

    return date.toISOString().slice(0, 10);
};

/**
 * Catat barang keluar (PRD-013 §8.4, IV-4b): satu dokumen dari satu gudang, penerima pegawai aktif atau nama bebas,
 * keperluan wajib, banyak baris. Hanya barang yang ada saldonya di gudang terpilih yang bisa dipilih; server tetap
 * memeriksa ulang saldo (dikunci) dan menolak seluruh dokumen bila satu baris tidak cukup.
 */
export default function InventoryIssueCreate({
    owners,
    warehouses,
    supplies,
    stock,
    today,
    backdateDays,
    maxLines,
}: Props) {
    const [ownerId, setOwnerId] = useState(owners[0]?.value ?? '');
    const owner = owners.find((item) => item.value === ownerId);
    const availableWarehouses = useMemo(
        () =>
            warehouses.filter(
                (warehouse) =>
                    owner?.ancestors.includes(warehouse.owner) ?? false,
            ),
        [warehouses, owner],
    );
    const [warehouseId, setWarehouseId] = useState(
        availableWarehouses.length === 1 ? availableWarehouses[0].value : '',
    );
    const [recipientMode, setRecipientMode] = useState<'pegawai' | 'nama'>(
        'pegawai',
    );
    const [recipient, setRecipient] = useState<Candidate | null>(null);
    const [lines, setLines] = useState<Line[]>(() => [newLine()]);

    const balances = stock[`${ownerId}|${warehouseId}`] ?? {};
    const inStock = supplies.filter((supply) => balances[supply.value] > 0);
    const unitOf = (id: string) =>
        supplies.find((supply) => supply.value === id)?.unit ?? '';

    const chooseOwner = (value: string) => {
        setOwnerId(value);
        const next = warehouses.filter(
            (warehouse) =>
                owners
                    .find((item) => item.value === value)
                    ?.ancestors.includes(warehouse.owner) ?? false,
        );
        setWarehouseId(next.length === 1 ? next[0].value : '');
        setLines([newLine()]);
    };
    const update = (key: number, patch: Partial<Line>) =>
        setLines((current) =>
            current.map((line) =>
                line.key === key ? { ...line, ...patch } : line,
            ),
        );

    return (
        <>
            <Head title="Catat barang keluar" />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/stok?tab=keluar"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke barang keluar
                </Link>

                <Heading
                    title="Catat barang keluar"
                    description="Stok gudang berkurang saat disimpan. Salah catat dibetulkan dengan Batalkan."
                />

                <Form
                    action="/sarpras/keluar"
                    method="post"
                    errorBag="issue"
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
                                    <h2 className="text-base font-semibold">
                                        Dokumen
                                    </h2>
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <Field
                                            label="Lembaga pemilik stok"
                                            error={errors.organization_id}
                                        >
                                            <select
                                                name="organization_id"
                                                value={ownerId}
                                                onChange={(event) =>
                                                    chooseOwner(
                                                        event.target.value,
                                                    )
                                                }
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
                                            label="Dari gudang"
                                            error={errors.location_id}
                                            hint={
                                                availableWarehouses.length === 0
                                                    ? 'Belum ada ruangan berjenis Gudang untuk lembaga ini.'
                                                    : undefined
                                            }
                                        >
                                            <select
                                                name="location_id"
                                                value={warehouseId}
                                                onChange={(event) => {
                                                    setWarehouseId(
                                                        event.target.value,
                                                    );
                                                    setLines([newLine()]);
                                                }}
                                                className={selectClass}
                                                required
                                            >
                                                <option value="" disabled>
                                                    Pilih gudang
                                                </option>
                                                {availableWarehouses.map(
                                                    (warehouse) => (
                                                        <option
                                                            key={
                                                                warehouse.value
                                                            }
                                                            value={
                                                                warehouse.value
                                                            }
                                                        >
                                                            {warehouse.label}
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                        </Field>
                                        <Field
                                            label="Tanggal keluar"
                                            error={errors.issued_on}
                                        >
                                            <Input
                                                type="date"
                                                name="issued_on"
                                                defaultValue={today}
                                                min={daysBefore(
                                                    today,
                                                    backdateDays,
                                                )}
                                                max={today}
                                                required
                                            />
                                        </Field>
                                        <Field
                                            label="Keperluan"
                                            error={errors.purpose}
                                        >
                                            <Input
                                                name="purpose"
                                                minLength={5}
                                                maxLength={200}
                                                placeholder="mis. Ujian semester kelas 9"
                                                required
                                            />
                                        </Field>
                                    </div>

                                    <fieldset className="space-y-3">
                                        <legend className="text-sm font-medium">
                                            Penerima
                                        </legend>
                                        <div
                                            role="radiogroup"
                                            aria-label="Jenis penerima"
                                            className="inline-flex rounded-lg border p-1"
                                        >
                                            {(
                                                [
                                                    ['pegawai', 'Pegawai'],
                                                    ['nama', 'Nama lain'],
                                                ] as const
                                            ).map(([value, label]) => (
                                                <button
                                                    key={value}
                                                    type="button"
                                                    role="radio"
                                                    aria-checked={
                                                        recipientMode === value
                                                    }
                                                    onClick={() =>
                                                        setRecipientMode(value)
                                                    }
                                                    className={cn(
                                                        'min-h-9 rounded-md px-3 text-sm font-medium',
                                                        recipientMode === value
                                                            ? 'bg-primary text-primary-foreground'
                                                            : 'text-muted-foreground hover:bg-muted',
                                                    )}
                                                >
                                                    {label}
                                                </button>
                                            ))}
                                        </div>
                                        {recipientMode === 'pegawai' ? (
                                            <>
                                                <input
                                                    type="hidden"
                                                    name="recipient_id"
                                                    value={
                                                        recipient?.membership_id ??
                                                        ''
                                                    }
                                                />
                                                <RecipientPicker
                                                    chosen={recipient}
                                                    onChoose={setRecipient}
                                                />
                                                <InputError
                                                    message={
                                                        errors.recipient_id ??
                                                        errors.recipient_name
                                                    }
                                                />
                                            </>
                                        ) : (
                                            <div className="grid gap-1.5 sm:max-w-md">
                                                <Input
                                                    name="recipient_name"
                                                    aria-label="Nama penerima"
                                                    minLength={2}
                                                    maxLength={150}
                                                    placeholder="mis. Panitia Class Meeting"
                                                    required
                                                />
                                                <InputError
                                                    message={
                                                        errors.recipient_name
                                                    }
                                                />
                                            </div>
                                        )}
                                    </fieldset>
                                </section>

                                <section className="space-y-4 rounded-xl border p-5">
                                    <h2 className="text-base font-semibold">
                                        Barang ({lines.length} baris)
                                    </h2>
                                    <InputError message={errors.lines} />
                                    {warehouseId === '' ? (
                                        <p className="text-sm text-muted-foreground">
                                            Pilih gudang dulu untuk melihat
                                            barang yang tersedia.
                                        </p>
                                    ) : inStock.length === 0 ? (
                                        <p className="text-sm text-muted-foreground">
                                            Gudang ini belum punya stok untuk
                                            lembaga terpilih.
                                        </p>
                                    ) : (
                                        <ol className="space-y-3">
                                            {lines.map((line, index) => {
                                                const err = (field: string) =>
                                                    fieldErrors[
                                                        `lines.${index}.${field}`
                                                    ];
                                                const unit = unitOf(
                                                    line.supplyId,
                                                );
                                                const available =
                                                    balances[line.supplyId] ??
                                                    0;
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
                                                        className="space-y-3 rounded-lg border p-4"
                                                    >
                                                        <div className="flex items-center justify-between gap-2">
                                                            <span className="text-sm font-semibold">
                                                                Baris{' '}
                                                                {index + 1}
                                                            </span>
                                                            {lines.length >
                                                                1 && (
                                                                <Button
                                                                    type="button"
                                                                    variant="ghost"
                                                                    size="sm"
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
                                                                    Hapus baris
                                                                </Button>
                                                            )}
                                                        </div>
                                                        <div className="grid gap-3 sm:grid-cols-[2fr_1fr]">
                                                            <Field
                                                                label="Barang"
                                                                error={err(
                                                                    'supply_id',
                                                                )}
                                                            >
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
                                                                    {inStock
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
                                                                                    (sisa{' '}
                                                                                    {formatNumber(
                                                                                        balances[
                                                                                            supply
                                                                                                .value
                                                                                        ],
                                                                                    )}{' '}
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
                                                                error={err(
                                                                    'quantity',
                                                                )}
                                                                hint={
                                                                    line.supplyId
                                                                        ? `Maks. ${formatNumber(available)}`
                                                                        : undefined
                                                                }
                                                            >
                                                                <Input
                                                                    name={`lines[${index}][quantity]`}
                                                                    type="number"
                                                                    inputMode="numeric"
                                                                    min={1}
                                                                    max={
                                                                        available ||
                                                                        undefined
                                                                    }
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
                                                            </Field>
                                                        </div>
                                                    </li>
                                                );
                                            })}
                                        </ol>
                                    )}
                                    {inStock.length > lines.length &&
                                        lines.length < maxLines && (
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
                                                {formatNumber(
                                                    lines.filter(
                                                        (line) =>
                                                            line.supplyId !==
                                                            '',
                                                    ).length,
                                                )}
                                            </span>{' '}
                                            barang dipilih
                                        </p>
                                        <InputError message={errors.form} />
                                    </div>
                                    <Button
                                        type="submit"
                                        disabled={
                                            processing ||
                                            inStock.length === 0 ||
                                            (recipientMode === 'pegawai' &&
                                                recipient === null)
                                        }
                                    >
                                        Simpan barang keluar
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

/** Pencari pegawai aktif (nama, minimal 2 huruf) untuk penerima barang. */
function RecipientPicker({
    chosen,
    onChoose,
}: {
    chosen: Candidate | null;
    onChoose: (candidate: Candidate | null) => void;
}) {
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<Candidate[] | null>(null);
    const [loading, setLoading] = useState(false);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        const term = query.trim();

        if (term.length < 2) {
            setResults(null);

            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            setLoading(true);
            setFailed(false);
            fetch(
                `/sarpras/keluar/calon-penerima?${new URLSearchParams({ q: term })}`,
                {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: controller.signal,
                },
            )
                .then((response) => {
                    if (!response.ok) {
                        throw new Error(String(response.status));
                    }

                    return response.json() as Promise<{
                        candidates: Candidate[];
                    }>;
                })
                .then((data) => setResults(data.candidates))
                .catch((error: unknown) => {
                    if (
                        !(error instanceof DOMException) ||
                        error.name !== 'AbortError'
                    ) {
                        setFailed(true);
                        setResults(null);
                    }
                })
                .finally(() => setLoading(false));
        }, 300);

        return () => {
            controller.abort();
            window.clearTimeout(timer);
        };
    }, [query]);

    if (chosen) {
        return (
            <div className="flex items-center justify-between gap-2 rounded-md border bg-muted/40 p-3 sm:max-w-md">
                <span className="font-medium break-words">{chosen.name}</span>
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    onClick={() => onChoose(null)}
                >
                    Ganti
                </Button>
            </div>
        );
    }

    return (
        <div className="grid gap-2 sm:max-w-md">
            <div className="relative">
                <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                <Input
                    type="search"
                    aria-label="Cari pegawai penerima"
                    className="pl-8"
                    placeholder="Ketik minimal 2 huruf nama pegawai"
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    maxLength={100}
                />
            </div>
            {loading && (
                <p className="text-xs text-muted-foreground">Mencari…</p>
            )}
            {failed && (
                <p className="text-xs text-destructive">
                    Gagal mencari pegawai. Coba lagi.
                </p>
            )}
            {results !== null &&
                !loading &&
                (results.length === 0 ? (
                    <p className="text-xs text-muted-foreground">
                        Tidak ada pegawai aktif dengan nama itu. Pakai “Nama
                        lain” bila penerima bukan pegawai.
                    </p>
                ) : (
                    <ul className="divide-y rounded-md border">
                        {results.map((candidate) => (
                            <li key={candidate.membership_id}>
                                <button
                                    type="button"
                                    className="flex min-h-11 w-full items-center px-3 text-left text-sm hover:bg-muted"
                                    onClick={() => onChoose(candidate)}
                                >
                                    {candidate.name}
                                </button>
                            </li>
                        ))}
                    </ul>
                ))}
        </div>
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
