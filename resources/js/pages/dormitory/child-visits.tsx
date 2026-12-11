import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Users } from 'lucide-react';
import { visitSpan } from '@/components/dormitory/visit-forms';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';

type ChildVisit = {
    id: string;
    dormitory: string;
    visitor_name: string;
    relation_label: string;
    visitor_count: number;
    arrived_at: string;
    left_at: string | null;
};

type Props = {
    child: { id: string; name: string };
    visits: {
        data: ChildVisit[];
        total: number;
        page: number;
        last_page: number;
    };
};

/**
 * Riwayat kunjungan anak di portal orang tua/wali (PRD-010 DM-10, OD-DA-12). Hanya baca.
 */
export default function ChildVisits({ child, visits }: Props) {
    const go = (halaman: number) =>
        router.get(
            `/anak-saya/${child.id}/kunjungan`,
            { halaman },
            { preserveScroll: true },
        );

    return (
        <>
            <Head title={`Kunjungan — ${child.name}`} />

            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-4">
                <div>
                    <Button asChild variant="ghost" size="sm">
                        <Link href={`/anak-saya/${child.id}`}>
                            <ArrowLeft />
                            {child.name}
                        </Link>
                    </Button>
                </div>

                <Heading
                    title="Kunjungan"
                    description="Riwayat kunjungan ke asrama yang dicatat petugas, terbaru di atas."
                />

                {visits.data.length === 0 ? (
                    <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                        Belum ada kunjungan yang tercatat untuk {child.name}.
                    </p>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {visits.data.map((visit) => (
                            <li
                                key={visit.id}
                                className="space-y-1 p-3 text-sm"
                            >
                                <p className="flex flex-wrap items-center gap-1.5">
                                    <Users className="size-4 text-muted-foreground" />
                                    <span className="font-medium">
                                        {visit.visitor_name}
                                    </span>
                                    <span className="text-muted-foreground">
                                        ({visit.relation_label}) ·{' '}
                                        {visit.visitor_count} orang
                                    </span>
                                </p>
                                <p className="text-muted-foreground">
                                    {visitSpan(visit)} · {visit.dormitory}
                                </p>
                            </li>
                        ))}
                    </ul>
                )}

                {visits.last_page > 1 && (
                    <div className="flex items-center justify-between text-sm">
                        <span className="text-muted-foreground">
                            Halaman {visits.page} dari {visits.last_page}
                        </span>
                        <div className="flex flex-wrap gap-2">
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={visits.page <= 1}
                                onClick={() => go(visits.page - 1)}
                            >
                                Sebelumnya
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={visits.page >= visits.last_page}
                                onClick={() => go(visits.page + 1)}
                            >
                                Berikutnya
                            </Button>
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}
