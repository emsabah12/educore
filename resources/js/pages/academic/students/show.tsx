import { PersonPhoto } from '@/components/person-photo';
import type { PersonPhotoProps } from '@/components/person-photo';
import { GuardianWhatsApp } from '@/components/academic/guardian-whatsapp';
import { Head, Link } from '@inertiajs/react';
import type { ProfileSection } from '@/components/profile-sections';
import { ProfileSections } from '@/components/profile-sections';
import type {
    AttendanceCard,
    CardKindOption,
} from '@/components/attendance-cards';
import { AttendanceCardsSection } from '@/components/attendance-cards';
import {
    ArrowLeft,
    ArrowRightLeft,
    Building2,
    DoorClosed,
    Link2Off,
    Lock,
    LogOut,
    Pencil,
    Plus,
    RotateCcw,
    UserPen,
    UserPlus,
} from 'lucide-react';
import { useState } from 'react';
import {
    MoveMemberForm,
    RemoveMemberForm,
} from '@/components/academic/class-member-actions';
import { GuardianAccountPanel } from '@/components/academic/guardian-account';
import type { GuardianRow } from '@/components/academic/guardian-actions';
import {
    AddGuardianForm,
    EditGuardianForm,
    MakePrimaryButton,
    UnlinkGuardianForm,
} from '@/components/academic/guardian-actions';
import type { StudentManageData } from '@/components/academic/student-actions';
import {
    CloseEnrollmentForm,
    EditEnrollmentForm,
    EnrollForm,
    ProfileForm,
    ReopenEnrollmentForm,
} from '@/components/academic/student-actions';
import {
    IssuedPasswordDialog,
    useIssuedPassword,
} from '@/components/core/issued-password';
import {
    MissingData,
    SupplementForm,
    type StudentSupplement,
} from '@/components/academic/student-supplement';
import {
    HealthForm,
    type StudentHealth,
} from '@/components/academic/student-health';
import { PageTabs, usePageTab } from '@/components/page-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

type Enrollment = {
    id: string;
    organization_id: string;
    organization: string;
    organization_code: string;
    student_number: string | null;
    entry_type: string;
    entry_type_code: string;
    start_date: string;
    end_date: string | null;
    end_reason: string | null;
    end_note: string | null;
    previous_school: string | null;
    previous_school_npsn: string | null;
    previous_school_address: string | null;
    previous_certificate_number: string | null;
    open: boolean;
    can_manage: boolean;
    can_reopen: boolean;
};

type Student = {
    id: string;
    name: string;
    gender: string | null;
    nisn: string | null;
    active: boolean;
    personal: {
        /** NIK tersamar, mis. "3201 •••• •••• 0001". */
        nik: string | null;
        nik_warning: string | null;
        birth_place: string | null;
        birth_date: string | null;
        phone: string | null;
        address: string | null;
    } | null;
    guardians: GuardianRow[] | null;
    enrollments: { current: Enrollment[]; history: Enrollment[] };
    classes: ClassRow[];
};

type ClassRow = {
    id: string;
    class_id: string;
    class_name: string;
    organization: string;
    year: string;
    start_date: string;
    end_date: string | null;
    open: boolean;
    past: boolean;
    future: boolean;
    can_manage: boolean;
    move_targets: { value: string; label: string }[];
};

type Props = {
    student: Student;
    /** Data pelengkap (AC-16a-1); null bila tidak boleh melihat data pribadi. */
    supplement: StudentSupplement | null;
    /** Kesehatan (AC-16a-3); null bila tidak berhak melihat. */
    health: StudentHealth | null;
    /** Foto (PRD-012 KT-1): url null bila belum ada / tidak boleh melihat data pribadi. */
    photo: PersonPhotoProps;
    canCreate: boolean;
    manage: StudentManageData | null;
    today: string;
    /** Bagian dari modul lain, mis. Asrama (PRD-010 DM-8). */
    profileSections: ProfileSection[];
    /** Kartu presensi siswa/santri (PRD-009 KR-1); null bila tidak boleh mengelola. */
    attendanceCards: {
        cards: AttendanceCard[];
        kinds: CardKindOption[];
        max: number;
        active: boolean;
    } | null;
};

