import { Form } from '@inertiajs/react';
import { History } from 'lucide-react';
import { useState } from 'react';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/*
 * Tambah tunggakan awal (PRD-003 §23, FN-9a): tagihan dari masa sebelum memakai EduCore, dicatat dari Kasir untuk
 * siswa yang sedang dibuka. Nominal & keterangan bebas; tanggal tagihan menentukan pembukuannya (OD-FN-18).
 */

export type OpeningSettings = {
    feeTypes: { value: string; label: string }[];
    defaultBilledOn: string;
    descriptionMax: number;
};

export function OpeningInvoiceButton({
    organizationId,
    enrollmentId,
    studentName,
    settings,
    today,
}: {
    organizationId: string;
    enrollmentId: string;
    studentName: string;
    settings: OpeningSettings;
    today: string;
}) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <Button
                type="button"
                size="sm"
                variant="outline"
                onClick={() => setOpen(true)}
            >
                <History />
                Tambah tunggakan awal
            </Button>
            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title="Tambah tunggakan awal"
                description={`Tunggakan ${studentName} dari masa sebelum memakai EduCore. Setelah dicatat, tunggakan ini tampil di tagihan dan bisa dibayar atau dicicil seperti tagihan lain.`}
            >
                {open && (
                    <OpeningInvoiceForm
                        organizationId={organizationId}
                        enrollmentId={enrollmentId}
                        settings={settings}
                        today={today}
                        onDone={() => setOpen(false)}
                    />
                )}
            </FormDialog>
        </>
    );
}

function OpeningInvoiceForm({
    organizationId,
    enrollmentId,
    settings,
    today,
    onDone,
}: {
    organizationId: string;
    enrollmentId: string;
    settings: OpeningSettings;
    today: string;
    onDone: () => void;
}) {
    const [billedOn, setBilledOn] = useState(settings.defaultBilledOn);

    return (
        <Form
            action="/keuangan/tunggakan-awal"
            method="post"
            errorBag="openingInvoice"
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
                        name="enrollment_id"
                        value={enrollmentId}
                    />

                    <div className="grid gap-1.5">
                        <Label htmlFor="opening-fee-type">Jenis biaya</Label>
                        <select
                            id="opening-fee-type"
                            name="fee_type_id"
                            className={selectClass}
                            defaultValue={settings.feeTypes[0]?.value}
                            required
                        >
                            {settings.feeTypes.map((type) => (
                                <option key={type.value} value={type.value}>
                                    {type.label}
                                </option>
                            ))}
                        </select>
                        <InputError message={errors.fee_type_id} />
                    </div>

                    <div className="grid gap-1.5">
                        <Label htmlFor="opening-description">Keterangan</Label>
                        <Input
                            id="opening-description"
                            name="description"
                            maxLength={settings.descriptionMax}
                            placeholder="mis. SPP Jan–Jun 2026 (sebelum EduCore)"
                            required
                        />
                        <p className="text-xs text-muted-foreground">
                            Terlihat juga oleh orang tua/wali di portal Anak
                            saya.
                        </p>
                        <InputError message={errors.description} />
                    </div>

                    <div className="grid grid-cols-[repeat(auto-fit,minmax(10rem,1fr))] gap-3">
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="opening-amount">Nominal (Rp)</Label>
                            <Input
                                id="opening-amount"
                                name="amount"
                                inputMode="numeric"
                                maxLength={20}
                                required
                            />
                            <InputError message={errors.amount} />
                        </div>
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="opening-billed-on">
                                Tanggal tagihan
                            </Label>
                            <Input
                                id="opening-billed-on"
                                name="billed_on"
                                type="date"
                                value={billedOn}
                                onChange={(event) =>
                                    setBilledOn(event.target.value)
                                }
                                max={today}
                                required
                            />
                            <InputError message={errors.billed_on} />
                        </div>
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="opening-due-date">
                                Jatuh tempo
                            </Label>
                            <Input
                                id="opening-due-date"
                                name="due_date"
                                type="date"
                                min={billedOn}
                            />
                            <p className="text-xs text-muted-foreground">
                                Kosong = sama dengan tanggal tagihan.
                            </p>
                            <InputError message={errors.due_date} />
                        </div>
                    </div>

                    <p className="rounded-lg bg-muted/50 px-3 py-2 text-xs text-muted-foreground">
                        Tanggal tagihan sebelum tanggal mulai pembukuan masuk ke
                        saldo awal piutang siswa, bukan pendapatan tahun
                        berjalan.
                    </p>

                    {errors.confirm_duplicate && (
                        <div className="space-y-2">
                            <InputError message={errors.confirm_duplicate} />
                            <label className="flex items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    name="confirm_duplicate"
                                    value="1"
                                    className="size-4 accent-primary"
                                />
                                Tetap simpan
                            </label>
                        </div>
                    )}
                    <InputError message={errors.form} />

                    <Button type="submit" disabled={processing}>
                        {processing ? 'Menyimpan…' : 'Simpan tunggakan awal'}
                    </Button>
                </>
            )}
        </Form>
    );
}
