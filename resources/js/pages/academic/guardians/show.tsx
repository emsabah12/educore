import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Link2, Pencil, Star } from 'lucide-react';
import { useState } from 'react';
import {
    AttachStudentForm,
    EditGuardianDataForm,
    type GuardianFormData,
    type GuardianValues,
} from '@/components/academic/guardian-form';
import { MissingData } from '@/components/academic/student-supplement';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { GuardianChild } from './index';

type Props = {
    guardian: {
        id: string;
        name: string;
        gender: string | null;
        phone: string | null;
        email: string | null;
        /** Tersamar. */
        nik: string | null;
        birth_place: string | null;
        birth_date: string | null;
        life_status: string | null;
        alive: boolean;
        last_education: string | null;
        occupation: string | null;
        sees_income: boolean;
        income: string | null;
        account: {
            status: 'NONE' | 'ACTIVE' | 'INACTIVE';
            login: string | null;
        };
        children: GuardianChild[];
        other_children: number;
        missing: string[];
        edit: { locked: boolean; values: GuardianValues } | null;
    };
    form: GuardianFormData | null;
};

/** Detail orang tua/wali (PRD-002 §29.2, AC-16a-2). Kontak utama, lepas tautan, akun & WhatsApp di halaman siswa. */
export default function GuardianDetail({ guardian, form }: Props) {
    const [open, setOpen] = useState<'edit' | 'attach' | null>(null);
    const close = () => setOpen(null);
    const account = {
        NONE: 'Belum punya',
        ACTIVE: `Aktif (${guardian.account.login})`,
        INACTIVE: `Nonaktif (${guardian.account.login})`,
    }[guardian.account.status];
    const items: [string, string | null][] = [
        ['Jenis kelamin', guardian.gender],
        ['Nomor HP', guardian.phone],
        ['Email', guardian.email],
        ['NIK (tersamar)', guardian.nik],
        ['Tempat lahir', guardian.birth_place],
        [
            'Tanggal lahir',
            guardian.birth_date &&
                new Date(`${guardian.birth_date}T00:00:00`).toLocaleDateString(
                    'id-ID',
                    { day: 'numeric', month: 'long', year: 'numeric' },
                ),
        ],
        ['Keadaan', guardian.life_status],
        ['Pendidikan terakhir', guardian.last_education],
        ['Pekerjaan', guardian.occupation],
        ...(guardian.sees_income
            ? ([['Penghasilan per bulan', guardian.income]] as [
                  string,
                  string | null,
              ][])
            : []),
        ['Akun login', account],
    ];

    return (
        <>
            <Head title={guardian.name} />

            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-5 p-4 md:p-6">
                <Link
                    href="/orang-tua"
                    className="inline-flex items-center gap-1 self-start text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke orang tua/wali
                </Link>

                {open === 'edit' && guardian.edit && form && (
                    <EditGuardianDataForm
                        guardianId={guardian.id}
                        name={guardian.name}
                        values={guardian.edit.values}
                        locked={guardian.edit.locked}
                        form={form}
                        onDone={close}
                    />
                )}
                {open === 'attach' && form && (
                    <AttachStudentForm
                        guardianId={guardian.id}
                        form={form}
                        canBePrimary={guardian.alive}
                        onDone={close}
                    />
                )}

                <section className="space-y-4 rounded-xl border p-5">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div className="space-y-1">
                            <h1 className="text-xl font-semibold break-words">
                                {guardian.name}
                            </h1>
                            {!guardian.alive && (
                                <Badge variant="secondary">
                                    {guardian.life_status}
                                </Badge>
                            )}
                        </div>
                        {guardian.edit && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setOpen('edit')}
                            >
                                <Pencil />
                                Ubah data
                            </Button>
                        )}
                    </div>
                    <MissingData missing={guardian.missing} />
                    {!guardian.alive &&
                        guardian.account.status === 'ACTIVE' && (
                            <p className="text-sm text-amber-700 dark:text-amber-300">
                                Akun loginnya masih aktif. Nonaktifkan dari
                                halaman siswa bila tidak dipakai lagi.
                            </p>
                        )}
                    <dl className="grid gap-4 sm:grid-cols-2">
                        {items.map(([label, value]) => (
                            <div key={label} className="min-w-0 space-y-0.5">
                                <dt className="text-xs text-muted-foreground">
                                    {label}
                                </dt>
                                <dd className="text-sm break-words">
                                    {value || '–'}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </section>

                <section className="space-y-4 rounded-xl border p-5">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div className="space-y-0.5">
                            <h2 className="text-lg font-semibold">Anak</h2>
                            <p className="text-sm text-muted-foreground">
                                Ganti kontak utama, lepas tautan, akun login,
                                dan WhatsApp diatur di halaman siswanya.
                            </p>
                        </div>
                        {guardian.edit && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setOpen('attach')}
                            >
                                <Link2 />
                                Tautkan siswa
                            </Button>
                        )}
                    </div>
                    <ul className="divide-y rounded-md border">
                        {guardian.children.map((child) => (
                            <li
                                key={child.link_id}
                                className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm"
                            >
                                <div className="min-w-0">
                                    <Link
                                        href={`/siswa/${child.student_id}?tab=wali`}
                                        className="font-medium break-words hover:text-primary hover:underline"
                                    >
                                        {child.name}
                                    </Link>
                                    <p className="text-xs text-muted-foreground">
                                        {[child.class_name, child.organization]
                                            .filter(Boolean)
                                            .join(' · ') ||
                                            'Tidak ada pendaftaran aktif'}
                                    </p>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <Badge variant="outline">
                                        {child.relation}
                                    </Badge>
                                    {child.primary && (
                                        <Badge>
                                            <Star />
                                            Kontak utama
                                        </Badge>
                                    )}
                                </div>
                            </li>
                        ))}
                        {guardian.other_children > 0 && (
                            <li className="p-3 text-sm text-muted-foreground">
                                dan {guardian.other_children} anak di lembaga
                                lain
                            </li>
                        )}
                    </ul>
                </section>
            </div>
        </>
    );
}
