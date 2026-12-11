import { Form, Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    CircleAlert,
    Lock,
    LockOpen,
    RefreshCw,
    Save,
} from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import type { GradingRules as Rules } from '@/components/academic/grading';
import {
    allComponents,
    aspectScore,
    finalScore,
    formatScore,
    parseScore,
    describePredicate,
    predicate,
    scaleText,
    showsAspects,
} from '@/components/academic/grading';
import { selectClass } from '@/components/academic/student-actions';
import { ConfirmAction } from '@/components/confirm-action';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useIsMobile } from '@/hooks/use-mobile';
import { cn } from '@/lib/utils';

type Option = { value: string; label: string };

type Student = {
    enrollment_id: string;
    student_id: string;
    name: string;
    gender: string | null;
    nisn: string | null;
    student_number: string | null;
    left: boolean;
    scores: Record<string, number | null>;
    aspects: Record<string, number | null>;
    letters: Record<string, string | null>;
    final: number | null;
    predicate: string | null;
    description: string | null;
};

type Props = {
    class: { id: string; name: string; organization: string; year: string };
    subject: { id: string; name: string; teacher: string | null };
    terms: Option[];
    term: { value: string; label: string; start: string; end: string } | null;
    sheet: {
        status: 'BELUM' | 'DRAFT' | 'FINAL';
        rules: Rules;
        grade_type: 'NUMBER' | 'LETTER';
        outdated: boolean;
        finalized: { by: string | null; at: string } | null;
        students: Student[];
        complete: number;
        required: number;
    } | null;
    past: boolean;
    canEdit: boolean;
    canManage: boolean;
    limits: { description: number; reason: number };
    baseUrl: string;
    backUrl: string;
    backLabel: string;
};

type Draft = {
    scores: Record<string, string>;
    letters: Record<string, string>;
    description: string;
};

const stampFormat = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium',
    timeStyle: 'short',
});

function isInvalid(value: string): boolean {
    return value.trim() !== '' && parseScore(value) === null;
}

function showScore(value: number | null): string {
    return formatScore(value);
}

/** Ringkasan bobot: "UTS 50%, UAS 50%" per aspek. */
function weights(rules: Rules): string {
    return rules.aspects
        .map((aspect) => {
            const parts = aspect.components
                .map((component) => `${component.name} ${component.weight}%`)
                .join(', ');

            return showsAspects(rules) ? `${aspect.name}: ${parts}` : parts;
        })
        .join(' · ');
}

/**
 * Lembar nilai satu mapel kelas per semester (PRD-002 §19 AC-5b). Lembaga beraspek (§22 AC-8a):
 * komponen dikelompokkan per aspek, nilai akhir = rata-rata aspek. Nilai aspek, nilai akhir &
 * predikat dihitung langsung saat diketik; server tetap menghitung ulang dan memeriksa semua aturan.
 * Mapel bernilai huruf (§22.4 AC-8b): per siswa memilih huruf skala predikat untuk tiap aspek.
 */