/** Aksi yang sedang terbuka: satu form pada satu waktu. */
type OpenAction =
    | { kind: 'profile' }
    | { kind: 'supplement' }
    | { kind: 'health' }
    | { kind: 'enroll' }
    | { kind: 'editEnrollment'; id: string }
    | { kind: 'closeEnrollment'; id: string }
    | { kind: 'reopenEnrollment'; id: string }
    | { kind: 'addGuardian' }
    | { kind: 'editGuardian'; id: string }
    | { kind: 'unlinkGuardian'; id: string }
    | { kind: 'moveClass'; id: string }
    | { kind: 'removeClass'; id: string };

const dateFormat = new Intl.DateTimeFormat('id-ID', { dateStyle: 'long' });

/** "2026-07-13" → "13 Juli 2026" tanpa geser zona waktu. */
function formatDate(value: string | null): string {
    if (!value) {
        return '–';
    }

    const [year, month, day] = value.slice(0, 10).split('-').map(Number);

    return dateFormat.format(new Date(year, month - 1, day));
}

const TABS = ['data', 'pendaftaran', 'kelas', 'wali'] as const;

/**
 * Detail siswa (PRD-002 §6, AC-1c-a). Semua pendaftaran siswa tampil, termasuk di lembaga lain;
 * data pribadi & orang tua/wali hanya untuk pemilik izin lihat data pribadi.
 * Aksi (AC-1c-b1) hanya tampil bagi yang berhak; server tetap memeriksa ulang setiap aksi.
 */
