import { Head, Link } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import Heading from '@/components/heading';
import { DamageList } from '@/components/inventory/damage';
import type { DamageRow } from '@/components/inventory/damage';
import { Button } from '@/components/ui/button';

/**
 * Untuk saya → Lapor kerusakan (PRD-013 §10.4, IV-6a): laporan milik sendiri, terbaru dulu.
 */
export default function MyDamageReports({
    reports,
    canSubmit,
}: {
    reports: DamageRow[];
    canSubmit: boolean;
}) {
    return (
        <>
            <Head title="Lapor kerusakan" />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <Heading
                        title="Lapor kerusakan"
                        description="Laporkan barang lembaga yang rusak. Petugas sarpras mengecek lalu memperbarui kondisinya."
                    />
                    {canSubmit && (
                        <Button asChild>
                            <Link href="/lapor-kerusakan/baru">
                                <TriangleAlert />
                                Lapor kerusakan
                            </Link>
                        </Button>
                    )}
                </div>

                <section className="rounded-xl border">
                    <DamageList
                        rows={reports}
                        href={(row) => `/lapor-kerusakan/${row.id}`}
                        showReporter={false}
                        empty="Belum ada laporan kerusakan."
                    />
                </section>
            </div>
        </>
    );
}
