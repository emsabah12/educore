import { Head } from '@inertiajs/react';
import {
    TeacherScheduleSection,
    type Assignment,
    type JoinOption,
    type ScheduleRow,
} from '@/components/academic/schedule-actions';
import {
    BoardEmpty,
    BoardHeader,
    boardPrintUrl,
    type BoardProps,
} from '@/components/academic/schedule-board-parts';
import type { BusyRow } from '@/components/academic/schedule-grid';
import type { Option } from '@/components/academic/student-actions';

type Props = BoardProps & {
    teachers: Option[];
    schedule: ScheduleRow[];
    /** Kelas & mapel yang diampu di lembaga ini. */
    assignments: Assignment[];
    /** Jam guru ini di lembaga lain. */
    busy: BusyRow[];
    joinOptions: Record<string, JoinOption[]>;
};

/**
 * Menu Jadwal pelajaran, per guru (PRD-002 §28.3, AC-15b).
 */
export default function ScheduleBoardTeacher(props: Props) {
    const { filters, options, selected, canManage } = props;

    return (
        <>
            <Head title="Jadwal pelajaran per guru" />

            <div className="flex w-full flex-1 flex-col gap-4 p-4">
                <BoardHeader
                    view="guru"
                    filters={filters}
                    options={options}
                    items={props.teachers}
                    selected={selected}
                    description={
                        canManage
                            ? 'Susun jadwal mengajar satu guru. Jam di lembaga lain ditandai sibuk.'
                            : 'Jadwal mengajar satu guru. Jam di lembaga lain ditandai sibuk.'
                    }
                />

                {selected === null ? (
                    options.organizations.length > 0 && (
                        <BoardEmpty>
                            Belum ada guru yang mengampu mata pelajaran di
                            lembaga dan tahun ajaran ini. Pengampu diatur di
                            detail kelas.
                        </BoardEmpty>
                    )
                ) : (
                    <TeacherScheduleSection
                        key={`${selected}-${filters.jadwal}`}
                        schedule={props.schedule}
                        assignments={props.assignments}
                        busy={props.busy}
                        canManage={canManage}
                        joinOptions={props.joinOptions}
                        slots={props.lessonSlots}
                        lessonAttendance={props.lessonAttendance}
                        period={props.period ?? undefined}
                        printUrl={boardPrintUrl({ ...filters, guru: selected })}
                    />
                )}
            </div>
        </>
    );
}
