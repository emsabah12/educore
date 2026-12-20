import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { ConfirmAction } from '@/components/confirm-action';
import type {
    RequestDetail,
    RequestLine,
} from '@/components/inventory/stock-activity';
import {
    RequestLines,
    RequestSummary,
} from '@/components/inventory/stock-activity';
import { Button } from '@/components/ui/button';

type Props = {
    request: RequestDetail;
    lines: RequestLine[];
};

/**
 * Detail permintaan milik sendiri (PRD-013 §8.5): status, jumlah yang diberikan, alasan bila ditolak.
 * Bisa dibatalkan selama masih Diajukan.
 */
export default function MySupplyRequestShow({ request, lines }: Props) {
    return (
        <>
            <Head title="Permintaan barang" />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <Link
                    href="/permintaan-barang"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke permintaan saya
                </Link>

                <RequestSummary request={request}>
                    {request.status === 'DIAJUKAN' && (
                        <ConfirmAction
                            trigger={
                                <Button variant="outline">
                                    Batalkan permintaan
                                </Button>
                            }
                            title="Batalkan permintaan?"
                            description="Petugas tidak akan memproses permintaan ini. Anda bisa mengajukan lagi kapan saja."
                            action={`/permintaan-barang/${request.id}/batalkan`}
                            confirmLabel="Batalkan permintaan"
                            errorBag="cancel"
                        />
                    )}
                </RequestSummary>

                {request.status === 'DIAJUKAN' && (
                    <p className="rounded-lg border bg-muted/40 px-4 py-3 text-sm text-muted-foreground">
                        Menunggu diproses petugas sarpras. Jumlah yang diberikan
                        bisa lebih sedikit bila stok tidak cukup.
                    </p>
                )}

                <RequestLines lines={lines} />
            </div>
        </>
    );
}
