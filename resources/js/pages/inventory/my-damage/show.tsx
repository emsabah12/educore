import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { ConfirmAction } from '@/components/confirm-action';
import { DamageSummary } from '@/components/inventory/damage';
import type { DamageDetail, DamagePhoto } from '@/components/inventory/damage';
import { Button } from '@/components/ui/button';

/**
 * Detail laporan kerusakan milik sendiri (PRD-013 §10.1): status, hasil pengecekan, alasan bila ditolak.
 * Bisa dibatalkan selama masih Dilaporkan.
 */
export default function MyDamageReportShow({
    report,
    photos,
    canCancel,
}: {
    report: DamageDetail;
    photos: DamagePhoto[];
    canCancel: boolean;
}) {
    return (
        <>
            <Head title="Laporan kerusakan" />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <Link
                    href="/lapor-kerusakan"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke laporan saya
                </Link>

                <DamageSummary report={report} photos={photos}>
                    {canCancel && (
                        <ConfirmAction
                            trigger={
                                <Button variant="outline">
                                    Batalkan laporan
                                </Button>
                            }
                            title="Batalkan laporan?"
                            description="Petugas tidak akan mengecek laporan ini. Anda bisa melapor lagi kapan saja."
                            action={`/lapor-kerusakan/${report.id}/batalkan`}
                            confirmLabel="Batalkan laporan"
                            errorBag="cancel"
                        />
                    )}
                </DamageSummary>

                {report.status === 'DILAPORKAN' && (
                    <p className="rounded-lg border bg-muted/40 px-4 py-3 text-sm text-muted-foreground">
                        Menunggu dicek petugas sarpras. Kondisi barang baru
                        berubah sesudah laporan diterima.
                    </p>
                )}
            </div>
        </>
    );
}
