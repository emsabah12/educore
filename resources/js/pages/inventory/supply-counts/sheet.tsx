import { Form, Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Check,
    CircleAlert,
    LoaderCircle,
    Plus,
    Search,
} from 'lucide-react';
import { useState } from 'react';
import { formatNumber } from '@/components/inventory/format';
import type { SupplyCountRow } from '@/components/inventory/supply-count';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { postJson } from '@/lib/json';

type Item = {
    id: string;
    supply: string;
    unit: string;
    category: string;
    counted_qty: number | null;
    note: string | null;
    counted_by: string | null;
    added: boolean;
};

type SaveState = 'idle' | 'saving' | 'saved' | 'error';

type Props = {
    count: SupplyCountRow;
    items: Item[];
    addable: { value: string; label: string }[];
    noteMax: number;
};

/**
 * Lembar hitung stok (PRD-013 IV-11 §15.4, OD-IV-51): hanya jumlah fisik; saldo sistem tidak dikirim ke halaman ini.
 * Setiap isian tersimpan saat kolom ditinggalkan.
 */
export default function SupplyCountSheet({
    count,
    items: initial,
    addable,
    noteMax,
}: Props) {
    // Baris yang baru tersimpan menimpa data halaman; Tambah barang memuat ulang data halaman.
    const [saved, setSaved] = useState<Record<string, Item>>({});
    const items = initial.map((item) => saved[item.id] ?? item);
    const [state, setState] = useState<Record<string, SaveState>>({});
    const [messages, setMessages] = useState<Record<string, string>>({});
    const [query, setQuery] = useState('');
    const base = `/sarpras/hitung-stok/${count.id}`;
    const counted = items.filter((item) => item.counted_qty !== null).length;
    const shown = items.filter((item) =>
        item.supply.toLowerCase().includes(query.trim().toLowerCase()),
    );

    const save = async (item: Item, quantity: string, note: string) => {
        setState((current) => ({ ...current, [item.id]: 'saving' }));

        try {
            const data = await postJson<{ item: Item }>(
                `${base}/barang/${item.id}`,
                { counted_qty: quantity, note },
            );
            setSaved((current) => ({ ...current, [item.id]: data.item }));
            setState((current) => ({ ...current, [item.id]: 'saved' }));
        } catch (error) {
            setMessages((current) => ({
                ...current,
                [item.id]: (error as Error).message,
            }));
            setState((current) => ({ ...current, [item.id]: 'error' }));
        }
    };

    return (
        <>
            <Head title={`Hitung stok ${count.warehouse}`} />

            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-4">
                <Link
                    href={base}
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    {count.number}
                </Link>

                <section className="space-y-2 rounded-xl border p-4">
                    <h1 className="text-xl font-semibold break-words">
                        Hitung stok {count.warehouse}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {count.organization} · {formatNumber(counted)} dari{' '}
                        {formatNumber(items.length)} barang dihitung
                    </p>
                    <p className="text-sm text-muted-foreground">
                        Hitung barang di rak lalu isi jumlahnya. Kosongkan isian
                        bila belum dihitung.
                    </p>
                    <Button
                        type="button"
                        size="sm"
                        variant={count.done ? 'outline' : 'default'}
                        onClick={() =>
                            router.post(
                                `${base}/selesai`,
                                { done: !count.done },
                                { preserveScroll: true },
                            )
                        }
                    >
                        <Check />
                        {count.done
                            ? 'Buka lagi lembar'
                            : 'Tandai selesai dihitung'}
                    </Button>
                </section>

                <div className="relative">
                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input
                        type="search"
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        placeholder="Cari barang di lembar…"
                        aria-label="Cari barang di lembar"
                        className="pl-9"
                    />
                </div>

                {items.length === 0 && (
                    <p className="rounded-xl border p-4 text-sm text-muted-foreground">
                        Belum ada barang bersaldo di gudang ini. Tambahkan
                        barang yang ditemukan di bawah.
                    </p>
                )}

                <ul className="grid gap-3">
                    {shown.map((item) => (
                        <CountRow
                            key={item.id}
                            item={item}
                            noteMax={noteMax}
                            state={state[item.id] ?? 'idle'}
                            message={messages[item.id]}
                            onSave={save}
                        />
                    ))}
                </ul>

                <section className="space-y-2 rounded-xl border p-4">
                    <h2 className="text-sm font-semibold">
                        Barang ditemukan tapi tidak ada di lembar
                    </h2>
                    <Form
                        action={`${base}/tambah`}
                        method="post"
                        errorBag="supply-count-add"
                        options={{ preserveScroll: true }}
                        className="flex flex-wrap items-start gap-2"
                    >
                        {({ processing, errors }) => (
                            <>
                                {addable.length === 0 ? (
                                    <p className="min-w-0 flex-1 text-sm text-muted-foreground">
                                        Semua barang katalog aktif sudah ada di
                                        lembar.
                                    </p>
                                ) : (
                                    <select
                                        name="supply_id"
                                        aria-label="Barang dari katalog"
                                        className={`${selectClass} min-w-0 flex-1`}
                                    >
                                        {addable.map((option) => (
                                            <option
                                                key={option.value}
                                                value={option.value}
                                            >
                                                {option.label}
                                            </option>
                                        ))}
                                    </select>
                                )}
                                <Button
                                    type="submit"
                                    variant="outline"
                                    disabled={
                                        processing || addable.length === 0
                                    }
                                >
                                    <Plus />
                                    Tambah barang
                                </Button>
                                <InputError
                                    className="basis-full"
                                    message={errors.supply_id ?? errors.form}
                                />
                            </>
                        )}
                    </Form>
                </section>
            </div>
        </>
    );
}