export default function GradeSheet(props: Props) {
    const { class: item, subject, terms, term, sheet, baseUrl } = props;

    return (
        <>
            <Head title={`Nilai ${subject.name} ${item.name}`} />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <Link
                    href={props.backUrl}
                    className="inline-flex w-fit items-center gap-1 text-sm font-medium text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    {props.backLabel}
                </Link>

                {/* Kepala lembar (UX-6c): identitas mapel + ringkasan angka + pilihan semester. */}
                <section className="flex flex-col gap-4 rounded-xl border p-5 lg:flex-row lg:items-start lg:justify-between">
                    <div className="min-w-0 space-y-1.5">
                        <p className="text-xs font-medium text-primary">
                            Kelas {item.name} / Mata pelajaran
                        </p>
                        <h1 className="flex flex-wrap items-center gap-2 text-2xl leading-tight font-semibold">
                            Lembar nilai: {subject.name}
                            {sheet && <StatusBadge status={sheet.status} />}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {[
                                `Kelas ${item.name}`,
                                item.organization,
                                `Tahun ajaran ${item.year}`,
                                subject.teacher
                                    ? `Pengampu: ${subject.teacher}`
                                    : null,
                            ]
                                .filter(Boolean)
                                .join(' · ')}
                        </p>
                        {sheet && <RulesSummary sheet={sheet} />}
                    </div>

                    {term !== null && sheet !== null && (
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-end lg:shrink-0">
                            <div className="grid grid-cols-3 divide-x rounded-lg border">
                                <Stat
                                    label="KKM"
                                    value={
                                        sheet.grade_type === 'NUMBER'
                                            ? String(sheet.rules.kkm)
                                            : '–'
                                    }
                                    accent
                                />
                                <Stat
                                    label="Siswa"
                                    value={String(sheet.required)}
                                />
                                <Stat
                                    label="Lengkap"
                                    value={`${sheet.complete}/${sheet.required}`}
                                />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="grade-term">Semester</Label>
                                <select
                                    id="grade-term"
                                    className={selectClass}
                                    value={term.value}
                                    onChange={(event) =>
                                        router.get(
                                            baseUrl,
                                            { semester: event.target.value },
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    {terms.map((option) => (
                                        <option
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </div>
                    )}
                </section>

                {term === null || sheet === null ? (
                    <Notice>
                        Tahun ajaran kelas ini belum punya semester. Atur
                        semesternya di Pengaturan akademik.
                    </Notice>
                ) : (
                    <>
                        <Banners {...props} sheet={sheet} term={term} />

                        {sheet.students.length === 0 ? (
                            <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                                Belum ada siswa di kelas ini pada semester
                                tersebut.
                            </p>
                        ) : props.canEdit && sheet.status !== 'FINAL' ? (
                            <SheetForm
                                // Data tersimpan berubah (mis. sesudah Simpan) → form dimuat ulang dari server.
                                key={`${term.value}-${sheet.status}-${JSON.stringify(
                                    sheet.students.map((student) => [
                                        student.scores,
                                        student.letters,
                                        student.description,
                                    ]),
                                )}`}
                                {...props}
                                sheet={sheet}
                                term={term}
                            />
                        ) : (
                            <ReadOnly sheet={sheet} />
                        )}
                    </>
                )}
            </div>
        </>
    );
}

function StatusBadge({ status }: { status: 'BELUM' | 'DRAFT' | 'FINAL' }) {
    if (status === 'FINAL') {
        return (
            <Badge>
                <Lock />
                Final
            </Badge>
        );
    }

    return (
        <Badge variant="outline">
            {status === 'DRAFT' ? 'Draf' : 'Belum diisi'}
        </Badge>
    );
}

/** Pemberitahuan: tahun lewat, final (+ buka kembali), aturan berubah (+ terapkan aturan terbaru). */
function Banners({
    sheet,
    term,
    past,
    canManage,
    limits,
    baseUrl,
}: Props & {
    sheet: NonNullable<Props['sheet']>;
    term: NonNullable<Props['term']>;
}) {
    return (
        <>
            {past && (
                <Notice>
                    Tahun ajaran kelas ini sudah lewat; nilainya hanya bisa
                    dilihat.
                </Notice>
            )}

            {sheet.status === 'FINAL' && (
                <div className="space-y-3 rounded-xl border p-4 text-sm">
                    <p className="flex items-start gap-2">
                        <Lock className="mt-0.5 size-4 shrink-0" />
                        <span>
                            Nilai sudah difinalkan
                            {sheet.finalized?.by
                                ? ` oleh ${sheet.finalized.by}`
                                : ''}
                            {sheet.finalized
                                ? ` (${stampFormat.format(new Date(sheet.finalized.at))})`
                                : ''}
                            . Nilai ini dipakai di rapor dan hanya bisa diubah
                            setelah dibuka kembali oleh operator.
                        </span>
                    </p>
                    {canManage && (
                        <ConfirmAction
                            trigger={
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                >
                                    <LockOpen />
                                    Buka kembali nilai
                                </Button>
                            }
                            title={`Buka kembali nilai ${term.label}?`}
                            description="Nilai bisa diubah lagi dan harus difinalkan ulang sebelum dipakai di rapor."
                            action={`${baseUrl}/buka-kembali`}
                            confirmLabel="Buka kembali"
                            destructive={false}
                            reason={{
                                label: 'Alasan membuka kembali',
                                max: limits.reason,
                            }}
                            errorBag="reopenGrades"
                            hidden={{ semester: term.value }}
                        />
                    )}
                </div>
            )}

            {sheet.outdated && (
                <div className="space-y-2 rounded-md border border-amber-500/50 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
                    <p className="flex gap-2">
                        <CircleAlert className="mt-0.5 size-4 shrink-0" />
                        <span>
                            Aturan penilaian lembaga sudah berubah sejak nilai
                            ini pertama kali disimpan. Lembar ini tetap memakai
                            aturan lama
                            {canManage
                                ? ' sampai Anda menerapkan aturan terbaru (nilai komponen yang kodenya sama tetap tersimpan; bila jenis nilai angka/huruf berganti, nilai lama dikosongkan).'
                                : '; minta operator menerapkan aturan terbaru bila perlu.'}
                        </span>
                    </p>
                    {canManage && (
                        <ConfirmAction
                            trigger={
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                >
                                    <RefreshCw />
                                    Terapkan aturan terbaru
                                </Button>
                            }
                            title="Terapkan aturan penilaian terbaru?"
                            description="Nilai komponen yang kodenya sama tetap tersimpan; bila jenis nilai angka/huruf berganti, nilai lama dikosongkan."
                            action={`${baseUrl}/aturan-terbaru`}
                            confirmLabel="Terapkan"
                            destructive={false}
                            errorBag="applyGradingRules"
                            hidden={{ semester: term.value }}
                        />
                    )}
                </div>
            )}
        </>
    );
}

function SheetForm({
    sheet,
    term,
    limits,
    baseUrl,
}: Props & {
    sheet: NonNullable<Props['sheet']>;
    term: NonNullable<Props['term']>;
}) {
    const { rules, students } = sheet;
    const letterMode = sheet.grade_type === 'LETTER';
    const initial = useMemo(
        () =>
            Object.fromEntries(
                students.map((student) => [
                    student.enrollment_id,
                    {
                        scores: Object.fromEntries(
                            allComponents(rules).map((component) => [
                                component.code,
                                showScore(
                                    student.scores[component.code] ?? null,
                                ).replace('.', ','),
                            ]),
                        ),
                        letters: Object.fromEntries(
                            rules.aspects.map((aspect) => [
                                aspect.code,
                                student.letters[aspect.code] ?? '',
                            ]),
                        ),
                        description: student.description ?? '',
                    },
                ]),
            ) as Record<string, Draft>,
        [students, rules],
    );
    const [values, setValues] = useState<Record<string, Draft>>(initial);
    const [confirming, setConfirming] = useState(false);
    const isMobile = useIsMobile();
    const dirty = JSON.stringify(values) !== JSON.stringify(initial);

    const setScore = (id: string, code: string, value: string) =>
        setValues((current) => ({
            ...current,
            [id]: {
                ...current[id],
                scores: { ...current[id].scores, [code]: value },
            },
        }));

    const setLetter = (id: string, code: string, value: string) =>
        setValues((current) => ({
            ...current,
            [id]: {
                ...current[id],
                letters: { ...current[id].letters, [code]: value },
            },
        }));

    const setDescription = (id: string, value: string) =>
        setValues((current) => ({
            ...current,
            [id]: { ...current[id], description: value },
        }));

    const invalid =
        !letterMode &&
        students.some((student) =>
            allComponents(rules).some((component) =>
                isInvalid(values[student.enrollment_id].scores[component.code]),
            ),
        );

    return (
        <div className="space-y-4">
            <Form
                action={baseUrl}
                method="post"
                errorBag="grades"
                options={{ preserveScroll: true }}
                className="space-y-4"
            >
                {({ processing, errors }) => (
                    <>
                        <input
                            type="hidden"
                            name="semester"
                            value={term.value}
                        />

                        {!isMobile ? (
                            <GradeTable
                                rules={rules}
                                letterMode={letterMode}
                                students={students}
                                edit={{
                                    values,
                                    setScore,
                                    setLetter,
                                    setDescription,
                                    descriptionMax: limits.description,
                                }}
                            />
                        ) : (
                            <ul className="grid gap-3">
                                {students.map((student, index) => {
                                    const draft = values[student.enrollment_id];
                                    const final = finalScore(
                                        rules,
                                        draft.scores,
                                    );

                                    return (
                                        <li
                                            key={student.enrollment_id}
                                            className={cn(
                                                'space-y-3 rounded-xl border p-4',
                                                !letterMode &&
                                                    final !== null &&
                                                    final < rules.kkm &&
                                                    'border-destructive/60',
                                            )}
                                        >
                                            <div className="flex flex-wrap items-start justify-between gap-2">
                                                <div className="min-w-0 text-sm">
                                                    <p className="font-medium break-words">
                                                        {index + 1}.{' '}
                                                        {student.name}
                                                    </p>
                                                    <p className="text-muted-foreground">
                                                        {[
                                                            student.gender,
                                                            student.nisn
                                                                ? `NISN ${student.nisn}`
                                                                : null,
                                                            student.left
                                                                ? 'sudah keluar dari kelas'
                                                                : null,
                                                        ]
                                                            .filter(Boolean)
                                                            .join(' · ')}
                                                    </p>
                                                </div>
                                                {letterMode ? (
                                                    <LetterBadge
                                                        rules={rules}
                                                        letters={draft.letters}
                                                    />
                                                ) : (
                                                    <FinalBadge
                                                        rules={rules}
                                                        score={final}
                                                    />
                                                )}
                                            </div>

                                            {letterMode && (
                                                <div className="grid grid-cols-[repeat(auto-fit,minmax(11rem,1fr))] gap-2">
                                                    {rules.aspects.map(
                                                        (aspect) => {
                                                            const id = `l-${student.enrollment_id}-${aspect.code}`;

                                                            return (
                                                                <div
                                                                    key={
                                                                        aspect.code
                                                                    }
                                                                    className="grid gap-1"
                                                                >
                                                                    <Label
                                                                        htmlFor={
                                                                            id
                                                                        }
                                                                        className="text-xs"
                                                                    >
                                                                        {showsAspects(
                                                                            rules,
                                                                        )
                                                                            ? aspect.name
                                                                            : 'Nilai huruf'}
                                                                    </Label>
                                                                    <select
                                                                        id={id}
                                                                        name={`grades[${student.enrollment_id}][letters][${aspect.code}]`}
                                                                        className={
                                                                            selectClass
                                                                        }
                                                                        value={
                                                                            draft
                                                                                .letters[
                                                                                aspect
                                                                                    .code
                                                                            ]
                                                                        }
                                                                        onChange={(
                                                                            event,
                                                                        ) =>
                                                                            setLetter(
                                                                                student.enrollment_id,
                                                                                aspect.code,
                                                                                event
                                                                                    .target
                                                                                    .value,
                                                                            )
                                                                        }
                                                                    >
                                                                        <option value="">
                                                                            Belum
                                                                            dinilai
                                                                        </option>
                                                                        {rules.predicates.map(
                                                                            (
                                                                                level,
                                                                            ) => (
                                                                                <option
                                                                                    key={
                                                                                        level.letter
                                                                                    }
                                                                                    value={
                                                                                        level.letter
                                                                                    }
                                                                                >
                                                                                    {describePredicate(
                                                                                        rules,
                                                                                        level.letter,
                                                                                    )}
                                                                                </option>
                                                                            ),
                                                                        )}
                                                                    </select>
                                                                </div>
                                                            );
                                                        },
                                                    )}
                                                </div>
                                            )}

                                            {!letterMode &&
                                                rules.aspects.map((aspect) => (
                                                    <AspectGroup
                                                        key={aspect.code}
                                                        rules={rules}
                                                        aspect={aspect}
                                                        score={aspectScore(
                                                            aspect,
                                                            draft.scores,
                                                        )}
                                                    >
                                                        {aspect.components.map(
                                                            (component) => {
                                                                const id = `g-${student.enrollment_id}-${component.code}`;
                                                                const value =
                                                                    draft
                                                                        .scores[
                                                                        component
                                                                            .code
                                                                    ];

                                                                return (
                                                                    <div
                                                                        key={
                                                                            component.code
                                                                        }
                                                                        className="grid gap-1"
                                                                    >
                                                                        <Label
                                                                            htmlFor={
                                                                                id
                                                                            }
                                                                            className="text-xs"
                                                                            title={
                                                                                component.name
                                                                            }
                                                                        >
                                                                            {
                                                                                component.code
                                                                            }{' '}
                                                                            <span className="text-muted-foreground">
                                                                                {
                                                                                    component.weight
                                                                                }
                                                                                %
                                                                            </span>
                                                                        </Label>
                                                                        <Input
                                                                            id={
                                                                                id
                                                                            }
                                                                            name={`grades[${student.enrollment_id}][scores][${component.code}]`}
                                                                            inputMode="decimal"
                                                                            autoComplete="off"
                                                                            value={
                                                                                value
                                                                            }
                                                                            aria-invalid={isInvalid(
                                                                                value,
                                                                            )}
                                                                            onChange={(
                                                                                event,
                                                                            ) =>
                                                                                setScore(
                                                                                    student.enrollment_id,
                                                                                    component.code,
                                                                                    event
                                                                                        .target
                                                                                        .value,
                                                                                )
                                                                            }
                                                                        />
                                                                    </div>
                                                                );
                                                            },
                                                        )}
                                                    </AspectGroup>
                                                ))}

                                            <Input
                                                aria-label={`Deskripsi ${student.name}`}
                                                name={`grades[${student.enrollment_id}][description]`}
                                                placeholder="Deskripsi capaian (opsional)"
                                                maxLength={limits.description}
                                                value={draft.description}
                                                onChange={(event) =>
                                                    setDescription(
                                                        student.enrollment_id,
                                                        event.target.value,
                                                    )
                                                }
                                            />
                                        </li>
                                    );
                                })}
                            </ul>
                        )}

                        {invalid && (
                            <p className="text-sm text-red-600 dark:text-red-400">
                                Ada nilai yang tidak sah (harus angka 0–100,
                                paling banyak 2 angka di belakang koma).
                            </p>
                        )}
                        <InputError
                            message={
                                errors.grades ??
                                errors.form ??
                                errors.semester ??
                                Object.entries(errors).find(([field]) =>
                                    field.startsWith('grades.'),
                                )?.[1]
                            }
                        />

                        <div className="sticky bottom-[var(--bottom-nav-height,0px)] z-20 -mx-4 flex flex-col gap-3 border-t bg-background/95 px-4 py-3 backdrop-blur sm:flex-row sm:items-center sm:justify-between md:-mx-6 md:px-6">
                            <p className="hidden text-xs text-muted-foreground sm:block">
                                {letterMode
                                    ? 'Pilih huruf untuk tiap siswa, lalu simpan.'
                                    : `Nilai akhir di bawah KKM (${rules.kkm}) ditandai merah. Nilai aspek dan nilai akhir dihitung otomatis.`}
                            </p>
                            <div className="grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                                <Button
                                    type="submit"
                                    disabled={processing || invalid}
                                >
                                    <Save />
                                    {processing ? 'Menyimpan…' : 'Simpan nilai'}
                                </Button>
                                {sheet.status === 'DRAFT' && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setConfirming(true)}
                                        disabled={dirty}
                                        title={
                                            dirty
                                                ? 'Simpan perubahan dulu sebelum memfinalkan.'
                                                : undefined
                                        }
                                    >
                                        <Lock />
                                        Finalkan
                                    </Button>
                                )}
                            </div>
                        </div>
                        {dirty && sheet.status === 'DRAFT' && (
                            <p className="-mt-2 text-xs text-muted-foreground">
                                Ada perubahan yang belum disimpan. Simpan dulu
                                sebelum memfinalkan.
                            </p>
                        )}
                    </>
                )}
            </Form>

            <FormDialog
                open={confirming}
                onOpenChange={setConfirming}
                title={`Finalkan nilai ${term.label}?`}
                description="Semua siswa yang masih di kelas harus sudah dinilai lengkap. Sesudahnya nilai hanya bisa diubah setelah dibuka kembali oleh operator."
            >
                <Form
                    action={`${baseUrl}/final`}
                    method="post"
                    errorBag="finalizeGrades"
                    options={{ preserveScroll: true }}
                    onSuccess={() => setConfirming(false)}
                    className="space-y-3 text-sm"
                >
                    {({ processing, errors }) => (
                        <>
                            <input
                                type="hidden"
                                name="semester"
                                value={term.value}
                            />
                            <InputError message={errors.form} />
                            <div className="grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                                <Button type="submit" disabled={processing}>
                                    {processing
                                        ? 'Memfinalkan…'
                                        : 'Ya, finalkan'}
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setConfirming(false)}
                                >
                                    Batal
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </FormDialog>
        </div>
    );
}

function ReadOnly({ sheet }: { sheet: NonNullable<Props['sheet']> }) {
    const { rules } = sheet;
    const isMobile = useIsMobile();

    if (!isMobile) {
        return (
            <GradeTable
                rules={rules}
                letterMode={sheet.grade_type === 'LETTER'}
                students={sheet.students}
            />
        );
    }

    return (
        <ul className="grid gap-3">
            {sheet.students.map((student, index) => (
                <li
                    key={student.enrollment_id}
                    className="space-y-3 rounded-xl border p-4"
                >
                    <div className="flex flex-wrap items-start justify-between gap-2">
                        <div className="min-w-0 text-sm">
                            <p className="font-medium break-words">
                                {index + 1}. {student.name}
                            </p>
                            {student.left && (
                                <p className="text-muted-foreground">
                                    sudah keluar dari kelas
                                </p>
                            )}
                        </div>
                        {sheet.grade_type === 'LETTER' ? (
                            <LetterBadge
                                rules={rules}
                                letters={student.letters}
                            />
                        ) : (
                            <FinalBadge rules={rules} score={student.final} />
                        )}
                    </div>
                    {sheet.grade_type === 'NUMBER' &&
                        rules.aspects.map((aspect) => (
                            <AspectGroup
                                key={aspect.code}
                                rules={rules}
                                aspect={aspect}
                                score={student.aspects[aspect.code] ?? null}
                            >
                                {aspect.components.map((component) => (
                                    <div
                                        key={component.code}
                                        className="rounded-md bg-muted/50 px-2 py-1 text-sm"
                                    >
                                        <p className="text-xs text-muted-foreground">
                                            {component.code} {component.weight}%
                                        </p>
                                        <p className="tabular-nums">
                                            {showScore(
                                                student.scores[
                                                    component.code
                                                ] ?? null,
                                            ) || '—'}
                                        </p>
                                    </div>
                                ))}
                            </AspectGroup>
                        ))}
                    {student.description && (
                        <p className="text-sm break-words text-muted-foreground">
                            {student.description}
                        </p>
                    )}
                </li>
            ))}
        </ul>
    );
}

/**
 * Isian komponen satu aspek. Aturan beraspek → diberi judul nama aspek & nilai aspeknya; aturan
 * satu aspek bawaan → kotak komponen saja seperti sebelumnya.
 */
function AspectGroup({
    rules,
    aspect,
    score,
    children,
}: {
    rules: Rules;
    aspect: Rules['aspects'][number];
    score: number | null;
    children: React.ReactNode;
}) {
    const grid = (
        <div className="grid grid-cols-[repeat(auto-fit,minmax(4.5rem,1fr))] gap-2">
            {children}
        </div>
    );

    if (!showsAspects(rules)) {
        return grid;
    }

    return (
        <fieldset className="space-y-2 rounded-lg bg-muted/40 p-3">
            <legend className="sr-only">{aspect.name}</legend>
            <p className="flex flex-wrap items-center justify-between gap-2 text-sm">
                <span className="font-medium">{aspect.name}</span>
                <span className="text-muted-foreground tabular-nums">
                    {score === null
                        ? 'Nilai: —'
                        : `Nilai: ${score} · ${describePredicate(rules, predicate(rules, score))}`}
                </span>
            </p>
            {grid}
        </fieldset>
    );
}

function FinalBadge({ rules, score }: { rules: Rules; score: number | null }) {
    if (score === null) {
        return (
            <span className="text-sm text-muted-foreground">
                Nilai akhir: —
            </span>
        );
    }

    const below = score < rules.kkm;

    return (
        <span
            className={
                'rounded-md px-2 py-1 text-sm font-medium tabular-nums ' +
                (below
                    ? 'bg-red-50 text-red-700 dark:bg-red-950/40 dark:text-red-300'
                    : 'bg-muted')
            }
        >
            Akhir {formatScore(score, rules.aspects.length > 1 ? 1 : 0)} ·{' '}
            {describePredicate(rules, predicate(rules, score))}
            {below && ' · di bawah KKM'}
        </span>
    );
}

/** Ringkasan nilai huruf: "B Baik" atau per aspek "Praktik: B". */
function LetterBadge({
    rules,
    letters,
}: {
    rules: Rules;
    letters: Record<string, string | null>;
}) {
    const filled = rules.aspects.filter((aspect) => letters[aspect.code]);

    if (filled.length < rules.aspects.length) {
        return (
            <span className="text-sm text-muted-foreground">Belum lengkap</span>
        );
    }

    return (
        <span className="rounded-md bg-muted px-2 py-1 text-sm font-medium">
            {rules.aspects
                .map((aspect) => {
                    const text = describePredicate(
                        rules,
                        letters[aspect.code] ?? '',
                    );

                    return rules.aspects.length > 1
                        ? `${aspect.name}: ${text}`
                        : text;
                })
                .join(' · ')}
        </span>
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

/** Ringkasan aturan di kepala lembar: skala & bobot (angka) atau pilihan huruf. */
function RulesSummary({ sheet }: { sheet: NonNullable<Props['sheet']> }) {
    if (sheet.grade_type === 'LETTER') {
        return (
            <p className="text-xs text-muted-foreground">
                Nilai huruf ·{' '}
                {sheet.rules.predicates
                    .map((level) =>
                        describePredicate(sheet.rules, level.letter),
                    )
                    .join(', ')}
            </p>
        );
    }

    return (
        <p className="text-xs text-muted-foreground">
            {scaleText(sheet.rules)} · {weights(sheet.rules)}
            {sheet.rules.aspects.length > 1 &&
                ` · Nilai akhir = rata-rata nilai ${sheet.rules.aspects
                    .map((aspect) => aspect.name)
                    .join(' dan ')}`}
        </p>
    );
}

function Stat({
    label,
    value,
    accent = false,
}: {
    label: string;
    value: string;
    accent?: boolean;
}) {
    return (
        <div className="px-4 py-2">
            <p className="text-xs text-muted-foreground">{label}</p>
            <p
                className={cn(
                    'text-xl font-semibold tabular-nums',
                    accent && 'text-primary',
                )}
            >
                {value}
            </p>
        </div>
    );
}

type TableEdit = {
    values: Record<string, Draft>;
    setScore: (id: string, code: string, value: string) => void;
    setLetter: (id: string, code: string, value: string) => void;
    setDescription: (id: string, value: string) => void;
    descriptionMax: number;
};

/**
 * Tabel lembar nilai untuk layar ≥ 768 px (prototipe "lembar nilai beraspek"): kolom dikelompokkan
 * per aspek dengan nilai aspek di ujungnya, lalu nilai akhir, predikat, deskripsi. Kolom nama
 * menempel saat tabel digeser ke samping. Tanpa `edit` → hanya tampil (final / tidak berhak ubah).
 */
function GradeTable({
    rules,
    letterMode,
    students,
    edit,
}: {
    rules: Rules;
    letterMode: boolean;
    students: Student[];
    edit?: TableEdit;
}) {
    const grouped = showsAspects(rules);
    const aspectTint = (index: number) =>
        index % 2 === 0 ? 'bg-primary/5' : 'bg-muted/60';

    return (
        <div className="overflow-x-auto rounded-xl border">
            <table className="w-full border-collapse text-sm">
                <thead className="text-xs text-muted-foreground">
                    <tr className="border-b">
                        <th
                            rowSpan={grouped && !letterMode ? 2 : 1}
                            className="sticky left-0 z-10 min-w-56 bg-card px-4 py-3 text-left font-medium"
                        >
                            Nama siswa
                        </th>
                        {letterMode
                            ? rules.aspects.map((aspect, index) => (
                                  <th
                                      key={aspect.code}
                                      className={cn(
                                          'border-l px-3 py-3 text-center font-medium',
                                          aspectTint(index),
                                      )}
                                  >
                                      {grouped ? aspect.name : 'Nilai huruf'}
                                  </th>
                              ))
                            : grouped
                              ? rules.aspects.map((aspect, index) => (
                                    <th
                                        key={aspect.code}
                                        colSpan={aspect.components.length + 1}
                                        className={cn(
                                            'border-l px-3 py-2 text-center font-semibold text-foreground',
                                            aspectTint(index),
                                        )}
                                    >
                                        Aspek {index + 1}: {aspect.name}
                                    </th>
                                ))
                              : rules.aspects[0]?.components.map(
                                    (component) => (
                                        <ComponentHead
                                            key={component.code}
                                            component={component}
                                        />
                                    ),
                                )}
                        {!letterMode && (
                            <th
                                rowSpan={grouped ? 2 : 1}
                                className="border-l px-3 py-3 text-center font-medium"
                            >
                                Nilai akhir
                            </th>
                        )}
                        <th
                            rowSpan={grouped && !letterMode ? 2 : 1}
                            className="border-l px-3 py-3 text-center font-medium"
                        >
                            Predikat
                        </th>
                        <th
                            rowSpan={grouped && !letterMode ? 2 : 1}
                            className="min-w-52 border-l px-3 py-3 text-left font-medium"
                        >
                            Deskripsi
                        </th>
                    </tr>
                    {grouped && !letterMode && (
                        <tr className="border-b">
                            {rules.aspects.map((aspect, index) => (
                                <Fragment key={aspect.code}>
                                    {aspect.components.map(
                                        (component, position) => (
                                            <ComponentHead
                                                key={component.code}
                                                component={component}
                                                className={cn(
                                                    aspectTint(index),
                                                    position === 0 &&
                                                        'border-l',
                                                )}
                                            />
                                        ),
                                    )}
                                    <th
                                        className={cn(
                                            'px-2 py-2 text-center font-medium',
                                            aspectTint(index),
                                        )}
                                    >
                                        Nilai aspek
                                    </th>
                                </Fragment>
                            ))}
                        </tr>
                    )}
                </thead>
                <tbody className="divide-y">
                    {students.map((student, index) => {
                        const draft = edit?.values[student.enrollment_id];
                        const scores: Record<string, string> = draft
                            ? draft.scores
                            : Object.fromEntries(
                                  allComponents(rules).map((component) => [
                                      component.code,
                                      formatScore(
                                          student.scores[component.code] ??
                                              null,
                                      ),
                                  ]),
                              );
                        const letters = draft
                            ? draft.letters
                            : Object.fromEntries(
                                  rules.aspects.map((aspect) => [
                                      aspect.code,
                                      student.letters[aspect.code] ?? '',
                                  ]),
                              );
                        const final = draft
                            ? finalScore(rules, draft.scores)
                            : student.final;
                        const below =
                            !letterMode && final !== null && final < rules.kkm;

                        return (
                            <tr
                                key={student.enrollment_id}
                                className="hover:bg-muted/30"
                            >
                                <td className="sticky left-0 z-10 bg-card px-4 py-3">
                                    <div className="flex items-start gap-3">
                                        <span className="w-5 shrink-0 pt-0.5 text-right text-xs text-muted-foreground tabular-nums">
                                            {index + 1}
                                        </span>
                                        <div className="min-w-0">
                                            <p className="font-semibold break-words">
                                                {student.name}
                                            </p>
                                            <p className="font-mono text-xs text-muted-foreground">
                                                {[
                                                    student.student_number
                                                        ? `NIS ${student.student_number}`
                                                        : student.nisn
                                                          ? `NISN ${student.nisn}`
                                                          : null,
                                                    student.left
                                                        ? 'keluar dari kelas'
                                                        : null,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </p>
                                        </div>
                                    </div>
                                </td>

                                {letterMode
                                    ? rules.aspects.map((aspect) => (
                                          <td
                                              key={aspect.code}
                                              className="border-l px-3 py-2"
                                          >
                                              {edit ? (
                                                  <select
                                                      aria-label={`${grouped ? aspect.name : 'Nilai huruf'} ${student.name}`}
                                                      name={`grades[${student.enrollment_id}][letters][${aspect.code}]`}
                                                      className={selectClass}
                                                      value={
                                                          letters[aspect.code]
                                                      }
                                                      onChange={(event) =>
                                                          edit.setLetter(
                                                              student.enrollment_id,
                                                              aspect.code,
                                                              event.target
                                                                  .value,
                                                          )
                                                      }
                                                  >
                                                      <option value="">
                                                          Belum dinilai
                                                      </option>
                                                      {rules.predicates.map(
                                                          (level) => (
                                                              <option
                                                                  key={
                                                                      level.letter
                                                                  }
                                                                  value={
                                                                      level.letter
                                                                  }
                                                              >
                                                                  {describePredicate(
                                                                      rules,
                                                                      level.letter,
                                                                  )}
                                                              </option>
                                                          ),
                                                      )}
                                                  </select>
                                              ) : (
                                                  <p className="text-center">
                                                      {letters[aspect.code]
                                                          ? describePredicate(
                                                                rules,
                                                                letters[
                                                                    aspect.code
                                                                ],
                                                            )
                                                          : '—'}
                                                  </p>
                                              )}
                                          </td>
                                      ))
                                    : rules.aspects.map(
                                          (aspect, aspectIndex) => {
                                              const value = draft
                                                  ? aspectScore(aspect, scores)
                                                  : (student.aspects[
                                                        aspect.code
                                                    ] ?? null);

                                              return (
                                                  <Fragment key={aspect.code}>
                                                      {aspect.components.map(
                                                          (
                                                              component,
                                                              position,
                                                          ) => (
                                                              <td
                                                                  key={
                                                                      component.code
                                                                  }
                                                                  className={cn(
                                                                      'px-2 py-2 text-center',
                                                                      position ===
                                                                          0 &&
                                                                          'border-l',
                                                                  )}
                                                              >
                                                                  {edit ? (
                                                                      <Input
                                                                          aria-label={`${component.name} ${student.name}`}
                                                                          name={`grades[${student.enrollment_id}][scores][${component.code}]`}
                                                                          inputMode="decimal"
                                                                          autoComplete="off"
                                                                          className="mx-auto h-9 w-16 text-center tabular-nums"
                                                                          value={
                                                                              scores[
                                                                                  component
                                                                                      .code
                                                                              ]
                                                                          }
                                                                          aria-invalid={isInvalid(
                                                                              scores[
                                                                                  component
                                                                                      .code
                                                                              ],
                                                                          )}
                                                                          onChange={(
                                                                              event,
                                                                          ) =>
                                                                              edit.setScore(
                                                                                  student.enrollment_id,
                                                                                  component.code,
                                                                                  event
                                                                                      .target
                                                                                      .value,
                                                                              )
                                                                          }
                                                                      />
                                                                  ) : (
                                                                      <span className="tabular-nums">
                                                                          {scores[
                                                                              component
                                                                                  .code
                                                                          ] ||
                                                                              '—'}
                                                                      </span>
                                                                  )}
                                                              </td>
                                                          ),
                                                      )}
                                                      {grouped && (
                                                          <td
                                                              className={cn(
                                                                  'px-2 py-2 text-center font-semibold text-primary tabular-nums',
                                                                  aspectTint(
                                                                      aspectIndex,
                                                                  ),
                                                              )}
                                                          >
                                                              {value === null
                                                                  ? '—'
                                                                  : value}
                                                          </td>
                                                      )}
                                                  </Fragment>
                                              );
                                          },
                                      )}

                                {!letterMode && (
                                    <td
                                        className={cn(
                                            'border-l px-3 py-2 text-center text-base font-semibold tabular-nums',
                                            below &&
                                                'bg-destructive/10 text-destructive',
                                        )}
                                    >
                                        {final === null
                                            ? '—'
                                            : formatScore(
                                                  final,
                                                  rules.aspects.length > 1
                                                      ? 1
                                                      : 0,
                                              )}
                                    </td>
                                )}
                                <td className="border-l px-3 py-2 text-center">
                                    {letterMode ? (
                                        <LetterBadge
                                            rules={rules}
                                            letters={letters}
                                        />
                                    ) : final === null ? (
                                        <span className="text-muted-foreground">
                                            —
                                        </span>
                                    ) : (
                                        <Badge
                                            variant={
                                                below
                                                    ? 'destructive'
                                                    : 'secondary'
                                            }
                                        >
                                            {describePredicate(
                                                rules,
                                                predicate(rules, final),
                                            )}
                                        </Badge>
                                    )}
                                </td>
                                <td className="border-l px-3 py-2">
                                    {edit ? (
                                        <Input
                                            aria-label={`Deskripsi ${student.name}`}
                                            name={`grades[${student.enrollment_id}][description]`}
                                            placeholder="Deskripsi capaian (opsional)"
                                            maxLength={edit.descriptionMax}
                                            value={draft?.description ?? ''}
                                            onChange={(event) =>
                                                edit.setDescription(
                                                    student.enrollment_id,
                                                    event.target.value,
                                                )
                                            }
                                        />
                                    ) : (
                                        <p className="text-muted-foreground">
                                            {student.description || '—'}
                                        </p>
                                    )}
                                </td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}

function ComponentHead({
    component,
    className,
}: {
    component: Rules['aspects'][number]['components'][number];
    className?: string;
}) {
    return (
        <th
            className={cn('px-2 py-2 text-center font-medium', className)}
            title={component.code}
        >
            {component.name}
            <span className="block font-normal">({component.weight}%)</span>
        </th>
    );
}
