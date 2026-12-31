import { router } from '@inertiajs/react';
import { ClipboardCheck } from 'lucide-react';
import { useState } from 'react';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { formatRupiah } from '@/components/partner/settlement-parts';
import type { SettlementItem } from '@/components/partner/settlement-parts';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const sum = (items: SettlementItem[]) =>
    items.reduce((total, item) => total + item.net, 0);

/** Pemeriksaan kasir per santri (PRD-015 §7.2 butir 2, MT-5): centang yang benar, beri alasan untuk sisanya. */
export function WithdrawalCheck({
    action,
    items,
    reasonMax,
}: {
    action: string;
    items: SettlementItem[];
    reasonMax: number;
}) {
    const [accepted, setAccepted] = useState<ReadonlySet<string>>(new Set());
    const [reasons, setReasons] = useState<Record<string, string>>({});
    const [search, setSearch] = useState('');
    const [open, setOpen] = useState(false);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string>();
    const needle = search.trim().toLowerCase();
    const visible = items.filter((item) =>
        item.description.toLowerCase().includes(needle),
    );
    const passed = items.filter((item) => accepted.has(item.id));
    const rejected = items.filter((item) => !accepted.has(item.id));
    const allVisible =
        visible.length > 0 && visible.every((item) => accepted.has(item.id));

    const mark = (ids: string[], checked: boolean) =>
        setAccepted((current) => {
            const next = new Set(current);
            ids.forEach((id) => (checked ? next.add(id) : next.delete(id)));

            return next;
        });

    const submit = () =>
        router.post(
            action,
            {
                accepted: passed.map((item) => item.id),
                reasons: Object.fromEntries(
                    rejected.map((item) => [item.id, reasons[item.id] ?? '']),
                ),
            },
            {
                errorBag: 'check',
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setError(undefined);
                },
                onError: (errors) => setError(errors.form),
                onSuccess: () => setOpen(false),
                onFinish: () => setProcessing(false),
            },
        );

    return (
        <section aria-labelledby="check-title" className="space-y-3">
            <div>
                <h2 id="check-title" className="font-medium">
                    Periksa per santri
                </h2>
                <p className="text-sm text-muted-foreground">
                    Centang hak yang benar. Yang tidak dicentang kembali ke
                    saldo mitra dengan alasan.
                </p>
            </div>

            <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div className="grid gap-1.5 sm:w-72">
                    <Label htmlFor="check-search">Cari santri</Label>
                    <Input
                        id="check-search"
                        type="search"
                        value={search}
                        placeholder="Nama atau bulan"
                        onChange={(event) => setSearch(event.target.value)}
                    />
                </div>
                <Button
                    type="button"
                    variant="outline"
                    disabled={visible.length === 0}
                    onClick={() =>
                        mark(
                            visible.map((item) => item.id),
                            !allVisible,
                        )
                    }
                >
                    {`${allVisible ? 'Hapus centang' : 'Centang'} ${needle ? `${visible.length} hasil` : 'semua'}`}
                </Button>
            </div>

            {visible.length === 0 ? (
                <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                    Tidak ada yang cocok dengan pencarian.
                </p>
            ) : (
                <ul className="divide-y rounded-xl border">
                    {visible.map((item) => (
                        <li key={item.id}>
                            <label
                                htmlFor={`check-${item.id}`}
                                className="flex cursor-pointer items-start gap-3 p-4 text-sm"
                            >
                                <Checkbox
                                    id={`check-${item.id}`}
                                    checked={accepted.has(item.id)}
                                    onCheckedChange={(checked) =>
                                        mark([item.id], checked === true)
                                    }
                                    className="mt-0.5"
                                />
                                <span className="min-w-0 flex-1 break-words">
                                    {item.description}
                                    <span className="block text-xs text-muted-foreground">
                                        {`${item.kind_label} · ${formatRupiah(item.gross)} − fee ${formatRupiah(item.fee)}`}
                                    </span>
                                </span>
                                <span className="font-medium whitespace-nowrap tabular-nums">
                                    {formatRupiah(item.net)}
                                </span>
                            </label>
                        </li>
                    ))}
                </ul>
            )}

            <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4">
                <div aria-live="polite">
                    <p className="text-sm text-muted-foreground">
                        {`${passed.length} dari ${items.length} hak dicentang`}
                    </p>
                    <p className="text-xl font-semibold tabular-nums">
                        {formatRupiah(sum(passed))}
                    </p>
                </div>
                <Button type="button" onClick={() => setOpen(true)}>
                    <ClipboardCheck />
                    Selesai memeriksa
                </Button>
            </div>

            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title="Selesaikan pemeriksaan"
                description={
                    passed.length === 0
                        ? 'Tidak ada yang dicentang. Penarikan ini akan dibatalkan dan semua haknya kembali ke saldo mitra.'
                        : `${passed.length} hak sebesar ${formatRupiah(sum(passed))} diajukan untuk disetujui Bendahara atau Admin Keuangan.`
                }
                wide
            >
                <form
                    className="space-y-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        submit();
                    }}
                >
                    {rejected.length > 0 && (
                        <fieldset className="space-y-3">
                            <legend className="text-sm font-medium">
                                {`${rejected.length} hak dikembalikan ke saldo. Alasannya dibaca mitra.`}
                            </legend>
                            {rejected.map((item, index) => (
                                <div key={item.id} className="grid gap-1.5">
                                    <Label
                                        htmlFor={`reason-${item.id}`}
                                        className="leading-snug break-words"
                                    >
                                        {item.description}
                                    </Label>
                                    <Input
                                        id={`reason-${item.id}`}
                                        value={reasons[item.id] ?? ''}
                                        minLength={5}
                                        maxLength={reasonMax}
                                        placeholder="mis. Santri pindah laundry bulan ini"
                                        required
                                        onChange={(event) => {
                                            const { value } = event.target;
                                            setReasons((current) => ({
                                                ...current,
                                                [item.id]: value,
                                            }));
                                        }}
                                    />
                                    {index === 0 && rejected.length > 1 && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            className="w-fit"
                                            disabled={!reasons[item.id]?.trim()}
                                            onClick={() =>
                                                setReasons(
                                                    Object.fromEntries(
                                                        rejected.map((row) => [
                                                            row.id,
                                                            reasons[item.id],
                                                        ]),
                                                    ),
                                                )
                                            }
                                        >
                                            Pakai alasan ini untuk semua
                                        </Button>
                                    )}
                                </div>
                            ))}
                        </fieldset>
                    )}
                    <InputError message={error} />
                    <Button
                        type="submit"
                        variant={
                            passed.length === 0 ? 'destructive' : 'default'
                        }
                        disabled={processing}
                    >
                        {processing
                            ? 'Menyimpan…'
                            : passed.length === 0
                              ? 'Kembalikan semua'
                              : 'Ajukan persetujuan'}
                    </Button>
                </form>
            </FormDialog>
        </section>
    );
}
