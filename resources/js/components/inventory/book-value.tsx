import { Form } from '@inertiajs/react';
import { Calculator } from 'lucide-react';
import { useState } from 'react';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { formatRupiah } from '@/components/inventory/format';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export type BookValue = {
    method: string;
    method_label: string;
    life_months: number;
    residual: number;
    inherited: boolean;
    cost: number;
    accumulated: number;
    book: number;
    monthly: number;
    months_left: number;
    through: string | null;
    starts: string;
    history: { month: string; amount: number; processed: boolean }[];
    processed_through: string | null;
};

export type DepreciationSettingsProps = {
    method: string | null;
    life_years: number | null;
    residual_value: number | null;
    methods: { value: string; label: string }[];
};

const monthName = new Intl.DateTimeFormat('id-ID', {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
});

/** "2026-12" → "Desember 2026". */
export function monthText(value: string): string {
    return monthName.format(new Date(`${value}-01T00:00:00Z`));
}

/**
 * Kotak Nilai buku di detail aset (PRD-013 IV-14a §18.7): nilai perolehan, akumulasi penyusutan s.d. akhir bulan lalu,
 * nilai buku, metode & masa manfaat, penyusutan per bulan, riwayat 12 bulan terakhir; tombol Atur penyusutan per aset.
 */
export function BookValueSection({
    assetId,
    bookValue,
    settings,
    canSet,
}: {
    assetId: string;
    bookValue: BookValue | null;
    settings: DepreciationSettingsProps;
    canSet: boolean;
}) {
    const [open, setOpen] = useState(false);
    const [method, setMethod] = useState(settings.method ?? '');

    return (
        <section className="space-y-3 rounded-xl border p-5">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-base font-semibold">Nilai buku</h2>
                {canSet && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => {
                            setMethod(settings.method ?? '');
                            setOpen(true);
                        }}
                    >
                        <Calculator />
                        Atur penyusutan
                    </Button>
                )}
            </div>

            {bookValue === null ? (
                <p className="text-sm text-muted-foreground">
                    Aset ini belum punya nilai perolehan, jadi tidak disusutkan.
                </p>
            ) : (
                <>
                    <dl className="grid gap-3 text-sm sm:grid-cols-3">
                        <div>
                            <dt className="text-muted-foreground">
                                Nilai perolehan
                            </dt>
                            <dd className="font-medium">
                                {formatRupiah(bookValue.cost)}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">
                                Akumulasi penyusutan
                            </dt>
                            <dd className="font-medium">
                                {formatRupiah(bookValue.accumulated)}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-muted-foreground">
                                Nilai buku
                            </dt>
                            <dd className="text-lg font-semibold">
                                {formatRupiah(bookValue.book)}
                            </dd>
                        </div>
                    </dl>
                    <p className="text-sm text-muted-foreground">
                        {bookValue.method === 'TIDAK_DISUSUTKAN'
                            ? bookValue.method_label
                            : `${bookValue.method_label} ${bookValue.life_months / 12} tahun`}
                        {bookValue.residual > 0 &&
                            ` · residu ${formatRupiah(bookValue.residual)}/satuan`}
                        {bookValue.inherited
                            ? ' · ikut kategori'
                            : ' · pengaturan aset ini'}
                        {bookValue.through
                            ? ` · s.d. ${monthText(bookValue.through)}`
                            : ` · mulai ${monthText(bookValue.starts)}`}
                        {bookValue.monthly > 0 &&
                            ` · ${formatRupiah(bookValue.monthly)}/bulan, sisa ${bookValue.months_left} bulan`}
                    </p>
                    <p className="text-xs text-muted-foreground">
                        {bookValue.processed_through
                            ? `Sudah dijurnal s.d. ${monthText(bookValue.processed_through)}; bulan sesudahnya masih perkiraan.`
                            : 'Belum ada penyusutan yang dijurnal; angka di atas perkiraan.'}
                    </p>
                    {bookValue.history.length > 0 && (
                        <details className="text-sm">
                            <summary className="cursor-pointer text-primary">
                                Penyusutan {bookValue.history.length} bulan
                                terakhir
                            </summary>
                            <ul className="mt-2 divide-y">
                                {bookValue.history.map((item) => (
                                    <li
                                        key={item.month}
                                        className="flex justify-between gap-3 py-1"
                                    >
                                        <span>{monthText(item.month)}</span>
                                        <span className="tabular-nums">
                                            {formatRupiah(item.amount)}
                                            {!item.processed && (
                                                <span className="ml-1 text-xs text-muted-foreground">
                                                    (perkiraan)
                                                </span>
                                            )}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </details>
                    )}
                </>
            )}

            {canSet && (
                <FormDialog
                    open={open}
                    onOpenChange={setOpen}
                    title="Atur penyusutan aset"
                    description="Kosongkan untuk ikut pengaturan kategori. Perubahan berlaku ke depan."
                >
                    <Form
                        action={`/sarpras/aset/${assetId}/penyusutan`}
                        method="post"
                        errorBag="depreciation"
                        options={{ preserveScroll: true }}
                        onSuccess={() => setOpen(false)}
                        className="space-y-3"
                    >
                        {({ processing, errors }) => (
                            <>
                                <label className="grid gap-1.5 text-sm font-medium">
                                    Metode
                                    <select
                                        name="method"
                                        className={selectClass}
                                        value={method}
                                        onChange={(event) =>
                                            setMethod(event.target.value)
                                        }
                                    >
                                        <option value="">Ikut kategori</option>
                                        {settings.methods.map((item) => (
                                            <option
                                                key={item.value}
                                                value={item.value}
                                            >
                                                {item.label}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                                <InputError message={errors.method} />
                                {method !== 'TIDAK_DISUSUTKAN' && (
                                    <>
                                        <label className="grid gap-1.5 text-sm font-medium">
                                            Masa manfaat (tahun, kosong = ikut
                                            kategori)
                                            <Input
                                                name="life_years"
                                                type="number"
                                                min={1}
                                                max={50}
                                                inputMode="numeric"
                                                defaultValue={
                                                    settings.life_years ?? ''
                                                }
                                            />
                                        </label>
                                        <InputError
                                            message={errors.life_years}
                                        />
                                    </>
                                )}
                                <label className="grid gap-1.5 text-sm font-medium">
                                    Nilai residu per satuan (Rp, kosong = 0)
                                    <Input
                                        name="residual_value"
                                        inputMode="numeric"
                                        defaultValue={
                                            settings.residual_value ?? ''
                                        }
                                    />
                                </label>
                                <InputError message={errors.residual_value} />
                                <div className="flex flex-wrap gap-2">
                                    <Button type="submit" disabled={processing}>
                                        Simpan
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setOpen(false)}
                                    >
                                        Batal
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                </FormDialog>
            )}
        </section>
    );
}
