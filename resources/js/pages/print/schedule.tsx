import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import {
    DAYS,
    dayName,
    displayTime,
    type BusyRow,
    type ScheduleRow,
} from '@/components/academic/schedule-grid';
import {
    entriesOffSlot,
    gridCells,
    gridRows,
    type LessonSlotForm,
} from '@/lib/lesson-slots';

type Props = {
    tenantName: string;
    organization: string;
    /** "Kelas VII-A" atau nama guru. */
    title: string;
    subtitle: string;
    schedule: ScheduleRow[];
    /** Jam guru di lembaga lain; kosong untuk cetak per kelas. */
    busy: BusyRow[];
    lessonSlots: LessonSlotForm | null;
    printedOn: string;
    backUrl: string;
};

const cellClass = 'border border-black p-1 align-middle text-center';
const headClass = `${cellClass} bg-gray-100 font-semibold`;

/** Cetak jadwal satu kelas atau satu guru, A4 mendatar (PRD-002 §28.4, AC-15c). */
export default function PrintSchedule(props: Props) {
    const { schedule, lessonSlots, busy } = props;
    const usesTable =
        lessonSlots !== null && Object.keys(lessonSlots.days).length > 0;
    const offSlot = usesTable ? entriesOffSlot(lessonSlots.days, schedule) : [];

    return (
        <>
            <Head title={`Jadwal ${props.title}`} />
            <style>
                {
                    '@page { size: A4 landscape; margin: 10mm; } @media print { thead { display: table-header-group; } tr { break-inside: avoid; } [data-sonner-toaster] { display: none; } }'
                }
            </style>

            <div className="mx-auto max-w-[297mm] space-y-4 p-4 print:max-w-none print:p-0">
                <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-gray-300 p-4 text-sm print:hidden">
                    <Link
                        href={props.backUrl}
                        className="inline-flex items-center gap-1 text-gray-600 hover:text-black"
                    >
                        <ArrowLeft className="size-4" />
                        Kembali ke jadwal
                    </Link>
                    <button
                        type="button"
                        onClick={() => window.print()}
                        className="inline-flex items-center gap-2 rounded-md bg-black px-4 py-2 font-medium text-white hover:bg-gray-800"
                    >
                        <Printer className="size-4" />
                        Cetak / simpan PDF
                    </button>
                </div>

                <article className="space-y-3 overflow-x-auto border border-gray-300 bg-white p-6 text-[10pt] leading-snug text-black print:overflow-visible print:border-0 print:p-0">
                    <header className="border-b-2 border-black pb-2 text-center">
                        <p className="font-semibold">{props.tenantName}</p>
                        <p className="text-base font-bold">
                            Jadwal Pelajaran {props.title}
                        </p>
                        <p>
                            {props.organization}. {props.subtitle}
                        </p>
                    </header>

                    {schedule.length === 0 ? (
                        <p>Belum ada jadwal.</p>
                    ) : usesTable ? (
                        <SlotTable schedule={schedule} slots={lessonSlots} />
                    ) : (
                        <TimeTable schedule={schedule} />
                    )}

                    {offSlot.length > 0 && (
                        <PlainList
                            title="Di luar jam pelajaran"
                            items={offSlot.map(
                                (entry) =>
                                    `${when(entry)} ${entry.subject}, ${who(entry)}`,
                            )}
                        />
                    )}
                    {busy.length > 0 && (
                        <PlainList
                            title="Mengajar di lembaga lain"
                            items={busy.map(
                                (item) => `${when(item)} ${item.organization}`,
                            )}
                        />
                    )}

                    <p className="text-right text-xs">
                        Dicetak{' '}
                        {new Date(
                            `${props.printedOn}T00:00:00`,
                        ).toLocaleDateString('id-ID', {
                            day: 'numeric',
                            month: 'long',
                            year: 'numeric',
                        })}
                    </p>
                </article>
            </div>
        </>
    );
}

function when(item: { day: number; start: string; end: string }): string {
    return `${dayName(item.day)} ${displayTime(item.start)}–${displayTime(item.end)}`;
}

/** Per kelas: nama guru. Per guru: semua kelasnya, termasuk kelas gabungan. */
function who(entry: ScheduleRow): string {
    return entry.class_name
        ? `Kelas ${[entry.class_name, ...entry.group.map((member) => member.class_name)].join(', ')}`
        : (entry.teacher ?? 'Pengampu belum ada');
}

