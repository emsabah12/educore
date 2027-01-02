import { Link } from '@inertiajs/react';
import {
    CalendarClock,
    Plus,
    Printer,
    TableProperties,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import type { ClassSubjectRow } from '@/components/academic/class-subject-actions';
import {
    DAYS,
    ScheduleGrid,
    dayName,
    displayTime,
    type BusyRow,
    type ScheduleRow,
} from '@/components/academic/schedule-grid';
import type { Option } from '@/components/academic/student-actions';
import {
    ActionForm,
    Field,
    SelectOptions,
} from '@/components/academic/student-actions';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    matchSlots,
    slotsUntilBreak,
    type LessonSlotForm,
} from '@/lib/lesson-slots';

/*
 * Jadwal pelajaran mingguan satu kelas: detail kelas, menu Jadwal pelajaran (PRD-002 §28 AC-15a), dan jadwal
 * khusus. Tampilannya di schedule-grid.tsx; berkas ini berisi form & aksinya (§16 AC-3c). Bentrok kelas & bentrok guru
 * diperiksa server; form di sini hanya membantu. Jadwal gabungan (§25 AC-12a): satu baris bisa
 * digabung dengan kelas lain yang punya mapel & pengampu yang sama. Metode slot (§27.3 AC-14b): jam
 * dipilih lewat nomor jam pelajaran, yang disimpan tetap jam mulai–selesai.
 */

export type { ScheduleRow };

/** Kelas yang bisa digabung untuk satu mapel kelas (AC-12a). */
export type JoinOption = {
    value: string;
    label: string;
    teacher: string | null;
    /** Pengampu berbeda: tampil tetapi tidak bisa dipilih. */
    disabled: boolean;
};

/** Hari & jam dari sel kosong yang ditekan. */
type Prefill = { day: number; slotNo?: number };

type OpenAction =
    | { kind: 'add'; at?: Prefill }
    | { kind: 'edit'; entry: ScheduleRow }
    | { kind: 'remove'; entry: ScheduleRow };

/** Kelas & mapel yang diampu seorang guru (tampilan per guru, AC-15b). */
export type Assignment = {
    id: string;
    class_id: string;
    class_name: string;
    subject: string;
};

/** Pilihan mapel kelas di form; kelasnya menentukan alamat simpan. */
type SubjectOption = Option & { classId: string };

/** Jadwal satu kelas. */
export function ScheduleSection({
    classId,
    subjects,
    ...props
}: SharedProps & { classId: string; subjects: ClassSubjectRow[] }) {
    return (
        <ScheduleEditor
            {...props}
            options={subjects.map((subject) => ({
                value: subject.id,
                classId,
                label: subject.teacher
                    ? `${subject.name} — ${subject.teacher.name}`
                    : subject.name,
            }))}
            boardUrl={
                props.boardLink
                    ? `/akademik/jadwal-pelajaran?kelas=${classId}`
                    : undefined
            }
            noSubjects="Tambahkan mata pelajaran ke kelas ini dulu, baru jadwalnya bisa diisi."
            empty={
                props.period
                    ? 'Belum ada jadwal. Kelas ini tanpa pelajaran selama periode ini.'
                    : 'Belum ada jadwal untuk kelas ini.'
            }
        />
    );
}

/** Jadwal satu guru di satu lembaga (AC-15b): hanya kelas & mapel yang ia ampu yang bisa ditambah. */
export function TeacherScheduleSection({
    assignments,
    ...props
}: SharedProps & { assignments: Assignment[]; busy: BusyRow[] }) {
    return (
        <ScheduleEditor
            {...props}
            options={assignments.map((item) => ({
                value: item.id,
                classId: item.class_id,
                label: `${item.class_name} — ${item.subject}`,
            }))}
            noSubjects="Guru ini belum mengampu mata pelajaran di lembaga ini."
            empty="Belum ada jadwal mengajar di lembaga ini."
        />
    );
}

