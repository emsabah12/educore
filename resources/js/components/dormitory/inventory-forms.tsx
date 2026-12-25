import { Form, Link } from '@inertiajs/react';
import { ClipboardCheck, ExternalLink, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/*
 * Inventaris aset kamar (PRD-010 DM-12): tab Inventaris di halaman kamar (daftar barang, tambah/ubah/hapus,
 * pemeriksaan terakhir, riwayat). Jumlah dicatat per kondisi: Baik, Rusak ringan, Rusak berat, Hilang.
 */

export type ConditionKey = 'good' | 'minor' | 'major' | 'lost';

export type Counts = Record<ConditionKey, number>;

export type InventoryItem = Counts & {
    id: string;
    name: string;
    code: string | null;
    total: number;
    note: string | null;
};

export type LastCheck = {
    checked_on: string;
    by: string | null;
    problem_units: number;
    note: string | null;
};

export type InventoryHistory = {
    id: string;
    at: string;
    kind: 'TAMBAH' | 'UBAH' | 'CEK' | 'HAPUS' | 'PINDAH';
    item: string;
    before: Counts | null;
    after: Counts | null;
    by: string | null;
};

export type InventoryOptions = {
    conditions: { value: ConditionKey; label: string }[];
    nameMax: number;
    codeMax: number;
    noteMax: number;
    qtyMax: number;
};

export type RoomInventory = {
    items: InventoryItem[];
    lastCheck: LastCheck | null;
    history: InventoryHistory[];
    options: InventoryOptions;
    /** PRD-013 IV-10: asrama sudah disatukan ke Sarpras → DM-12 baca saja. */
    unified: boolean;
};

/** Halaman barang kamar asrama di Sarpras (PRD-013 IV-10). */
export const sarprasRoomUrl = (roomId: string): string =>
    `/sarpras/kamar-asrama/${roomId}`;

export const CONDITION_LABEL: Record<ConditionKey, string> = {
    good: 'Baik',
    minor: 'Rusak ringan',
    major: 'Rusak berat',
    lost: 'Hilang',
};

const KIND_LABEL: Record<InventoryHistory['kind'], string> = {
    TAMBAH: 'Ditambahkan',
    UBAH: 'Diubah',
    CEK: 'Dicek',
    HAPUS: 'Dihapus dari daftar',
    PINDAH: 'Dipindah ke Sarpras',
};

const dateFormat = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});
const stampFormat = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
});

/** "2026-12-04" → "4 Des 2026" (tanggal tanpa zona waktu). */
export const inventoryDate = (value: string): string => {
    const [year, month, day] = value.split('-').map(Number);

    return dateFormat.format(new Date(year, month - 1, day));
};

/** "8 baik · 2 rusak ringan" (kondisi bernilai 0 tidak ditulis). */
export function countsText(counts: Counts): string {
    return (Object.keys(CONDITION_LABEL) as ConditionKey[])
        .filter((key) => counts[key] > 0)
        .map((key) => `${counts[key]} ${CONDITION_LABEL[key].toLowerCase()}`)
        .join(' · ');
}

export function problemUnits(counts: Counts): number {
    return counts.minor + counts.major + counts.lost;
}

export function LastCheckLine({ check }: { check: LastCheck | null }) {
    return (
        <p className="text-sm text-muted-foreground">
            {check === null
                ? 'Belum pernah dicek.'
                : `Terakhir dicek ${inventoryDate(check.checked_on)}${check.by ? ` oleh ${check.by}` : ''}${check.problem_units > 0 ? ` · ${check.problem_units} unit rusak/hilang` : ' · semua baik'}.`}
        </p>
    );
}

