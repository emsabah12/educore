import { Form, Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, CircleAlert, RotateCcw } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Option = { value: string; label: string };

type Student = {
    enrollment_id: string;
    student_id: string;
    name: string;
    gender: string | null;
    nisn: string | null;
    student_number: string | null;
    status: string;
    note: string | null;
    /** Jam tap kartu di kios (PRD-009 KR-2), mis. "06.52". */
    tapped_at: string | null;
};

type ClassInfo = {
    id: string;
    name: string;
    organization: string;
    year: string;
};

type Sheet = {
    students: Student[];
    session: {
        recorded_by: string | null;
        updated_at: string | null;
        /** Dibuat dari tap kartu di kios dan belum disimpan wali kelas. */
        from_kiosk: boolean;
        tapped: number;
    } | null;
};

type Props = {
    class: ClassInfo;
    /** Terisi = presensi per pertemuan (AC-4c). */
    lesson: {
        id: string;
        subject: string;
        day: number;
        day_label: string;
        start: string;
        end: string;
        teacher: string | null;
    } | null;
    /** Pesan bila jenis presensi ini tidak dipakai lembaga (mode berbeda). */
    blocked: string | null;
    window: { min: string; max: string } | null;
    date: string | null;
    sheet: Sheet | null;
    /** Jadwal gabungan (AC-12c): siswa semua kelas gabungan, per kelas; disimpan sekaligus. */
    group: { class: ClassInfo; entry_id: string; sheet: Sheet }[] | null;
    /** Alasan libur bila tanggal ini hari libur (PRD-002 §18 P4); tetap boleh diisi. */
    holiday: string | null;
    statuses: Option[];
    asHomeroom: boolean;
    homeroomDays: number;
    /** Diisi guru pengganti untuk pertemuan yang ia gantikan (AC-6b-2). */
    asSubstitute?: boolean;
    noteMax: number;
    baseUrl: string;
    backUrl: string;
    backLabel: string;
};

const PRESENT = 'H';

const dateFormat = new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});
const stampFormat = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium',
    timeStyle: 'short',
});

/** "07:00" → "07.00" (penulisan jam di Indonesia). */
function displayTime(value: string): string {
    return value.replace(':', '.');
}

function formatDate(value: string): string {
    const [year, month, day] = value.split('-').map(Number);

    return dateFormat.format(new Date(year, month - 1, day));
}

/** Warna tombol status yang terpilih; kode tetap tertulis agar tidak bergantung pada warna. */
const activeClass: Record<string, string> = {
    H: 'border-emerald-600 bg-emerald-600 text-white',
    S: 'border-sky-600 bg-sky-600 text-white',
    I: 'border-amber-500 bg-amber-500 text-white',
    A: 'border-red-600 bg-red-600 text-white',
};

/**
 * Lembar presensi harian satu kelas (PRD-002 §17 AC-4a). Semua siswa awalnya Hadir; tandai yang
 * Sakit/Izin/Alpa lalu simpan semua sekaligus. Aturan tanggal & daftar siswa dicek server.
 * Pertemuan jadwal gabungan (§25.5 AC-12c): siswa semua kelas gabungan dalam satu lembar, per kelas.
 */
