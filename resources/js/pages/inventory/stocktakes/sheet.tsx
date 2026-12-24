import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Check,
    CheckCircle2,
    LoaderCircle,
    QrCode,
    Search,
    TriangleAlert,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { AssetCode } from '@/components/inventory/asset';
import type { Option } from '@/components/inventory/asset';
import { QrScanner } from '@/components/inventory/qr-scanner';
import type { ScanOutcome } from '@/components/inventory/qr-scanner';
import type { SheetItem } from '@/components/inventory/stocktake';
import {
    countText,
    Progress,
    StocktakeBadge,
} from '@/components/inventory/stocktake';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { postJson } from '@/lib/json';
import { cn } from '@/lib/utils';

type Props = {
    stocktake: {
        id: string;
        number: string;
        title: string;
        status: string;
        status_label: string;
    };
    room: { id: string; name: string; done: boolean };
    canFill: boolean;
    conditions: Option[];
    items: SheetItem[];
    found: SheetItem[];
    excluded: { code: string; name: string; status_label: string }[];
};

type SaveState = { saving?: boolean; error?: string; saved?: boolean };

type Input = {
    result: 'ADA' | 'TIDAK_ADA' | 'BELUM';
    condition?: string;
    qty_good?: number;
    qty_minor?: number;
    qty_major?: number;
    note?: string;
};

function unitCondition(count: SheetItem['expected']): string {
    return count.major > 0
        ? 'RUSAK_BERAT'
        : count.minor > 0
          ? 'RUSAK_RINGAN'
          : 'BAIK';
}

/**
 * Lembar opname satu ruangan (PRD-013 §12.2 butir 3–4, §12.4, IV-8a), dirancang untuk HP. Setiap tindakan langsung
 * tersimpan (perlu sinyal); tanda per barang menunjukkan tersimpan/gagal. Barang dari ruangan lain dicari lalu
 * ditandai "Ditemukan di sini", atau dipindai QR labelnya (IV-8b).
 */
