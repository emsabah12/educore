import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, FileX2 } from 'lucide-react';
import { formatDate, formatNumber } from '@/components/inventory/format';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

type Counts = { good: number; minor: number; major: number };

type Item = {
    asset_id: string;
    code: string;
    name: string;
    tracking: 'UNIT' | 'KOLEKTIF';
    before: Counts;
    after: Counts;
    missing: Counts;
};

type Props = {
    check: {
        id: string;
        checked_on: string;
        checker: string | null;
        item_count: number;
        problem_units: number;
        missing_units: number;
        note: string | null;
        writeoff_id: string | null;
    };
    items: Item[];
    location: { id: string; name: string; path: string };
    roomUrl: string | null;
    writeoffUrl: string | null;
    writeoff: { id: string; number: string; status: string } | null;
};

const total = (counts: Counts) => counts.good + counts.minor + counts.major;

function countsText(counts: Counts): string {
    const parts = [
        counts.good > 0 ? `${counts.good} baik` : null,
        counts.minor > 0 ? `${counts.minor} rusak ringan` : null,
        counts.major > 0 ? `${counts.major} rusak berat` : null,
    ].filter(Boolean);

    return parts.length > 0 ? parts.join(' · ') : '–';
}

/** Hasil satu pemeriksaan kamar asrama (PRD-013 IV-10b §14.4). */
export default function RoomCheckShow({
    check,
    items,
    location,
    roomUrl,
    writeoffUrl,
    writeoff,
}: Props) {
    const changed = items.filter(
        (item) =>
            item.after.good + item.missing.good !== item.before.good ||
            item.after.minor + item.missing.minor !== item.before.minor ||
            item.after.major + item.missing.major !== item.before.major ||
            total(item.missing) > 0,
    );

    return (
        <>
            <Head title={`Cek kamar ${formatDate(check.checked_on)}`} />

            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-4">
                {roomUrl && (
                    <Link
                        href={roomUrl}
                        className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                    >
                        <ArrowLeft className="size-4" />
                        Barang kamar
                    </Link>
                )}
                <Heading
                    title={`Cek barang ${location.name}`}
                    description={`${location.path} · ${formatDate(check.checked_on)} · ${check.checker ?? '-'}`}
                />

                <div className="flex flex-wrap gap-2 text-sm">
                    <Badge variant="secondary">
                        {formatNumber(check.item_count)} barang dicek
                    </Badge>
                    <Badge variant="secondary">
                        {formatNumber(check.problem_units)} unit rusak
                    </Badge>
                    {check.missing_units > 0 && (
                        <Badge className="bg-destructive text-white">
                            {formatNumber(check.missing_units)} unit tidak
                            ditemukan
                        </Badge>
                    )}
                </div>
                {check.note && (
                    <p className="rounded-xl border p-3 text-sm break-words">
                        {check.note}
                    </p>
                )}

                {check.missing_units > 0 && (
                    <section className="space-y-2 rounded-xl border border-destructive/40 bg-destructive/5 p-4 text-sm">
                        <p>
                            Barang yang tidak ditemukan masih tercatat. Bila
                            memang hilang, ajukan penghapusan dengan alasan
                            Hilang.
                        </p>
                        {writeoff ? (
                            <Link
                                href={`/sarpras/penghapusan/${writeoff.id}`}
                                className="text-primary underline"
                            >
                                Sudah diajukan: {writeoff.number}
                            </Link>
                        ) : (
                            writeoffUrl && (
                                <Button asChild size="sm" className="w-fit">
                                    <Link href={writeoffUrl}>
                                        <FileX2 />
                                        Ajukan penghapusan Hilang
                                    </Link>
                                </Button>
                            )
                        )}
                    </section>
                )}

                <h2 className="text-base font-semibold">
                    Perubahan ({changed.length})
                </h2>
                {changed.length === 0 ? (
                    <p className="rounded-xl border p-4 text-sm text-muted-foreground">
                        Semua barang sesuai catatan.
                    </p>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {changed.map((item) => (
                            <li
                                key={item.asset_id}
                                className="space-y-0.5 px-4 py-3 text-sm"
                            >
                                <p className="font-medium break-words">
                                    {item.name}{' '}
                                    <span className="font-mono text-xs text-muted-foreground">
                                        {item.code}
                                    </span>
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {countsText(item.before)} →{' '}
                                    {countsText(item.after)}
                                    {total(item.missing) > 0 && (
                                        <span className="text-destructive">
                                            {' '}
                                            · {total(item.missing)} tidak
                                            ditemukan
                                        </span>
                                    )}
                                </p>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}
