import { Head, Link, router } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    BookOpenCheck,
    ChevronRight,
    CircleCheck,
    ClipboardCheck,
    GraduationCap,
    School,
    UserPlus,
} from 'lucide-react';
import { useState } from 'react';
import type { UpcomingAgenda } from '@/components/academic/agenda-upcoming';
import { AgendaUpcoming } from '@/components/academic/agenda-upcoming';
import Heading from '@/components/heading';
import { selectClass } from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

type Option = { value: string; label: string };

type Grades = { final: number; total: number };

type Teaching = {
    total: number;
    held: number;
    recorded: number;
    need_substitute: number;
    holiday: string | null;
};

type Row = {
    id: string;
    name: string;
    year: string;
    term: string | null;
    students: number;
    new_students: number;
    classes: number;
    classes_without_homeroom: number;
    grades: Grades | null;
    teaching: Teaching;
};

type Summary = {
    students: number;
    new_students: number;
    classes: number;
    classes_without_homeroom: number;
    grades: Grades | null;
    teaching: Teaching;
    holiday_all: boolean;
};

type FollowUp = {
    kind: 'WALI_KELAS' | 'NILAI' | 'PENGGANTI' | 'BELUM_KELAS';
    title: string;
    detail: string;
    href: string;
    urgent: boolean;
};

type Props = {
    filters: { lembaga: string | null };
    options: { organizations: Option[] };
    today: string;
    rows: Row[];
    summary: Summary;
    canCreate: boolean;
    followUps: FollowUp[];
    /** Agenda 14 hari ke depan, maks. 5 (PRD-002 §24.4). */
    agenda: UpcomingAgenda[];
};

const BASE_URL = '/akademik/dashboard';

const numberFormat = new Intl.NumberFormat('id-ID');

function percent(part: number, whole: number): number | null {
    return whole === 0 ? null : Math.round((part / whole) * 1000) / 10;
}

function percentText(value: number | null): string {
    return value === null
        ? '–'
        : `${value.toLocaleString('id-ID', { maximumFractionDigits: 1 })}%`;
}

/**
 * Dashboard Akademik (PRD-002 §23, AC-10a): kartu angka & tabel per lembaga untuk tahun ajaran dan
 * semester berjalan. Semua angka dihitung server dari data yang sudah ada, sesuai cakupan pengguna.
 */