type SharedProps = {
    schedule: ScheduleRow[];
    canManage: boolean;
    /** Pilihan kelas gabungan per mapel kelas (hanya pengelola). */
    joinOptions?: Record<string, JoinOption[]>;
    /** Tampilkan tautan presensi per baris jadwal (lembaga per pertemuan, AC-4c). */
    lessonAttendance?: boolean;
    /** Jadwal milik periode jadwal khusus (AC-14c-2); tanpa ini = jadwal reguler. */
    period?: { id: string; draft: boolean };
    /** Metode slot: jam pelajaran lembaga; null = jam bebas. */
    slots?: LessonSlotForm | null;
    /** Tautan ke menu Jadwal pelajaran (dari detail kelas, AC-15a). */
    boardLink?: boolean;
    /** Halaman cetak jadwal ini (menu Jadwal pelajaran, AC-15c). */
    printUrl?: string;
};

function ScheduleEditor({
    schedule,
    options,
    canManage,
    joinOptions = {},
    lessonAttendance = false,
    period,
    slots = null,
    busy,
    boardUrl,
    printUrl,
    noSubjects,
    empty,
}: SharedProps & {
    options: SubjectOption[];
    busy?: BusyRow[];
    boardUrl?: string;
    /** Pesan bila belum ada mapel yang bisa dijadwalkan. */
    noSubjects: string;
    empty: string;
}) {
    const [action, setAction] = useState<OpenAction | null>(null);
    const close = () => setAction(null);
    const editable = canManage && options.length > 0;

    const form = { joinOptions, period, slots, onDone: close };

    return (
        <section className="@container space-y-3 rounded-xl border p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="flex items-center gap-2 text-base font-medium">
                    <CalendarClock className="size-4" />
                    {period ? 'Jadwal selama periode ini' : 'Jadwal pelajaran'}
                </h2>
                <div className="flex w-full flex-col gap-2 sm:w-auto sm:flex-row">
                    {boardUrl && (
                        <Button asChild size="sm" variant="outline">
                            <Link href={boardUrl}>
                                <TableProperties />
                                Buka di Jadwal pelajaran
                            </Link>
                        </Button>
                    )}
                    {printUrl && schedule.length > 0 && (
                        <Button asChild size="sm" variant="outline">
                            <Link href={printUrl}>
                                <Printer />
                                Cetak
                            </Link>
                        </Button>
                    )}
                    {editable && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => setAction({ kind: 'add' })}
                        >
                            <Plus />
                            Tambah jadwal
                        </Button>
                    )}
                </div>
            </div>

            {canManage && options.length === 0 && (
                <p className="text-sm text-muted-foreground">{noSubjects}</p>
            )}

            {schedule.length === 0 && (
                <p className="text-sm text-muted-foreground">{empty}</p>
            )}

            <ScheduleGrid
                schedule={schedule}
                slots={slots}
                busy={busy}
                lessonAttendance={lessonAttendance}
                canManage={canManage}
                onAdd={
                    editable
                        ? (day, slotNo) =>
                              setAction({ kind: 'add', at: { day, slotNo } })
                        : undefined
                }
                onEdit={(entry) => setAction({ kind: 'edit', entry })}
                onRemove={(entry) => setAction({ kind: 'remove', entry })}
            />

            {canManage && action?.kind === 'add' && (
                <EntryForm
                    {...form}
                    at={action.at}
                    subjectOptions={options}
                    action={(classId) => `/kelas/${classId}/jadwal`}
                    method="post"
                />
            )}
            {canManage && action?.kind === 'edit' && (
                <EntryForm
                    {...form}
                    entry={action.entry}
                    // Kelas jadwal tidak bisa diganti: pilihan hanya mapel di kelas yang sama.
                    subjectOptions={options.filter(
                        (option) =>
                            action.entry.class_id === undefined ||
                            option.classId === action.entry.class_id,
                    )}
                    action={() => `/kelas/jadwal/${action.entry.id}`}
                    method="patch"
                />
            )}
            {canManage && action?.kind === 'remove' && (
                <ActionForm
                    title="Hapus jadwal"
                    action={`/kelas/jadwal/${action.entry.id}`}
                    method="delete"
                    errorBag="removeSchedule"
                    submitLabel="Hapus jadwal"
                    destructive
                    onDone={close}
                    note={removeNote(action.entry)}
                >
                    {() => null}
                </ActionForm>
            )}
        </section>
    );
}

