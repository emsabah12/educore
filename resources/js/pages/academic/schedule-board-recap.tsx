import { Head, Link } from '@inertiajs/react';
import { ChevronDown, ChevronRight, Download } from 'lucide-react';
import { Fragment, useState } from 'react';
import {
    BoardEmpty,
    BoardHeader,
    boardQuery,
    type BoardProps,
} from '@/components/academic/schedule-board-parts';
import { Button } from '@/components/ui/button';

type Detail = {
    /** "VII-A", atau "VII-A + VII-B" untuk jadwal gabungan. */
    classes: string;
    subject: string;
    meetings: number;
    jp: number;
};

type Totals = {
    subjects: number;
    classes: number;
    days: number;
    meetings: number;
    jp: number;
};

type RecapRow = Totals & {
    /** null = jadwal yang mapelnya belum punya pengampu. */
    employee_id: string | null;
    name: string;
    elsewhere_jp: number;
    details: Detail[];
};

type Props = BoardProps & {
    recap: { minutes_per_jp: number; rows: RecapRow[]; totals: Totals } | null;
};

const COLUMNS: { key: keyof Totals; label: string }[] = [
    { key: 'subjects', label: 'Mapel' },
    { key: 'classes', label: 'Kelas' },
    { key: 'days', label: 'Hari' },
    { key: 'meetings', label: 'Pertemuan' },
    { key: 'jp', label: 'JP' },
];

/**
 * Menu Jadwal pelajaran, rekap jam per minggu tiap guru (PRD-002 §28.4, AC-15c). Dihitung dari jadwal; pertemuan
 * yang terlaksana ada di Rekap presensi mengajar.
 */
export default function ScheduleBoardRecap({
    filters,
    options,
    recap,
    lessonSlots,
}: Props) {
    const rows = recap?.rows ?? [];
    const teacherUrl = (id: string) =>
        `/akademik/jadwal-pelajaran/guru?${boardQuery({ ...filters, guru: id })}`;

    return (
        <>
            <Head title="Rekap jam mengajar" />

            <div className="flex w-full flex-1 flex-col gap-4 p-4">
                <BoardHeader
                    view="rekap"
                    filters={filters}
                    options={options}
                    description="Jam mengajar tiap guru per minggu, dihitung dari jadwal."
                />

                {recap && rows.length === 0 && (
                    <BoardEmpty>
                        Belum ada guru yang mengampu mata pelajaran di lembaga
                        dan tahun ajaran ini.
                    </BoardEmpty>
                )}

                {recap && rows.length > 0 && (
                    <>
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <p className="text-sm text-muted-foreground">
                                {lessonSlots
                                    ? `1 jam pelajaran = 1 JP. Jadwal yang belum punya JP dihitung ${recap.minutes_per_jp} menit per JP.`
                                    : `${recap.minutes_per_jp} menit = 1 JP, dibulatkan ke bawah per pertemuan.`}{' '}
                                Jadwal gabungan dihitung satu pertemuan.
                            </p>
                            <Button asChild variant="outline">
                                <a
                                    href={`/akademik/jadwal-pelajaran/rekap/unduh?${boardQuery(filters)}`}
                                >
                                    <Download />
                                    Unduh .xlsx
                                </a>
                            </Button>
                        </div>

                        <RecapTable
                            rows={rows}
                            totals={recap.totals}
                            teacherUrl={teacherUrl}
                        />
                        <RecapCards
                            rows={rows}
                            totals={recap.totals}
                            teacherUrl={teacherUrl}
                        />
                    </>
                )}
            </div>
        </>
    );
}

type ListProps = {
    rows: RecapRow[];
    totals: Totals;
    teacherUrl: (id: string) => string;
};

