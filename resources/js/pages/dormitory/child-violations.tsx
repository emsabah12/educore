import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import {
    PointsBadge,
    violationDate,
} from '@/components/dormitory/violation-forms';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

type Props = {
    child: { id: string; name: string };
    years: {
        year: string;
        organization: string;
        points: number;
        sanction: string | null;
        items: {
            id: string;
            occurred_on: string;
            type_name: string;
            category_label: string;
            points: number;
        }[];
    }[];
};

/**
 * Pelanggaran & poin anak di portal orang tua/wali (PRD-010 DM-11, OD-DA-15). Hanya baca.
 */
export default function ChildViolations({ child, years }: Props) {
    return (
        <>
            <Head title={`Pelanggaran — ${child.name}`} />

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
                    title="Pelanggaran asrama"
                    description="Poin pelanggaran dijumlah per tahun ajaran. Hubungi pengurus asrama bila ada pertanyaan."
                />

                {years.length === 0 ? (
                    <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                        Tidak ada catatan pelanggaran untuk {child.name}.
                    </p>
                ) : (
                    years.map((group) => (
                        <section
                            key={`${group.organization}-${group.year}`}
                            className="space-y-3 rounded-xl border p-4 text-sm"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h2 className="font-semibold">
                                        Tahun ajaran {group.year}
                                    </h2>
                                    <p className="text-xs text-muted-foreground">
                                        {group.organization}
                                    </p>
                                </div>
                                <PointsBadge
                                    points={group.points}
                                    sanction={group.sanction}
                                />
                            </div>
                            <ul className="divide-y rounded-lg border">
                                {group.items.map((item) => (
                                    <li
                                        key={item.id}
                                        className="flex flex-wrap items-center justify-between gap-2 px-3 py-2"
                                    >
                                        <span>
                                            <span className="font-medium">
                                                {item.type_name}
                                            </span>
                                            <span className="block text-xs text-muted-foreground">
                                                {violationDate(
                                                    item.occurred_on,
                                                )}{' '}
                                                · {item.category_label}
                                            </span>
                                        </span>
                                        <Badge variant="secondary">
                                            {item.points} poin
                                        </Badge>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ))
                )}
            </div>
        </>
    );
}