export default function StocktakeSheet({
    stocktake,
    room,
    canFill,
    conditions,
    items: initialItems,
    found: initialFound,
    excluded,
}: Props) {
    const [items, setItems] = useState(initialItems);
    const [found, setFound] = useState(initialFound);
    const [status, setStatus] = useState<Record<string, SaveState>>({});
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<SheetItem[] | null>(null);
    const [searching, setSearching] = useState(false);
    const [scanning, setScanning] = useState(false);
    const base = `/sarpras/opname/${stocktake.id}`;

    useEffect(() => setItems(initialItems), [initialItems]);
    useEffect(() => setFound(initialFound), [initialFound]);

    const checked = items.filter((item) => item.result !== 'BELUM').length;

    // Satu baris yang baru disimpan dimasukkan ke daftar ruangan ini, "Ditemukan dari ruangan lain", dan hasil cari.
    const applyItem = (next: SheetItem) => {
        setItems((current) =>
            current.map((row) => (row.id === next.id ? next : row)),
        );
        setFound((current) => {
            const rest = current.filter((row) => row.id !== next.id);

            return next.found_room_id === room.id ? [...rest, next] : rest;
        });
        setResults((current) =>
            current
                ? current.map((row) => (row.id === next.id ? next : row))
                : current,
        );
        setStatus((current) => ({ ...current, [next.id]: { saved: true } }));
    };

    const save = async (item: SheetItem, input: Input) => {
        setStatus((current) => ({ ...current, [item.id]: { saving: true } }));

        try {
            const data = await postJson<{ item: SheetItem }>(
                `${base}/ruang/${room.id}/barang/${item.id}`,
                input,
            );
            applyItem(data.item);
        } catch (error) {
            setStatus((current) => ({
                ...current,
                [item.id]: { error: (error as Error).message },
            }));
        }
    };

    const scan = async (text: string): Promise<ScanOutcome> => {
        try {
            const data = await postJson<{ item: SheetItem; message: string }>(
                `${base}/ruang/${room.id}/pindai`,
                { kode: text },
            );
            applyItem(data.item);

            return {
                ok: true,
                message: `${data.item.code} · ${data.item.name}: ${data.message}`,
            };
        } catch (error) {
            return { ok: false, message: (error as Error).message };
        }
    };

    const search = async (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (query.trim().length < 2) {
            setResults([]);

            return;
        }

        setSearching(true);

        try {
            const response = await fetch(
                `${base}/cari?q=${encodeURIComponent(query.trim())}`,
                { headers: { Accept: 'application/json' } },
            );
            const data = (await response.json()) as { items: SheetItem[] };
            setResults(data.items);
        } catch {
            setResults([]);
        } finally {
            setSearching(false);
        }
    };

    return (
        <>
            <Head title={`Lembar ${room.name}`} />

            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-4">
                <Link
                    href={base}
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    {stocktake.number} · semua ruangan
                </Link>

                <section className="space-y-3 rounded-xl border p-4">
                    <div className="flex flex-wrap items-start justify-between gap-2">
                        <div className="min-w-0">
                            <p className="text-sm break-words text-muted-foreground">
                                {stocktake.title}
                            </p>
                            <h1 className="text-xl font-semibold break-words">
                                {room.name}
                            </h1>
                        </div>
                        <StocktakeBadge
                            status={room.done ? 'DITUTUP' : stocktake.status}
                            label={
                                room.done
                                    ? 'Selesai dihitung'
                                    : stocktake.status_label
                            }
                        />
                    </div>
                    <Progress done={checked} total={items.length} />
                    {!canFill && (
                        <p className="text-sm text-muted-foreground">
                            Hanya lihat: lembar ini diisi petugas sarpras atau
                            PIC ruangan selama sesi berjalan.
                        </p>
                    )}
                </section>

                {canFill && (
                    <section className="space-y-3 rounded-xl border p-4">
                        <Button
                            type="button"
                            size="lg"
                            className="h-12 w-full text-base"
                            onClick={() => setScanning(true)}
                        >
                            <QrCode className="size-5" />
                            Pindai QR
                        </Button>
                        <h2 className="text-base font-semibold">
                            Atau cari barang
                        </h2>
                        <form
                            onSubmit={search}
                            role="search"
                            className="flex gap-2"
                        >
                            <div className="relative flex-1">
                                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    type="search"
                                    value={query}
                                    onChange={(event) =>
                                        setQuery(event.target.value)
                                    }
                                    placeholder="Kode atau nama, termasuk dari ruangan lain"
                                    aria-label="Cari barang sesi"
                                    className="pl-9"
                                    maxLength={100}
                                />
                            </div>
                            <Button
                                type="submit"
                                variant="outline"
                                disabled={searching}
                            >
                                Cari
                            </Button>
                        </form>
                        {results !== null && (
                            <ul className="divide-y rounded-lg border">
                                {results.length === 0 && (
                                    <li className="p-3 text-sm text-muted-foreground">
                                        Tidak ada barang sesi ini yang cocok.
                                    </li>
                                )}
                                {results.map((item) => {
                                    const here = item.room_id === room.id;
                                    const marked =
                                        item.result === 'ADA' ||
                                        (item.result === 'DI_RUANG_LAIN' &&
                                            item.found_room_id === room.id);

                                    return (
                                        <li
                                            key={item.id}
                                            className="flex items-center justify-between gap-3 p-3 text-sm"
                                        >
                                            <div className="min-w-0">
                                                <p className="font-medium break-words">
                                                    {item.name}
                                                </p>
                                                <p className="text-xs break-words text-muted-foreground">
                                                    {item.code} · tercatat di{' '}
                                                    {item.room}
                                                </p>
                                            </div>
                                            {marked ? (
                                                <span className="flex shrink-0 items-center gap-1 text-xs text-emerald-700 dark:text-emerald-300">
                                                    <Check className="size-4" />
                                                    {here
                                                        ? 'Ada'
                                                        : 'Ditemukan di sini'}
                                                </span>
                                            ) : (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant={
                                                        here
                                                            ? 'default'
                                                            : 'outline'
                                                    }
                                                    disabled={
                                                        status[item.id]?.saving
                                                    }
                                                    onClick={() =>
                                                        void save(item, {
                                                            result: 'ADA',
                                                            ...(item.tracking ===
                                                            'KOLEKTIF'
                                                                ? {
                                                                      qty_good:
                                                                          item
                                                                              .expected
                                                                              .good,
                                                                      qty_minor:
                                                                          item
                                                                              .expected
                                                                              .minor,
                                                                      qty_major:
                                                                          item
                                                                              .expected
                                                                              .major,
                                                                  }
                                                                : {}),
                                                        })
                                                    }
                                                >
                                                    {here
                                                        ? 'Ada'
                                                        : 'Ditemukan di sini'}
                                                </Button>
                                            )}
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </section>
                )}

                <section className="rounded-xl border">
                    <h2 className="border-b px-4 py-3 text-base font-semibold">
                        Barang ruangan ini ({items.length})
                    </h2>
                    {items.length === 0 ? (
                        <p className="p-4 text-sm text-muted-foreground">
                            Tidak ada barang tercatat di ruangan ini.
                        </p>
                    ) : (
                        <ul className="divide-y">
                            {items.map((item) => (
                                <ItemRow
                                    key={item.id}
                                    item={item}
                                    roomId={room.id}
                                    canFill={canFill}
                                    conditions={conditions}
                                    state={status[item.id]}
                                    onSave={(input) => void save(item, input)}
                                />
                            ))}
                        </ul>
                    )}
                </section>

                {found.length > 0 && (
                    <section className="rounded-xl border">
                        <h2 className="border-b px-4 py-3 text-base font-semibold">
                            Ditemukan dari ruangan lain ({found.length})
                        </h2>
                        <ul className="divide-y">
                            {found.map((item) => (
                                <ItemRow
                                    key={item.id}
                                    item={item}
                                    roomId={room.id}
                                    canFill={canFill}
                                    conditions={conditions}
                                    state={status[item.id]}
                                    onSave={(input) => void save(item, input)}
                                />
                            ))}
                        </ul>
                    </section>
                )}

                {excluded.length > 0 && (
                    <section className="space-y-2 rounded-xl border p-4">
                        <h2 className="text-base font-semibold">
                            Tidak dihitung ({excluded.length})
                        </h2>
                        <ul className="space-y-1 text-sm text-muted-foreground">
                            {excluded.map((item) => (
                                <li key={item.code} className="break-words">
                                    {item.code} · {item.name} —{' '}
                                    {item.status_label}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {canFill && (
                    <QrScanner
                        open={scanning}
                        onOpenChange={setScanning}
                        title={`Pindai di ${room.name}`}
                        onCode={scan}
                    />
                )}

                {canFill && (
                    <section className="sticky bottom-[var(--bottom-nav-height,0px)] z-20 flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-background p-4 shadow-sm">
                        <p className="text-sm text-muted-foreground">
                            {checked} dari {items.length} dicek · tersimpan
                            otomatis
                        </p>
                        <Button
                            type="button"
                            variant={room.done ? 'outline' : 'default'}
                            onClick={() =>
                                router.post(
                                    `${base}/ruang/${room.id}/selesai`,
                                    { done: room.done ? '0' : '1' },
                                    { preserveScroll: true },
                                )
                            }
                        >
                            {room.done ? (
                                'Buka lagi'
                            ) : (
                                <>
                                    <CheckCircle2 />
                                    Selesai dihitung
                                </>
                            )}
                        </Button>
                    </section>
                )}
            </div>
        </>
    );
}

function ItemRow({
    item,
    roomId,
    canFill,
    conditions,
    state,
    onSave,
}: {
    item: SheetItem;
    roomId: string;
    canFill: boolean;
    conditions: Option[];
    state: SaveState | undefined;
    onSave: (input: Input) => void;
}) {
    const own = item.room_id === roomId;
    const collective = item.tracking === 'KOLEKTIF';
    const present = item.result === 'ADA' || item.result === 'DI_RUANG_LAIN';
    const counted = item.counted ?? item.expected;
    const [qty, setQty] = useState(counted);
    const [note, setNote] = useState(item.note ?? '');
    const noteRef = useRef(item.note ?? '');

    useEffect(
        () => setQty(item.counted ?? item.expected),
        [item.counted, item.expected],
    );

    const currentCondition = unitCondition(counted);

    return (
        <li className="space-y-3 p-4">
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="font-mono text-xs text-muted-foreground">
                        <AssetCode code={item.code} />
                    </p>
                    <p className="font-medium break-words">{item.name}</p>
                    <p className="text-xs break-words text-muted-foreground">
                        Tercatat {countText(item.expected)}
                        {!own && ` · dari ${item.room}`}
                    </p>
                </div>
                <div className="flex shrink-0 flex-col items-end gap-1">
                    <StocktakeBadge
                        status={item.result}
                        label={item.result_label}
                    />
                    <SaveMark state={state} />
                </div>
            </div>

            {state?.error && (
                <p className="flex items-start gap-1.5 text-sm text-destructive">
                    <TriangleAlert className="mt-0.5 size-4 shrink-0" />
                    {state.error}
                </p>
            )}

            {canFill && (
                <div className="space-y-2">
                    {collective ? (
                        <div className="grid grid-cols-3 gap-2">
                            {(
                                [
                                    ['good', 'Baik'],
                                    ['minor', 'Rusak ringan'],
                                    ['major', 'Rusak berat'],
                                ] as const
                            ).map(([key, label]) => (
                                <label
                                    key={key}
                                    className="grid min-w-0 gap-1 text-xs text-muted-foreground"
                                >
                                    {label}
                                    <Input
                                        type="number"
                                        inputMode="numeric"
                                        min={0}
                                        value={qty[key]}
                                        onChange={(event) =>
                                            setQty((current) => ({
                                                ...current,
                                                [key]: Math.max(
                                                    0,
                                                    Number(
                                                        event.target.value,
                                                    ) || 0,
                                                ),
                                            }))
                                        }
                                    />
                                </label>
                            ))}
                        </div>
                    ) : (
                        present && (
                            <div
                                role="radiogroup"
                                aria-label={`Kondisi ${item.code}`}
                                className="grid grid-cols-3 gap-1.5"
                            >
                                {conditions.map((option) => (
                                    <button
                                        key={option.value}
                                        type="button"
                                        role="radio"
                                        aria-checked={
                                            currentCondition === option.value
                                        }
                                        onClick={() =>
                                            onSave({
                                                result: 'ADA',
                                                condition: option.value,
                                                note: noteRef.current,
                                            })
                                        }
                                        className={cn(
                                            'min-h-10 rounded-md border px-2 text-xs font-medium',
                                            currentCondition === option.value &&
                                                'border-primary bg-primary/10 text-primary',
                                        )}
                                    >
                                        {option.label}
                                    </button>
                                ))}
                            </div>
                        )
                    )}

                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            size="sm"
                            variant={present ? 'default' : 'outline'}
                            disabled={state?.saving}
                            onClick={() =>
                                onSave(
                                    collective
                                        ? {
                                              result: 'ADA',
                                              qty_good: qty.good,
                                              qty_minor: qty.minor,
                                              qty_major: qty.major,
                                              note: noteRef.current,
                                          }
                                        : {
                                              result: 'ADA',
                                              condition: currentCondition,
                                              note: noteRef.current,
                                          },
                                )
                            }
                        >
                            <Check />
                            {collective
                                ? present
                                    ? 'Simpan jumlah'
                                    : 'Ada, simpan jumlah'
                                : own
                                  ? 'Ada'
                                  : 'Ditemukan di sini'}
                        </Button>
                        {own && (
                            <Button
                                type="button"
                                size="sm"
                                variant={
                                    item.result === 'TIDAK_ADA'
                                        ? 'destructive'
                                        : 'outline'
                                }
                                disabled={state?.saving}
                                onClick={() =>
                                    onSave({
                                        result: 'TIDAK_ADA',
                                        note: noteRef.current,
                                    })
                                }
                            >
                                <X />
                                Tidak ada
                            </Button>
                        )}
                        {item.result !== 'BELUM' && (
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                disabled={state?.saving}
                                onClick={() => onSave({ result: 'BELUM' })}
                            >
                                Kosongkan
                            </Button>
                        )}
                    </div>

                    {item.result !== 'BELUM' && (
                        <Input
                            value={note}
                            maxLength={200}
                            placeholder="Catatan (opsional), tersimpan saat keluar dari kolom"
                            aria-label={`Catatan ${item.code}`}
                            onChange={(event) => {
                                setNote(event.target.value);
                                noteRef.current = event.target.value;
                            }}
                            onBlur={() => {
                                if ((item.note ?? '') === note) {
                                    return;
                                }

                                onSave(
                                    item.result === 'TIDAK_ADA'
                                        ? { result: 'TIDAK_ADA', note }
                                        : collective
                                          ? {
                                                result: 'ADA',
                                                qty_good: counted.good,
                                                qty_minor: counted.minor,
                                                qty_major: counted.major,
                                                note,
                                            }
                                          : {
                                                result: 'ADA',
                                                condition: currentCondition,
                                                note,
                                            },
                                );
                            }}
                        />
                    )}
                </div>
            )}

            {!canFill && item.note && (
                <p className="text-sm break-words text-muted-foreground">
                    Catatan: {item.note}
                </p>
            )}
        </li>
    );
}

function SaveMark({ state }: { state: SaveState | undefined }) {
    if (state?.saving) {
        return (
            <span className="flex items-center gap-1 text-xs text-muted-foreground">
                <LoaderCircle className="size-3.5 animate-spin" />
                Menyimpan
            </span>
        );
    }

    if (state?.saved) {
        return (
            <span className="flex items-center gap-1 text-xs text-emerald-700 dark:text-emerald-300">
                <Check className="size-3.5" />
                Tersimpan
            </span>
        );
    }

    return null;
}
