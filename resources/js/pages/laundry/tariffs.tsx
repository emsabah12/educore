import { Form, Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Row = {
    year_id: string;
    year: string;
    is_current: boolean;
    tariff: number | null;
    fee: number | null;
    partner_amount: number | null;
};

type Props = {
    organizations: { value: string; label: string }[];
    organizationId: string | null;
    rows: Row[];
};

const number = new Intl.NumberFormat('id-ID');
const rupiah = (value: number | null) =>
    value === null ? '—' : `Rp ${number.format(value)}`;

/** Isian "130.000" → 130000; null bila belum berupa angka. */
const parse = (value: string) => {
    const digits = value.replace(/[.\s]/g, '');

    return /^\d{1,9}$/.test(digits) ? Number(digits) : null;
};

/** Laundry → Tarif laundry (PRD-014 §6.1; LD-2). */
export default function LaundryTariffs({
    organizations,
    organizationId,
    rows,
}: Props) {
    const [editing, setEditing] = useState<Row | null>(null);

    return (
        <>
            <Head title="Tarif laundry" />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <Heading
                        title="Tarif laundry"
                        description="Tarif per bulan yang ditagih ke santri, fee untuk pesantren, dan sisanya hak mitra."
                    />
                    {organizations.length > 1 && (
                        <div className="grid gap-1.5">
                            <Label htmlFor="lembaga">Lembaga</Label>
                            <select
                                id="lembaga"
                                className={selectClass}
                                value={organizationId ?? ''}
                                onChange={(event) =>
                                    router.get(
                                        '/laundry/tarif',
                                        { lembaga: event.target.value },
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                {organizations.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}
                </div>

                {rows.length === 0 ? (
                    <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                        {organizationId === null
                            ? 'Belum ada lembaga dengan usaha laundry aktif. Tambahkan dulu lewat Data mitra → Tempat usaha.'
                            : 'Lembaga ini belum punya tahun ajaran.'}
                    </p>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {rows.map((row) => (
                            <li
                                key={row.year_id}
                                className="flex flex-col gap-3 p-4 sm:flex-row sm:items-center"
                            >
                                <div className="flex flex-wrap items-center gap-1.5 sm:w-48">
                                    <span className="font-medium">
                                        {row.year}
                                    </span>
                                    {row.is_current && (
                                        <Badge variant="secondary">
                                            Berjalan
                                        </Badge>
                                    )}
                                </div>
                                <dl className="grid flex-1 grid-cols-3 gap-3 text-sm">
                                    {(
                                        [
                                            ['Tarif', row.tariff],
                                            ['Fee pesantren', row.fee],
                                            ['Hak mitra', row.partner_amount],
                                        ] as const
                                    ).map(([label, value]) => (
                                        <div key={label}>
                                            <dt className="text-xs text-muted-foreground">
                                                {label}
                                            </dt>
                                            <dd className="font-medium tabular-nums">
                                                {rupiah(value)}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setEditing(row)}
                                >
                                    {row.tariff === null
                                        ? 'Isi tarif'
                                        : 'Ubah tarif'}
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}

                <p className="text-sm text-muted-foreground">
                    Perubahan hanya berlaku untuk tagihan yang dibuat
                    sesudahnya. Tagihan yang sudah terbit tidak berubah.
                </p>
            </div>

            <FormDialog
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
                title={`Tarif laundry ${editing?.year ?? ''}`}
                description="Berlaku sama untuk semua peserta di lembaga ini."
            >
                {editing && organizationId && (
                    <TariffForm
                        key={editing.year_id}
                        organizationId={organizationId}
                        row={editing}
                        onDone={() => setEditing(null)}
                    />
                )}
            </FormDialog>
        </>
    );
}

function TariffForm({
    organizationId,
    row,
    onDone,
}: {
    organizationId: string;
    row: Row;
    onDone: () => void;
}) {
    const initial = (value: number | null) =>
        value === null ? '' : number.format(value);
    const [tariff, setTariff] = useState(initial(row.tariff));
    const [fee, setFee] = useState(initial(row.fee));
    const tariffValue = parse(tariff);
    const feeValue = parse(fee);
    const share =
        tariffValue === null || feeValue === null
            ? null
            : tariffValue - feeValue;

    return (
        <Form
            action="/laundry/tarif"
            method="post"
            errorBag="tariff"
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="space-y-4"
        >
            {({ processing, errors }) => (
                <>
                    <input
                        type="hidden"
                        name="organization_id"
                        value={organizationId}
                    />
                    <input
                        type="hidden"
                        name="academic_year_id"
                        value={row.year_id}
                    />
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="tariff">Tarif per bulan (Rp)</Label>
                            <Input
                                id="tariff"
                                name="tariff"
                                inputMode="numeric"
                                autoComplete="off"
                                placeholder="130.000"
                                value={tariff}
                                onChange={(event) =>
                                    setTariff(event.target.value)
                                }
                                required
                            />
                            <InputError message={errors.tariff} />
                        </div>
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="fee">Fee pesantren (Rp)</Label>
                            <Input
                                id="fee"
                                name="fee"
                                inputMode="numeric"
                                autoComplete="off"
                                placeholder="10.000"
                                value={fee}
                                onChange={(event) => setFee(event.target.value)}
                                required
                            />
                            <InputError message={errors.fee} />
                        </div>
                    </div>
                    <div
                        aria-live="polite"
                        className="flex items-center justify-between gap-2 rounded-md bg-muted p-3 text-sm"
                    >
                        <span>Hak mitra per tagihan</span>
                        <span className="font-medium tabular-nums">
                            {share !== null && share < 0
                                ? 'Fee melebihi tarif'
                                : rupiah(share)}
                        </span>
                    </div>
                    <InputError
                        message={errors.academic_year_id ?? errors.form}
                    />
                    <div className="flex justify-end">
                        <Button type="submit" disabled={processing}>
                            Simpan
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
