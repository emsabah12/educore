import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, Check, Wrench } from 'lucide-react';
import { useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import type { Option } from '@/components/inventory/asset';
import { DamageSummary } from '@/components/inventory/damage';
import type { DamageDetail, DamagePhoto } from '@/components/inventory/damage';
import { formatNumber } from '@/components/inventory/format';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type Props = {
    report: DamageDetail;
    photos: DamagePhoto[];
    canDecide: boolean;
    canCancel: boolean;
    severities: Option[];
    /** IV-6b: perawatan yang menindaklanjuti laporan ini / boleh mulai perawatan. */
    maintenanceId: string | null;
    canStartMaintenance: boolean;
};

/**
 * Detail laporan kerusakan untuk petugas & PIC (PRD-013 §10.1, §10.4, IV-6a). Petugas: Terima (boleh menyesuaikan
 * tingkat & jumlah sesudah dicek; kondisi aset langsung berubah, OD-IV-30) atau Tolak (alasan).
 */
export default function InventoryDamageReportShow({
    report,
    photos,
    canDecide,
    canCancel,
    severities,
    maintenanceId,
    canStartMaintenance,
}: Props) {
    const [accepting, setAccepting] = useState(false);
    const free = report.asset_qty.good - report.asset_loaned;

    return (
        <>
            <Head title={`Kerusakan ${report.code}`} />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/kerusakan"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke laporan kerusakan
                </Link>

                <DamageSummary report={report} photos={photos}>
                    {canDecide && (
                        <>
                            <Button
                                type="button"
                                onClick={() => setAccepting(true)}
                            >
                                <Check />
                                Terima
                            </Button>
                            <ConfirmAction
                                trigger={
                                    <Button variant="outline">Tolak</Button>
                                }
                                title="Tolak laporan?"
                                description="Kondisi aset tidak berubah. Pelapor melihat alasan penolakan di aplikasi."
                                action={`/sarpras/kerusakan/${report.id}/tolak`}
                                confirmLabel="Tolak laporan"
                                errorBag="reject"
                                reason={{
                                    label: 'Alasan penolakan',
                                    max: 300,
                                    placeholder:
                                        'Mis. sudah dicek, proyektor berfungsi normal',
                                    required: true,
                                }}
                            />
                        </>
                    )}
                    {canStartMaintenance && (
                        <Button asChild>
                            <Link
                                href={`/sarpras/perawatan/baru?laporan=${report.id}`}
                            >
                                <Wrench />
                                Mulai perawatan
                            </Link>
                        </Button>
                    )}
                    {maintenanceId && (
                        <Button variant="outline" asChild>
                            <Link href={`/sarpras/perawatan/${maintenanceId}`}>
                                <Wrench />
                                Lihat perawatan
                            </Link>
                        </Button>
                    )}
                    {canCancel && (
                        <ConfirmAction
                            trigger={
                                <Button variant="outline">
                                    Batalkan laporan
                                </Button>
                            }
                            title="Batalkan laporan?"
                            description="Laporan tidak akan diproses."
                            action={`/lapor-kerusakan/${report.id}/batalkan`}
                            confirmLabel="Batalkan laporan"
                            errorBag="cancel"
                        />
                    )}
                </DamageSummary>

                <p className="text-sm">
                    <Link
                        href={`/sarpras/aset/${report.asset_id}`}
                        className="font-medium text-primary hover:underline"
                    >
                        Buka data aset {report.code} →
                    </Link>
                    <span className="ml-2 text-muted-foreground">
                        Sekarang: {report.asset_status_label}
                        {report.tracking === 'KOLEKTIF' &&
                            ` · ${formatNumber(report.asset_qty.good)} Baik, ${formatNumber(report.asset_qty.minor)} rusak ringan, ${formatNumber(report.asset_qty.major)} rusak berat`}
                    </span>
                </p>
            </div>

            <FormDialog
                open={accepting}
                onOpenChange={setAccepting}
                title="Terima laporan"
                description={`${report.asset} (${report.code}). Sesuaikan tingkat dan jumlah sesuai hasil pengecekan; kondisi aset langsung diperbarui dan tercatat di riwayatnya.`}
            >
                <Form
                    action={`/sarpras/kerusakan/${report.id}/terima`}
                    method="post"
                    errorBag="accept"
                    options={{ preserveScroll: true }}
                    onSuccess={() => setAccepting(false)}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <InputError message={errors.accept} />
                            <label className="grid gap-1.5 text-sm font-medium">
                                Tingkat kerusakan
                                <select
                                    name="severity"
                                    className={selectClass}
                                    defaultValue={report.severity}
                                >
                                    {severities.map((option) => (
                                        <option
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.severity} />
                            </label>
                            {report.tracking === 'KOLEKTIF' && (
                                <label className="grid gap-1.5 text-sm font-medium sm:max-w-xs">
                                    Jumlah yang rusak
                                    <Input
                                        type="number"
                                        name="quantity"
                                        inputMode="numeric"
                                        min={1}
                                        max={report.quantity}
                                        defaultValue={Math.min(
                                            report.quantity,
                                            Math.max(1, free),
                                        )}
                                        required
                                    />
                                    <span className="text-xs font-normal text-muted-foreground">
                                        Dilaporkan{' '}
                                        {formatNumber(report.quantity)} buah;
                                        tersedia {formatNumber(free)} Baik yang
                                        tidak dipinjam.
                                    </span>
                                    <InputError message={errors.quantity} />
                                </label>
                            )}
                            <div className="flex flex-wrap justify-end gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setAccepting(false)}
                                >
                                    Batal
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    Terima laporan
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </FormDialog>
        </>
    );
}
