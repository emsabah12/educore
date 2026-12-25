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

const ACTION = '/sarpras/mutasi/kepemilikan';

/**
 * Pop-up "Pindah kepemilikan" (PRD-013 §16.5, IV-12a): lembaga tujuan & alasan. Dari daftar aset: barang terpilih
 * pindah utuh. Dari detail aset kolektif: jumlah per kondisi (bawaan semua yang bebas; sebagian → aset baru milik
 * lembaga tujuan saat diterima, OD-IV-55). Server memeriksa ulang semua aturan (error bag "ownership").
 */
export function OwnershipDialog({
    open,
    onOpenChange,
    title,
    description,
    organizations,
    assetIds,
    collective,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description: string;
    organizations: Option[];
    assetIds: string[];
    /** Detail aset kolektif: jumlah bebas per kondisi & jumlah seluruhnya. */
    collective?: { free: Quantities; total: number };
}) {
    const [moving, setMoving] = useState<Quantities | null>(
        collective ? { ...collective.free } : null,
    );
    const count = moving ? moving.good + moving.minor + moving.major : 0;
    const remaining = collective ? collective.total - count : 0;

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={title}
            description={description}
        >
            <Form
                action={ACTION}
                method="post"
                errorBag="ownership"
                onSuccess={() => onOpenChange(false)}
                className="space-y-3"
            >
                {({ processing, errors }) => {
                    // Galat per barang (items.N.…) dirangkum di bawah form.
                    const itemErrors = Object.entries(errors)
                        .filter(
                            ([key]) =>
                                key === 'items' ||
                                (key.startsWith('items.') &&
                                    !(collective && key.includes('.qty_'))),
                        )
                        .map(([, message]) => message);

                    return (
                        <>
                            {assetIds.map((id, index) => (
                                <input
                                    key={id}
                                    type="hidden"
                                    name={`items[${index}][asset_id]`}
                                    value={id}
                                />
                            ))}

                            <Field
                                label="Lembaga tujuan"
                                error={errors.to_organization_id}
                            >
                                <select
                                    name="to_organization_id"
                                    defaultValue=""
                                    required
                                    className={selectClass}
                                >
                                    <option value="" disabled>
                                        Pilih lembaga
                                    </option>
                                    {organizations.map((organization) => (
                                        <option
                                            key={organization.value}
                                            value={organization.value}
                                        >
                                            {organization.label}
                                        </option>
                                    ))}
                                </select>
                            </Field>

                            {collective && moving && (
                                <div className="space-y-2 rounded-lg border p-3">
                                    <p className="text-sm font-medium">
                                        Jumlah yang dipindah
                                    </p>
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
                                                label={`${label} (bebas ${collective.free[key]})`}
                                                error={
                                                    errors[`items.0.${name}`]
                                                }
                                            >
                                                <Input
                                                    name={`items[0][${name}]`}
                                                    type="number"
                                                    min={0}
                                                    max={collective.free[key]}
                                                    inputMode="numeric"
                                                    value={moving[key]}
                                                    disabled={
                                                        collective.free[key] ===
                                                        0
                                                    }
                                                    onChange={(event) =>
                                                        setMoving({
                                                            ...moving,
                                                            [key]: Math.max(
                                                                0,
                                                                Math.min(
                                                                    collective
                                                                        .free[
                                                                        key
                                                                    ],
                                                                    Number(
                                                                        event
                                                                            .target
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
                                            ? 'Semua dipindah: kode ini berganti menjadi kode lembaga tujuan saat diterima.'
                                            : remaining === 1
                                              ? 'Sisa tinggal 1 buah, padahal barang kolektif minimal 2. Pindahkan semua atau sisakan minimal 2.'
                                              : `${formatNumber(count)} buah menjadi aset baru milik lembaga tujuan saat diterima; ${formatNumber(remaining)} buah tetap di kode ini.`}
                                    </p>
                                </div>
                            )}

                            <Field label="Alasan" error={errors.reason}>
                                <Input
                                    name="reason"
                                    minLength={5}
                                    maxLength={300}
                                    required
                                    placeholder="mis. Laptop dipakai Lab MA mulai semester genap"
                                />
                            </Field>

                            <p className="text-xs text-muted-foreground">
                                Barang terkunci sampai lembaga tujuan menerima
                                atau menolak.
                            </p>

                            {itemErrors.map((message) => (
                                <InputError key={message} message={message} />
                            ))}

                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="submit"
                                    disabled={
                                        processing ||
                                        organizations.length === 0 ||
                                        (collective !== undefined &&
                                            (count < 1 || remaining === 1))
                                    }
                                >
                                    Ajukan pindah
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
                    );
                }}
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
