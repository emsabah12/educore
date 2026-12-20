import { Form } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { formatNumber } from '@/components/inventory/format';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

/** Lencana "Terlambat": lewat batas kembali (PRD-013 §9.2 butir 5). */
export function LateBadge() {
    return (
        <span className="inline-flex shrink-0 items-center rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-900 dark:bg-red-950/60 dark:text-red-200">
            Terlambat
        </span>
    );
}

const LOAN_TONE: Record<string, string> = {
    DIAJUKAN:
        'bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-200',
    DIPINJAM: 'bg-sky-100 text-sky-900 dark:bg-sky-950/60 dark:text-sky-200',
    SELESAI:
        'bg-emerald-100 text-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-200',
};

export function LoanStatusBadge({
    status,
    label,
}: {
    status: string;
    label: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex shrink-0 items-center rounded-full px-2 py-0.5 text-xs font-medium',
                LOAN_TONE[status] ?? 'bg-muted text-muted-foreground',
            )}
        >
            {label}
        </span>
    );
}

/**
 * Pencari dengan hasil dari server (JSON), minimal `minLength` huruf, jeda 300 ms. Dipakai untuk peminjam,
 * penanggung jawab, dan barang. `url(term)` membangun alamatnya; `read(json)` mengambil daftar hasilnya — berikan
 * fungsi yang stabil (dibuat di luar komponen) supaya pencarian tidak diulang setiap render.
 */
export function RemoteSearch<T>({
    label,
    placeholder,
    url,
    read,
    keyOf,
    render,
    onChoose,
    minLength = 2,
    emptyText,
    filter,
}: {
    label: string;
    placeholder: string;
    url: (term: string) => string | null;
    read: (json: unknown) => T[];
    keyOf: (item: T) => string;
    render: (item: T) => React.ReactNode;
    onChoose: (item: T) => void;
    minLength?: number;
    emptyText: string;
    /** Saringan tambahan di sisi tampilan (mis. satu lembaga per pengajuan). */
    filter?: (item: T) => boolean;
}) {
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<T[] | null>(null);
    const [loading, setLoading] = useState(false);
    const [failed, setFailed] = useState(false);
    const term = query.trim();
    const shown =
        results === null || filter === undefined
            ? results
            : results.filter(filter);
    const address = term.length >= minLength ? url(term) : null;

    useEffect(() => {
        if (address === null) {
            setResults(null);

            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            setLoading(true);
            setFailed(false);
            fetch(address, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: controller.signal,
            })
                .then((response) => {
                    if (!response.ok) {
                        throw new Error(String(response.status));
                    }

                    return response.json() as Promise<unknown>;
                })
                .then((json) => setResults(read(json)))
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
    }, [address, read]);

    return (
        <div className="grid gap-2">
            <div className="relative">
                <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                <Input
                    type="search"
                    aria-label={label}
                    className="pl-8"
                    placeholder={placeholder}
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
                    Gagal mencari. Coba lagi.
                </p>
            )}
            {shown !== null &&
                !loading &&
                (shown.length === 0 ? (
                    <p className="text-xs text-muted-foreground">{emptyText}</p>
                ) : (
                    <ul className="max-h-64 divide-y overflow-y-auto rounded-md border">
                        {shown.map((item) => (
                            <li key={keyOf(item)}>
                                <button
                                    type="button"
                                    className="flex min-h-11 w-full flex-col items-start justify-center px-3 py-1.5 text-left text-sm hover:bg-muted"
                                    onClick={() => {
                                        onChoose(item);
                                        setQuery('');
                                        setResults(null);
                                    }}
                                >
                                    {render(item)}
                                </button>
                            </li>
                        ))}
                    </ul>
                ))}
        </div>
    );
}

export type ReturnItem = {
    id: string;
    code: string;
    name: string;
    tracking: string;
    quantity: number;
};

const CONDITIONS = [
    ['good', 'Baik'],
    ['minor', 'Rusak ringan'],
    ['major', 'Rusak berat'],
] as const;

/**
 * Pop-up Kembalikan (PRD-013 §9.2 butir 4, OD-IV-28): satu atau beberapa barang sekaligus, jumlah per kondisi
 * (bawaan semua Baik) + catatan. Per unit memilih satu kondisi; kolektif mengisi jumlah per kondisi.
 */
