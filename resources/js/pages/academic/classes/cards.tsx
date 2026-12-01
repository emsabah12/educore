import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Info } from 'lucide-react';
import { useState } from 'react';
import type {
    AttendanceCard,
    CardKindOption,
} from '@/components/attendance-cards';
import { CardRow, RegisterCardButton } from '@/components/attendance-cards';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';

type Row = {
    student_id: string;
    name: string;
    student_number: string | null;
    nisn: string | null;
    cards: AttendanceCard[];
};

type Props = {
    schoolClass: { id: string; name: string };
    rows: Row[];
    counts: { total: number; with: number; without: number };
    kinds: CardKindOption[];
    max: number;
    backUrl: string;
    backLabel: string;
};

/**
 * Kartu presensi siswa/santri satu kelas (PRD-009 KR-1): daftarkan kartu pelajar/santri NFC atau e-KTP berurutan.
 */
export default function ClassCards(props: Props) {
    const [withoutOnly, setWithoutOnly] = useState(false);
    const rows = withoutOnly
        ? props.rows.filter((row) => row.cards.length === 0)
        : props.rows;

    return (
        <>
            <Head title={`Kartu siswa ${props.schoolClass.name}`} />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <Button
                    variant="ghost"
                    size="sm"
                    asChild
                    className="self-start"
                >
                    <Link href={props.backUrl}>
                        <ArrowLeft />
                        {props.backLabel}
                    </Link>
                </Button>

                <Heading
                    title={`Kartu siswa — ${props.schoolClass.name}`}
                    description="Daftarkan kartu pelajar/santri (NFC 13,56 MHz) atau e-KTP untuk absen dengan menempelkan kartu di kios presensi."
                />

                <div className="flex gap-2 rounded-xl border border-sky-200 bg-sky-50 p-3 text-sm text-sky-950 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-100">
                    <Info className="mt-0.5 size-4 shrink-0" />
                    <p>
                        Pakai pembaca USB <strong>13,56 MHz</strong> (mode
                        keyboard) yang sama jenis &amp; pengaturannya dengan
                        kios. Yang disimpan hanya sidik digital nomor chip. Satu
                        kartu hanya untuk satu orang.
                    </p>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm text-muted-foreground">
                        {props.counts.total} siswa · {props.counts.with} sudah
                        punya kartu · {props.counts.without} belum.
                    </p>
                    <Label className="flex items-center gap-2 font-normal">
                        <Checkbox
                            checked={withoutOnly}
                            onCheckedChange={(checked) =>
                                setWithoutOnly(checked === true)
                            }
                        />
                        Hanya yang belum punya kartu
                    </Label>
                </div>

                {rows.length === 0 ? (
                    <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                        {props.counts.total === 0
                            ? 'Kelas ini belum punya anggota.'
                            : 'Semua siswa di kelas ini sudah punya kartu.'}
                    </p>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {rows.map((row) => {
                            const baseUrl = `/siswa/${row.student_id}/kartu-presensi`;

                            return (
                                <li
                                    key={row.student_id}
                                    className="space-y-1 p-3"
                                >
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="min-w-0">
                                            <p className="font-medium">
                                                {row.name}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {[
                                                    row.student_number
                                                        ? `NIS ${row.student_number}`
                                                        : null,
                                                    row.cards.length === 0
                                                        ? 'Belum punya kartu'
                                                        : `${row.cards.length} kartu aktif`,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </p>
                                        </div>
                                        <RegisterCardButton
                                            baseUrl={baseUrl}
                                            ownerName={row.name}
                                            kinds={props.kinds}
                                            disabledReason={
                                                row.cards.length >= props.max
                                                    ? `Sudah ${props.max} kartu aktif. Cabut salah satu dulu.`
                                                    : undefined
                                            }
                                        />
                                    </div>
                                    {row.cards.length > 0 && (
                                        <ul className="divide-y pl-1">
                                            {row.cards.map((card) => (
                                                <CardRow
                                                    key={card.id}
                                                    baseUrl={baseUrl}
                                                    card={card}
                                                    canRevoke
                                                />
                                            ))}
                                        </ul>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                )}
            </div>
        </>
    );
}
