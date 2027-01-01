import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import type { ClassSubjectRow } from '@/components/academic/class-subject-actions';
import {
    ScheduleSection,
    type JoinOption,
    type ScheduleRow,
} from '@/components/academic/schedule-actions';
import type { Option } from '@/components/academic/student-actions';
import Heading from '@/components/heading';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import type { LessonSlotForm } from '@/lib/lesson-slots';

type Filters = {
    lembaga: string | null;
    tahun: string | null;
    kelas: string | null;
    /** Periode jadwal khusus; null = jadwal reguler. */
    jadwal: string | null;
};

type Props = {
    filters: Filters;
    options: {
        organizations: Option[];
        years: Option[];
        classes: Option[];
        periods: Option[];
    };
    period: { id: string; draft: boolean } | null;
    schedule: ScheduleRow[];
    subjects: ClassSubjectRow[];
    joinOptions: Record<string, JoinOption[]>;
    lessonSlots: LessonSlotForm | null;
    warnings: string[];
    canManage: boolean;
    lessonAttendance: boolean;
};

const URL = '/akademik/jadwal-pelajaran';

/**
 * Menu Jadwal pelajaran (PRD-002 §28, AC-15a): pilih lembaga, tahun ajaran, kelas, dan jadwal (reguler atau periode
 * khusus), lalu susun di tabel yang sama dengan detail kelas.
 */
export default function ScheduleBoard({
    filters,
    options,
    period,
    schedule,
    subjects,
    joinOptions,
    lessonSlots,
    warnings,
    canManage,
    lessonAttendance,
}: Props) {
    const open = (next: Partial<Filters>) =>
        router.get(
            URL,
            Object.fromEntries(
                Object.entries(next).filter(([, value]) => Boolean(value)),
            ) as Record<string, string>,
            { preserveScroll: true, replace: true },
        );
    const classIndex = options.classes.findIndex(
        (option) => option.value === filters.kelas,
    );
    const openClass = (id: string) =>
        open({ kelas: id, jadwal: filters.jadwal });

    return (
        <>
            <Head title="Jadwal pelajaran" />

            <div className="flex w-full flex-1 flex-col gap-4 p-4">
                <Heading
                    title="Jadwal pelajaran"
                    description={
                        canManage
                            ? 'Susun jadwal mingguan satu kelas. Tekan jam kosong untuk menambah pelajaran.'
                            : 'Jadwal mingguan satu kelas.'
                    }
                />

                {options.organizations.length === 0 ? (
                    <Empty>
                        Belum ada lembaga yang bisa Anda buka dari lembaga kerja
                        ini.
                    </Empty>
                ) : (
                    <>
                        <div className="grid grid-cols-[repeat(auto-fit,minmax(12rem,1fr))] gap-3 rounded-xl border p-4">
                            <Picker
                                id="board-organization"
                                label="Lembaga"
                                options={options.organizations}
                                value={filters.lembaga}
                                onChange={(lembaga) => open({ lembaga })}
                            />
                            <Picker
                                id="board-year"
                                label="Tahun ajaran"
                                options={options.years}
                                value={filters.tahun}
                                empty="Belum ada tahun ajaran"
                                onChange={(tahun) =>
                                    open({ lembaga: filters.lembaga, tahun })
                                }
                            />
                            <Picker
                                id="board-period"
                                label="Jadwal"
                                options={[
                                    { value: '', label: 'Reguler' },
                                    ...options.periods,
                                ]}
                                value={filters.jadwal ?? ''}
                                onChange={(jadwal) =>
                                    open({ kelas: filters.kelas, jadwal })
                                }
                            />
                            <div className="flex items-end gap-1">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label="Kelas sebelumnya"
                                    disabled={classIndex <= 0}
                                    onClick={() =>
                                        openClass(
                                            options.classes[classIndex - 1]
                                                .value,
                                        )
                                    }
                                >
                                    <ChevronLeft />
                                </Button>
                                <div className="min-w-0 flex-1">
                                    <Picker
                                        id="board-class"
                                        label="Kelas"
                                        options={options.classes}
                                        value={filters.kelas}
                                        empty="Belum ada kelas"
                                        onChange={openClass}
                                    />
                                </div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label="Kelas berikutnya"
                                    disabled={
                                        classIndex < 0 ||
                                        classIndex >= options.classes.length - 1
                                    }
                                    onClick={() =>
                                        openClass(
                                            options.classes[classIndex + 1]
                                                .value,
                                        )
                                    }
                                >
                                    <ChevronRight />
                                </Button>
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

                        {filters.kelas === null ? (
                            <Empty>
                                Belum ada kelas aktif di lembaga dan tahun
                                ajaran ini.{' '}
                                <Link
                                    href="/kelas"
                                    className="font-medium text-foreground underline underline-offset-4"
                                >
                                    Buka daftar kelas
                                </Link>
                            </Empty>
                        ) : (
                            <ScheduleSection
                                key={`${filters.kelas}-${filters.jadwal}`}
                                classId={filters.kelas}
                                schedule={schedule}
                                subjects={subjects}
                                canManage={canManage}
                                joinOptions={joinOptions}
                                slots={lessonSlots}
                                lessonAttendance={lessonAttendance}
                                period={period ?? undefined}
                            />
                        )}

                        {filters.kelas !== null && (
                            <p className="text-sm text-muted-foreground">
                                Mata pelajaran dan pengampu diatur di{' '}
                                <Link
                                    href={`/kelas/${filters.kelas}?tab=mapel`}
                                    className="font-medium text-foreground underline underline-offset-4"
                                >
                                    detail kelas
                                </Link>
                                .
                            </p>
                        )}
                    </>
                )}
            </div>
        </>
    );
}

function Picker({
    id,
    label,
    options,
    value,
    empty,
    onChange,
}: {
    id: string;
    label: string;
    options: Option[];
    value: string | null;
    empty?: string;
    onChange: (value: string) => void;
}) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            <select
                id={id}
                className={selectClass}
                value={value ?? ''}
                disabled={options.length === 0}
                onChange={(event) => onChange(event.target.value)}
            >
                {options.length === 0 && <option value="">{empty}</option>}
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </div>
    );
}

function Empty({ children }: { children: React.ReactNode }) {
    return (
        <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
            {children}
        </p>
    );
}