function removeNote(entry: ScheduleRow): string {
    const label = `${dayName(entry.day)} ${displayTime(entry.start)}–${displayTime(entry.end)} ${entry.subject}${entry.class_name ? ` kelas ${entry.class_name}` : ''}.`;

    return entry.group.length > 0
        ? `${label} Hanya kelas ${entry.class_name ?? 'ini'} yang keluar dari jadwal gabungan; kelas ${entry.group.map((member) => member.class_name).join(', ')} tetap.`
        : label;
}

/** Tambah (tanpa `entry`) atau ubah satu baris jadwal. */
function EntryForm({
    entry,
    at,
    action,
    method,
    subjectOptions,
    joinOptions,
    period,
    slots,
    onDone,
}: {
    entry?: ScheduleRow;
    at?: Prefill;
    /** Alamat simpan menurut kelas mapel yang dipilih. */
    action: (classId: string) => string;
    method: 'post' | 'patch';
    subjectOptions: SubjectOption[];
    joinOptions: Record<string, JoinOption[]>;
    period?: { id: string; draft: boolean };
    slots: LessonSlotForm | null;
    onDone: () => void;
}) {
    const key = entry?.id ?? 'new';
    const grouped = (entry?.group.length ?? 0) > 0;
    const [day, setDay] = useState(String(entry?.day ?? at?.day ?? ''));
    const [subjectId, setSubjectId] = useState(entry?.class_subject_id ?? '');
    const options = joinOptions[subjectId] ?? [];
    const memberIds = new Set(
        (entry?.group ?? []).map((member) => member.class_id),
    );

    return (
        <ActionForm
            title={entry ? 'Ubah jadwal' : 'Tambah jadwal'}
            action={action(
                subjectOptions.find((option) => option.value === subjectId)
                    ?.classId ?? '',
            )}
            method={method}
            errorBag={entry ? 'editSchedule' : 'addSchedule'}
            submitLabel={entry ? 'Simpan jadwal' : 'Tambah jadwal'}
            onDone={onDone}
            note={
                grouped
                    ? 'Perubahan hari & jam berlaku untuk semua kelas dalam gabungan. Kelas yang tidak dicentang lagi kehilangan jadwal ini.'
                    : period?.draft
                      ? 'Jam yang beririsan dengan jadwal lain di kelas ini ditolak. Bentrok guru ditampilkan sebagai peringatan dan harus beres sebelum periode diaktifkan.'
                      : 'Jadwal yang jamnya beririsan dengan jadwal kelas ini, atau dengan jadwal guru pengampunya di kelas lain, ditolak.'
            }
        >
            {(errors) => (
                <>
                    {period && !entry && (
                        <input
                            type="hidden"
                            name="schedule_period_id"
                            value={period.id}
                        />
                    )}
                    <Field
                        id={`sch-day-${key}`}
                        label="Hari"
                        required
                        error={errors.day_of_week}
                    >
                        <SelectOptions
                            id={`sch-day-${key}`}
                            name="day_of_week"
                            options={DAYS}
                            placeholder="Pilih hari"
                            defaultValue={day}
                            onChange={setDay}
                            required
                        />
                    </Field>
                    <Field
                        id={`sch-subject-${key}`}
                        label="Mata pelajaran"
                        required
                        error={errors.class_subject_id}
                    >
                        {grouped ? (
                            <>
                                {/* Mapel jadwal gabungan tidak bisa diganti (hapus lalu buat baru). */}
                                <input
                                    type="hidden"
                                    name="class_subject_id"
                                    value={subjectId}
                                />
                                <Input
                                    id={`sch-subject-${key}`}
                                    value={
                                        subjectOptions.find(
                                            (option) =>
                                                option.value === subjectId,
                                        )?.label ?? entry?.subject
                                    }
                                    disabled
                                    readOnly
                                />
                            </>
                        ) : (
                            <SelectOptions
                                id={`sch-subject-${key}`}
                                name="class_subject_id"
                                options={subjectOptions}
                                placeholder="Pilih mata pelajaran"
                                defaultValue={entry?.class_subject_id ?? ''}
                                onChange={setSubjectId}
                                required
                            />
                        )}
                    </Field>
                    {slots ? (
                        <SlotFields
                            key={`slot-${day}`}
                            id={key}
                            slots={slots}
                            day={day}
                            entry={entry}
                            initial={
                                String(at?.day) === day ? at?.slotNo : undefined
                            }
                            errors={errors}
                        />
                    ) : (
                        <>
                            <Field
                                id={`sch-start-${key}`}
                                label="Jam mulai"
                                required
                                error={errors.start_time}
                            >
                                <Input
                                    id={`sch-start-${key}`}
                                    name="start_time"
                                    type="time"
                                    defaultValue={entry?.start ?? ''}
                                    required
                                />
                            </Field>
                            <Field
                                id={`sch-end-${key}`}
                                label="Jam selesai"
                                required
                                error={errors.end_time}
                            >
                                <Input
                                    id={`sch-end-${key}`}
                                    name="end_time"
                                    type="time"
                                    defaultValue={entry?.end ?? ''}
                                    required
                                />
                            </Field>
                        </>
                    )}
                    <JoinField
                        key={subjectId}
                        id={`sch-join-${key}`}
                        options={options}
                        defaultChecked={memberIds}
                        hasSubject={subjectId !== ''}
                        error={
                            errors.join_class_ids ??
                            Object.entries(errors).find(([field]) =>
                                field.startsWith('join_class_ids.'),
                            )?.[1]
                        }
                    />
                </>
            )}
        </ActionForm>
    );
}