export default function AcademicDashboardPage({
    filters,
    options,
    rows,
    summary,
    canCreate,
    followUps,
    agenda,
}: Props) {
    const lembagaQuery = filters.lembaga ? `?lembaga=${filters.lembaga}` : '';
    const terms = Array.from(
        new Set(
            rows
                .filter((row) => row.term)
                .map((row) => `${row.term} ${row.year}`),
        ),
    );
    const scope =
        filters.lembaga === null
            ? `Semua lembaga (${rows.length})`
            : (rows[0]?.name ?? 'Lembaga');
    const grades = summary.grades;
    const gradesPercent = grades ? percent(grades.final, grades.total) : null;
    const teaching = summary.teaching;
    const teachingPercent = percent(teaching.held, teaching.total);
    // Lembaga berisi lebih dulu (siswa terbanyak); yang belum punya siswa & kelas disembunyikan dulu.
    const [showEmpty, setShowEmpty] = useState(false);
    const isEmpty = (row: Row) => row.students === 0 && row.classes === 0;
    const sorted = [...rows].sort(
        (a, b) => b.students - a.students || a.name.localeCompare(b.name, 'id'),
    );
    const emptyCount = sorted.filter(isEmpty).length;
    const visibleRows = showEmpty
        ? sorted
        : sorted.filter((row) => !isEmpty(row));

    return (
        <>
            <Head title="Dashboard akademik" />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                    <Heading
                        title="Dashboard akademik"
                        description={`Ringkasan ${scope.toLowerCase().startsWith('semua') ? 'semua lembaga' : scope}${terms.length === 1 ? ` · ${terms[0]}` : ' · semester berjalan'}.`}
                    />
                    <div className="flex flex-col gap-2 sm:flex-row sm:items-end">
                        <div className="grid gap-1.5">
                            <Label htmlFor="f-lembaga">Lembaga</Label>
                            <select
                                id="f-lembaga"
                                className={selectClass}
                                value={filters.lembaga ?? ''}
                                onChange={(event) =>
                                    router.get(
                                        BASE_URL,
                                        event.target.value
                                            ? { lembaga: event.target.value }
                                            : {},
                                        { preserveState: false, replace: true },
                                    )
                                }
                            >
                                <option value="">
                                    Semua lembaga (
                                    {options.organizations.length})
                                </option>
                                {options.organizations.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        {canCreate && (
                            <Button asChild>
                                <Link href="/siswa/tambah">
                                    <UserPlus />
                                    Tambah siswa
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                {rows.length === 0 ? (
                    <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                        Belum ada lembaga dengan tahun ajaran berjalan yang bisa
                        Anda lihat dari lembaga kerja ini.
                    </p>
                ) : (
                    <>
                        <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
                            <StatCard
                                icon={GraduationCap}
                                label="Siswa aktif"
                                value={numberFormat.format(summary.students)}
                                note={`+${numberFormat.format(summary.new_students)} masuk tahun ajaran ini`}
                                href={`/siswa${lembagaQuery}`}
                            />
                            <StatCard
                                icon={School}
                                label="Kelas"
                                value={numberFormat.format(summary.classes)}
                                note={
                                    summary.classes_without_homeroom > 0
                                        ? `${summary.classes_without_homeroom} belum punya wali kelas aktif`
                                        : 'Semua kelas punya wali kelas aktif'
                                }
                                warning={summary.classes_without_homeroom > 0}
                                href="/kelas"
                            />
                            <StatCard
                                icon={BookOpenCheck}
                                label="Kesiapan nilai rapor"
                                value={percentText(gradesPercent)}
                                note={
                                    grades === null
                                        ? 'Semester belum dimulai'
                                        : grades.total === 0
                                          ? 'Belum ada mapel di kelas'
                                          : `${grades.total - grades.final} dari ${grades.total} lembar belum Final`
                                }
                                warning={
                                    grades !== null &&
                                    grades.total - grades.final > 0
                                }
                            />
                            <StatCard
                                icon={ClipboardCheck}
                                label="Presensi mengajar hari ini"
                                value={
                                    summary.holiday_all
                                        ? 'Libur'
                                        : percentText(teachingPercent)
                                }
                                note={
                                    summary.holiday_all
                                        ? 'Tidak ada pertemuan hari ini'
                                        : teaching.total === 0
                                          ? 'Tidak ada pertemuan terjadwal'
                                          : `${teaching.recorded} dari ${teaching.total} sudah dicatat${teaching.need_substitute > 0 ? ` · ${teaching.need_substitute} perlu pengganti` : ''}`
                                }
                                warning={teaching.need_substitute > 0}
                                href={
                                    filters.lembaga
                                        ? `/akademik/presensi-mengajar?lembaga=${filters.lembaga}`
                                        : '/akademik/presensi-mengajar'
                                }
                            />
                        </div>

                        <div className="grid gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] xl:items-start">
                            <div className="min-w-0 space-y-5">
                                <section className="min-w-0 space-y-4 rounded-xl border p-5">
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        <div className="space-y-0.5">
                                            <h2 className="text-lg font-semibold">
                                                Sebaran siswa & kesiapan rapor
                                                per lembaga
                                            </h2>
                                            <p className="text-sm text-muted-foreground">
                                                Tahun ajaran & semester berjalan
                                                kalender tiap lembaga.
                                            </p>
                                        </div>
                                    </div>

                                    {/* Desktop: tabel. */}
                                    <div className="hidden overflow-x-auto rounded-lg border md:block">
                                        <table className="w-full text-sm">
                                            <thead className="border-b bg-muted/50 text-left text-xs tracking-wide text-muted-foreground uppercase">
                                                <tr>
                                                    <th className="px-4 py-3 font-medium">
                                                        Lembaga
                                                    </th>
                                                    <th className="px-4 py-3 text-right font-medium">
                                                        Siswa aktif
                                                    </th>
                                                    <th className="px-4 py-3 text-right font-medium">
                                                        Kelas
                                                    </th>
                                                    <th className="px-4 py-3 font-medium">
                                                        Progres nilai
                                                    </th>
                                                    <th className="px-4 py-3 font-medium">
                                                        Mengajar hari ini
                                                    </th>
                                                    <th className="px-4 py-3 text-right font-medium">
                                                        <span className="sr-only">
                                                            Aksi
                                                        </span>
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {visibleRows.map((row) => (
                                                    <tr
                                                        key={row.id}
                                                        className="hover:bg-muted/30"
                                                    >
                                                        <td className="px-4 py-3">
                                                            <p className="font-semibold">
                                                                {row.name}
                                                            </p>
                                                            <p className="text-xs text-muted-foreground">
                                                                {row.term
                                                                    ? `${row.term} · ${row.year}`
                                                                    : row.year}
                                                            </p>
                                                        </td>
                                                        <td className="px-4 py-3 text-right font-mono tabular-nums">
                                                            {numberFormat.format(
                                                                row.students,
                                                            )}
                                                        </td>
                                                        <td className="px-4 py-3 text-right font-mono tabular-nums">
                                                            {row.classes}
                                                            {row.classes_without_homeroom >
                                                                0 && (
                                                                <span className="block font-sans text-xs text-amber-700 dark:text-amber-300">
                                                                    {
                                                                        row.classes_without_homeroom
                                                                    }{' '}
                                                                    tanpa wali
                                                                </span>
                                                            )}
                                                        </td>
                                                        <td className="px-4 py-3">
                                                            <GradesBadge
                                                                grades={
                                                                    row.grades
                                                                }
                                                                classes={
                                                                    row.classes
                                                                }
                                                            />
                                                        </td>
                                                        <td className="px-4 py-3">
                                                            <TeachingText
                                                                teaching={
                                                                    row.teaching
                                                                }
                                                            />
                                                        </td>
                                                        <td className="px-4 py-3 text-right">
                                                            <Button
                                                                variant="ghost"
                                                                size="sm"
                                                                asChild
                                                            >
                                                                <Link
                                                                    href={`/kelas?lembaga=${row.id}`}
                                                                >
                                                                    Kelola
                                                                </Link>
                                                            </Button>
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>

                                    {/* HP: kartu per lembaga. */}
                                    <ul className="grid gap-3 md:hidden">
                                        {visibleRows.map((row) => (
                                            <li key={row.id}>
                                                <Link
                                                    href={`/kelas?lembaga=${row.id}`}
                                                    className="block space-y-2 rounded-lg border p-4 hover:bg-muted/30"
                                                >
                                                    <div className="flex items-start justify-between gap-2">
                                                        <p className="font-semibold">
                                                            {row.name}
                                                        </p>
                                                        <GradesBadge
                                                            grades={row.grades}
                                                            classes={
                                                                row.classes
                                                            }
                                                        />
                                                    </div>
                                                    <p className="font-mono text-xs text-muted-foreground">
                                                        {numberFormat.format(
                                                            row.students,
                                                        )}{' '}
                                                        siswa · {row.classes}{' '}
                                                        kelas
                                                        {row.classes_without_homeroom >
                                                        0
                                                            ? ` (${row.classes_without_homeroom} tanpa wali)`
                                                            : ''}
                                                    </p>
                                                    <TeachingText
                                                        teaching={row.teaching}
                                                    />
                                                </Link>
                                            </li>
                                        ))}
                                    </ul>

                                    {visibleRows.length === 0 && (
                                        <p className="text-sm text-muted-foreground">
                                            Belum ada siswa maupun kelas di
                                            lembaga ini.
                                        </p>
                                    )}
                                    {emptyCount > 0 && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() =>
                                                setShowEmpty(!showEmpty)
                                            }
                                            className="h-auto py-2 text-left whitespace-normal"
                                        >
                                            {showEmpty
                                                ? `Sembunyikan ${emptyCount} lembaga yang belum ada siswa & kelas`
                                                : `Tampilkan ${emptyCount} lembaga yang belum ada siswa & kelas`}
                                        </Button>
                                    )}
                                </section>
                                <AgendaUpcoming
                                    title="Agenda 14 hari ke depan"
                                    events={agenda}
                                    empty="Belum ada agenda dalam 14 hari ke depan."
                                    href={
                                        filters.lembaga
                                            ? `/akademik/agenda?lembaga=${filters.lembaga}`
                                            : '/akademik/agenda'
                                    }
                                />
                            </div>

                            <FollowUpPanel items={followUps} />
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

function StatCard({
    icon: Icon,
    label,
    value,
    note,
    warning = false,
    href,
}: {
    icon: LucideIcon;
    label: string;
    value: string;
    note: string;
    warning?: boolean;
    href?: string;
}) {
    const body = (
        <>
            <div className="flex items-start justify-between gap-2">
                <p className="text-xs text-muted-foreground sm:text-sm">
                    {label}
                </p>
                <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-accent text-accent-foreground">
                    <Icon className="size-4" />
                </span>
            </div>
            <p className="text-2xl font-semibold tabular-nums sm:text-3xl">
                {value}
            </p>
            <p
                className={cn(
                    'text-xs',
                    warning
                        ? 'text-amber-700 dark:text-amber-300'
                        : 'text-muted-foreground',
                )}
            >
                {note}
            </p>
        </>
    );

    const className = 'flex flex-col gap-1.5 rounded-xl border p-4';

    return href ? (
        <Link href={href} className={cn(className, 'hover:bg-muted/30')}>
            {body}
        </Link>
    ) : (
        <div className={className}>{body}</div>
    );
}

function GradesBadge({
    grades,
    classes,
}: {
    grades: Grades | null;
    classes: number;
}) {
    if (classes === 0) {
        return (
            <span className="text-xs text-muted-foreground">
                Belum ada kelas
            </span>
        );
    }

    if (grades === null) {
        return <span className="text-xs text-muted-foreground">–</span>;
    }

    if (grades.total === 0) {
        return (
            <span className="text-xs text-muted-foreground">
                Belum ada mapel
            </span>
        );
    }

    const value = percent(grades.final, grades.total);
    const done = grades.final === grades.total;

    return (
        <Badge variant={done ? 'default' : 'secondary'} className="shrink-0">
            {percentText(value)} Final
        </Badge>
    );
}

function TeachingText({ teaching }: { teaching: Teaching }) {
    if (teaching.holiday) {
        return (
            <p className="text-sm text-muted-foreground">
                Libur: {teaching.holiday}
            </p>
        );
    }

    if (teaching.total === 0) {
        return (
            <p className="text-sm text-muted-foreground">Tidak ada pertemuan</p>
        );
    }

    return (
        <p className="text-sm">
            <span className="font-medium tabular-nums">
                {teaching.held}/{teaching.total}
            </span>{' '}
            <span className="text-muted-foreground">terlaksana</span>
            {teaching.need_substitute > 0 && (
                <span className="block text-xs text-amber-700 dark:text-amber-300">
                    {teaching.need_substitute} perlu pengganti
                </span>
            )}
        </p>
    );
}

const FOLLOW_UP_LABEL: Record<FollowUp['kind'], string> = {
    WALI_KELAS: 'Wali kelas',
    NILAI: 'Nilai',
    PENGGANTI: 'Pengganti',
    BELUM_KELAS: 'Kelas',
};

const FOLLOW_UP_LIMIT = 10;

/** Perlu tindak lanjut (PRD-002 §23.3, AC-10b): maks. 10 butir, sisanya lewat "Tampilkan semua". */
function FollowUpPanel({ items }: { items: FollowUp[] }) {
    const [showAll, setShowAll] = useState(false);
    const shown = showAll ? items : items.slice(0, FOLLOW_UP_LIMIT);

    return (
        <section className="space-y-4 rounded-xl border p-5">
            <div className="flex items-center justify-between gap-2">
                <h2 className="text-lg font-semibold">Perlu tindak lanjut</h2>
                {items.length > 0 && (
                    <Badge variant="secondary" className="tabular-nums">
                        {items.length}
                    </Badge>
                )}
            </div>

            {items.length === 0 ? (
                <div className="flex flex-col items-center gap-2 py-6 text-center">
                    <span className="flex size-10 items-center justify-center rounded-full bg-accent text-accent-foreground">
                        <CircleCheck className="size-5" />
                    </span>
                    <p className="text-sm text-muted-foreground">
                        Tidak ada yang perlu ditindaklanjuti.
                    </p>
                </div>
            ) : (
                <ul className="space-y-2">
                    {shown.map((item, index) => (
                        <li key={`${item.kind}-${item.href}-${index}`}>
                            <Link
                                href={item.href}
                                className="group flex items-start gap-3 rounded-lg border p-3 hover:bg-muted/30"
                            >
                                <div className="min-w-0 flex-1 space-y-1">
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <Badge
                                            variant={
                                                item.urgent
                                                    ? 'destructive'
                                                    : 'outline'
                                            }
                                        >
                                            {FOLLOW_UP_LABEL[item.kind]}
                                        </Badge>
                                    </div>
                                    <p className="text-sm font-semibold">
                                        {item.title}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {item.detail}
                                    </p>
                                </div>
                                <ChevronRight className="mt-1 size-4 shrink-0 text-muted-foreground group-hover:text-primary" />
                            </Link>
                        </li>
                    ))}
                </ul>
            )}

            {items.length > FOLLOW_UP_LIMIT && (
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={() => setShowAll(!showAll)}
                >
                    {showAll
                        ? 'Tampilkan lebih sedikit'
                        : `Tampilkan semua (${items.length})`}
                </Button>
            )}
        </section>
    );
}