export default function StudentDetail({
    student,
    supplement,
    health,
    canCreate,
    manage,
    today,
    attendanceCards,
    profileSections,
    photo,
}: Props) {
    const [tab, setTabState] = usePageTab(TABS, 'data');
    const [action, setAction] = useState<OpenAction | null>(null);
    const close = () => setAction(null);
    // Ganti tab menutup formulir baris yang sedang terbuka agar tidak "tertinggal" di tab lain.
    const setTab = (next: (typeof TABS)[number]) => {
        setTabState(next);

        if (
            action &&
            action.kind !== 'profile' &&
            action.kind !== 'supplement' &&
            action.kind !== 'health' &&
            action.kind !== 'enroll'
        ) {
            setAction(null);
        }
    };
    const toggle = (next: OpenAction) =>
        setAction((current) =>
            current &&
            current.kind === next.kind &&
            ('id' in current ? current.id : '') ===
                ('id' in next ? next.id : '')
                ? null
                : next,
        );
    const canEnroll = manage !== null && manage.enrollTargets.length > 0;

    const lockedNote = (
        <p className="flex items-center gap-2 text-sm text-muted-foreground">
            <Lock className="size-4 shrink-0" />
            Hanya untuk pemilik izin lihat data pribadi siswa.
        </p>
    );

    return (
        <>
            <Head title={student.name} />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <Link
                        href="/siswa"
                        className="inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline"
                    >
                        <ArrowLeft className="size-4" />
                        Kembali ke data siswa
                    </Link>
                    {canCreate && (
                        <Button variant="outline" size="sm" asChild>
                            <Link href="/siswa/tambah">
                                <UserPlus />
                                Tambah siswa lain
                            </Link>
                        </Button>
                    )}
                </div>

                {/* Kartu profil (UX-6b): identitas ringkas + aksi utama siswa. */}
                <section
                    aria-label="Profil siswa"
                    className="flex flex-col gap-4 rounded-xl border p-5 sm:flex-row sm:items-start"
                >
                    {photo.url || photo.canEdit ? (
                        <PersonPhoto photo={photo} name={student.name} />
                    ) : (
                        <Initials name={student.name} />
                    )}

                    <div className="min-w-0 flex-1 space-y-3">
                        <div className="space-y-1.5">
                            <h1 className="text-2xl leading-tight font-semibold break-words">
                                {student.name}
                            </h1>
                            <div className="flex flex-wrap gap-1.5">
                                <Badge
                                    variant={
                                        student.active ? 'default' : 'secondary'
                                    }
                                >
                                    <span
                                        aria-hidden
                                        className={cn(
                                            'size-1.5 rounded-full',
                                            student.active
                                                ? 'bg-primary'
                                                : 'bg-muted-foreground',
                                        )}
                                    />
                                    {student.active ? 'Aktif' : 'Tidak aktif'}
                                </Badge>
                                {student.gender && (
                                    <Badge variant="secondary">
                                        {student.gender}
                                    </Badge>
                                )}
                                {student.enrollments.current.map(
                                    (enrollment) => (
                                        <Badge
                                            key={enrollment.id}
                                            variant="outline"
                                        >
                                            {enrollment.organization}
                                        </Badge>
                                    ),
                                )}
                            </div>
                        </div>

                        <dl className="grid gap-3 border-t pt-3 sm:grid-cols-3">
                            <Item label="NISN" value={student.nisn} mono />
                            {student.personal && (
                                <>
                                    <Item
                                        label="NIK (tersamar)"
                                        value={student.personal.nik}
                                        mono
                                    />
                                    <Item
                                        label="Tempat, tanggal lahir"
                                        value={birthText(student.personal)}
                                    />
                                </>
                            )}
                        </dl>
                    </div>

                    {manage?.profile && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => toggle({ kind: 'profile' })}
                            aria-expanded={action?.kind === 'profile'}
                            className="sm:shrink-0"
                        >
                            <UserPen />
                            Ubah data diri
                        </Button>
                    )}
                </section>

                {action?.kind === 'profile' && manage?.profile && (
                    <ProfileForm
                        studentId={student.id}
                        manage={manage}
                        values={manage.profile}
                        onDone={close}
                    />
                )}
                {action?.kind === 'health' &&
                    health &&
                    manage?.specialNeeds && (
                        <HealthForm
                            studentId={student.id}
                            health={health}
                            specialNeeds={manage.specialNeeds}
                            onDone={close}
                        />
                    )}
                {action?.kind === 'supplement' && manage?.supplement && (
                    <SupplementForm
                        studentId={student.id}
                        values={manage.supplement}
                        options={manage.options}
                        livesInDormitory={
                            supplement?.residence_automatic ?? false
                        }
                        onDone={close}
                    />
                )}
                {action?.kind === 'enroll' && manage && (
                    <EnrollForm
                        studentId={student.id}
                        manage={manage}
                        onDone={close}
                    />
                )}

                <PageTabs
                    label="Bagian data siswa"
                    tabs={[
                        { value: 'data', label: 'Data pribadi' },
                        { value: 'pendaftaran', label: 'Pendaftaran' },
                        { value: 'kelas', label: 'Kelas' },
                        { value: 'wali', label: 'Orang tua/wali' },
                    ]}
                    value={tab}
                    onChange={setTab}
                />

                {tab === 'data' && (
                    <Section
                        title="Data pribadi"
                        description="Data diri siswa sesuai dokumen kependudukan."
                    >
                        {student.personal?.nik_warning && (
                            <p className="text-xs text-amber-700 dark:text-amber-300">
                                {student.personal.nik_warning}
                            </p>
                        )}
                        {student.personal ? (
                            <dl className="grid gap-3 sm:grid-cols-2">
                                <Item
                                    label="NIK"
                                    value={student.personal.nik}
                                    mono
                                />
                                <Item
                                    label="Tempat lahir"
                                    value={student.personal.birth_place}
                                />
                                <Item
                                    label="Tanggal lahir"
                                    value={
                                        student.personal.birth_date
                                            ? formatDate(
                                                  student.personal.birth_date,
                                              )
                                            : null
                                    }
                                />
                                <Item
                                    label="Nomor HP"
                                    value={student.personal.phone}
                                    mono
                                />
                                <Item
                                    label="Alamat"
                                    value={
                                        supplement?.address ??
                                        student.personal.address
                                    }
                                />
                            </dl>
                        ) : (
                            lockedNote
                        )}
                    </Section>
                )}

                {tab === 'data' && supplement && (
                    <Section
                        title="Data pelengkap"
                        description="Untuk pelaporan Dapodik/EMIS dan administrasi."
                        action={
                            manage?.supplement && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() =>
                                        toggle({ kind: 'supplement' })
                                    }
                                >
                                    <Pencil />
                                    Ubah data pelengkap
                                </Button>
                            )
                        }
                    >
                        <MissingData missing={supplement.missing} />
                        <dl className="grid gap-3 sm:grid-cols-2">
                            <Item label="Agama" value={supplement.religion} />
                            <Item label="Email" value={supplement.email} />
                            <Item
                                label="Tempat tinggal"
                                value={
                                    supplement.residence_automatic
                                        ? `${supplement.residence} (dari data asrama)`
                                        : supplement.residence
                                }
                            />
                            <Item
                                label="No. KK"
                                value={supplement.family_card}
                                mono
                            />
                            <Item
                                label="Nomor akta lahir"
                                value={supplement.birth_certificate}
                                mono
                            />
                            <Item
                                label="Anak ke-"
                                value={
                                    supplement.child_order?.toString() ?? null
                                }
                            />
                            <Item
                                label="Jumlah saudara kandung"
                                value={
                                    supplement.sibling_count?.toString() ?? null
                                }
                            />
                            <Item
                                label="Nomor KIP"
                                value={supplement.aid_card}
                                mono
                            />
                            <Item
                                label="Ukuran seragam"
                                value={supplement.uniform_size}
                            />
                        </dl>
                    </Section>
                )}

                {tab === 'data' && health && (
                    <Section
                        title="Kesehatan"
                        description="Hanya untuk petugas yang berhak. Alergi & riwayat penyakit juga terlihat oleh pengurus asrama dan wali kamarnya."
                        action={
                            manage?.specialNeeds && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() => toggle({ kind: 'health' })}
                                >
                                    <Pencil />
                                    Ubah kesehatan
                                </Button>
                            )
                        }
                    >
                        <dl className="grid gap-3 sm:grid-cols-2">
                            <Item
                                label="Golongan darah"
                                value={health.blood_type}
                            />
                            <Item
                                label="Kebutuhan khusus"
                                value={health.needs.join(', ') || null}
                            />
                            <Item label="Alergi" value={health.allergies} />
                            <Item
                                label="Riwayat penyakit"
                                value={health.medical_history}
                            />
                        </dl>
                    </Section>
                )}

                {tab === 'pendaftaran' && (
                    <>
                        <Section
                            title="Pendaftaran berjalan"
                            description="Lembaga tempat siswa sedang terdaftar."
                            action={
                                canEnroll && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        onClick={() =>
                                            toggle({ kind: 'enroll' })
                                        }
                                        aria-expanded={
                                            action?.kind === 'enroll'
                                        }
                                    >
                                        <Building2 />
                                        Daftarkan ke lembaga lain
                                    </Button>
                                )
                            }
                        >
                            {student.enrollments.current.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Tidak ada pendaftaran yang masih berjalan.
                                </p>
                            ) : (
                                <EnrollmentList
                                    items={student.enrollments.current}
                                    studentId={student.id}
                                    manage={manage}
                                    action={action}
                                    onToggle={toggle}
                                    onDone={close}
                                />
                            )}
                        </Section>

                        {student.enrollments.history.length > 0 && (
                            <Section
                                title="Riwayat pendaftaran"
                                description="Pendaftaran yang sudah ditutup (lulus, pindah, atau keluar)."
                            >
                                <EnrollmentList
                                    items={student.enrollments.history}
                                    studentId={student.id}
                                    manage={manage}
                                    action={action}
                                    onToggle={toggle}
                                    onDone={close}
                                />
                            </Section>
                        )}
                    </>
                )}

                {tab === 'kelas' && (
                    <Section
                        title="Riwayat kelas"
                        description="Kelas yang pernah dan sedang diikuti per tahun ajaran."
                    >
                        <ClassList
                            classes={student.classes}
                            studentName={student.name}
                            today={today}
                            action={action}
                            onToggle={toggle}
                            onDone={close}
                        />
                    </Section>
                )}

                {tab === 'kelas' && (
                    <ProfileSections sections={profileSections} />
                )}

                {tab === 'kelas' && attendanceCards && (
                    <AttendanceCardsSection
                        baseUrl={`/siswa/${student.id}/kartu-presensi`}
                        ownerName={student.name}
                        data={attendanceCards}
                        isActive={attendanceCards.active}
                    />
                )}

                {tab === 'wali' && (
                    <Section
                        title="Orang tua/wali"
                        description="Kontak orang tua/wali dan akses akun portal Anak saya."
                    >
                        {student.guardians === null ? (
                            lockedNote
                        ) : (
                            <GuardianList
                                guardians={student.guardians}
                                studentId={student.id}
                                studentName={student.name}
                                manage={manage?.guardians ? manage : null}
                                action={action}
                                onToggle={toggle}
                                onDone={close}
                            />
                        )}
                    </Section>
                )}
            </div>
        </>
    );
}