/**
 * Isian metode slot (AC-14b): "Dari jam ke" – "Sampai jam ke". Pilihan terakhir berhenti di istirahat;
 * pelajaran yang terpotong istirahat dibuat sebagai dua jadwal (OD-AC-43).
 */
function SlotFields({
    id,
    slots,
    day,
    entry,
    initial,
    errors,
}: {
    id: string;
    slots: LessonSlotForm;
    day: string;
    entry?: ScheduleRow;
    /** Jam ke- dari sel kosong yang ditekan. */
    initial?: number;
    errors: Record<string, string | undefined>;
}) {
    const list = slots.days[Number(day)] ?? [];
    const current =
        entry && String(entry.day) === day
            ? matchSlots(list, entry.start, entry.end)
            : null;
    const [from, setFrom] = useState(String(current?.from ?? initial ?? ''));
    const [to, setTo] = useState(String(current?.to ?? initial ?? ''));
    const ends = slotsUntilBreak(list, Number(from));
    // Jadwal lama di luar slot: jamnya boleh dibiarkan selama harinya tidak diganti.
    const keepable = entry && String(entry.day) === day && !current;
    const last = ends.find((slot) => String(slot.no) === to);
    const nextAfterBreak = list.find(
        (slot) => slot.no === (ends.at(-1)?.no ?? 0) + 1,
    );

    if (day === '') {
        return (
            <p className="text-sm text-muted-foreground sm:col-span-2">
                Pilih hari dulu untuk melihat jam pelajarannya.
            </p>
        );
    }

    if (list.length === 0) {
        return (
            <div className="space-y-1 rounded-md border border-amber-500/40 bg-amber-50 p-3 text-sm text-amber-900 sm:col-span-2 dark:bg-amber-950/40 dark:text-amber-100">
                <p>
                    {slots.set === null
                        ? 'Lembaga ini memakai metode slot, tetapi jam pelajarannya belum diisi.'
                        : `${dayName(Number(day))} belum punya jam pelajaran di paket ${slots.set}.`}
                </p>
                <Link
                    href={`/akademik/jam-pelajaran?lembaga=${slots.organization_id}`}
                    className="font-medium underline underline-offset-4"
                >
                    Isi jam pelajaran
                </Link>
                {errors.slot_from && <p>{errors.slot_from}</p>}
            </div>
        );
    }

    return (
        <>
            <Field
                id={`sch-from-${id}`}
                label="Dari jam ke"
                required
                error={errors.slot_from ?? errors.start_time}
            >
                <select
                    id={`sch-from-${id}`}
                    name="slot_from"
                    className={selectClass}
                    value={from}
                    onChange={(event) => {
                        setFrom(event.target.value);
                        setTo(event.target.value);
                    }}
                    required={!keepable}
                >
                    <option value="" disabled={!keepable}>
                        {keepable
                            ? `Tetap ${displayTime(entry.start)}–${displayTime(entry.end)}`
                            : 'Pilih jam'}
                    </option>
                    {list.map((slot) => (
                        <option key={slot.no} value={slot.no}>
                            {slot.no} ({displayTime(slot.start)}–
                            {displayTime(slot.end)})
                        </option>
                    ))}
                </select>
            </Field>
            <Field
                id={`sch-to-${id}`}
                label="Sampai jam ke"
                required
                error={errors.slot_to}
            >
                <select
                    id={`sch-to-${id}`}
                    name="slot_to"
                    className={selectClass}
                    value={to}
                    onChange={(event) => setTo(event.target.value)}
                    disabled={from === ''}
                    required
                >
                    <option value="" disabled>
                        Pilih jam
                    </option>
                    {ends.map((slot) => (
                        <option key={slot.no} value={slot.no}>
                            {slot.no} (selesai {displayTime(slot.end)})
                        </option>
                    ))}
                </select>
            </Field>
            <div className="space-y-1 text-sm text-muted-foreground sm:col-span-2">
                {last ? (
                    <p>
                        <span className="font-medium text-foreground">
                            {displayTime(ends[0].start)}–{displayTime(last.end)}
                        </span>
                        , {last.no - ends[0].no + 1} JP.
                        {nextAfterBreak &&
                            ` Istirahat sesudah jam ke-${nextAfterBreak.no - 1}: pelajaran yang berlanjut dibuat sebagai jadwal terpisah.`}
                    </p>
                ) : (
                    keepable && (
                        <p>
                            Jadwal ini sekarang {displayTime(entry.start)}–
                            {displayTime(entry.end)}, di luar jam pelajaran
                            lembaga. Pilih jam pelajaran supaya JP-nya terisi,
                            atau biarkan.
                        </p>
                    )
                )}
            </div>
        </>
    );
}

