import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { ClassSubjectRow } from '@/components/academic/class-subject-actions';
import {
    ScheduleSection,
    type JoinOption,
    type ScheduleRow,
} from '@/components/academic/schedule-actions';
import {
    PeriodBadge,
    type PeriodState,
} from '@/components/academic/schedule-period-form';
import Heading from '@/components/heading';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { dateRange } from '@/lib/date-range';
import type { LessonSlotForm } from '@/lib/lesson-slots';

type Props = {
    period: {
        id: string;
        name: string;
        start: string;
        end: string;
        state: PeriodState;
        state_label: string;
    };
    schoolClass: { id: string; name: string };
    classes: { value: string; label: string }[];
    schedule: ScheduleRow[];
    subjects: ClassSubjectRow[];
    joinOptions: Record<string, JoinOption[]>;
    lessonSlots: LessonSlotForm | null;
    warnings: string[];
    canManage: boolean;
    lessonAttendance: boolean;
};

/**
 * Jadwal satu kelas selama periode jadwal khusus (PRD-002 §27.2, AC-14c-2): jam, hari, dan mapel boleh berbeda
 * dari jadwal reguler. Mapel & pengampu tetap diatur di detail kelas.
 */
export default function SchedulePeriodClass({
    period,
    schoolClass,
    classes,
    schedule,
    subjects,
    joinOptions,
    lessonSlots,
    warnings,
    canManage,
    lessonAttendance,
}: Props) {
    const url = `/akademik/jadwal-khusus/${period.id}`;

    return (
        <>
            <Head title={`${schoolClass.name} — ${period.name}`} />

            <div className="flex w-full flex-1 flex-col gap-4 p-4 md:p-6">
                <Button
                    variant="ghost"
                    size="sm"
                    asChild
                    className="self-start"
                >
                    <Link href={url}>
                        <ArrowLeft />
                        {period.name}
                    </Link>
                </Button>

                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <Heading
                            title={`Jadwal khusus ${schoolClass.name}`}
                            description={`${period.name} · ${dateRange(period.start, period.end)}`}
                        />
                        <div className="-mt-3">
                            <PeriodBadge
                                state={period.state}
                                label={period.state_label}
                            />
                        </div>
                    </div>
                    <div className="grid gap-1.5 sm:w-56">
                        <Label htmlFor="class-picker">Kelas</Label>
                        <select
                            id="class-picker"
                            className={selectClass}
                            value={schoolClass.id}
                            onChange={(event) =>
                                router.visit(
                                    `${url}/kelas/${event.target.value}`,
                                )
                            }
                        >
                            {classes.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>
                </div>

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

                <ScheduleSection
                    key={schoolClass.id}
                    classId={schoolClass.id}
                    schedule={schedule}
                    subjects={subjects}
                    canManage={canManage}
                    joinOptions={joinOptions}
                    slots={lessonSlots}
                    lessonAttendance={lessonAttendance}
                    period={{ id: period.id, draft: period.state === 'draf' }}
                />

                {canManage && (
                    <p className="text-sm text-muted-foreground">
                        Pelajaran yang hanya ada di periode ini (mis. kajian
                        kitab) ditambahkan dulu sebagai mata pelajaran di{' '}
                        <Link
                            href={`/kelas/${schoolClass.id}`}
                            className="font-medium text-foreground underline underline-offset-4"
                        >
                            detail kelas {schoolClass.name}
                        </Link>
                        .
                    </p>
                )}
            </div>
        </>
    );
}