function EnrollmentList({
    items,
    studentId,
    manage,
    action,
    onToggle,
    onDone,
}: {
    items: Enrollment[];
    studentId: string;
    manage: StudentManageData | null;
    action: OpenAction | null;
    onToggle: (next: OpenAction) => void;
    onDone: () => void;
}) {
    const isOpen = (kind: OpenAction['kind'], id: string) =>
        action !== null &&
        action.kind === kind &&
        'id' in action &&
        action.id === id;

    return (
        <ul className="grid gap-3 sm:grid-cols-2">
            {items.map((enrollment) => (
                <li
                    key={enrollment.id}
                    className={cn(
                        'flex flex-col gap-3 rounded-lg border p-4',
                        enrollment.open ? 'bg-card' : 'bg-muted/30',
                    )}
                >
                    <div className="flex flex-1 flex-wrap items-start justify-between gap-2">
                        <div className="min-w-0 space-y-1">
                            <div className="flex flex-wrap items-center gap-1.5">
                                <span className="font-medium">
                                    {enrollment.organization}
                                </span>
                                <span className="font-mono text-xs text-muted-foreground">
                                    {enrollment.organization_code}
                                </span>
                            </div>
                            <p className="text-sm text-muted-foreground">
                                {enrollment.student_number && (
                                    <span className="font-mono text-xs">
                                        NIS {enrollment.student_number} ·{' '}
                                    </span>
                                )}
                                {enrollment.entry_type} ·{' '}
                                {formatDate(enrollment.start_date)} –{' '}
                                {enrollment.end_date
                                    ? formatDate(enrollment.end_date)
                                    : 'sekarang'}
                            </p>
                            {enrollment.previous_school && (
                                <p className="text-sm">
                                    Asal: {enrollment.previous_school}
                                    {enrollment.previous_school_npsn &&
                                        ` (NPSN ${enrollment.previous_school_npsn})`}
                                    {enrollment.previous_school_address &&
                                        `, ${enrollment.previous_school_address}`}
                                </p>
                            )}
                            {enrollment.previous_certificate_number && (
                                <p className="text-sm">
                                    No. ijazah:{' '}
                                    {enrollment.previous_certificate_number}
                                </p>
                            )}
                            {enrollment.end_reason && (
                                <p className="text-sm">
                                    Ditutup: {enrollment.end_reason}
                                    {enrollment.end_note &&
                                        ` — ${enrollment.end_note}`}
                                </p>
                            )}
                        </div>
                        {enrollment.open ? (
                            <Badge>Berjalan</Badge>
                        ) : (
                            <Badge variant="secondary">Ditutup</Badge>
                        )}
                    </div>
                    {manage && enrollment.can_manage && (
                        <div className="grid grid-cols-[repeat(auto-fit,minmax(8rem,1fr))] gap-2 border-t pt-3 sm:flex sm:flex-wrap sm:justify-end">
                            <Button
                                type="button"
                                size="sm"
                                variant={
                                    isOpen('editEnrollment', enrollment.id)
                                        ? 'default'
                                        : 'outline'
                                }
                                onClick={() =>
                                    onToggle({
                                        kind: 'editEnrollment',
                                        id: enrollment.id,
                                    })
                                }
                            >
                                <Pencil />
                                Ubah
                            </Button>
                            {enrollment.open && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant={
                                        isOpen('closeEnrollment', enrollment.id)
                                            ? 'destructive'
                                            : 'outline'
                                    }
                                    onClick={() =>
                                        onToggle({
                                            kind: 'closeEnrollment',
                                            id: enrollment.id,
                                        })
                                    }
                                >
                                    <DoorClosed />
                                    Tutup
                                </Button>
                            )}
                            {enrollment.can_reopen && (
                                <Button
                                    type="button"
                                    size="sm"
                                    variant={
                                        isOpen(
                                            'reopenEnrollment',
                                            enrollment.id,
                                        )
                                            ? 'default'
                                            : 'outline'
                                    }
                                    onClick={() =>
                                        onToggle({
                                            kind: 'reopenEnrollment',
                                            id: enrollment.id,
                                        })
                                    }
                                >
                                    <RotateCcw />
                                    Buka kembali
                                </Button>
                            )}
                        </div>
                    )}

                    {manage && isOpen('editEnrollment', enrollment.id) && (
                        <EditEnrollmentForm
                            studentId={studentId}
                            enrollment={enrollment}
                            manage={manage}
                            onDone={onDone}
                        />
                    )}
                    {manage && isOpen('closeEnrollment', enrollment.id) && (
                        <CloseEnrollmentForm
                            studentId={studentId}
                            enrollment={enrollment}
                            manage={manage}
                            onDone={onDone}
                        />
                    )}
                    {enrollment.can_reopen &&
                        isOpen('reopenEnrollment', enrollment.id) && (
                            <ReopenEnrollmentForm
                                studentId={studentId}
                                enrollment={enrollment}
                                onDone={onDone}
                            />
                        )}
                </li>
            ))}
        </ul>
    );
}

