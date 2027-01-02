import { Link } from '@inertiajs/react';
import { ClipboardCheck, Pencil, Plus, Trash2, Users } from 'lucide-react';
import { useState } from 'react';
import type { Option } from '@/components/academic/student-actions';
import { Button } from '@/components/ui/button';
import {
    entriesOffSlot,
    gridCells,
    gridRows,
    type LessonSlotForm,
} from '@/lib/lesson-slots';
import { cn } from '@/lib/utils';

/*
 * Tampilan jadwal mingguan satu kelas (PRD-002 §28, AC-15a). Lembaga bermetode slot: tabel jam ke- × hari, blok
 * beberapa jam menyatu, istirahat ditandai, jadwal di luar slot didaftar di bawahnya. Lembaga jam bebas: kartu per
 * hari. Tampilan per guru (AC-15b) memakai tabel yang sama, ditambah jamnya di lembaga lain. Di layar sempit selalu satu hari sekali lihat. Lebar mengikuti wadahnya (@container), bukan layar.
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
    /** Tampilan per guru (AC-15b): kelas baris ini, ditampilkan menggantikan nama guru. */
    class_id?: string;
    class_name?: string;
};

/** Jam guru di lembaga lain (AC-15b). */
export type BusyRow = {
    day: number;
    start: string;
    end: string;
    organization: string;
};

export const DAYS: Option[] = [
    { value: '1', label: 'Senin' },
    { value: '2', label: 'Selasa' },
    { value: '3', label: 'Rabu' },
    { value: '4', label: 'Kamis' },
    { value: '5', label: 'Jumat' },
    { value: '6', label: 'Sabtu' },
    { value: '7', label: 'Ahad' },
];

/** "07:00" → "07.00" (penulisan jam di Indonesia). */
export function displayTime(value: string): string {
    return value.replace(':', '.');
}

export function dayName(day: number): string {
    return DAYS[day - 1]?.label ?? '';
}

type Actions = {
    canManage: boolean;
    lessonAttendance: boolean;
    /** Tidak ada = jadwal tidak bisa ditambah. */
    onAdd?: (day: number, slotNo?: number) => void;
    onEdit: (entry: ScheduleRow) => void;
    onRemove: (entry: ScheduleRow) => void;
};

type GridProps = Actions & {
    schedule: ScheduleRow[];
    slots: LessonSlotForm | null;
    /** Tampilan per guru: jam yang terpakai di lembaga lain. */
    busy?: BusyRow[];
};

