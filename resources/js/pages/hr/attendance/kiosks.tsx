import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Plus } from 'lucide-react';
import { useState } from 'react';
import type { KioskRow } from '@/components/attendance-kiosks';
import {
    KioskActivationDialog,
    KioskAddDialog,
    KioskList,
    KioskSetupSteps,
} from '@/components/attendance-kiosks';
import Heading from '@/components/heading';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

type Option = { value: string; label: string };

type Props = {
    organizations: Option[];
    organization: Option;
    kiosks: KioskRow[];
    kioskUrl: string;
    nameMax: number;
    codeHours: number;
};

const BASE_URL = '/pegawai/presensi/kios';

/**
 * Perangkat kios presensi tap kartu per lembaga (PRD-001 §22.2, HR-11b; siswa juga absen di sini, PRD-009 KR-2).
 */
export default function KiosksPage(props: Props) {
    const [adding, setAdding] = useState(false);

    return (
        <>
            <Head title="Kios presensi" />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                <Button
                    variant="ghost"
                    size="sm"
                    asChild
                    className="self-start"
                >
                    <Link
                        href={`/pegawai/presensi?lembaga=${props.organization.value}`}
                    >
                        <ArrowLeft />
                        Presensi pegawai
                    </Link>
                </Button>

                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <Heading
                        title="Kios presensi"
                        description="PC atau tablet dengan pembaca kartu tempat pegawai dan siswa menempelkan e-KTP / kartu presensi."
                    />
                    <Button onClick={() => setAdding(true)}>
                        <Plus />
                        Tambah perangkat
                    </Button>
                </div>

                <KioskSetupSteps
                    kioskUrl={props.kioskUrl}
                    codeHours={props.codeHours}
                />

                <div className="grid gap-1.5 rounded-xl border p-4 sm:max-w-sm">
                    <Label htmlFor="lembaga">Lembaga</Label>
                    <select
                        id="lembaga"
                        className={selectClass}
                        value={props.organization.value}
                        onChange={(event) =>
                            router.get(
                                BASE_URL,
                                { lembaga: event.target.value },
                                { preserveState: false, replace: true },
                            )
                        }
                    >
                        {props.organizations.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </select>
                </div>

                <KioskList
                    kiosks={props.kiosks}
                    baseUrl={BASE_URL}
                    emptyText="Belum ada perangkat kios di lembaga ini."
                />
            </div>

            <KioskAddDialog
                open={adding}
                onOpenChange={setAdding}
                action={BASE_URL}
                description={`Untuk ${props.organization.label}. Pegawai dan siswa lembaga ini (dan lembaga di bawahnya) bisa absen di kios ini.`}
                nameMax={props.nameMax}
                placeholder="mis. Ruang guru SMP"
                hidden={{ organization_id: props.organization.value }}
            />

            <KioskActivationDialog kioskUrl={props.kioskUrl} />
        </>
    );
}