function ClassList({
    classes,
    studentName,
    today,
    action,
    onToggle,
    onDone,
}: {
    classes: ClassRow[];
    studentName: string;
    today: string;
    action: OpenAction | null;
    onToggle: (next: OpenAction) => void;
    onDone: () => void;
}) {
    const isOpen = (kind: OpenAction['kind'], id: string) =>
        action !== null &&
        action.kind === kind &&
        'id' in action &&
        action.id === id;

    if (classes.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                Belum pernah masuk kelas.
            </p>
        );
    }

    return (
        <ul className="grid gap-3 sm:grid-cols-2">
            {classes.map((row) => {
                const member = {
                    id: row.id,
                    name: studentName,
                    className: row.class_name,
                    startDate: row.start_date,
                };

                return (
                    <li
                        key={row.id}
                        className={cn(
                            'flex flex-col gap-3 rounded-lg border p-4',
                            row.open ? 'bg-card' : 'bg-muted/30',
                        )}
                    >
                        <div className="flex flex-1 flex-wrap items-start justify-between gap-2">
                            <div className="min-w-0 space-y-0.5">
                                <Link
                                    href={`/kelas/${row.class_id}`}
                                    className="font-semibold hover:text-primary hover:underline"
                                >
                                    {row.class_name}
                                </Link>
                                <p className="text-sm text-muted-foreground">
                                    {row.organization} · Tahun ajaran{' '}
                                    <span className="font-mono text-xs">
                                        {row.year}
                                    </span>
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {formatDate(row.start_date)} –{' '}
                                    {row.end_date
                                        ? formatDate(row.end_date)
                                        : 'sekarang'}
                                </p>
                            </div>
                            {row.open ? (
                                <Badge>Berjalan</Badge>
                            ) : (
                                <Badge variant="secondary">Selesai</Badge>
                            )}
                        </div>

                        {row.can_manage && (
                            <div className="grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-2 border-t pt-3 sm:flex sm:flex-wrap sm:justify-end">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant={
                                        isOpen('moveClass', row.id)
                                            ? 'default'
                                            : 'outline'
                                    }
                                    onClick={() =>
                                        onToggle({
                                            kind: 'moveClass',
                                            id: row.id,
                                        })
                                    }
                                >
                                    <ArrowRightLeft />
                                    Pindah kelas
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant={
                                        isOpen('removeClass', row.id)
                                            ? 'destructive'
                                            : 'outline'
                                    }
                                    onClick={() =>
                                        onToggle({
                                            kind: 'removeClass',
                                            id: row.id,
                                        })
                                    }
                                >
                                    <LogOut />
                                    Keluarkan dari kelas
                                </Button>
                            </div>
                        )}
                        {row.can_manage && isOpen('moveClass', row.id) && (
                            <MoveMemberForm
                                member={member}
                                targets={row.move_targets}
                                today={today}
                                futureYear={row.future}
                                onDone={onDone}
                            />
                        )}
                        {row.can_manage && isOpen('removeClass', row.id) && (
                            <RemoveMemberForm
                                member={member}
                                today={today}
                                futureYear={row.future}
                                onDone={onDone}
                            />
                        )}
                    </li>
                );
            })}
        </ul>
    );
}