export function InventoryTab({
    roomId,
    inventory,
    canManage: canManageRoom,
}: {
    roomId: string;
    inventory: RoomInventory | null;
    canManage: boolean;
}) {
    const [editing, setEditing] = useState<InventoryItem | 'new' | null>(null);

    if (inventory === null) {
        return (
            <p className="text-sm text-muted-foreground">Memuat inventaris…</p>
        );
    }

    const { items, lastCheck, history, options, unified } = inventory;

    const canManage = canManageRoom && !unified;

    return (
        <div className="space-y-4">
            {unified && (
                <section className="space-y-2 rounded-xl border border-primary/30 bg-primary/5 p-4 text-sm">
                    <h2 className="font-semibold">
                        Barang kamar ini dikelola di Sarpras
                    </h2>
                    <p className="text-muted-foreground">
                        Inventaris asrama ini sudah disatukan ke Sarpras. Daftar
                        barang, kondisi, dan pemeriksaan kamar dibuka di sana.
                        Riwayat inventaris lama tetap bisa dilihat di bawah.
                    </p>
                    <Button asChild size="sm" className="w-fit">
                        <Link href={sarprasRoomUrl(roomId)}>
                            <ExternalLink />
                            Lihat barang kamar di Sarpras
                        </Link>
                    </Button>
                </section>
            )}
            {!unified && (
                <section className="space-y-3 rounded-xl border p-4 text-sm">
                    <div className="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <h2 className="font-semibold">Inventaris kamar</h2>
                            <LastCheckLine check={lastCheck} />
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {canManage && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() => setEditing('new')}
                                >
                                    <Plus />
                                    Tambah barang
                                </Button>
                            )}
                            {canManage && items.length > 0 && (
                                <Button asChild size="sm">
                                    <Link
                                        href={`/asrama/kamar/${roomId}/cek-inventaris`}
                                    >
                                        <ClipboardCheck />
                                        Cek inventaris
                                    </Link>
                                </Button>
                            )}
                        </div>
                    </div>

                    {items.length === 0 ? (
                        <p className="text-muted-foreground">
                            Belum ada barang inventaris di kamar ini.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border">
                            {items.map((item) => (
                                <li
                                    key={item.id}
                                    className="flex items-start justify-between gap-2 px-3 py-2"
                                >
                                    <div className="min-w-0 flex-1 space-y-0.5">
                                        <p className="flex flex-wrap items-center gap-1.5">
                                            <span className="font-medium">
                                                {item.name}
                                            </span>
                                            <Badge variant="secondary">
                                                {item.total} unit
                                            </Badge>
                                            {problemUnits(item) > 0 && (
                                                <Badge className="bg-destructive text-white">
                                                    {problemUnits(item)}{' '}
                                                    rusak/hilang
                                                </Badge>
                                            )}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {countsText(item)}
                                            {item.code && ` · No. ${item.code}`}
                                        </p>
                                        {item.note && (
                                            <p className="text-xs text-muted-foreground">
                                                {item.note}
                                            </p>
                                        )}
                                    </div>
                                    {canManage && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            className="shrink-0"
                                            aria-label={`Ubah ${item.name}`}
                                            onClick={() => setEditing(item)}
                                        >
                                            <Pencil />
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            )}

            {history.length > 0 && (
                <section className="space-y-2 rounded-xl border p-4 text-sm">
                    <h2 className="font-semibold">Riwayat inventaris</h2>
                    <ul className="divide-y">
                        {history.map((row) => (
                            <li key={row.id} className="py-2">
                                <p>
                                    <span className="font-medium">
                                        {row.item}
                                    </span>{' '}
                                    · {KIND_LABEL[row.kind]}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {stampFormat.format(new Date(row.at))}
                                    {row.by && ` · ${row.by}`}
                                    {row.before &&
                                        row.after &&
                                        ` · ${countsText(row.before)} → ${countsText(row.after)}`}
                                    {!row.before &&
                                        row.after &&
                                        ` · ${countsText(row.after)}`}
                                </p>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {editing && (
                <ItemDialog
                    roomId={roomId}
                    item={editing === 'new' ? null : editing}
                    options={options}
                    onClose={() => setEditing(null)}
                />
            )}
        </div>
    );
}

function ItemDialog({
    roomId,
    item,
    options,
    onClose,
}: {
    roomId: string;
    item: InventoryItem | null;
    options: InventoryOptions;
    onClose: () => void;
}) {
    const base = `/asrama/kamar/${roomId}/inventaris`;

    return (
        <FormDialog
            open
            onOpenChange={(open) => !open && onClose()}
            title={item ? `Ubah ${item.name}` : 'Tambah barang inventaris'}
            description={
                item
                    ? 'Atur jumlah per kondisi. Total boleh berubah (unit baru atau dikurangi).'
                    : 'Semua unit baru tercatat berkondisi baik.'
            }
        >
            <Form
                action={item ? `${base}/${item.id}` : base}
                method={item ? 'patch' : 'post'}
                errorBag="inventory-item"
                onSuccess={onClose}
                className="space-y-4"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-3 sm:grid-cols-[1fr_10rem]">
                            <div className="grid gap-2">
                                <Label htmlFor="inv-name">Nama barang</Label>
                                <Input
                                    id="inv-name"
                                    name="name"
                                    maxLength={options.nameMax}
                                    defaultValue={item?.name ?? ''}
                                    placeholder="mis. Lemari 2 pintu"
                                    required
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="inv-code">
                                    No. inventaris (opsional)
                                </Label>
                                <Input
                                    id="inv-code"
                                    name="code"
                                    maxLength={options.codeMax}
                                    defaultValue={item?.code ?? ''}
                                />
                                <InputError message={errors.code} />
                            </div>
                        </div>
                        {item ? (
                            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                {options.conditions.map((condition) => (
                                    <div
                                        key={condition.value}
                                        className="grid gap-2"
                                    >
                                        <Label
                                            htmlFor={`inv-${condition.value}`}
                                        >
                                            {condition.label}
                                        </Label>
                                        <Input
                                            id={`inv-${condition.value}`}
                                            name={condition.value}
                                            type="number"
                                            inputMode="numeric"
                                            min={0}
                                            max={options.qtyMax}
                                            defaultValue={item[condition.value]}
                                        />
                                        <InputError
                                            message={errors[condition.value]}
                                        />
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <div className="grid gap-2 sm:max-w-32">
                                <Label htmlFor="inv-qty">Jumlah</Label>
                                <Input
                                    id="inv-qty"
                                    name="quantity"
                                    type="number"
                                    inputMode="numeric"
                                    min={1}
                                    max={options.qtyMax}
                                    defaultValue={1}
                                    required
                                />
                                <InputError message={errors.quantity} />
                            </div>
                        )}
                        <div className="grid gap-2">
                            <Label htmlFor="inv-note">Catatan (opsional)</Label>
                            <Input
                                id="inv-note"
                                name="note"
                                maxLength={options.noteMax}
                                defaultValue={item?.note ?? ''}
                            />
                            <InputError message={errors.note} />
                        </div>
                        <InputError message={errors.form} />
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Menyimpan…' : 'Simpan'}
                        </Button>
                    </>
                )}
            </Form>
            {item && (
                <div className="mt-4 border-t pt-4">
                    <ConfirmAction
                        trigger={
                            <Button type="button" variant="outline" size="sm">
                                Hapus dari daftar
                            </Button>
                        }
                        title={`Hapus ${item.name} dari daftar inventaris?`}
                        description="Barang disembunyikan dari daftar kamar ini; riwayatnya tetap tersimpan."
                        action={`${base}/${item.id}/hapus`}
                        confirmLabel="Hapus dari daftar"
                        destructive
                        reason={{
                            name: 'reason',
                            label: 'Alasan',
                            max: options.noteMax,
                            placeholder: 'mis. Dipindah ke kamar A-102',
                        }}
                        errorBag={`inventory-remove-${item.id}`}
                        onSuccess={onClose}
                    />
                </div>
            )}
        </FormDialog>
    );
}