/**
 * "Gabung dengan kelas lain" (AC-12a): kelas di lembaga & tahun ajaran yang sama dengan mapel yang
 * sama. Kelas dengan pengampu berbeda tampil tetapi tidak bisa dipilih.
 */
function JoinField({
    id,
    options,
    defaultChecked,
    hasSubject,
    error,
}: {
    id: string;
    options: JoinOption[];
    defaultChecked: Set<string>;
    hasSubject: boolean;
    error?: string;
}) {
    return (
        <fieldset className="space-y-2 sm:col-span-2">
            <legend className="flex items-center gap-1.5 text-sm font-medium">
                <Users className="size-4" />
                Gabung dengan kelas lain
                <span className="font-normal text-muted-foreground">
                    (opsional)
                </span>
            </legend>
            <p className="text-xs text-muted-foreground">
                Untuk pelajaran yang diikuti beberapa kelas sekaligus di satu
                tempat & waktu. Jadwal dibuat di semua kelas yang dicentang;
                bagi guru dihitung satu pertemuan.
            </p>
            {!hasSubject ? (
                <p className="text-sm text-muted-foreground">
                    Pilih mata pelajaran dulu.
                </p>
            ) : options.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Tidak ada kelas lain di lembaga & tahun ajaran ini yang
                    punya mata pelajaran ini.
                </p>
            ) : (
                <div className="grid gap-1.5 sm:grid-cols-2">
                    {options.map((option) => (
                        <label
                            key={option.value}
                            htmlFor={`${id}-${option.value}`}
                            className={
                                option.disabled
                                    ? 'flex cursor-not-allowed items-start gap-2 rounded-lg border px-3 py-2 text-sm opacity-60'
                                    : 'flex cursor-pointer items-start gap-2 rounded-lg border px-3 py-2 text-sm hover:bg-muted/50 has-[:checked]:border-primary has-[:checked]:bg-accent'
                            }
                        >
                            <input
                                id={`${id}-${option.value}`}
                                type="checkbox"
                                name="join_class_ids[]"
                                value={option.value}
                                defaultChecked={defaultChecked.has(
                                    option.value,
                                )}
                                disabled={option.disabled}
                                className="mt-0.5 size-4 accent-primary"
                            />
                            <span className="min-w-0">
                                <span className="block font-medium">
                                    Kelas {option.label}
                                </span>
                                <span className="block text-xs text-muted-foreground">
                                    {option.disabled
                                        ? `Pengampu berbeda (${option.teacher ?? 'belum ada'})`
                                        : (option.teacher ??
                                          'Pengampu belum ada')}
                                </span>
                            </span>
                        </label>
                    ))}
                </div>
            )}
            {error && <p className="text-sm text-destructive">{error}</p>}
        </fieldset>
    );
}