function GuardianList({
    guardians,
    studentId,
    studentName,
    manage,
    action,
    onToggle,
    onDone,
}: {
    guardians: GuardianRow[];
    studentId: string;
    studentName: string;
    manage: StudentManageData | null;
    action: OpenAction | null;
    onToggle: (next: OpenAction) => void;
    onDone: () => void;
}) {
    const isOpen = (kind: OpenAction['kind'], id: string) =>
        action !== null &&
        action.kind === kind &&
        'id' in action &&
        action.id === id;
    const canAdd = manage !== null && guardians.length < manage.maxGuardians;
    // Kata sandi sementara akun orang tua/wali (AC-7a) + pemiliknya untuk kartu akun.
    const issued = useIssuedPassword();
    const [cardOwner, setCardOwner] = useState('');

    return (
        <div className="space-y-3">
            {guardians.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Belum ada orang tua/wali yang dicatat.
                </p>
            ) : (
                <ul className="grid gap-3 lg:grid-cols-2">
                    {guardians.map((guardian) => (
                        <li
                            key={guardian.id}
                            className="space-y-3 rounded-lg border p-4"
                        >
                            <div className="flex flex-wrap items-start justify-between gap-2">
                                <div className="min-w-0 space-y-0.5">
                                    <p className="font-semibold break-words">
                                        <Link
                                            href={`/orang-tua/${guardian.membership_id}`}
                                            className="hover:text-primary hover:underline"
                                        >
                                            {guardian.name}
                                        </Link>
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        {[guardian.relation, guardian.gender]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </p>
                                    {guardian.phone && (
                                        <p className="font-mono text-xs">
                                            HP/WA {guardian.phone}
                                        </p>
                                    )}
                                    {guardian.nik && (
                                        <p className="font-mono text-xs text-muted-foreground">
                                            NIK {guardian.nik}
                                        </p>
                                    )}
                                </div>
                                <div className="flex flex-wrap items-center gap-1.5">
                                    {guardian.life_note && (
                                        <Badge variant="secondary">
                                            {guardian.life_note}
                                        </Badge>
                                    )}
                                    {guardian.is_primary && (
                                        <Badge>Kontak utama</Badge>
                                    )}
                                    {guardian.whatsapp_since && (
                                        <Badge variant="secondary">
                                            WhatsApp aktif
                                        </Badge>
                                    )}
                                </div>
                            </div>

                            {manage && (
                                <div className="flex flex-wrap gap-2 border-t pt-3 [&>*]:grow sm:[&>*]:w-auto sm:[&>*]:grow-0">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={
                                            isOpen('editGuardian', guardian.id)
                                                ? 'default'
                                                : 'outline'
                                        }
                                        onClick={() =>
                                            onToggle({
                                                kind: 'editGuardian',
                                                id: guardian.id,
                                            })
                                        }
                                    >
                                        <Pencil />
                                        Ubah
                                    </Button>
                                    {!guardian.is_primary &&
                                        !guardian.life_note && (
                                            <MakePrimaryButton
                                                studentId={studentId}
                                                guardian={guardian}
                                            />
                                        )}
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={
                                            isOpen(
                                                'unlinkGuardian',
                                                guardian.id,
                                            )
                                                ? 'destructive'
                                                : 'outline'
                                        }
                                        onClick={() =>
                                            onToggle({
                                                kind: 'unlinkGuardian',
                                                id: guardian.id,
                                            })
                                        }
                                    >
                                        <Link2Off />
                                        Lepas
                                    </Button>
                                </div>
                            )}

                            {manage && (
                                <GuardianWhatsApp
                                    studentId={studentId}
                                    guardian={guardian}
                                />
                            )}

                            {manage && (
                                <GuardianAccountPanel
                                    studentId={studentId}
                                    linkId={guardian.id}
                                    hasPhone={guardian.phone !== null}
                                    account={
                                        manage.guardianAccounts[guardian.id]
                                    }
                                    onIssue={() => setCardOwner(guardian.name)}
                                />
                            )}

                            {manage && isOpen('editGuardian', guardian.id) && (
                                <EditGuardianForm
                                    studentId={studentId}
                                    guardian={guardian}
                                    manage={manage}
                                    onDone={onDone}
                                />
                            )}
                            {manage &&
                                isOpen('unlinkGuardian', guardian.id) && (
                                    <UnlinkGuardianForm
                                        studentId={studentId}
                                        guardian={guardian}
                                        others={guardians.filter(
                                            (other) =>
                                                other.id !== guardian.id &&
                                                !other.life_note,
                                        )}
                                        onDone={onDone}
                                    />
                                )}
                        </li>
                    ))}
                </ul>
            )}

            {manage &&
                (canAdd ? (
                    <>
                        <Button
                            type="button"
                            variant={
                                action?.kind === 'addGuardian'
                                    ? 'default'
                                    : 'outline'
                            }
                            onClick={() => onToggle({ kind: 'addGuardian' })}
                            className="w-full sm:w-auto"
                        >
                            <Plus />
                            Tambah orang tua/wali
                        </Button>
                        {action?.kind === 'addGuardian' && (
                            <AddGuardianForm
                                studentId={studentId}
                                manage={manage}
                                onDone={onDone}
                            />
                        )}
                    </>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Sudah {manage.maxGuardians} orang tua/wali (batas
                        maksimal). Lepas salah satu untuk menambah yang lain.
                    </p>
                ))}

            <IssuedPasswordDialog
                issued={issued.value}
                onClose={issued.clear}
                card={{
                    title: 'Kartu akun orang tua/wali',
                    owner: cardOwner,
                    note: `Orang tua/wali dari ${studentName}`,
                }}
            />
        </div>
    );
}

