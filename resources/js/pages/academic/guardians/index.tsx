import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Search, UserPlus } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import {
    CreateGuardianForm,
    type GuardianFormData,
} from '@/components/academic/guardian-form';
import type { Option } from '@/components/academic/student-actions';
import Heading from '@/components/heading';
import { selectClass } from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type GuardianChild = {
    link_id: string;
    student_id: string;
    name: string;
    relation: string;
    primary: boolean;
    organization: string | null;
    class_name: string | null;
};

type GuardianRow = {
    id: string;
    name: string;
    phone: string | null;
    occupation: string | null;
    life_status: string | null;
    alive: boolean;
    children: GuardianChild[];
    /** Anak di lembaga yang tidak terlihat; hanya jumlahnya. */
    other_children: number;
    missing: string[];
};

type Props = {
    guardians: {
        data: GuardianRow[];
        current_page: number;
        last_page: number;
        total: number;
        from: number | null;
        to: number | null;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: { q: string; lembaga: string; data: string };
    organizations: Option[];
    /** null = hanya boleh melihat. */
    create: GuardianFormData | null;
};

const BASE_URL = '/orang-tua';

/** Master data → Orang tua/wali (PRD-002 §29.2, AC-16a-2). */
export default function Guardians({
    guardians,
    filters,
    organizations,
    create,
}: Props) {
    const [adding, setAdding] = useState(false);
    const isFiltered = Object.values(filters).some((value) => value !== '');

    const applyFilters = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const query: Record<string, string> = {};

        for (const [key, value] of new FormData(
            event.currentTarget,
        ).entries()) {
            if (typeof value === 'string' && value.trim() !== '') {
                query[key] = value.trim();
            }
        }

        router.get(BASE_URL, query, { preserveState: true, replace: true });
    };

    return (
        <>
            <Head title="Orang tua/wali" />

            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <Heading
                        title="Orang tua/wali"
                        description="Orang tua/wali dari siswa yang bisa Anda lihat. Satu orang cukup dicatat sekali untuk semua anaknya."
                    />
                    {create && (
                        <Button type="button" onClick={() => setAdding(true)}>
                            <UserPlus />
                            Tambah orang tua/wali
                        </Button>
                    )}
                </div>

                {adding && create && (
                    <CreateGuardianForm
                        form={create}
                        onDone={() => setAdding(false)}
                    />
                )}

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
                                placeholder="Nama, nomor HP, atau nama anak"
                                defaultValue={filters.q}
                                maxLength={100}
                                className="pl-9"
                            />
                        </div>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="lembaga">Lembaga anak</Label>
                        <select
                            id="lembaga"
                            name="lembaga"
                            className={selectClass}
                            defaultValue={filters.lembaga}
                        >
                            <option value="">Semua lembaga</option>
                            {organizations.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="data">Kelengkapan</Label>
                        <select
                            id="data"
                            name="data"
                            className={selectClass}
                            defaultValue={filters.data}
                        >
                            <option value="">Semua</option>
                            <option value="belum">Data belum lengkap</option>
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

                {guardians.data.length === 0 ? (
                    <p className="rounded-xl border p-10 text-center text-sm text-muted-foreground">
                        {isFiltered
                            ? 'Tidak ada yang cocok dengan saringan ini. Coba kata kunci lain atau tekan Reset.'
                            : 'Belum ada orang tua/wali yang tercatat.'}
                    </p>
                ) : (
                    <>
                        <div className="hidden overflow-x-auto rounded-xl border md:block">
                            <table className="w-full text-left text-sm">
                                <thead className="border-b bg-muted/50 text-xs tracking-wide text-muted-foreground uppercase">
                                    <tr>
                                        {[
                                            'Orang tua/wali',
                                            'Nomor HP',
                                            'Anak',
                                            'Pekerjaan',
                                            'Data',
                                        ].map((label) => (
                                            <th
                                                key={label}
                                                className="px-4 py-3 font-medium"
                                            >
                                                {label}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {guardians.data.map((guardian) => (
                                        <tr
                                            key={guardian.id}
                                            className="align-top hover:bg-muted/30"
                                        >
                                            <td className="space-y-1 px-4 py-3">
                                                <Name guardian={guardian} />
                                            </td>
                                            <td className="px-4 py-3 tabular-nums">
                                                {guardian.phone ?? '–'}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Children guardian={guardian} />
                                            </td>
                                            <td className="px-4 py-3">
                                                {guardian.occupation ?? '–'}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Completeness
                                                    missing={guardian.missing}
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <ul className="space-y-3 md:hidden">
                            {guardians.data.map((guardian) => (
                                <li
                                    key={guardian.id}
                                    className="space-y-2 rounded-xl border p-4 text-sm"
                                >
                                    <div className="flex items-start justify-between gap-2">
                                        <div className="min-w-0 space-y-1">
                                            <Name guardian={guardian} />
                                        </div>
                                        <Completeness
                                            missing={guardian.missing}
                                        />
                                    </div>
                                    <p className="text-muted-foreground">
                                        {[guardian.phone, guardian.occupation]
                                            .filter(Boolean)
                                            .join(' · ') ||
                                            'Nomor HP belum ada'}
                                    </p>
                                    <Children guardian={guardian} />
                                </li>
                            ))}
                        </ul>
                    </>
                )}

                {guardians.total > 0 && (
                    <nav
                        aria-label="Halaman daftar orang tua/wali"
                        className="flex flex-wrap items-center justify-between gap-3 text-sm text-muted-foreground"
                    >
                        <p>
                            Menampilkan {guardians.from}–{guardians.to} dari{' '}
                            {guardians.total} orang
                        </p>
                        {guardians.last_page > 1 && (
                            <div className="flex items-center gap-2">
                                <PageLink
                                    href={guardians.prev_page_url}
                                    label="Halaman sebelumnya"
                                >
                                    <ChevronLeft />
                                </PageLink>
                                {guardians.current_page} / {guardians.last_page}
                                <PageLink
                                    href={guardians.next_page_url}
                                    label="Halaman berikutnya"
                                >
                                    <ChevronRight />
                                </PageLink>
                            </div>
                        )}
                    </nav>
                )}
            </div>
        </>
    );
}

function Name({ guardian }: { guardian: GuardianRow }) {
    return (
        <>
            <Link
                href={`${BASE_URL}/${guardian.id}`}
                className="font-semibold break-words hover:text-primary hover:underline"
            >
                {guardian.name}
            </Link>
            {!guardian.alive && (
                <div>
                    <Badge variant="secondary">{guardian.life_status}</Badge>
                </div>
            )}
        </>
    );
}

function Children({ guardian }: { guardian: GuardianRow }) {
    return (
        <ul className="space-y-0.5">
            {guardian.children.map((child) => (
                <li key={child.link_id} className="break-words">
                    {child.name}{' '}
                    <span className="text-xs text-muted-foreground">
                        {[child.relation, child.class_name, child.organization]
                            .filter(Boolean)
                            .join(' · ')}
                    </span>
                </li>
            ))}
            {guardian.other_children > 0 && (
                <li className="text-xs text-muted-foreground">
                    dan {guardian.other_children} anak di lembaga lain
                </li>
            )}
        </ul>
    );
}

function Completeness({ missing }: { missing: string[] }) {
    return missing.length === 0 ? (
        <Badge variant="outline" className="shrink-0">
            Lengkap
        </Badge>
    ) : (
        <Badge
            variant="outline"
            title={`Belum diisi: ${missing.join(', ')}`}
            className="shrink-0 border-amber-500/50 text-amber-700 dark:text-amber-300"
        >
            {missing.length} kosong
        </Badge>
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
    return href ? (
        <Button variant="outline" size="icon" asChild>
            <Link href={href} aria-label={label}>
                {children}
            </Link>
        </Button>
    ) : (
        <Button variant="outline" size="icon" disabled aria-label={label}>
            {children}
        </Button>
    );
}