export default function AttendanceSheet(props: Props) {
    const {
        class: item,
        lesson,
        window,
        date,
        asHomeroom,
        homeroomDays,
    } = props;
    const className = props.group
        ? props.group.map((member) => member.class.name).join(', ')
        : item.name;
    const title = lesson
        ? `Presensi ${className} · ${lesson.subject}`
        : `Presensi ${className}`;

    return (
        <>
            <Head title={title} />

            <div className="flex w-full flex-1 flex-col gap-4 p-4">
                <div>
                    <Link
                        href={props.backUrl}
                        className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft className="size-4" />
                        {props.backLabel}
                    </Link>
                </div>

                <Heading
                    title={title}
                    description={
                        lesson
                            ? `${props.group ? 'Pelajaran gabungan · ' : ''}${item.organization} · ${lesson.day_label} ${displayTime(lesson.start)}–${displayTime(lesson.end)}${lesson.teacher ? ` · ${lesson.teacher}` : ''}`
                            : `${item.organization} · Tahun ajaran ${item.year}`
                    }
                />

                {props.blocked ? (
                    <Notice>{props.blocked}</Notice>
                ) : window === null || date === null || props.sheet === null ? (
                    <Notice>
                        {lesson
                            ? `Tidak ada tanggal hari ${lesson.day_label} yang bisa diisi untuk jadwal ini (tahun ajaran sudah lewat, belum mulai, atau di luar batas hari).`
                            : 'Presensi kelas ini tidak bisa diisi: tahun ajarannya sudah lewat atau belum mulai.'}
                    </Notice>
                ) : (
                    <>
                        <div className="grid grid-cols-[repeat(auto-fit,minmax(14rem,1fr))] items-end gap-3 rounded-xl border p-4">
                            <div className="grid gap-1.5">
                                <Label htmlFor="att-date">Tanggal</Label>
                                <Input
                                    id="att-date"
                                    type="date"
                                    value={date}
                                    min={window.min}
                                    max={window.max}
                                    onChange={(event) => {
                                        if (event.target.value !== '') {
                                            router.get(
                                                props.baseUrl,
                                                { tanggal: event.target.value },
                                                { preserveScroll: true },
                                            );
                                        }
                                    }}
                                />
                            </div>
                            <p className="text-sm text-muted-foreground">
                                {props.asSubstitute
                                    ? 'Anda guru pengganti pertemuan ini: presensi hanya untuk tanggal ini.'
                                    : `${lesson ? `Hanya tanggal hari ${lesson.day_label}. ` : ''}${
                                          asHomeroom
                                              ? `${lesson ? 'Guru pengampu' : 'Wali kelas'} bisa mengisi atau mengoreksi ${homeroomDays} hari terakhir.`
                                              : 'Operator bisa mengisi tanggal mana pun di tahun ajaran ini.'
                                      }`}
                            </p>
                        </div>

                        {props.holiday && (
                            <Notice>
                                Tanggal ini hari libur: {props.holiday}.
                                Presensi tetap bisa disimpan, tetapi hari ini
                                tidak dihitung sebagai hari efektif.
                            </Notice>
                        )}

                        <SheetForm key={date} {...props} date={date} />
                    </>
                )}
            </div>
        </>
    );
}

/** Keterangan sesi: belum diisi / dari kios / sudah diisi oleh siapa. */
function sessionText(session: Sheet['session']): string {
    if (session === null) {
        return 'Belum diisi. Semua siswa awalnya Hadir.';
    }

    if (session.from_kiosk) {
        return `Dari tap kartu di kios (${session.tapped} siswa tap). Belum diperiksa wali kelas.`;
    }

    return `Sudah diisi${session.recorded_by ? ` oleh ${session.recorded_by}` : ''}${session.updated_at ? `, ${stampFormat.format(new Date(session.updated_at))}` : ''}. Simpan lagi untuk mengoreksi.`;
}