export function ScheduleGrid(props: GridProps) {
    const { schedule, slots, onAdd, busy = [] } = props;
    const slotDays = slots
        ? DAYS.filter((day) => (slots.days[Number(day.value)] ?? []).length > 0)
        : [];
    const usesTable = slots !== null && slotDays.length > 0;
    const offSlot = usesTable ? entriesOffSlot(slots.days, schedule) : [];
    // Jam bebas: pengelola melihat semua hari supaya bisa menambah; yang lain hanya hari yang berisi.
    const cardDays = DAYS.filter(
        (day) =>
            (slots === null && onAdd) ||
            schedule.some((entry) => String(entry.day) === day.value) ||
            busy.some((item) => String(item.day) === day.value),
    );
    const days = usesTable ? slotDays : cardDays;
    const [picked, setPicked] = useState(() =>
        String(((new Date().getDay() + 6) % 7) + 1),
    );
    const active = days.find((day) => day.value === picked) ?? days[0];

    return (
        <>
            {slots && slotDays.length === 0 && (
                <p className="rounded-md border border-amber-500/40 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
                    Lembaga ini memakai metode slot, tetapi jam pelajarannya
                    belum diisi.
                    {props.canManage && (
                        <>
                            {' '}
                            <Link
                                href={`/akademik/jam-pelajaran?lembaga=${slots.organization_id}`}
                                className="font-medium underline underline-offset-4"
                            >
                                Isi jam pelajaran
                            </Link>
                        </>
                    )}
                </p>
            )}

            {active && (
                <div className="space-y-3 @3xl:hidden">
                    <div
                        role="group"
                        aria-label="Pilih hari"
                        className="grid grid-cols-4 gap-1 @md:grid-cols-7"
                    >
                        {days.map((day) => (
                            <Button
                                key={day.value}
                                type="button"
                                size="sm"
                                variant={
                                    day.value === active.value
                                        ? 'default'
                                        : 'outline'
                                }
                                aria-pressed={day.value === active.value}
                                onClick={() => setPicked(day.value)}
                                className="px-1"
                            >
                                {day.label}
                            </Button>
                        ))}
                    </div>
                    {usesTable ? (
                        <SlotDay {...props} day={Number(active.value)} />
                    ) : (
                        <DayCard {...props} day={Number(active.value)} />
                    )}
                </div>
            )}

            <div className="hidden @3xl:block">
                {usesTable ? (
                    <SlotTable {...props} days={slotDays} />
                ) : (
                    <div className="grid grid-cols-[repeat(auto-fit,minmax(13rem,1fr))] items-start gap-3">
                        {days.map((day) => (
                            <DayCard
                                key={day.value}
                                {...props}
                                day={Number(day.value)}
                            />
                        ))}
                    </div>
                )}
            </div>

            {offSlot.length > 0 && (
                <div className="space-y-2">
                    <h3 className="text-sm font-medium">Di luar slot</h3>
                    <p className="text-xs text-muted-foreground">
                        Jamnya tidak cocok dengan jam pelajaran lembaga. Jadwal
                        ini tetap berlaku.
                    </p>
                    <ul className="grid gap-2 @md:grid-cols-2 @3xl:grid-cols-3">
                        {offSlot.map((entry) => (
                            <li key={entry.id}>
                                <EntryCard
                                    {...props}
                                    entry={entry}
                                    withDay
                                    warning
                                />
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            {usesTable && busy.length > 0 && (
                <div className="space-y-2">
                    <h3 className="text-sm font-medium">
                        Mengajar di lembaga lain
                    </h3>
                    <ul className="grid gap-2 @md:grid-cols-2 @3xl:grid-cols-3">
                        {busy.map((item) => (
                            <li key={busyKey(item)}>
                                <BusyCard item={item} withDay />
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </>
    );
}

function busyKey(item: BusyRow): string {
    return `${item.day}-${item.start}-${item.end}-${item.organization}`;
}

/** Jam guru di lembaga lain: hanya informasi, diubah dari lembaga itu. */
function BusyCard({
    item,
    withDay = false,
}: {
    item: BusyRow;
    withDay?: boolean;
}) {
    return (
        <div className="rounded-md border border-dashed bg-muted/40 p-2 text-xs text-muted-foreground">
            <p className="font-medium">Sibuk: {item.organization}</p>
            <p className="tabular-nums">
                {withDay && `${dayName(item.day)} `}
                {displayTime(item.start)}–{displayTime(item.end)}
            </p>
        </div>
    );
}

function SlotTable(props: GridProps & { days: Option[] }) {
    const { schedule, days } = props;
    const slots = props.slots as LessonSlotForm;
    const rows = gridRows(slots.days);
    const columns = days.map((day) => ({
        day: Number(day.value),
        cells: gridCells(
            rows,
            slots.days[Number(day.value)] ?? [],
            schedule.filter((entry) => String(entry.day) === day.value),
        ),
    }));

    return (
        <table className="w-full table-fixed border-collapse text-sm">
            <thead>
                <tr className="bg-muted/40">
                    <th scope="col" className="w-12 border p-2 font-medium">
                        Jam
                    </th>
                    {days.map((day) => (
                        <th
                            key={day.value}
                            scope="col"
                            className="border p-2 font-medium"
                        >
                            {day.label}
                        </th>
                    ))}
                </tr>
            </thead>
            <tbody>
                {rows.map((row, index) => (
                    <tr key={`${row.kind}-${row.no}`}>
                        {row.kind === 'slot' ? (
                            <th
                                scope="row"
                                className="border bg-muted/40 p-2 font-medium tabular-nums"
                            >
                                {row.no}
                            </th>
                        ) : (
                            <td className="border bg-muted/40" />
                        )}
                        {columns.map(({ day, cells }) => {
                            const cell = cells[index];

                            switch (cell.kind) {
                                case 'covered':
                                    return null;
                                case 'entry':
                                    return (
                                        <td
                                            key={day}
                                            rowSpan={cell.span}
                                            className="h-px border p-1 align-top"
                                        >
                                            <EntryCard
                                                {...props}
                                                entry={cell.entry}
                                                fill
                                            />
                                        </td>
                                    );
                                case 'empty':
                                    return (
                                        <td
                                            key={day}
                                            className="h-16 border p-1 align-middle"
                                        >
                                            <EmptySlot
                                                {...props}
                                                day={day}
                                                slot={cell.slot}
                                                taken={cell.taken}
                                            />
                                        </td>
                                    );
                                case 'break':
                                    return (
                                        <td
                                            key={day}
                                            className="border bg-muted/40 px-1 py-0.5 text-center text-xs text-muted-foreground"
                                        >
                                            Istirahat{' '}
                                            <span className="tabular-nums">
                                                {displayTime(cell.start)}–
                                                {displayTime(cell.end)}
                                            </span>
                                        </td>
                                    );
                                default:
                                    return (
                                        <td
                                            key={day}
                                            className="border bg-muted/40"
                                        />
                                    );
                            }
                        })}
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

/** Satu hari untuk layar sempit: jam pelajaran berurutan ke bawah. */
function SlotDay(props: GridProps & { day: number }) {
    const { schedule, day } = props;
    const daySlots = props.slots?.days[day] ?? [];
    const rows = gridRows({ [day]: daySlots });
    const cells = gridCells(
        rows,
        daySlots,
        schedule.filter((entry) => entry.day === day),
    );

    return (
        <ul className="space-y-2">
            {cells.map((cell, index) => {
                const row = rows[index];
                const key = `${row.kind}-${row.no}`;

                switch (cell.kind) {
                    case 'entry':
                        return (
                            <li key={key}>
                                <EntryCard {...props} entry={cell.entry} />
                            </li>
                        );
                    case 'empty':
                        return (
                            <li key={key} className="h-12">
                                <EmptySlot
                                    {...props}
                                    day={day}
                                    slot={cell.slot}
                                    taken={cell.taken}
                                    withNumber
                                />
                            </li>
                        );
                    case 'break':
                        return (
                            <li
                                key={key}
                                className="rounded-md bg-muted/40 py-1 text-center text-xs text-muted-foreground tabular-nums"
                            >
                                Istirahat {displayTime(cell.start)}–
                                {displayTime(cell.end)}
                            </li>
                        );
                    default:
                        return null;
                }
            })}
        </ul>
    );
}

function DayCard(props: GridProps & { day: number }) {
    const { schedule, day, onAdd, slots, busy = [] } = props;
    // Jam di lembaga lain disisipkan menurut jam; di tabel slot sudah didaftar tersendiri.
    const items = [
        ...schedule
            .filter((entry) => entry.day === day)
            .map((entry) => ({ start: entry.start, entry, item: null })),
        ...(slots === null
            ? busy
                  .filter((item) => item.day === day)
                  .map((item) => ({ start: item.start, entry: null, item }))
            : []),
    ].sort((a, b) => a.start.localeCompare(b.start));

    return (
        <div className="rounded-lg border">
            <h3 className="border-b bg-muted/40 px-3 py-1.5 text-sm font-medium">
                {dayName(day)}
            </h3>
            <ul className="space-y-2 p-2">
                {items.map(({ entry, item }) =>
                    entry ? (
                        <li key={entry.id}>
                            <EntryCard {...props} entry={entry} />
                        </li>
                    ) : (
                        <li key={busyKey(item)}>
                            <BusyCard item={item} />
                        </li>
                    ),
                )}
                {props.slots === null && onAdd && (
                    <li>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            className="w-full border border-dashed text-muted-foreground"
                            aria-label={`Tambah jadwal ${dayName(day)}`}
                            onClick={() => onAdd(day)}
                        >
                            <Plus />
                            Tambah
                        </Button>
                    </li>
                )}
            </ul>
        </div>
    );
}

function EmptySlot({
    day,
    slot,
    taken,
    onAdd,
    busy = [],
    withNumber = false,
}: GridProps & {
    day: number;
    slot: { no: number; start: string; end: string };
    /** Jamnya sudah terpakai jadwal di luar slot. */
    taken: boolean;
    withNumber?: boolean;
}) {
    const time = `${displayTime(slot.start)}–${displayTime(slot.end)}`;
    const label = withNumber ? `Jam ke-${slot.no} · ${time}` : time;

    const elsewhere = busy.find(
        (item) =>
            item.day === day && item.start < slot.end && item.end > slot.start,
    );

    if (taken || elsewhere || !onAdd) {
        return (
            <span
                className={cn(
                    'flex h-full flex-col items-center justify-center text-center text-xs text-muted-foreground tabular-nums',
                    withNumber && 'rounded-md border border-dashed',
                    elsewhere && 'rounded-md bg-muted/60',
                )}
            >
                {label}
                {taken && <span>Terpakai, lihat Di luar slot</span>}
                {!taken && elsewhere && (
                    <span>Sibuk: {elsewhere.organization}</span>
                )}
            </span>
        );
    }

    return (
        <button
            type="button"
            onClick={() => onAdd(day, slot.no)}
            aria-label={`Tambah jadwal ${dayName(day)} jam ke-${slot.no}, ${time}`}
            className={cn(
                'flex h-full w-full cursor-pointer items-center justify-center gap-1 rounded-md text-xs text-muted-foreground tabular-nums hover:bg-accent hover:text-accent-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                withNumber ? 'border border-dashed' : 'min-h-14 flex-col',
            )}
        >
            {label}
            <Plus className="size-4 text-primary" />
        </button>
    );
}

function EntryCard({
    entry,
    slots,
    canManage,
    lessonAttendance,
    onEdit,
    onRemove,
    fill = false,
    withDay = false,
    warning = false,
}: GridProps & {
    entry: ScheduleRow;
    /** Isi penuh tinggi sel tabel. */
    fill?: boolean;
    withDay?: boolean;
    warning?: boolean;
}) {
    const jp = entry.jp === null ? '' : ` · ${entry.jp} JP`;

    return (
        <div
            className={cn(
                'flex flex-col gap-1 rounded-md border p-2 text-sm',
                warning
                    ? 'border-amber-500/40 bg-amber-50 text-amber-900 dark:bg-amber-950/40 dark:text-amber-100'
                    : 'border-primary/25 bg-primary/5',
                fill && 'h-full',
            )}
        >
            <p className="font-medium break-words">{entry.subject}</p>
            <p className="text-xs break-words text-muted-foreground">
                {entry.class_name
                    ? `Kelas ${entry.class_name}`
                    : (entry.teacher ?? 'Pengampu belum ada')}
            </p>
            <p className="text-xs tabular-nums">
                {withDay && `${dayName(entry.day)} `}
                {displayTime(entry.start)}–{displayTime(entry.end)}
                {slots && jp}
            </p>
            {entry.group.length > 0 && <GroupBadge group={entry.group} />}
            {lessonAttendance && (
                <Link
                    href={`/kelas/jadwal/${entry.id}/presensi`}
                    className="inline-flex items-center gap-1 text-xs font-medium text-foreground underline underline-offset-4 hover:text-muted-foreground"
                >
                    <ClipboardCheck className="size-3.5" />
                    Presensi
                </Link>
            )}
            {canManage && (
                <div className="mt-auto flex gap-1">
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        className="size-8"
                        aria-label={`Ubah jadwal ${entry.subject} ${dayName(entry.day)} ${displayTime(entry.start)}`}
                        onClick={() => onEdit(entry)}
                    >
                        <Pencil />
                    </Button>
                    <Button
                        type="button"
                        size="icon"
                        variant="ghost"
                        className="size-8"
                        aria-label={`Hapus jadwal ${entry.subject} ${dayName(entry.day)} ${displayTime(entry.start)}`}
                        onClick={() => onRemove(entry)}
                    >
                        <Trash2 />
                    </Button>
                </div>
            )}
        </div>
    );
}

/** Penanda jadwal gabungan: "Gabungan: 9B, 9C". */
export function GroupBadge({
    group,
}: {
    group: { class_id: string; class_name: string }[];
}) {
    return (
        <p className="inline-flex items-center gap-1 self-start rounded-full bg-accent px-2 py-0.5 text-xs font-medium text-accent-foreground">
            <Users className="size-3 shrink-0" />
            Gabungan: {group.map((member) => member.class_name).join(', ')}
        </p>
    );
}
