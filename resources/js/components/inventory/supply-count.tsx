import { Form, Link } from '@inertiajs/react';
import { ClipboardList, LoaderCircle, Plus } from 'lucide-react';
import { useState } from 'react';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { formatDate, formatNumber } from '@/components/inventory/format';
import { selectClass } from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

/** Sesi hitung stok barang habis pakai (PRD-013 IV-11 §15). */
export type SupplyCountRow = {
    id: string;
    number: string;
    organization_id: string;
    organization: string;
    warehouse_id: string;
    warehouse: string;
    status: 'BERJALAN' | 'DITUTUP' | 'DIBATALKAN';
    started_on: string;
    note: string | null;
    items: number;
    counted: number;
    done: boolean;
    closed_at: string | null;
    cancel_reason: string | null;
};

export type CountOwner = { value: string; label: string; ancestors: string[] };
export type WarehouseOption = { value: string; label: string; owner: string };

export const COUNT_STATUS: Record<
    SupplyCountRow['status'],
    { label: string; className: string }
> = {
    BERJALAN: { label: 'Berjalan', className: 'bg-primary text-white' },
    DITUTUP: { label: 'Ditutup', className: 'bg-emerald-600 text-white' },
    DIBATALKAN: { label: 'Dibatalkan', className: 'bg-muted text-foreground' },
};

export function CountStatusBadge({
    status,
}: {
    status: SupplyCountRow['status'];
}) {
    return (
        <Badge className={COUNT_STATUS[status].className}>
            {COUNT_STATUS[status].label}
        </Badge>
    );
}

/** Tab Hitung stok di halaman Stok habis pakai (§15.4). */
export function SupplyCountsTab({
    counts,
    owners,
    warehouses,
}: {
    counts: SupplyCountRow[];
    owners: CountOwner[];
    warehouses: WarehouseOption[];
}) {
    const [creating, setCreating] = useState(false);
    const [owner, setOwner] = useState(owners[0]?.value ?? '');
    const selected = owners.find((item) => item.value === owner);
    const choices = warehouses.filter(
        (item) =>
            selected !== undefined &&
            (item.owner === selected.value ||
                selected.ancestors.includes(item.owner)),
    );

    return (
        <section className="space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-sm text-muted-foreground">
                    Cocokkan stok dengan jumlah fisik di gudang. Penghitung
                    tidak melihat saldo sistem; selisih diterapkan saat sesi
                    ditutup.
                </p>
                {owners.length > 0 && (
                    <Button type="button" onClick={() => setCreating(true)}>
                        <Plus />
                        Buat sesi hitung stok
                    </Button>
                )}
            </div>

            {counts.length === 0 ? (
                <p className="rounded-xl border p-4 text-sm text-muted-foreground">
                    Belum ada sesi hitung stok.
                </p>
            ) : (
                <ul className="divide-y rounded-xl border">
                    {counts.map((count) => (
                        <li key={count.id}>
                            <Link
                                href={`/sarpras/hitung-stok/${count.id}`}
                                className="flex flex-wrap items-start justify-between gap-2 px-4 py-3 text-sm hover:bg-muted/50"
                            >
                                <div className="min-w-0">
                                    <p className="font-medium break-words">
                                        {count.warehouse}{' '}
                                        <span className="font-mono text-xs text-muted-foreground">
                                            {count.number}
                                        </span>
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {count.organization} ·{' '}
                                        {formatDate(count.started_on)} ·{' '}
                                        {formatNumber(count.counted)} dari{' '}
                                        {formatNumber(count.items)} barang
                                        dihitung
                                    </p>
                                </div>
                                <CountStatusBadge status={count.status} />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}

            <FormDialog
                open={creating}
                onOpenChange={setCreating}
                title="Buat sesi hitung stok"
                description="Satu sesi untuk satu gudang. Barang bersaldo di gudang itu otomatis masuk lembar; barang lain bisa ditambahkan saat menghitung."
            >
                <Form
                    action="/sarpras/hitung-stok"
                    method="post"
                    errorBag="supply-count"
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-1.5">
                                <Label htmlFor="count-owner">
                                    Lembaga pemilik stok
                                </Label>
                                <select
                                    id="count-owner"
                                    name="organization_id"
                                    className={selectClass}
                                    value={owner}
                                    onChange={(event) =>
                                        setOwner(event.target.value)
                                    }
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
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="count-warehouse">Gudang</Label>
                                {choices.length === 0 ? (
                                    <p className="rounded-md bg-muted p-3 text-sm text-muted-foreground">
                                        Belum ada gudang untuk lembaga ini.
                                    </p>
                                ) : (
                                    <select
                                        id="count-warehouse"
                                        name="warehouse_id"
                                        className={selectClass}
                                    >
                                        {choices.map((item) => (
                                            <option
                                                key={item.value}
                                                value={item.value}
                                            >
                                                {item.label}
                                            </option>
                                        ))}
                                    </select>
                                )}
                                <InputError message={errors.warehouse_id} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="count-note">
                                    Catatan (opsional)
                                </Label>
                                <input
                                    id="count-note"
                                    name="note"
                                    maxLength={200}
                                    className="h-10 rounded-md border border-input bg-transparent px-3 text-base md:text-sm"
                                    placeholder="Mis. Opname akhir semester"
                                />
                                <InputError
                                    message={errors.note ?? errors.form}
                                />
                            </div>
                            <Button
                                type="submit"
                                disabled={processing || choices.length === 0}
                            >
                                {processing ? (
                                    <LoaderCircle className="animate-spin" />
                                ) : (
                                    <ClipboardList />
                                )}
                                Buat & mulai hitung
                            </Button>
                        </>
                    )}
                </Form>
            </FormDialog>
        </section>
    );
}