/** Kartu bagian: judul + penjelasan singkat, aksi bagian di kanan (turun ke bawah di HP). */
function Section({
    title,
    description,
    action,
    children,
}: {
    title: string;
    description?: string;
    action?: React.ReactNode;
    children: React.ReactNode;
}) {
    return (
        <section className="space-y-4 rounded-xl border p-5">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div className="space-y-0.5">
                    <h2 className="text-lg font-semibold">{title}</h2>
                    {description && (
                        <p className="text-sm text-muted-foreground">
                            {description}
                        </p>
                    )}
                </div>
                {action}
            </div>
            {children}
        </section>
    );
}

/** Lingkaran inisial (maks. 2 huruf) sebagai pengganti foto. */
function Initials({ name }: { name: string }) {
    const initials = name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((word) => word.charAt(0).toUpperCase())
        .join('');

    return (
        <span
            aria-hidden
            className="flex size-16 shrink-0 items-center justify-center rounded-full bg-accent text-xl font-semibold text-accent-foreground"
        >
            {initials || '?'}
        </span>
    );
}

/** "Bandung, 14 Mei 2013"; bagian yang kosong dilewati. */
function birthText(personal: {
    birth_place: string | null;
    birth_date: string | null;
}): string | null {
    const parts = [
        personal.birth_place,
        personal.birth_date ? formatDate(personal.birth_date) : null,
    ].filter(Boolean);

    return parts.length > 0 ? parts.join(', ') : null;
}

function Item({
    label,
    value,
    mono = false,
}: {
    label: string;
    value: string | null;
    mono?: boolean;
}) {
    return (
        <div className="min-w-0 space-y-0.5">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd
                className={
                    'text-sm break-words ' + (mono && value ? 'font-mono' : '')
                }
            >
                {value ?? '–'}
            </dd>
        </div>
    );
}