function EntryText({
    entry,
    withTime = false,
}: {
    entry: ScheduleRow;
    withTime?: boolean;
}) {
    return (
        <>
            <p className="font-semibold break-words">{entry.subject}</p>
            <p className="text-[9pt] break-words">{who(entry)}</p>
            {withTime && (
                <p className="text-[8.5pt] tabular-nums">
                    {displayTime(entry.start)}–{displayTime(entry.end)}
                </p>
            )}
        </>
    );
}

/** Metode slot: jam ke- × hari. Jam ditulis di tiap sel karena bisa berbeda per hari. */
function SlotTable({
    schedule,
    slots,
}: {
    schedule: ScheduleRow[];
    slots: LessonSlotForm;
}) {
    const rows = gridRows(slots.days);
    const days = DAYS.filter(
        (day) => (slots.days[Number(day.value)] ?? []).length > 0,
    );
    const columns = days.map((day) => ({
        key: day.value,
        cells: gridCells(
            rows,
            slots.days[Number(day.value)],
            schedule.filter((entry) => String(entry.day) === day.value),
        ),
    }));

    return (
        <table className="w-full table-fixed border-collapse">
            <thead>
                <tr>
                    <th className={`${headClass} w-10`}>Jam</th>
                    {days.map((day) => (
                        <th key={day.value} className={headClass}>
                            {day.label}
                        </th>
                    ))}
                </tr>
            </thead>
            <tbody>
                {rows.map((row, index) => (
                    <tr key={`${row.kind}-${row.no}`}>
                        <th className={headClass}>
                            {row.kind === 'slot' ? row.no : ''}
                        </th>
                        {columns.map(({ key, cells }) => {
                            const cell = cells[index];

                            if (cell.kind === 'covered') {
                                return null;
                            }

                            if (cell.kind === 'entry') {
                                return (
                                    <td
                                        key={key}
                                        rowSpan={cell.span}
                                        className={cellClass}
                                    >
                                        <EntryText
                                            entry={cell.entry}
                                            withTime
                                        />
                                    </td>
                                );
                            }

                            return (
                                <td
                                    key={key}
                                    className={`${cellClass} text-[8.5pt] text-gray-600 tabular-nums`}
                                >
                                    {cell.kind === 'break' &&
                                        `Istirahat ${displayTime(cell.start)}–${displayTime(cell.end)}`}
                                    {cell.kind === 'empty' &&
                                        `${displayTime(cell.slot.start)}–${displayTime(cell.slot.end)}`}
                                </td>
                            );
                        })}
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

/** Metode jam bebas: satu baris per rentang jam yang dipakai. */
function TimeTable({ schedule }: { schedule: ScheduleRow[] }) {
    const times = [
        ...new Set(schedule.map((entry) => `${entry.start}|${entry.end}`)),
    ].sort();
    const days = DAYS.filter((day) =>
        schedule.some((entry) => String(entry.day) === day.value),
    );

    return (
        <table className="w-full table-fixed border-collapse">
            <thead>
                <tr>
                    <th className={`${headClass} w-28`}>Jam</th>
                    {days.map((day) => (
                        <th key={day.value} className={headClass}>
                            {day.label}
                        </th>
                    ))}
                </tr>
            </thead>
            <tbody>
                {times.map((time) => {
                    const [start, end] = time.split('|');

                    return (
                        <tr key={time}>
                            <th className={`${headClass} tabular-nums`}>
                                {displayTime(start)}–{displayTime(end)}
                            </th>
                            {days.map((day) => (
                                <td key={day.value} className={cellClass}>
                                    {schedule
                                        .filter(
                                            (entry) =>
                                                String(entry.day) ===
                                                    day.value &&
                                                entry.start === start &&
                                                entry.end === end,
                                        )
                                        .map((entry) => (
                                            <EntryText
                                                key={entry.id}
                                                entry={entry}
                                            />
                                        ))}
                                </td>
                            ))}
                        </tr>
                    );
                })}
            </tbody>
        </table>
    );
}

function PlainList({ title, items }: { title: string; items: string[] }) {
    return (
        <section>
            <h2 className="font-semibold">{title}</h2>
            <ul className="list-inside list-disc">
                {items.map((item) => (
                    <li key={item}>{item}</li>
                ))}
            </ul>
        </section>
    );
}
