import { Head, Link, router } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    FileUp,
    Images,
    Search,
    UserPlus,
    Users,
} from 'lucide-react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import { selectClass } from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

type EnrollmentSummary = {
    organization: string;
    student_number: string | null;
    open: boolean;
    end_reason: string | null;
    /** Kelas yang sedang diikuti di lembaga ini (hanya untuk pendaftaran aktif). */
    class_name: string | null;
};

type StudentRow = {
    id: string;
    name: string;
    nisn: string | null;
    /** Label jenis kelamin ("Laki-laki"/"Perempuan"), null bila belum diisi. */
    gender: string | null;
    status: 'AKTIF' | 'KELUAR';
    status_label: string;
    enrollments: EnrollmentSummary[];
    other_active: number;
};

type Option = { value: string; label: string };

type Filters = {
    q: string;
    status: string;
    lembaga: string;
};

type Props = {
    students: {
        data: StudentRow[];
        current_page: number;
        last_page: number;
        total: number;
        from: number | null;
        to: number | null;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: Filters;
    options: { organizations: Option[] };
    canCreate: boolean;
};

const BASE_URL = '/siswa';

const STATUS_OPTIONS: Option[] = [
    { value: 'aktif', label: 'Aktif' },
    { value: 'keluar', label: 'Keluar/lulus' },
    { value: 'semua', label: 'Semua' },
];

/**
 * Daftar siswa (PRD-002 §6, AC-1c-a). Data sudah disaring server sesuai cakupan pengguna (§5.3).
 *
 * Tata letak UX-6a (mengikuti prototipe, warna BRAND-001): kartu saringan dengan ikon cari di
 * dalam isian, tabel berinisial di desktop, kartu di HP. Tidak ada data baru selain jenis
 * kelamin dan kelas saat ini yang memang sudah tersimpan.
 */
export default function Students({
    students,
    filters,
    options,
    canCreate,
}: Props) {
    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        const data = new FormData(event.currentTarget);
        const query: Record<string, string> = {};

        for (const [key, value] of data.entries()) {
            if (typeof value === 'string' && value.trim() !== '') {
                query[key] = value.trim();
            }
        }

        // "aktif" adalah nilai bawaan; tidak perlu ditulis di URL.
        if (query.status === 'aktif') {
            delete query.status;
        }

        router.get(BASE_URL, query, { preserveState: true, replace: true });
    };

    const isFiltered =
        filters.q !== '' ||
        filters.status !== 'aktif' ||
        filters.lembaga !== '';

    return (
        <>
            <Head title="Siswa" />

            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <Heading
                        title="Data siswa"
                        description="Siswa/santri di lembaga yang bisa Anda lihat dari lembaga kerja ini."
                    />

                    {canCreate && (
                        <div className="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
                            <Button variant="outline" asChild>
                                <Link href={`${BASE_URL}/impor`}>
                                    <FileUp />
                                    Impor
                                </Link>
                            </Button>
                            {/* PRD-012 KT-1: foto massal, nama file = nomor induk/NISN. */}
                            <Button variant="outline" asChild>
                                <Link href={`${BASE_URL}/foto-massal`}>
                                    <Images />
                                    Foto massal
                                </Link>
                            </Button>
                            <Button asChild>
                                <Link href={`${BASE_URL}/tambah`}>
                                    <UserPlus />
                                    Tambah siswa
                                </Link>
                            </Button>
                        </div>
                    )}
                </div>

                {/* Kartu saringan: isian cari lebar, lalu lembaga & status. */}
                <form
                    key={JSON.stringify(filters)}
                    onSubmit={applyFilters}
                    className="grid items-end gap-3 rounded-xl border p-4 md:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto]"
                >
                    <div className="grid gap-1.5">
                        <Label htmlFor="q">Cari</Label>
                        <div className="relative">
                            <Search
                                aria-hidden
                                className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                            <Input
                                id="q"
                                name="q"
                                type="search"
                                placeholder="Nama, NISN, atau nomor induk"
                                defaultValue={filters.q}
                                maxLength={100}
                                className="pl-9"
                            />
                        </div>
                    </div>

                    <div className="grid gap-1.5">
                        <Label htmlFor="lembaga">Lembaga</Label>
                        <select
                            id="lembaga"
                            name="lembaga"
                            className={selectClass}
                            defaultValue={filters.lembaga}
                        >
                            <option value="">Semua lembaga</option>
                            {options.organizations.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div className="grid gap-1.5">
                        <Label htmlFor="status">Status</Label>
                        <select
                            id="status"
                            name="status"
                            className={selectClass}
                            defaultValue={filters.status}
                        >
                            {STATUS_OPTIONS.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" className="flex-1">
                            Terapkan
                        </Button>
                        {isFiltered && (
                            <Button variant="outline" asChild>
                                <Link href={BASE_URL}>Reset</Link>
                            </Button>
                        )}
                    </div>
                </form>

                {students.data.length === 0 ? (
                    <EmptyState isFiltered={isFiltered} />
                ) : (
                    <>
                        {/* Desktop: tabel. */}
                        <div className="hidden overflow-x-auto rounded-xl border md:block">
                            <table className="w-full text-sm">
                                <thead className="border-b bg-muted/50 text-left text-xs tracking-wide text-muted-foreground uppercase">
                                    <tr>
                                        <th className="px-4 py-3 font-medium">
                                            Siswa
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            NISN
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Lembaga & kelas
                                        </th>
                                        <th className="px-4 py-3 font-medium">
                                            Status
                                        </th>
                                        <th className="px-4 py-3 text-right font-medium">
                                            <span className="sr-only">
                                                Aksi
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {students.data.map((student) => (
                                        <tr
                                            key={student.id}
                                            className="hover:bg-muted/30"
                                        >
                                            <td className="px-4 py-3">
                                                <div className="flex items-center gap-3">
                                                    <Initials
                                                        name={student.name}
                                                    />
                                                    <div className="min-w-0">
                                                        <Link
                                                            href={`${BASE_URL}/${student.id}`}
                                                            className="font-semibold hover:text-primary hover:underline"
                                                        >
                                                            {student.name}
                                                        </Link>
                                                        {student.gender && (
                                                            <p className="text-xs text-muted-foreground">
                                                                {student.gender}
                                                            </p>
                                                        )}
                                                    </div>
                                                </div>
                                            </td>
                                            <td className="px-4 py-3 font-mono text-xs text-muted-foreground">
                                                {student.nisn ?? '–'}
                                            </td>
                                            <td className="px-4 py-3">
                                                <EnrollmentText
                                                    student={student}
                                                />
                                            </td>
                                            <td className="px-4 py-3">
                                                <StatusBadge
                                                    student={student}
                                                />
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    asChild
                                                >
                                                    <Link
                                                        href={`${BASE_URL}/${student.id}`}
                                                        aria-label={`Detail ${student.name}`}
                                                    >
                                                        Detail
                                                        <ChevronRight />
                                                    </Link>
                                                </Button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {/* HP: kartu. */}
                        <ul className="grid gap-2 md:hidden">
                            {students.data.map((student) => (
                                <li key={student.id}>
                                    <Link
                                        href={`${BASE_URL}/${student.id}`}
                                        className="block space-y-3 rounded-xl border p-4 hover:bg-muted/30"
                                    >
                                        <div className="flex items-start gap-3">
                                            <Initials name={student.name} />
                                            <div className="min-w-0 flex-1">
                                                <p className="font-semibold break-words">
                                                    {student.name}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {[
                                                        student.gender,
                                                        student.nisn &&
                                                            `NISN ${student.nisn}`,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ') || '–'}
                                                </p>
                                            </div>
                                            <StatusBadge student={student} />
                                        </div>
                                        <EnrollmentText student={student} />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </>
                )}

                <Pagination students={students} />
            </div>
        </>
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
            className="flex size-10 shrink-0 items-center justify-center rounded-full bg-accent text-sm font-semibold text-accent-foreground"
        >
            {initials || '?'}
        </span>
    );
}

function EmptyState({ isFiltered }: { isFiltered: boolean }) {
    return (
        <div className="flex flex-col items-center gap-2 rounded-xl border p-10 text-center">
            <span className="flex size-12 items-center justify-center rounded-full bg-accent text-accent-foreground">
                <Users className="size-6" />
            </span>
            <p className="font-medium">
                {isFiltered ? 'Tidak ada yang cocok' : 'Belum ada siswa'}
            </p>
            <p className="max-w-sm text-sm text-muted-foreground">
                {isFiltered
                    ? 'Tidak ada siswa yang cocok dengan saringan ini. Coba kata kunci lain atau tekan Reset.'
                    : 'Belum ada siswa yang bisa Anda lihat di lembaga kerja ini.'}
            </p>
        </div>
    );
}

/** Pendaftaran di lembaga yang terlihat; yang aktif lebih dulu, lengkap dengan kelasnya. */
function EnrollmentText({ student }: { student: StudentRow }) {
    if (student.enrollments.length === 0) {
        return <p className="text-sm text-muted-foreground">–</p>;
    }

    return (
        <div className="space-y-1 text-sm">
            {student.enrollments.map((enrollment, index) => (
                <div
                    key={index}
                    className={cn(
                        'flex flex-wrap items-center gap-x-2 gap-y-0.5',
                        !enrollment.open && 'text-muted-foreground',
                    )}
                >
                    <span className="font-medium">
                        {enrollment.organization}
                    </span>
                    {enrollment.open && enrollment.class_name && (
                        <Badge variant="outline">{enrollment.class_name}</Badge>
                    )}
                    {enrollment.student_number && (
                        <span className="font-mono text-xs text-muted-foreground">
                            NIS {enrollment.student_number}
                        </span>
                    )}
                    {!enrollment.open && (
                        <span>— {enrollment.end_reason ?? 'keluar'}</span>
                    )}
                </div>
            ))}
            {student.other_active > 0 && (
                <p className="text-xs text-muted-foreground">
                    Juga aktif di {student.other_active} lembaga lain
                </p>
            )}
        </div>
    );
}

/** Status dengan titik warna: hijau tidak dipakai (BRAND-001), aktif = warna merek, keluar = abu. */
function StatusBadge({ student }: { student: StudentRow }) {
    const active = student.status === 'AKTIF';

    return (
        <Badge variant={active ? 'default' : 'secondary'}>
            <span
                aria-hidden
                className={cn(
                    'size-1.5 rounded-full',
                    active ? 'bg-primary' : 'bg-muted-foreground',
                )}
            />
            {student.status_label}
        </Badge>
    );
}

function Pagination({ students }: { students: Props['students'] }) {
    if (students.total === 0) {
        return null;
    }

    return (
        <nav
            aria-label="Halaman daftar siswa"
            className="flex flex-wrap items-center justify-between gap-3"
        >
            <p className="text-sm text-muted-foreground">
                Menampilkan {students.from}–{students.to} dari {students.total}{' '}
                siswa
            </p>
            {students.last_page > 1 && (
                <div className="flex items-center gap-2">
                    <PageLink href={students.prev_page_url} label="Sebelumnya">
                        <ChevronLeft />
                        <span className="hidden sm:inline">Sebelumnya</span>
                    </PageLink>
                    <span className="text-sm text-muted-foreground">
                        {students.current_page} / {students.last_page}
                    </span>
                    <PageLink href={students.next_page_url} label="Berikutnya">
                        <span className="hidden sm:inline">Berikutnya</span>
                        <ChevronRight />
                    </PageLink>
                </div>
            )}
        </nav>
    );
}

function PageLink({
    href,
    label,
    children,
}: {
    href: string | null;
    label: string;
    children: React.ReactNode;
}) {
    if (!href) {
        return (
            <Button variant="outline" size="sm" disabled aria-label={label}>
                {children}
            </Button>
        );
    }

    return (
        <Button variant="outline" size="sm" asChild>
            <Link href={href} preserveScroll aria-label={label}>
                {children}
            </Link>
        </Button>
    );
}
