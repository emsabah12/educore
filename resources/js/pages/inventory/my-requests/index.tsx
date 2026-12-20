import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import Heading from '@/components/heading';
import { formatDate, formatNumber } from '@/components/inventory/format';
import type { RequestRow } from '@/components/inventory/stock-activity';
import { RequestStatusBadge } from '@/components/inventory/stock-activity';
import { Button } from '@/components/ui/button';

type Props = {
    requests: RequestRow[];
    canSubmit: boolean;
};

/**
 * Untuk saya → Permintaan barang (PRD-013 §8.5, OD-IV-23): daftar permintaan milik sendiri, terbaru dulu.
 */
export default function MySupplyRequests({ requests, canSubmit }: Props) {
    return (
        <>
            <Head title="Permintaan barang" />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <Heading
                        title="Permintaan barang"
                        description="Minta ATK dan barang habis pakai lain ke petugas sarpras lembaga Anda."
                    />
                    {canSubmit && (
                        <Button asChild>
                            <Link href="/permintaan-barang/baru">
                                <Plus />
                                Ajukan permintaan
                            </Link>
                        </Button>
                    )}
                </div>

                <section className="rounded-xl border">
                    {requests.length === 0 ? (
                        <p className="p-6 text-center text-sm text-muted-foreground">
                            Belum ada permintaan.
                        </p>
                    ) : (
                        <ul className="divide-y">
                            {requests.map((row) => (
                                <li key={row.id}>
                                    <Link
                                        href={`/permintaan-barang/${row.id}`}
                                        className="flex items-start justify-between gap-3 p-4 hover:bg-muted/40"
                                    >
                                        <div className="min-w-0 space-y-1">
                                            <p className="font-semibold">
                                                {formatNumber(row.lines)} barang
                                            </p>
                                            <p className="text-sm break-words text-muted-foreground">
                                                {row.organization} ·{' '}
                                                {formatDate(row.created_at)}
                                            </p>
                                        </div>
                                        <RequestStatusBadge
                                            status={row.status}
                                            label={row.status_label}
                                        />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </>
    );
}
