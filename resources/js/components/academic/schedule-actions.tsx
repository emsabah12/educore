import { Link } from '@inertiajs/react';
import {
    CalendarClock,
    ClipboardCheck,
    Pencil,
    Plus,
    Trash2,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import type { ClassSubjectRow } from '@/components/academic/class-subject-actions';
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
 * Jadwal pelajaran mingguan di detail kelas (PRD-002 §16 AC-3c). Bentrok kelas & bentrok guru
 * diperiksa server; form di sini hanya membantu. Jadwal gabungan (§25 AC-12a): satu baris bisa
 * digabung dengan kelas lain yang punya mapel & pengampu yang sama. Metode slot (§27.3 AC-14b): jam
 * dipilih lewat nomor jam pelajaran, yang disimpan tetap jam mulai–selesai.
 */

export type ScheduleRow = {
    id: string;
    class_subject_id: string;
    day: number;
    start: string;
    end: string;
    /** Jumlah JP dari slot (AC-14b); null = dihitung dari durasi. */
    jp: number | null;
    subject: string;
    teacher: string | null;
    /** Kelas lain dalam jadwal gabungan yang sama (AC-12); kosong = jadwal biasa. */
    group: { class_id: string; class_name: string }[];
};

/** Kelas yang bisa digabung untuk satu mapel kelas (AC-12a). */
export type JoinOption = {
    value: string;
    label: string;
    teacher: string | null;
    /** Pengampu berbeda: tampil tetapi tidak bisa dipilih. */
    disabled: boolean;
};

const DAYS: Option[] = [
    { value: '1', label: 'Senin' },
    { value: '2', label: 'Selasa' },
    { value: '3', label: 'Rabu' },
    { value: '4', label: 'Kamis' },
    { value: '5', label: 'Jumat' },
    { value: '6', label: 'Sabtu' },
    { value: '7', label: 'Ahad' },
];

/** "07:00" → "07.00" (penulisan jam di Indonesia). */
function displayTime(value: string): string {
    return value.replace(':', '.');
}

type OpenAction =
    | { kind: 'add' }
    | { kind: 'edit'; id: string }
    | { kind: 'remove'; id: string };

export function ScheduleSection({
    classId,
    schedule,
    subjects,
    canManage,
    joinOptions = {},
    lessonAttendance = false,
    period,
    slots = null,
}: {
    classId: string;
    schedule: ScheduleRow[];
    subjects: ClassSubjectRow[];
    canManage: boolean;
    /** Pilihan kelas gabungan per mapel kelas (hanya pengelola). */
    joinOptions?: Record<string, JoinOption[]>;
    /** Tampilkan tautan presensi per baris jadwal (lembaga per pertemuan, AC-4c). */
    lessonAttendance?: boolean;
    /** Jadwal milik periode jadwal khusus (AC-14c-2); tanpa ini = jadwal reguler. */
    period?: { id: string; draft: boolean };
    /** Metode slot: jam pelajaran lembaga; null = jam bebas. */
    slots?: LessonSlotForm | null;
}) {
    const [action, setAction] = useState<OpenAction | null>(null);
    const close = () => setAction(null);
    const toggle = (next: OpenAction) =>
        setAction((current) =>
            current &&
            current.kind === next.kind &&
            ('id' in current ? current.id : '') ===
                ('id' in next ? next.id : '')
                ? null
                : next,
        );
    const isOpen = (kind: OpenAction['kind'], id: string) =>
        action !== null &&
        action.kind === kind &&
        'id' in action &&
        action.id === id;

    const subjectOptions: Option[] = subjects.map((subject) => ({
        value: subject.id,
        label: subject.teacher
            ? `${subject.name} — ${subject.teacher.name}`
            : subject.name,
    }));
    const days = DAYS.filter((day) =>
        schedule.some((entry) => String(entry.day) === day.value),
    );

    return (
        <section className="space-y-3 rounded-xl border p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="flex items-center gap-2 text-base font-medium">
                    <CalendarClock className="size-4" />
                    {period ? 'Jadwal selama periode ini' : 'Jadwal pelajaran'}
                </h2>
                {canManage && subjects.length > 0 && (
                    <Button
                        type="button"
                        size="sm"
                        variant={action?.kind === 'add' ? 'default' : 'outline'}
                        onClick={() => toggle({ kind: 'add' })}
                        className="w-full sm:w-auto"
                    >
                        <Plus />
                        Tambah jadwal
                    </Button>
                )}
            </div>

            {canManage && subjects.length === 0 && (
                <p className="text-sm text-muted-foreground">
                    Tambahkan mata pelajaran ke kelas ini dulu, baru jadwalnya
                    bisa diisi.
                </p>
            )}

            {canManage && action?.kind === 'add' && (
                <EntryForm
                    action={`/kelas/${classId}/jadwal`}
                    method="post"
                    subjectOptions={subjectOptions}
                    joinOptions={joinOptions}
                    period={period}
                    slots={slots}
                    onDone={close}
                />
            )}

            {schedule.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    {period
                        ? 'Belum ada jadwal. Kelas ini tanpa pelajaran selama periode ini.'
                        : 'Belum ada jadwal untuk kelas ini.'}
                </p>
            ) : (
                <div className="grid gap-3 sm:grid-cols-[repeat(auto-fit,minmax(16rem,1fr))]">
                    {days.map((day) => (
                        <div key={day.value} className="rounded-lg border">
                            <h3 className="border-b bg-muted/40 px-3 py-1.5 text-sm font-medium">
                                {day.label}
                            </h3>
                            <ul className="divide-y">
                                {schedule
                                    .filter(
                                        (entry) =>
                                            String(entry.day) === day.value,
                                    )
                                    .map((entry) => (
                                        <li
                                            key={entry.id}
                                            className="space-y-2 px-3 py-2"
                                        >
                                            <div className="flex flex-wrap items-start justify-between gap-2 text-sm">
                                                <div className="min-w-0">
                                                    <p>
                                                        <span className="font-medium tabular-nums">
                                                            {displayTime(
                                                                entry.start,
                                                            )}
                                                            –
                                                            {displayTime(
                                                                entry.end,
                                                            )}
                                                        </span>{' '}
                                                        {entry.subject}
                                                    </p>
                                                    <p className="text-muted-foreground">
                                                        {entry.teacher ??
                                                            'Pengampu belum ada'}
                                                    </p>
                                                    {slots && (
                                                        <SlotLabel
                                                            entry={entry}
                                                            slots={slots}
                                                        />
                                                    )}
                                                    {entry.group.length > 0 && (
                                                        <GroupBadge
                                                            group={entry.group}
                                                        />
                                                    )}
                                                    {lessonAttendance && (
                                                        <Link
                                                            href={`/kelas/jadwal/${entry.id}/presensi`}
                                                            className="mt-1 inline-flex items-center gap-1 font-medium text-foreground underline underline-offset-4 hover:text-muted-foreground"
                                                        >
                                                            <ClipboardCheck className="size-3.5" />
                                                            Presensi
                                                        </Link>
                                                    )}
                                                </div>
                                                {canManage && (
                                                    <div className="flex flex-wrap gap-1">
                                                        <Button
                                                            type="button"
                                                            size="icon"
                                                            variant={
                                                                isOpen(
                                                                    'edit',
                                                                    entry.id,
                                                                )
                                                                    ? 'default'
                                                                    : 'ghost'
                                                            }
                                                            aria-label={`Ubah jadwal ${entry.subject}`}
                                                            onClick={() =>
                                                                toggle({
                                                                    kind: 'edit',
                                                                    id: entry.id,
                                                                })
                                                            }
                                                        >
                                                            <Pencil />
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            size="icon"
                                                            variant={
                                                                isOpen(
                                                                    'remove',
                                                                    entry.id,
                                                                )
                                                                    ? 'destructive'
                                                                    : 'ghost'
                                                            }
                                                            aria-label={`Hapus jadwal ${entry.subject}`}
                                                            onClick={() =>
                                                                toggle({
                                                                    kind: 'remove',
                                                                    id: entry.id,
                                                                })
                                                            }
                                                        >
                                                            <Trash2 />
                                                        </Button>
                                                    </div>
                                                )}
                                            </div>
                                            {canManage &&
                                                isOpen('edit', entry.id) && (
                                                    <EntryForm
                                                        entry={entry}
                                                        action={`/kelas/jadwal/${entry.id}`}
                                                        method="patch"
                                                        subjectOptions={
                                                            subjectOptions
                                                        }
                                                        joinOptions={
                                                            joinOptions
                                                        }
                                                        period={period}
                                                        slots={slots}
                                                        onDone={close}
                                                    />
                                                )}
                                            {canManage &&
                                                isOpen('remove', entry.id) && (
                                                    <ActionForm
                                                        title="Hapus jadwal"
                                                        action={`/kelas/jadwal/${entry.id}`}
                                                        method="delete"
                                                        errorBag="removeSchedule"
                                                        submitLabel="Hapus jadwal"
                                                        destructive
                                                        onDone={close}
                                                        note={
                                                            entry.group.length >
                                                            0
                                                                ? `${day.label} ${displayTime(entry.start)}–${displayTime(entry.end)} ${entry.subject}. Hanya kelas ini yang keluar dari jadwal gabungan; kelas ${entry.group.map((member) => member.class_name).join(', ')} tetap.`
                                                                : `${day.label} ${displayTime(entry.start)}–${displayTime(entry.end)} ${entry.subject}.`
                                                        }
                                                    >
                                                        {() => null}
                                                    </ActionForm>
                                                )}
                                        </li>
                                    ))}
                            </ul>
                        </div>
                    ))}
                </div>
            )}
        </section>
    );
}

