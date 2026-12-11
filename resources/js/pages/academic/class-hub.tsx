import { Head, Link, router } from '@inertiajs/react';
import { ChevronRight, Search, UserRound, Users } from 'lucide-react';
import { useState } from 'react';
import type { Option } from '@/components/academic/student-actions';
import { selectClass } from '@/components/academic/student-actions';
import Heading from '@/components/heading';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

type YearOption = Option & { current: boolean; past: boolean };

type HubClass = {
    id: string;
    name: string;
    grade: number;
    homeroom: string | null;
    members: number;
    subjects: number;
    /** Halaman tujuan; null = belum bisa dibuka (lihat `note`). */
    href: string | null;
    status: string | null;
    tone: 'success' | 'warning' | 'muted';
    note: string | null;
};

type Props = {
    feature: { key: string; title: string; description: string };
    filters: { lembaga: string | null; tahun: string | null };
    options: { organizations: Option[]; years: YearOption[] };
    year: YearOption | null;
    classes: HubClass[];
};

/** Alamat tiap menu (sama dengan route `academic.hub.*`). */
const URLS: Record<string, string> = {
    presensi: '/akademik/presensi-kelas',
    rekap: '/akademik/rekap-presensi',
    kartu: '/akademik/kartu-siswa',
    leger: '/akademik/leger',
    rapor: '/akademik/rapor',
    'akhir-tahun': '/akademik/akhir-tahun',
};

const toneClass: Record<HubClass['tone'], string> = {
    success:
        'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-200',
    warning:
        'bg-amber-50 text-amber-900 dark:bg-amber-950/50 dark:text-amber-100',
    muted: 'bg-muted text-muted-foreground',
};

/**
 * Menu Akademik "pilih kelas" (PRD-000 §16, UX-10): Presensi kelas, Rekap presensi, Kartu siswa, Leger
 * nilai, Rapor. Pilih lembaga & tahun ajaran, cari kelas, lalu buka halaman per kelas yang sudah ada.
 */
export default function ClassHub({
    feature,
    filters,
    options,
    year,
    classes,
}: Props) {
    const [query, setQuery] = useState('');
    const baseUrl = URLS[feature.key];

    const changeFilter = (next: { lembaga?: string; tahun?: string }) =>
        router.get(
            baseUrl,
            {
                lembaga: next.lembaga ?? filters.lembaga ?? undefined,
                // Ganti lembaga → tahun ajaran mengikuti kalender lembaga baru (bawaan: tahun berjalan).
                tahun: next.lembaga
                    ? undefined
                    : (next.tahun ?? filters.tahun ?? undefined),
            },
            { preserveState: true, replace: true },
        );

    const keyword = query.trim().toLowerCase();
    const shown = classes.filter(
        (item) =>
            keyword === '' ||
            item.name.toLowerCase().includes(keyword) ||
            (item.homeroom ?? '').toLowerCase().includes(keyword),
    );
    const grades = [...new Set(shown.map((item) => item.grade))];

    return (
        <>
            <Head title={feature.title} />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <Heading
                    title={feature.title}
                    description={feature.description}
                />

                {options.organizations.length === 0 ? (
                    <EmptyState text="Belum ada lembaga yang bisa Anda buka dari lembaga kerja ini." />
                ) : (
                    <>
                        <div className="grid grid-cols-[repeat(auto-fit,minmax(14rem,1fr))] gap-3 rounded-xl border p-4">
                            <div className="grid gap-1.5">
                                <Label htmlFor="hub-lembaga">Lembaga</Label>
                                <select
                                    id="hub-lembaga"
                                    className={selectClass}
                                    value={filters.lembaga ?? ''}
                                    onChange={(event) =>
                                        changeFilter({
                                            lembaga: event.target.value,
                                        })
                                    }
                                >
                                    {options.organizations.map((option) => (
                                        <option
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="hub-tahun">Tahun ajaran</Label>
                                <select
                                    id="hub-tahun"
                                    className={selectClass}
                                    value={filters.tahun ?? ''}
                                    disabled={options.years.length === 0}
                                    onChange={(event) =>
                                        changeFilter({
                                            tahun: event.target.value,
                                        })
                                    }
                                >
                                    {options.years.length === 0 && (
                                        <option value="">
                                            Belum ada tahun ajaran
                                        </option>
                                    )}
                                    {options.years.map((option) => (
                                        <option
                                            key={option.value}
                                            value={option.value}
                                        >
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="hub-cari">Cari kelas</Label>
                                <div className="relative">
                                    <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                    <Input
                                        id="hub-cari"
                                        value={query}
                                        onChange={(event) =>
                                            setQuery(event.target.value)
                                        }
                                        placeholder="Nama kelas atau wali kelas"
                                        className="pl-9"
                                    />
                                </div>
                            </div>
                        </div>

                        {year === null ? (
                            <EmptyState text="Kalender lembaga ini belum punya tahun ajaran. Minta Admin Yayasan menambahkannya di Pengaturan akademik." />
                        ) : classes.length === 0 ? (
                            <EmptyState text="Belum ada kelas aktif di lembaga & tahun ajaran ini. Tambahkan di menu Kelas." />
                        ) : shown.length === 0 ? (
                            <EmptyState
                                text={`Tidak ada kelas yang cocok dengan "${query}".`}
                            />
                        ) : (
                            grades.map((grade) => (
                                <section key={grade} className="space-y-2">
                                    <h2 className="text-sm font-medium text-muted-foreground">
                                        Tingkat {grade}
                                    </h2>
                                    <div className="grid grid-cols-[repeat(auto-fill,minmax(16rem,1fr))] gap-3">
                                        {shown
                                            .filter(
                                                (item) => item.grade === grade,
                                            )
                                            .map((item) => (
                                                <ClassCard
                                                    key={item.id}
                                                    item={item}
                                                />
                                            ))}
                                    </div>
                                </section>
                            ))
                        )}
                    </>
                )}
            </div>
        </>
    );
}

function ClassCard({ item }: { item: HubClass }) {
    const body = (
        <>
            <div className="flex items-start justify-between gap-2">
                <div className="min-w-0">
                    <p className="text-lg font-semibold">{item.name}</p>
                    <p className="flex items-center gap-1.5 text-sm text-muted-foreground">
                        <UserRound className="size-3.5 shrink-0" />
                        <span className="truncate">
                            {item.homeroom ?? 'Wali kelas belum ada'}
                        </span>
                    </p>
                </div>
                {item.href && (
                    <ChevronRight className="mt-1 size-5 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5" />
                )}
            </div>
            <p className="flex items-center gap-1.5 text-sm text-muted-foreground">
                <Users className="size-3.5" />
                {item.members} siswa · {item.subjects} mapel
            </p>
            {item.status && (
                <p
                    className={cn(
                        'w-fit rounded-full px-2 py-0.5 text-xs font-medium',
                        toneClass[item.tone],
                    )}
                >
                    {item.status}
                </p>
            )}
            {item.note && (
                <p className="text-xs text-muted-foreground">{item.note}</p>
            )}
        </>
    );

    const base = 'flex flex-col gap-2 rounded-xl border bg-card p-4';

    return item.href ? (
        <Link
            href={item.href}
            className={cn(
                base,
                'group transition-colors hover:border-primary/50 hover:bg-accent/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
            )}
        >
            {body}
        </Link>
    ) : (
        <div className={cn(base, 'opacity-70')} aria-disabled>
            {body}
        </div>
    );
}

function EmptyState({ text }: { text: string }) {
    return (
        <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
            {text}
        </p>
    );
}