function SheetForm({
    date,
    sheet,
    group,
    statuses,
    noteMax,
    baseUrl,
}: Props & { date: string }) {
    // Satu kelas, atau semua kelas jadwal gabungan (AC-12c) dalam satu lembar.
    const sections: { key: string; title: string | null; sheet: Sheet }[] =
        group
            ? group.map((member) => ({
                  key: member.class.id,
                  title: `Kelas ${member.class.name}`,
                  sheet: member.sheet,
              }))
            : sheet
              ? [{ key: 'kelas', title: null, sheet }]
              : [];
    const students = sections.flatMap((section) => section.sheet.students);
    const [values, setValues] = useState<
        Record<string, { status: string; note: string }>
    >(() =>
        Object.fromEntries(
            students.map((student) => [
                student.enrollment_id,
                { status: student.status, note: student.note ?? '' },
            ]),
        ),
    );

    const set = (
        id: string,
        change: Partial<{ status: string; note: string }>,
    ) =>
        setValues((current) => ({
            ...current,
            [id]: { ...current[id], ...change },
        }));

    const allPresent = (ids: string[]) =>
        setValues((current) => ({
            ...current,
            ...Object.fromEntries(
                ids.map((id) => [id, { status: PRESENT, note: '' }]),
            ),
        }));

    const countsOf = (ids: string[]) =>
        Object.fromEntries(
            statuses.map((status) => [
                status.value,
                ids.filter((id) => values[id]?.status === status.value).length,
            ]),
        );
    const counts = countsOf(students.map((student) => student.enrollment_id));

    if (students.length === 0) {
        return (
            <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                Belum ada siswa di kelas ini pada {formatDate(date)}.
            </p>
        );
    }

    return (
        <Form
            action={baseUrl}
            method="post"
            options={{ preserveScroll: true }}
            className="space-y-4"
        >
            {({ processing, errors }) => (
                <>
                    <input type="hidden" name="date" value={date} />

                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="space-y-0.5">
                            <h2 className="text-base font-medium">
                                {formatDate(date)}
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                {group
                                    ? `${group.length} kelas · ${students.length} siswa. Tersimpan per kelas sekaligus.`
                                    : sessionText(sheet?.session ?? null)}
                            </p>
                        </div>
                        <StatusCounts statuses={statuses} counts={counts} />
                    </div>

                    {sections.some(
                        (section) => section.sheet.session?.from_kiosk,
                    ) && (
                        <div className="flex gap-2 rounded-xl border border-sky-200 bg-sky-50 p-3 text-sm text-sky-950 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-100">
                            <CircleAlert className="mt-0.5 size-4 shrink-0" />
                            <p>
                                Siswa yang menempelkan kartu tercatat{' '}
                                <strong>Hadir</strong>; yang belum tap tercatat{' '}
                                <strong>Alpa</strong>. Ubah yang sakit/izin,
                                lalu simpan. Siswa yang tap sesudahnya tetap
                                berubah dari Alpa menjadi Hadir.
                            </p>
                        </div>
                    )}

                    {sections.map((section) => {
                        const ids = section.sheet.students.map(
                            (student) => student.enrollment_id,
                        );

                        return (
                            <section key={section.key} className="space-y-2">
                                {section.title && (
                                    <div className="flex flex-wrap items-end justify-between gap-2 pt-1">
                                        <div>
                                            <h3 className="font-semibold">
                                                {section.title}{' '}
                                                <span className="font-normal text-muted-foreground">
                                                    · {ids.length} siswa
                                                </span>
                                            </h3>
                                            <p className="text-xs text-muted-foreground">
                                                {sessionText(
                                                    section.sheet.session,
                                                )}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <StatusCounts
                                                statuses={statuses}
                                                counts={countsOf(ids)}
                                                compact
                                            />
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => allPresent(ids)}
                                            >
                                                <RotateCcw />
                                                Hadir semua
                                            </Button>
                                        </div>
                                    </div>
                                )}
                                {section.sheet.students.length === 0 ? (
                                    <p className="rounded-xl border border-dashed p-4 text-center text-sm text-muted-foreground">
                                        Belum ada siswa di kelas ini pada
                                        tanggal tersebut.
                                    </p>
                                ) : (
                                    <ul className="divide-y rounded-xl border">
                                        {section.sheet.students.map(
                                            (student, index) => (
                                                <StudentRow
                                                    key={student.enrollment_id}
                                                    student={student}
                                                    index={index}
                                                    value={
                                                        values[
                                                            student
                                                                .enrollment_id
                                                        ]
                                                    }
                                                    statuses={statuses}
                                                    noteMax={noteMax}
                                                    onChange={(change) =>
                                                        set(
                                                            student.enrollment_id,
                                                            change,
                                                        )
                                                    }
                                                />
                                            ),
                                        )}
                                    </ul>
                                )}
                            </section>
                        );
                    })}

                    <p className="text-xs text-muted-foreground">
                        H = Hadir · S = Sakit · I = Izin · A = Alpa
                    </p>

                    <InputError
                        message={
                            errors.form ?? errors.date ?? errors.attendance
                        }
                    />

                    <div className="grid grid-cols-[repeat(auto-fit,minmax(10rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Menyimpan…' : 'Simpan presensi'}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() =>
                                allPresent(
                                    students.map(
                                        (student) => student.enrollment_id,
                                    ),
                                )
                            }
                        >
                            <RotateCcw />
                            {group ? 'Semua kelas hadir' : 'Semua hadir'}
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}

function StatusCounts({
    statuses,
    counts,
    compact = false,
}: {
    statuses: Option[];
    counts: Record<string, number>;
    compact?: boolean;
}) {
    return (
        <div className="flex flex-wrap gap-1.5">
            {statuses.map((status) => (
                <Badge
                    key={status.value}
                    variant={status.value === PRESENT ? 'secondary' : 'outline'}
                >
                    {compact ? status.value : status.label}{' '}
                    {counts[status.value] ?? 0}
                </Badge>
            ))}
        </div>
    );
}

function StudentRow({
    student,
    index,
    value,
    statuses,
    noteMax,
    onChange,
}: {
    student: Student;
    index: number;
    value: { status: string; note: string };
    statuses: Option[];
    noteMax: number;
    onChange: (change: Partial<{ status: string; note: string }>) => void;
}) {
    return (
        <li className="grid gap-2 px-4 py-3 sm:grid-cols-[1fr_auto] sm:items-center">
            <div className="min-w-0">
                <p className="font-medium break-words">
                    <span className="mr-1 text-muted-foreground tabular-nums">
                        {index + 1}.
                    </span>
                    {student.name}
                </p>
                <p className="text-sm text-muted-foreground">
                    {[
                        student.gender,
                        student.nisn ? `NISN ${student.nisn}` : null,
                        student.student_number
                            ? `No. induk ${student.student_number}`
                            : null,
                        student.tapped_at
                            ? `Tap kartu ${student.tapped_at}`
                            : null,
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                </p>
            </div>
            <fieldset className="grid grid-cols-4 gap-1">
                <legend className="sr-only">
                    Status kehadiran {student.name}
                </legend>
                {statuses.map((status) => {
                    const checked = value.status === status.value;

                    return (
                        <label
                            key={status.value}
                            title={status.label}
                            className={
                                'flex h-9 min-w-11 cursor-pointer items-center justify-center rounded-md border text-sm font-medium focus-within:ring-[3px] focus-within:ring-ring/50 ' +
                                (checked
                                    ? activeClass[status.value]
                                    : 'bg-card hover:bg-muted')
                            }
                        >
                            <input
                                type="radio"
                                className="sr-only"
                                name={`attendance[${student.enrollment_id}][status]`}
                                value={status.value}
                                checked={checked}
                                onChange={() =>
                                    onChange({ status: status.value })
                                }
                            />
                            {status.value}
                            <span className="sr-only"> {status.label}</span>
                        </label>
                    );
                })}
            </fieldset>
            {(value.status !== PRESENT || value.note !== '') && (
                <div className="sm:col-span-2">
                    <Label
                        htmlFor={`att-note-${student.enrollment_id}`}
                        className="sr-only"
                    >
                        Keterangan {student.name}
                    </Label>
                    <Input
                        id={`att-note-${student.enrollment_id}`}
                        name={`attendance[${student.enrollment_id}][note]`}
                        value={value.note}
                        maxLength={noteMax}
                        placeholder="Keterangan (opsional)"
                        onChange={(event) =>
                            onChange({ note: event.target.value })
                        }
                    />
                </div>
            )}
        </li>
    );
}

function Notice({ children }: { children: React.ReactNode }) {
    return (
        <p className="flex gap-2 rounded-md border border-amber-500/50 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
            <CircleAlert className="mt-0.5 size-4 shrink-0" />
            <span>{children}</span>
        </p>
    );
}