/** "Jam ke-1–2 · 2 JP", atau penanda bila jamnya tidak cocok dengan jam pelajaran lembaga. */
function SlotLabel({
    entry,
    slots,
}: {
    entry: ScheduleRow;
    slots: LessonSlotForm;
}) {
    const match = matchSlots(
        slots.days[entry.day] ?? [],
        entry.start,
        entry.end,
    );
    const jp = entry.jp === null ? '' : ` · ${entry.jp} JP`;

    return match ? (
        <p className="text-xs text-muted-foreground">
            Jam ke-{match.from}
            {match.to > match.from && `–${match.to}`}
            {jp}
        </p>
    ) : (
        <p className="mt-1 inline-flex rounded-full border border-amber-500/40 bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
            Di luar slot{jp}
        </p>
    );
}

/** Penanda jadwal gabungan: "Gabungan: 9B, 9C". */
export function GroupBadge({
    group,
}: {
    group: { class_id: string; class_name: string }[];
}) {
    return (
        <p className="mt-1 inline-flex items-center gap-1 rounded-full bg-accent px-2 py-0.5 text-xs font-medium text-accent-foreground">
            <Users className="size-3" />
            Gabungan: {group.map((member) => member.class_name).join(', ')}
        </p>
    );
}

/** Tambah (tanpa `entry`) atau ubah satu baris jadwal. */
function EntryForm({
    entry,
    action,
    method,
    subjectOptions,
    joinOptions,
    period,
    slots,
    onDone,
}: {
    entry?: ScheduleRow;
    action: string;
    method: 'post' | 'patch';
    subjectOptions: Option[];
    joinOptions: Record<string, JoinOption[]>;
    period?: { id: string; draft: boolean };
    slots: LessonSlotForm | null;
    onDone: () => void;
}) {
    const key = entry?.id ?? 'new';
    const grouped = (entry?.group.length ?? 0) > 0;
    const [day, setDay] = useState(entry ? String(entry.day) : '');
    const [subjectId, setSubjectId] = useState(entry?.class_subject_id ?? '');
    const options = joinOptions[subjectId] ?? [];
    const memberIds = new Set(
        (entry?.group ?? []).map((member) => member.class_id),
    );

    return (
        <ActionForm
            title={entry ? 'Ubah jadwal' : 'Tambah jadwal'}
            action={action}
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
    errors,
}: {
    id: string;
    slots: LessonSlotForm;
    day: string;
    entry?: ScheduleRow;
    errors: Record<string, string | undefined>;
}) {
    const list = slots.days[Number(day)] ?? [];
    const current =
        entry && String(entry.day) === day
            ? matchSlots(list, entry.start, entry.end)
            : null;
    const [from, setFrom] = useState(current ? String(current.from) : '');
    const [to, setTo] = useState(current ? String(current.to) : '');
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
                        : `${DAYS.find((item) => item.value === day)?.label} belum punya jam pelajaran di paket ${slots.set}.`}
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