function CountRow({
    item,
    noteMax,
    state,
    message,
    onSave,
}: {
    item: Item;
    noteMax: number;
    state: SaveState;
    message?: string;
    onSave: (item: Item, quantity: string, note: string) => void;
}) {
    const [quantity, setQuantity] = useState(
        item.counted_qty === null ? '' : String(item.counted_qty),
    );
    const [note, setNote] = useState(item.note ?? '');
    const dirty =
        quantity !==
            (item.counted_qty === null ? '' : String(item.counted_qty)) ||
        note !== (item.note ?? '');
    const commit = () => {
        if (dirty) {
            onSave(item, quantity, note);
        }
    };

    return (
        <li className="space-y-2 rounded-xl border p-3">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                    <p className="font-medium break-words">{item.supply}</p>
                    <p className="text-xs text-muted-foreground">
                        {item.category}
                        {item.counted_by && ` · dihitung ${item.counted_by}`}
                    </p>
                </div>
                <div className="flex items-center gap-1.5">
                    {item.added && (
                        <Badge variant="secondary">Ditambahkan</Badge>
                    )}
                    {state === 'saving' && (
                        <LoaderCircle
                            aria-label="Menyimpan"
                            className="size-4 animate-spin text-muted-foreground"
                        />
                    )}
                    {state === 'saved' && (
                        <Check
                            aria-label="Tersimpan"
                            className="size-4 text-emerald-600"
                        />
                    )}
                    {state === 'error' && (
                        <CircleAlert
                            aria-label="Gagal tersimpan"
                            className="size-4 text-destructive"
                        />
                    )}
                </div>
            </div>
            <div className="grid grid-cols-[minmax(0,10rem)_minmax(0,1fr)] gap-2">
                <label className="grid gap-1 text-xs font-medium">
                    Jumlah fisik ({item.unit})
                    <Input
                        type="number"
                        inputMode="numeric"
                        min={0}
                        max={1000000}
                        value={quantity}
                        placeholder="Belum"
                        onChange={(event) => setQuantity(event.target.value)}
                        onBlur={commit}
                    />
                </label>
                <label className="grid gap-1 text-xs font-medium">
                    Catatan
                    <Input
                        value={note}
                        maxLength={noteMax}
                        onChange={(event) => setNote(event.target.value)}
                        onBlur={commit}
                    />
                </label>
            </div>
            {state === 'error' && (
                <div className="flex flex-wrap items-center gap-2 text-xs text-destructive">
                    {message}
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => onSave(item, quantity, note)}
                    >
                        Coba lagi
                    </Button>
                </div>
            )}
        </li>
    );
}