function RecapTable({ rows, totals, teacherUrl }: ListProps) {
    const [open, setOpen] = useState<string[]>([]);
    const toggle = (key: string) =>
        setOpen((current) =>
            current.includes(key)
                ? current.filter((item) => item !== key)
                : [...current, key],
        );

    return (
        <div className="hidden overflow-x-auto rounded-xl border md:block">
            <table className="w-full text-left text-sm">
                <thead className="bg-muted/40">
                    <tr>
                        <th className="px-3 py-2 font-medium">Guru</th>
                        {COLUMNS.map((column) => (
                            <th
                                key={column.key}
                                className="px-3 py-2 text-right font-medium"
                            >
                                {column.label}
                            </th>
                        ))}
                        <th className="px-3 py-2 text-right font-medium">
                            JP di lembaga lain
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {rows.map((row) => {
                        const key = row.employee_id ?? '-';
                        const expanded = open.includes(key);

                        return (
                            <Fragment key={key}>
                                <tr>
                                    <td className="px-3 py-1.5">
                                        <div className="flex items-center gap-1">
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                className="size-8 shrink-0"
                                                aria-expanded={expanded}
                                                aria-label={`Rincian ${row.name}`}
                                                disabled={
                                                    row.details.length === 0
                                                }
                                                onClick={() => toggle(key)}
                                            >
                                                {expanded ? (
                                                    <ChevronDown />
                                                ) : (
                                                    <ChevronRight />
                                                )}
                                            </Button>
                                            <TeacherName
                                                row={row}
                                                teacherUrl={teacherUrl}
                                            />
                                        </div>
                                    </td>
                                    {COLUMNS.map((column) => (
                                        <td
                                            key={column.key}
                                            className={
                                                column.key === 'jp'
                                                    ? 'px-3 py-1.5 text-right font-medium tabular-nums'
                                                    : 'px-3 py-1.5 text-right tabular-nums'
                                            }
                                        >
                                            {row[column.key]}
                                        </td>
                                    ))}
                                    <td className="px-3 py-1.5 text-right text-muted-foreground tabular-nums">
                                        {row.elsewhere_jp || '–'}
                                    </td>
                                </tr>
                                {expanded && (
                                    <tr className="bg-muted/20">
                                        <td
                                            colSpan={COLUMNS.length + 2}
                                            className="py-2 pr-3 pl-12"
                                        >
                                            <DetailList details={row.details} />
                                        </td>
                                    </tr>
                                )}
                            </Fragment>
                        );
                    })}
                    <tr className="bg-muted/40 font-medium">
                        <td className="px-3 py-2">Jumlah</td>
                        {COLUMNS.map((column) => (
                            <td
                                key={column.key}
                                className="px-3 py-2 text-right tabular-nums"
                            >
                                {totals[column.key]}
                            </td>
                        ))}
                        <td />
                    </tr>
                </tbody>
            </table>
        </div>
    );
}

/** HP: kartu per guru. */
function RecapCards({ rows, totals, teacherUrl }: ListProps) {
    return (
        <ul className="space-y-3 md:hidden">
            {rows.map((row) => (
                <li
                    key={row.employee_id ?? '-'}
                    className="space-y-2 rounded-xl border p-3 text-sm"
                >
                    <div className="flex items-start justify-between gap-2">
                        <TeacherName row={row} teacherUrl={teacherUrl} />
                        <span className="shrink-0 font-medium tabular-nums">
                            {row.jp} JP
                        </span>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        {row.meetings} pertemuan · {row.subjects} mapel ·{' '}
                        {row.classes} kelas · {row.days} hari
                        {row.elsewhere_jp > 0 &&
                            ` · ${row.elsewhere_jp} JP di lembaga lain`}
                    </p>
                    {row.details.length > 0 && (
                        <details>
                            <summary className="cursor-pointer py-1 text-xs font-medium">
                                Rincian
                            </summary>
                            <DetailList details={row.details} />
                        </details>
                    )}
                </li>
            ))}
            <li className="flex justify-between gap-2 rounded-xl border bg-muted/40 p-3 text-sm font-medium">
                <span>Jumlah ({totals.meetings} pertemuan)</span>
                <span className="tabular-nums">{totals.jp} JP</span>
            </li>
        </ul>
    );
}

function TeacherName({
    row,
    teacherUrl,
}: {
    row: RecapRow;
    teacherUrl: (id: string) => string;
}) {
    return row.employee_id === null ? (
        <span className="text-amber-700 dark:text-amber-300">{row.name}</span>
    ) : (
        <Link
            href={teacherUrl(row.employee_id)}
            className="min-w-0 font-medium break-words underline-offset-4 hover:underline"
        >
            {row.name}
        </Link>
    );
}

function DetailList({ details }: { details: Detail[] }) {
    return (
        <ul className="space-y-1 text-sm">
            {details.map((detail) => (
                <li
                    key={`${detail.classes}-${detail.subject}`}
                    className="flex justify-between gap-3"
                >
                    <span className="min-w-0 break-words">
                        {detail.classes} — {detail.subject}
                    </span>
                    <span className="shrink-0 text-muted-foreground tabular-nums">
                        {detail.meetings} pertemuan, {detail.jp} JP
                    </span>
                </li>
            ))}
        </ul>
    );
}
