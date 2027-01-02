import { Head, Link } from '@inertiajs/react';
import type { ClassSubjectRow } from '@/components/academic/class-subject-actions';
import {
    ScheduleSection,
    type JoinOption,
    type ScheduleRow,
} from '@/components/academic/schedule-actions';
import {
    BoardEmpty,
    BoardHeader,
    boardPrintUrl,
    type BoardProps,
} from '@/components/academic/schedule-board-parts';
import type { Option } from '@/components/academic/student-actions';

type Props = BoardProps & {
    classes: Option[];
    schedule: ScheduleRow[];
    subjects: ClassSubjectRow[];
    joinOptions: Record<string, JoinOption[]>;
    warnings: string[];
};

/**
 * Menu Jadwal pelajaran, per kelas (PRD-002 §28, AC-15a): tabel yang sama dengan detail kelas.
 */
export default function ScheduleBoard(props: Props) {
    const { filters, options, selected, warnings, canManage } = props;

    return (
        <>
            <Head title="Jadwal pelajaran" />

            <div className="flex w-full flex-1 flex-col gap-4 p-4">
                <BoardHeader
                    view="kelas"
                    filters={filters}
                    options={options}
                    items={props.classes}
                    selected={selected}
                    description={
                        canManage
                            ? 'Susun jadwal mingguan satu kelas. Tekan jam kosong untuk menambah pelajaran.'
                            : 'Jadwal mingguan satu kelas.'
                    }
                />

                {warnings.length > 0 && (
                    <section className="space-y-1 rounded-xl border border-amber-500/40 bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
                        <h2 className="font-medium">Guru bentrok</h2>
                        <ul className="list-inside list-disc space-y-1">
                            {warnings.map((warning) => (
                                <li key={warning}>{warning}</li>
                            ))}
                        </ul>
                    </section>
                )}

                {selected === null && options.organizations.length > 0 && (
                    <BoardEmpty>
                        Belum ada kelas aktif di lembaga dan tahun ajaran ini.{' '}
                        <Link
                            href="/kelas"
                            className="font-medium text-foreground underline underline-offset-4"
                        >
                            Buka daftar kelas
                        </Link>
                    </BoardEmpty>
                )}

                {selected !== null && (
                    <>
                        <ScheduleSection
                            key={`${selected}-${filters.jadwal}`}
                            classId={selected}
                            schedule={props.schedule}
                            subjects={props.subjects}
                            canManage={canManage}
                            joinOptions={props.joinOptions}
                            slots={props.lessonSlots}
                            lessonAttendance={props.lessonAttendance}
                            period={props.period ?? undefined}
                            printUrl={boardPrintUrl({
                                ...filters,
                                kelas: selected,
                            })}
                        />
                        <p className="text-sm text-muted-foreground">
                            Mata pelajaran dan pengampu diatur di{' '}
                            <Link
                                href={`/kelas/${selected}?tab=mapel`}
                                className="font-medium text-foreground underline underline-offset-4"
                            >
                                detail kelas
                            </Link>
                            .
                        </p>
                    </>
                )}
            </div>
        </>
    );
}
