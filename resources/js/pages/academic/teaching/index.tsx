import { Form, Head, Link, router } from '@inertiajs/react';
import {
    CalendarClock,
    ChartColumn,
    Pencil,
    UserRoundSearch,
} from 'lucide-react';
import { useState } from 'react';
import {
    ReasonSelect,
    SubstituteSelect,
} from '@/components/academic/substitute-fields';
import type {
    SubstituteCandidate,
    TeachingLesson,
} from '@/components/academic/teaching';
import {
    describeRecord,
    displayTime,
    formatTeachingDate,
    recordedByLabel,
    TEACHING_STATUS_CLASS,
} from '@/components/academic/teaching';
import Heading from '@/components/heading';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { selectClass } from '@/components/native-select';
import { cn } from '@/lib/utils';

type Option = { value: string; label: string };

type Props = {
    organizations: Option[];
    organization: Option;
    manages: boolean;
    date: string;
    today: string;
    holiday: string | null;
    lessons: TeachingLesson[];
    canRecord: boolean;
    /** Nama guru piket tanggal itu. */
    duty: string[];
    /** Calon pengganti per pertemuan (kunci = lesson.key). */
    candidates: Record<string, SubstituteCandidate[]>;
    reasons: Option[];
    noteMax: number;
};

const BASE_URL = '/akademik/presensi-mengajar';

/**
 * Presensi mengajar per lembaga & tanggal (PRD-002 §20.2, AC-6a): guru piket hari ini, Operator
 * Akademik, dan Kepala Lembaga mencatat Mengajar / Digantikan / Kosong. Semua aturan dicek server.
 * Tata letak UX-6e (prototipe): kartu ringkasan, tabel di desktop, kartu di HP.
 */