export function ReturnDialog({
    loanId,
    items,
    open,
    onOpenChange,
    today,
    loanedOn,
}: {
    loanId: string;
    items: ReturnItem[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
    today: string;
    loanedOn: string;
}) {
    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            wide
            title={
                items.length === 1
                    ? `Kembalikan ${items[0].code}`
                    : `Kembalikan ${items.length} barang`
            }
            description="Isi kondisi saat kembali. Kondisi rusak langsung mengubah kondisi aset dan tercatat di riwayatnya."
        >
            <Form
                action={`/sarpras/peminjaman/${loanId}/kembalikan`}
                method="post"
                errorBag="return"
                options={{ preserveScroll: true }}
                onSuccess={() => onOpenChange(false)}
                className="grid gap-4"
            >
                {({ processing, errors }) => {
                    const fieldErrors = errors as Record<
                        string,
                        string | undefined
                    >;

                    return (
                        <>
                            <InputError message={errors.returns} />
                            <ul className="space-y-3">
                                {items.map((item) => (
                                    <ReturnRow
                                        key={item.id}
                                        item={item}
                                        error={
                                            fieldErrors[
                                                `returns.${item.id}.good`
                                            ] ??
                                            fieldErrors[
                                                `returns.${item.id}.minor`
                                            ] ??
                                            fieldErrors[
                                                `returns.${item.id}.major`
                                            ]
                                        }
                                        noteError={
                                            fieldErrors[
                                                `returns.${item.id}.note`
                                            ]
                                        }
                                    />
                                ))}
                            </ul>
                            <label className="grid gap-1.5 text-sm font-medium sm:max-w-xs">
                                Tanggal kembali
                                <Input
                                    type="date"
                                    name="returned_on"
                                    defaultValue={today}
                                    min={loanedOn}
                                    max={today}
                                    required
                                />
                            </label>
                            <InputError message={errors.returned_on} />
                            <div className="flex justify-end gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => onOpenChange(false)}
                                >
                                    Batal
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    Simpan pengembalian
                                </Button>
                            </div>
                        </>
                    );
                }}
            </Form>
        </FormDialog>
    );
}

function ReturnRow({
    item,
    error,
    noteError,
}: {
    item: ReturnItem;
    error?: string;
    noteError?: string;
}) {
    const [unitCondition, setUnitCondition] = useState<
        'good' | 'minor' | 'major'
    >('good');
    const [counts, setCounts] = useState({
        good: String(item.quantity),
        minor: '0',
        major: '0',
    });
    const total =
        (Number.parseInt(counts.good, 10) || 0) +
        (Number.parseInt(counts.minor, 10) || 0) +
        (Number.parseInt(counts.major, 10) || 0);
    const name = (key: string) => `returns[${item.id}][${key}]`;

    return (
        <li className="space-y-3 rounded-lg border p-4">
            <div>
                <p className="font-mono text-xs text-muted-foreground">
                    {item.code}
                </p>
                <p className="font-medium break-words">
                    {item.name}
                    {item.tracking === 'KOLEKTIF' &&
                        ` · ${formatNumber(item.quantity)} buah`}
                </p>
            </div>
            {item.tracking === 'UNIT' ? (
                <div
                    role="radiogroup"
                    aria-label={`Kondisi ${item.code}`}
                    className="flex flex-wrap gap-2"
                >
                    {CONDITIONS.map(([key, label]) => (
                        <label
                            key={key}
                            className={cn(
                                'flex min-h-10 cursor-pointer items-center gap-2 rounded-md border px-3 text-sm',
                                unitCondition === key &&
                                    'border-primary bg-primary/5',
                            )}
                        >
                            <input
                                type="radio"
                                className="accent-primary"
                                checked={unitCondition === key}
                                onChange={() => setUnitCondition(key)}
                            />
                            {label}
                        </label>
                    ))}
                    {CONDITIONS.map(([key]) => (
                        <input
                            key={key}
                            type="hidden"
                            name={name(key)}
                            value={unitCondition === key ? '1' : '0'}
                        />
                    ))}
                </div>
            ) : (
                <div className="grid gap-3 sm:grid-cols-3">
                    {CONDITIONS.map(([key, label]) => (
                        <label
                            key={key}
                            className="grid gap-1 text-xs text-muted-foreground"
                        >
                            {label}
                            <Input
                                type="number"
                                inputMode="numeric"
                                min={0}
                                max={item.quantity}
                                name={name(key)}
                                value={counts[key]}
                                onChange={(event) =>
                                    setCounts((current) => ({
                                        ...current,
                                        [key]: event.target.value,
                                    }))
                                }
                            />
                        </label>
                    ))}
                    <p
                        className={cn(
                            'text-xs sm:col-span-3',
                            total === item.quantity
                                ? 'text-muted-foreground'
                                : 'text-destructive',
                        )}
                    >
                        Total {formatNumber(total)} dari{' '}
                        {formatNumber(item.quantity)} buah
                    </p>
                </div>
            )}
            <InputError message={error} />
            <Input
                name={name('note')}
                aria-label={`Catatan ${item.code}`}
                maxLength={300}
                placeholder="Catatan (opsional), mis. kaki kursi goyang"
            />
            <InputError message={noteError} />
        </li>
    );
}
