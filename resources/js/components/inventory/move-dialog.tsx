import { Form } from '@inertiajs/react';
import { useState } from 'react';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import type { Option } from '@/components/inventory/asset';
import { formatNumber } from '@/components/inventory/format';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type Quantities = { good: number; minor: number; major: number };

/**
 * Pop-up "Pindahkan" (PRD-013 §7.4, IV-3): ruangan tujuan, tanggal, alasan. Untuk barang kolektif dari detail aset,
 * ditambah jumlah per kondisi yang dipindah (bawaan semuanya; sebagian → aset baru, OD-IV-21). Server memeriksa
 * ulang semua aturan; galat tampil di isian terkait (error bag "move").
 */
export function MoveDialog({
    open,
    onOpenChange,
    action,
    title,
    description,
    rooms,
    today,
    assetIds,
    collective,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    action: string;
    title: string;
    description: string;
    rooms: Option[];
    today: string;
    /** Barang terpilih dari daftar aset (pindah utuh). */
    assetIds?: string[];
    /** Jumlah per kondisi barang kolektif (detail aset). */
    collective?: Quantities;
}) {
    const [moving, setMoving] = useState<Quantities | null>(collective ?? null);
    const total = moving ? moving.good + moving.minor + moving.major : 0;
    const available = collective
        ? collective.good + collective.minor + collective.major
        : 0;
    const remaining = available - total;
    const minDate = (() => {
        const date = new Date(`${today}T00:00:00`);
        date.setFullYear(date.getFullYear() - 1);

        return date.toISOString().slice(0, 10);
    })();

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={title}
            description={description}
        >
            <Form
                action={action}
                method="post"
                errorBag="move"
                options={{ preserveScroll: true }}
                onSuccess={() => onOpenChange(false)}
                className="space-y-3"
            >
                {({ processing, errors }) => (
                    <>
                        {assetIds?.map((id) => (
                            <input
                                key={id}
                                type="hidden"
                                name="aset[]"
                                value={id}
                            />
                        ))}

                        <Field
                            label="Ruangan tujuan"
                            error={errors.location_id}
                        >
                            <select
                                name="location_id"
                                defaultValue=""
                                required
                                className={selectClass}
                            >
                                <option value="" disabled>
                                    {rooms.length === 0
                                        ? 'Tidak ada ruangan yang cocok'
                                        : 'Pilih ruangan'}
                                </option>
                                {rooms.map((room) => (
                                    <option key={room.value} value={room.value}>
                                        {room.label}
                                    </option>
                                ))}
                            </select>
                        </Field>

                        {collective && moving && (
                            <div className="space-y-2 rounded-lg border p-3">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <p className="text-sm font-medium">
                                        Jumlah yang dipindah
                                    </p>
                                    <div className="flex gap-1">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                setMoving({ ...collective })
                                            }
                                        >
                                            Semua
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                setMoving({
                                                    good: 0,
                                                    minor: 0,
                                                    major: 0,
                                                })
                                            }
                                        >
                                            Kosongkan
                                        </Button>
                                    </div>
                                </div>
                                <div className="grid grid-cols-3 gap-2">
                                    {(
                                        [
                                            ['good', 'qty_good', 'Baik'],
                                            [
                                                'minor',
                                                'qty_minor',
                                                'Rusak ringan',
                                            ],
                                            [
                                                'major',
                                                'qty_major',
                                                'Rusak berat',
                                            ],
                                        ] as const
                                    ).map(([key, name, label]) => (
                                        <Field
                                            key={key}
                                            label={`${label} (ada ${collective[key]})`}
                                            error={errors[name]}
                                        >
                                            <Input
                                                name={name}
                                                type="number"
                                                min={0}
                                                max={collective[key]}
                                                inputMode="numeric"
                                                value={moving[key]}
                                                disabled={collective[key] === 0}
                                                onChange={(event) =>
                                                    setMoving({
                                                        ...moving,
                                                        [key]: Math.max(
                                                            0,
                                                            Math.min(
                                                                collective[key],
                                                                Number(
                                                                    event.target
                                                                        .value,
                                                                ) || 0,
                                                            ),
                                                        ),
                                                    })
                                                }
                                            />
                                        </Field>
                                    ))}
                                </div>
                                <p
                                    className={`text-xs ${remaining === 1 ? 'text-destructive' : 'text-muted-foreground'}`}
                                >
                                    {remaining === 0
                                        ? 'Semua dipindah; kode tetap sama.'
                                        : remaining === 1
                                          ? 'Sisa tinggal 1 buah, padahal barang kolektif minimal 2. Pindahkan semua atau sisakan minimal 2.'
                                          : `${formatNumber(total)} buah menjadi aset baru berkode sendiri (cetak label baru); ${formatNumber(remaining)} buah tetap di kode ini.`}
                                </p>
                            </div>
                        )}

                        <Field label="Tanggal pindah" error={errors.moved_on}>
                            <Input
                                name="moved_on"
                                type="date"
                                defaultValue={today}
                                min={minDate}
                                max={today}
                                required
                            />
                        </Field>

                        <Field label="Alasan" error={errors.reason}>
                            <Input
                                name="reason"
                                minLength={5}
                                maxLength={300}
                                required
                                placeholder="mis. Ruang 8A dipakai lab bahasa"
                            />
                        </Field>

                        <InputError message={errors.aset} />

                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="submit"
                                disabled={
                                    processing ||
                                    rooms.length === 0 ||
                                    (collective !== undefined &&
                                        (total < 1 || remaining === 1))
                                }
                            >
                                Pindahkan
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => onOpenChange(false)}
                            >
                                Batal
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </FormDialog>
    );
}

function Field({
    label,
    error,
    children,
}: {
    label: string;
    error?: string;
    children: React.ReactNode;
}) {
    return (
        <div className="grid content-start gap-1.5">
            <label className="grid gap-1.5 text-sm font-medium">
                {label}
                {children}
            </label>
            <InputError message={error} />
        </div>
    );
}