export default function TeachingIndex(props: Props) {
    const [editingKey, setEditingKey] = useState<string | null>(null);
    const go = (query: { lembaga?: string; tanggal?: string }) =>
        router.get(
            BASE_URL,
            {
                lembaga: query.lembaga ?? props.organization.value,
                tanggal: query.tanggal ?? props.date,
            },
            { preserveState: false, replace: true },
        );

    // Ringkasan dihitung dari pertemuan yang sudah dimuat (tanpa data baru).
    const total = props.lessons.length;
    const recorded = props.lessons.filter((lesson) => lesson.record).length;
    const held = props.lessons.filter(
        (lesson) =>
            lesson.record?.status === 'MENGAJAR' ||
            lesson.record?.status === 'DIGANTIKAN',
    ).length;
    const empty = props.lessons.filter(
        (lesson) => lesson.record?.status === 'KOSONG',
    ).length;
    const needSubstitute = props.lessons.filter(
        (lesson) => lesson.leave !== null && lesson.record === null,
    ).length;
    const editing = props.lessons.find((lesson) => lesson.key === editingKey);
    const canEdit = (lesson: TeachingLesson) =>
        props.canRecord && lesson.entry_id !== null;

    return (
        <>
            <Head title="Presensi mengajar" />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                    <Heading
                        title="Presensi mengajar"
                        description="Catat setiap pertemuan: guru mengajar, digantikan guru lain, atau kosong. Guru juga bisa menandai sendiri dari Kelas saya."
                    />
                    <div className="grid grid-cols-[repeat(auto-fit,minmax(10rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                        <Button variant="outline" asChild>
                            <Link
                                href={`/akademik/perlu-pengganti?lembaga=${props.organization.value}`}
                            >
                                <UserRoundSearch />
                                Perlu pengganti
                            </Link>
                        </Button>
                        {props.manages && (
                            <Button variant="outline" asChild>
                                <Link
                                    href={`/akademik/jadwal-piket?lembaga=${props.organization.value}`}
                                >
                                    <CalendarClock />
                                    Jadwal piket
                                </Link>
                            </Button>
                        )}
                        {props.manages && (
                            <Button variant="outline" asChild>
                                <Link
                                    href={`/akademik/rekap-mengajar?lembaga=${props.organization.value}`}
                                >
                                    <ChartColumn />
                                    Rekap bulanan
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                <div className="grid gap-3 rounded-xl border p-4 sm:grid-cols-2">
                    <div className="grid gap-1.5">
                        <Label htmlFor="lembaga">Lembaga</Label>
                        <select
                            id="lembaga"
                            className={selectClass}
                            value={props.organization.value}
                            onChange={(event) =>
                                go({ lembaga: event.target.value })
                            }
                        >
                            {props.organizations.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="tanggal">Tanggal</Label>
                        <Input
                            id="tanggal"
                            type="date"
                            value={props.date}
                            max={props.today}
                            disabled={!props.manages}
                            onChange={(event) =>
                                event.target.value &&
                                go({ tanggal: event.target.value })
                            }
                        />
                    </div>
                    <p className="text-sm text-muted-foreground sm:col-span-2">
                        Guru piket:{' '}
                        <span className="font-medium text-foreground">
                            {props.duty.length === 0
                                ? 'belum diatur'
                                : props.duty.join(', ')}
                        </span>
                        {!props.manages &&
                            ' · Anda guru piket hari ini; hanya bisa mencatat pertemuan hari ini.'}
                    </p>
                </div>

                {!props.holiday && total > 0 && (
                    <div className="grid grid-cols-3 gap-3">
                        <StatCard
                            label="Jadwal"
                            value={`${total}`}
                            unit="pertemuan"
                            note={formatTeachingDate(props.date)}
                        />
                        <StatCard
                            label="Terlaksana"
                            value={`${held}`}
                            unit="pertemuan"
                            note={`${recorded} dari ${total} sudah dicatat`}
                            tone="primary"
                        />
                        <StatCard
                            label="Belum dicatat / kosong"
                            value={`${total - recorded + empty}`}
                            unit="pertemuan"
                            note={
                                needSubstitute > 0
                                    ? `${needSubstitute} perlu guru pengganti`
                                    : `${empty} kosong`
                            }
                            tone={
                                total - recorded + empty > 0
                                    ? 'warning'
                                    : undefined
                            }
                        />
                    </div>
                )}

                {props.holiday ? (
                    <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                        Libur: {props.holiday}. Tidak ada pertemuan.
                    </p>
                ) : total === 0 ? (
                    <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                        Tidak ada pertemuan terjadwal di lembaga ini pada
                        tanggal tersebut.
                    </p>
                ) : (
                    <>
                        {/* Desktop: tabel. */}
                        <div className="hidden overflow-x-auto rounded-xl border md:block">
                            <table className="w-full text-sm">
                                <thead className="border-b bg-muted/50 text-left text-xs tracking-wide text-muted-foreground uppercase">
                                    <tr>
                                        <th className="px-4 py-3 font-medium">
                                            Jam
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Kelas
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Mata pelajaran
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Pengampu
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Status
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Keterangan
                                        </th>
                                        {props.canRecord && (
                                            <th className="px-4 py-3 text-right font-medium">
                                                <span className="sr-only">
                                                    Aksi
                                                </span>
                                            </th>
                                        )}
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {props.lessons.map((lesson) => (
                                        <tr
                                            key={lesson.key}
                                            className="align-top hover:bg-muted/30"
                                        >
                                            <td className="px-4 py-3 font-mono text-xs whitespace-nowrap">
                                                {displayTime(lesson.start)}–
                                                {displayTime(lesson.end)}
                                            </td>
                                            <td className="px-4 py-3 font-semibold">
                                                {lesson.class_name}
                                                {lesson.grouped && (
                                                    <GroupedNote />
                                                )}
                                            </td>
                                            <td className="px-4 py-3">
                                                {lesson.subject}
                                            </td>
                                            <td className="px-4 py-3">
                                                <TeacherText lesson={lesson} />
                                            </td>
                                            <td className="px-4 py-3">
                                                <StatusBadge lesson={lesson} />
                                            </td>
                                            <td className="max-w-72 px-4 py-3">
                                                <NoteText lesson={lesson} />
                                            </td>
                                            {props.canRecord && (
                                                <td className="px-4 py-3 text-right">
                                                    {canEdit(lesson) && (
                                                        <RecordButton
                                                            lesson={lesson}
                                                            onClick={() =>
                                                                setEditingKey(
                                                                    lesson.key,
                                                                )
                                                            }
                                                        />
                                                    )}
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {/* HP: kartu. */}
                        <ul className="grid gap-3 md:hidden">
                            {props.lessons.map((lesson) => (
                                <li
                                    key={lesson.key}
                                    className={cn(
                                        'space-y-2 rounded-xl border p-4 text-sm',
                                        (lesson.record?.status === 'KOSONG' ||
                                            (lesson.leave !== null &&
                                                lesson.record === null)) &&
                                            'border-destructive/50',
                                    )}
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <p className="font-mono text-xs text-muted-foreground">
                                            {displayTime(lesson.start)}–
                                            {displayTime(lesson.end)}
                                        </p>
                                        <StatusBadge lesson={lesson} />
                                    </div>
                                    <p className="font-semibold">
                                        {lesson.subject} — {lesson.class_name}
                                    </p>
                                    {lesson.grouped && <GroupedNote />}
                                    <TeacherText lesson={lesson} />
                                    {(lesson.record || canEdit(lesson)) && (
                                        <div className="flex items-end justify-between gap-3 border-t pt-2">
                                            <div className="min-w-0">
                                                <NoteText lesson={lesson} />
                                            </div>
                                            {canEdit(lesson) && (
                                                <RecordButton
                                                    lesson={lesson}
                                                    onClick={() =>
                                                        setEditingKey(
                                                            lesson.key,
                                                        )
                                                    }
                                                />
                                            )}
                                        </div>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </>
                )}

                {editing && canEdit(editing) && (
                    <LessonDialog
                        key={editing.key}
                        lesson={editing}
                        onClose={() => setEditingKey(null)}
                        {...props}
                    />
                )}
            </div>
        </>
    );
}

function StatCard({
    label,
    value,
    unit,
    note,
    tone,
}: {
    label: string;
    value: string;
    unit: string;
    note: string;
    tone?: 'primary' | 'warning';
}) {
    return (
        <div className="rounded-xl border p-3 sm:p-4">
            <p className="text-xs text-muted-foreground sm:text-sm">{label}</p>
            <p
                className={cn(
                    'mt-1 text-2xl font-semibold tabular-nums sm:text-3xl',
                    tone === 'primary' && 'text-primary',
                    tone === 'warning' && 'text-amber-700 dark:text-amber-300',
                )}
            >
                {value}{' '}
                <span className="hidden text-base font-normal text-muted-foreground sm:inline">
                    {unit}
                </span>
            </p>
            <p className="mt-1 hidden text-xs text-muted-foreground sm:block">
                {note}
            </p>
        </div>
    );
}

/** Jadwal gabungan (AC-12b): dicatat sekali untuk semua kelasnya. */
function GroupedNote() {
    return (
        <span
            title="Jadwal gabungan: dicatat sekali untuk semua kelasnya"
            className="mt-0.5 block w-fit rounded-full bg-accent px-2 py-0.5 text-xs font-medium text-accent-foreground"
        >
            Gabungan
        </span>
    );
}

function TeacherText({ lesson }: { lesson: TeachingLesson }) {
    return (
        <div className="space-y-0.5">
            <p
                className={cn(
                    'font-medium',
                    lesson.record?.status === 'DIGANTIKAN' &&
                        'text-amber-700 dark:text-amber-300',
                )}
            >
                {lesson.teacher?.name ?? 'Belum ada pengampu'}
            </p>
            {lesson.leave && (
                <p className="text-xs text-amber-700 dark:text-amber-300">
                    Cuti ({lesson.leave}) — perlu guru pengganti
                </p>
            )}
        </div>
    );
}

function StatusBadge({ lesson }: { lesson: TeachingLesson }) {
    if (!lesson.record) {
        return (
            <Badge
                variant="outline"
                className="border-dashed text-muted-foreground"
            >
                Belum dicatat
            </Badge>
        );
    }

    return (
        <Badge
            variant="outline"
            className={cn(
                'whitespace-normal',
                TEACHING_STATUS_CLASS[lesson.record.status],
            )}
        >
            {lesson.record.status_label}
        </Badge>
    );
}

/** Pengganti / alasan, keterangan, dan siapa yang mencatat. */
function NoteText({ lesson }: { lesson: TeachingLesson }) {
    if (!lesson.record) {
        return <p className="text-muted-foreground">—</p>;
    }

    const detail = describeRecord(lesson.record);

    return (
        <div className="space-y-0.5">
            {detail !== lesson.record.status_label && <p>{detail}</p>}
            {lesson.record.note && (
                <p className="break-words text-muted-foreground">
                    {lesson.record.note}
                </p>
            )}
            <p className="text-xs text-muted-foreground">
                Dicatat {recordedByLabel(lesson.record)}
            </p>
        </div>
    );
}

function RecordButton({
    lesson,
    onClick,
}: {
    lesson: TeachingLesson;
    onClick: () => void;
}) {
    return (
        <Button
            type="button"
            size="sm"
            variant="outline"
            onClick={onClick}
            className="shrink-0"
        >
            <Pencil />
            {lesson.record ? 'Ubah' : 'Catat'}
        </Button>
    );
}

/** Pop-up catat/ubah satu pertemuan (dipasang di luar tabel). */
function LessonDialog({
    lesson,
    onClose,
    candidates,
    reasons,
    noteMax,
    date,
}: Props & { lesson: TeachingLesson; onClose: () => void }) {
    const [status, setStatus] = useState<string>(
        lesson.record?.status ?? (lesson.leave ? 'DIGANTIKAN' : 'MENGAJAR'),
    );

    return (
        <FormDialog
            open
            onOpenChange={(open) => !open && onClose()}
            title={`${lesson.subject} · ${lesson.class_name}`}
            description="Catat apakah pertemuan ini terlaksana, digantikan, atau kosong."
        >
            <Form
                action={`${BASE_URL}/${lesson.entry_id}`}
                method="post"
                errorBag={`lesson-${lesson.key}`}
                options={{ preserveScroll: true }}
                onSuccess={onClose}
                className="space-y-3"
            >
                {({ processing, errors }) => (
                    <>
                        <input type="hidden" name="date" value={date} />
                        <InputError message={errors.form ?? errors.date} />
                        <div
                            role="radiogroup"
                            aria-label="Status"
                            className="grid grid-cols-[repeat(auto-fit,minmax(8rem,1fr))] gap-2"
                        >
                            {(
                                [
                                    ['MENGAJAR', 'Mengajar'],
                                    ['DIGANTIKAN', 'Digantikan'],
                                    ['KOSONG', 'Kosong'],
                                ] as const
                            ).map(([value, label]) => (
                                <label
                                    key={value}
                                    className={
                                        'flex min-h-10 cursor-pointer items-center gap-2 rounded-md border px-3 ' +
                                        (status === value
                                            ? 'border-primary bg-accent'
                                            : 'hover:bg-muted')
                                    }
                                >
                                    <input
                                        type="radio"
                                        name="status"
                                        value={value}
                                        checked={status === value}
                                        onChange={() => setStatus(value)}
                                        className="size-4 accent-foreground"
                                    />
                                    {label}
                                </label>
                            ))}
                        </div>

                        {status !== 'MENGAJAR' && (
                            <div className="grid gap-3 sm:grid-cols-2">
                                {status === 'DIGANTIKAN' && (
                                    <SubstituteSelect
                                        id={`sub-${lesson.key}`}
                                        candidates={
                                            candidates[lesson.key] ?? []
                                        }
                                        defaultValue={
                                            lesson.record?.substitute?.id ?? ''
                                        }
                                        error={errors.substitute_employee_id}
                                    />
                                )}
                                <ReasonSelect
                                    id={`reason-${lesson.key}`}
                                    reasons={reasons}
                                    defaultValue={
                                        lesson.record?.reason ??
                                        (lesson.leave ? 'CUTI' : '')
                                    }
                                    error={errors.absence_reason}
                                />
                            </div>
                        )}

                        <div className="grid gap-1.5">
                            <Label htmlFor={`note-${lesson.key}`}>
                                Keterangan (opsional)
                            </Label>
                            <Input
                                id={`note-${lesson.key}`}
                                name="note"
                                maxLength={noteMax}
                                defaultValue={lesson.record?.note ?? ''}
                            />
                            <InputError message={errors.note} />
                        </div>

                        <div className="grid grid-cols-[repeat(auto-fit,minmax(8rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                            <Button type="submit" disabled={processing}>
                                {processing ? 'Menyimpan…' : 'Simpan'}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={onClose}
                            >
                                Batal
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </FormDialog>
    );
}
