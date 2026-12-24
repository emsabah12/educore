import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, Check, FileText } from 'lucide-react';
import { useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { AssetCode } from '@/components/inventory/asset';
import {
    formatDate,
    formatNumber,
    formatRupiah,
} from '@/components/inventory/format';
import {
    conditionText,
    MaintenanceStatusBadge,
} from '@/components/inventory/maintenance';
import type { MaintenanceDetail } from '@/components/inventory/maintenance';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

type Props = {
    maintenance: MaintenanceDetail;
    canManage: boolean;
    canSeeCost: boolean;
    today: string;
};

/**
 * Detail perawatan (PRD-013 §10.2, §10.4, IV-6b). Petugas: Selesai (hasil per kondisi, biaya catatan, nota) atau
 * Batalkan (alasan). Biaya & nota hanya tampil bagi pemegang izin lihat.
 */
export default function MaintenanceShow({
    maintenance,
    canManage,
    canSeeCost,
    today,
}: Props) {
    const [finishing, setFinishing] = useState(false);
    const unit = maintenance.tracking === 'UNIT';

    return (
        <>
            <Head title={`Perawatan ${maintenance.code}`} />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/kerusakan?tab=perbaikan"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke kerusakan & perawatan
                </Link>

                <section className="space-y-4 rounded-xl border p-5">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="min-w-0 space-y-1">
                            <p className="text-sm text-muted-foreground">
                                {maintenance.kind_label} · mulai{' '}
                                {formatDate(maintenance.started_on)}
                            </p>
                            <h1 className="text-2xl font-semibold break-words">
                                {maintenance.asset}
                            </h1>
                            <p className="font-mono text-sm text-muted-foreground">
                                <AssetCode code={maintenance.code} />
                            </p>
                            <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                                <MaintenanceStatusBadge
                                    status={maintenance.status}
                                    label={maintenance.status_label}
                                />
                                <span className="break-words">
                                    {maintenance.organization}
                                </span>
                            </div>
                        </div>
                        {canManage && (
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="button"
                                    onClick={() => setFinishing(true)}
                                >
                                    <Check />
                                    Selesai
                                </Button>
                                <ConfirmAction
                                    trigger={
                                        <Button variant="outline">
                                            Batalkan
                                        </Button>
                                    }
                                    title="Batalkan perawatan?"
                                    description="Untuk salah catat. Barang kembali seperti sebelum perawatan, kondisinya tidak berubah."
                                    action={`/sarpras/perawatan/${maintenance.id}/batalkan`}
                                    confirmLabel="Batalkan perawatan"
                                    errorBag="cancel"
                                    reason={{
                                        label: 'Alasan pembatalan',
                                        max: 300,
                                        placeholder: 'Mis. salah pilih barang',
                                        required: true,
                                    }}
                                />
                            </div>
                        )}
                    </div>

                    <dl className="grid gap-3 text-sm sm:grid-cols-2">
                        <Field label="Yang dirawat">
                            {unit
                                ? conditionText(maintenance.qty).replace(
                                      /^1 /,
                                      '',
                                  )
                                : conditionText(maintenance.qty)}
                        </Field>
                        <Field label="Dikerjakan oleh">
                            {maintenance.handled_by}
                        </Field>
                        <Field label="Lokasi">{maintenance.location}</Field>
                        <Field label="Dicatat oleh">
                            {maintenance.creator ?? '—'}
                        </Field>
                        {maintenance.result && (
                            <>
                                <Field label="Hasil">
                                    {conditionText(maintenance.result)}
                                </Field>
                                <Field label="Selesai">
                                    {formatDate(maintenance.finished_on)}
                                    {maintenance.finisher
                                        ? ` · ${maintenance.finisher}`
                                        : ''}
                                </Field>
                            </>
                        )}
                        {canSeeCost && maintenance.status === 'SELESAI' && (
                            <>
                                <Field label="Biaya (catatan)">
                                    {maintenance.cost === null
                                        ? '—'
                                        : formatRupiah(maintenance.cost)}
                                </Field>
                                <Field label="Nomor nota">
                                    {maintenance.document_number ?? '—'}
                                </Field>
                            </>
                        )}
                        {maintenance.cancel_reason && (
                            <Field label="Alasan dibatalkan" wide>
                                {maintenance.cancel_reason}
                            </Field>
                        )}
                        {maintenance.note && (
                            <Field label="Catatan" wide>
                                {maintenance.note}
                            </Field>
                        )}
                    </dl>

                    <div className="flex flex-wrap gap-x-4 gap-y-2 text-sm">
                        <Link
                            href={`/sarpras/aset/${maintenance.asset_id}`}
                            className="font-medium text-primary hover:underline"
                        >
                            Buka data aset →
                        </Link>
                        {maintenance.report_id && (
                            <Link
                                href={`/sarpras/kerusakan/${maintenance.report_id}`}
                                className="font-medium text-primary hover:underline"
                            >
                                Laporan kerusakan asal →
                            </Link>
                        )}
                        {maintenance.has_invoice && (
                            <a
                                href={`/sarpras/perawatan/${maintenance.id}/nota`}
                                className="inline-flex items-center gap-1 font-medium text-primary hover:underline"
                            >
                                <FileText className="size-4" />
                                Unduh nota
                            </a>
                        )}
                    </div>
                </section>
            </div>

            <FormDialog
                open={finishing}
                onOpenChange={setFinishing}
                title="Perawatan selesai"
                description={`Isi kondisi ${formatNumber(maintenance.quantity)} barang sesudah dirawat. Kondisi aset langsung diperbarui. Biaya hanya catatan, tidak masuk kas.`}
            >
                <FinishForm
                    maintenance={maintenance}
                    today={today}
                    onDone={() => setFinishing(false)}
                />
            </FormDialog>
        </>
    );
}

function FinishForm({
    maintenance,
    today,
    onDone,
}: {
    maintenance: MaintenanceDetail;
    today: string;
    onDone: () => void;
}) {
    const total = maintenance.quantity;
    const [result, setResult] = useState({
        good: total,
        minor: 0,
        major: 0,
    });
    const sum = result.good + result.minor + result.major;
    const fields: { key: keyof typeof result; name: string; label: string }[] =
        [
            { key: 'good', name: 'result_good', label: 'Baik' },
            { key: 'minor', name: 'result_minor', label: 'Rusak ringan' },
            { key: 'major', name: 'result_major', label: 'Rusak berat' },
        ];

    return (
        <Form
            action={`/sarpras/perawatan/${maintenance.id}/selesai`}
            method="post"
            errorBag="finish"
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="grid gap-4"
        >
            {({ processing, errors }) => {
                const fieldErrors = errors as Record<
                    string,
                    string | undefined
                >;

                return (
                    <>
                        <InputError message={errors.finish} />
                        <fieldset className="grid gap-2">
                            <legend className="mb-1 text-sm font-medium">
                                Kondisi sesudah dirawat
                            </legend>
                            <div className="grid grid-cols-3 gap-2">
                                {fields.map((field) => (
                                    <label
                                        key={field.key}
                                        className="grid min-w-0 gap-1 text-xs text-muted-foreground"
                                    >
                                        {field.label}
                                        <Input
                                            type="number"
                                            name={field.name}
                                            inputMode="numeric"
                                            min={0}
                                            max={total}
                                            value={result[field.key]}
                                            onChange={(event) =>
                                                setResult((current) => ({
                                                    ...current,
                                                    [field.key]: Math.max(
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
                            <p
                                className={cn(
                                    'text-xs',
                                    sum === total
                                        ? 'text-muted-foreground'
                                        : 'text-destructive',
                                )}
                            >
                                Jumlah {formatNumber(sum)} dari{' '}
                                {formatNumber(total)}. Rusak berat = tidak bisa
                                diperbaiki (bahan usulan penghapusan).
                            </p>
                            <InputError
                                message={
                                    fieldErrors.result ??
                                    fieldErrors.result_good ??
                                    fieldErrors.result_minor ??
                                    fieldErrors.result_major
                                }
                            />
                        </fieldset>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <label className="grid gap-1.5 text-sm font-medium">
                                Tanggal selesai
                                <Input
                                    type="date"
                                    name="finished_on"
                                    defaultValue={today}
                                    min={maintenance.started_on}
                                    max={today}
                                    required
                                />
                                <InputError message={errors.finished_on} />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">
                                Biaya (Rp, opsional)
                                <Input
                                    name="cost"
                                    inputMode="numeric"
                                    placeholder="350000"
                                    maxLength={16}
                                />
                                <InputError message={errors.cost} />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">
                                Nomor nota (opsional)
                                <Input name="document_number" maxLength={60} />
                                <InputError message={errors.document_number} />
                            </label>
                            <label className="grid gap-1.5 text-sm font-medium">
                                File nota (opsional)
                                <Input
                                    type="file"
                                    name="invoice"
                                    accept="application/pdf,image/jpeg,image/png"
                                />
                                <span className="text-xs font-normal text-muted-foreground">
                                    PDF/JPG/PNG maks. 5 MB
                                </span>
                                <InputError message={errors.invoice} />
                            </label>
                        </div>
                        <label className="grid gap-1.5 text-sm font-medium">
                            Catatan (opsional)
                            <Input
                                name="note"
                                maxLength={300}
                                placeholder="Mis. ganti kapasitor"
                            />
                            <InputError message={errors.note} />
                        </label>
                        <div className="flex flex-wrap justify-end gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={onDone}
                            >
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                disabled={processing || sum !== total}
                            >
                                Simpan hasil
                            </Button>
                        </div>
                    </>
                );
            }}
        </Form>
    );
}

function Field({
    label,
    wide = false,
    children,
}: {
    label: string;
    wide?: boolean;
    children: React.ReactNode;
}) {
    return (
        <div className={cn('min-w-0', wide && 'sm:col-span-2')}>
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium break-words">{children}</dd>
        </div>
    );
}
