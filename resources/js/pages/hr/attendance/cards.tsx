import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Info } from 'lucide-react';
import Heading from '@/components/heading';
import type {
    AttendanceCard,
    CardKindOption,
} from '@/components/attendance-cards';
import { CardRow, RegisterCardButton } from '@/components/attendance-cards';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';

type Option = { value: string; label: string };

type Row = {
    employee_id: string;
    name: string;
    employee_number: string | null;
    cards: AttendanceCard[];
};

type Props = {
    organizations: Option[];
    organization: Option;
    withoutOnly: boolean;
    rows: Row[];
    counts: { total: number; with: number; without: number };
    kinds: CardKindOption[];
    max: number;
};

const BASE_URL = '/pegawai/presensi/kartu';

/**
 * Kartu presensi pegawai per lembaga (PRD-001 §22.1, HR-11a): daftarkan e-KTP / kartu lain berurutan.
 */
export default function AttendanceCardsPage(props: Props) {
    const go = (query: { lembaga?: string; tanpa?: boolean }) =>
        router.get(
            BASE_URL,
            {
                lembaga: query.lembaga ?? props.organization.value,
                ...((query.tanpa ?? props.withoutOnly) ? { tanpa: 1 } : {}),
            },
            { preserveState: false, replace: true },
        );

    return (
        <>
            <Head title="Kartu presensi pegawai" />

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

                <Heading
                    title="Kartu presensi pegawai"
                    description="Daftarkan e-KTP atau kartu lain untuk absen dengan menempelkan kartu di kios presensi."
                />

                <div className="flex gap-2 rounded-xl border border-sky-200 bg-sky-50 p-3 text-sm text-sky-950 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-100">
                    <Info className="mt-0.5 size-4 shrink-0" />
                    <p>
                        Pakai pembaca USB <strong>13,56 MHz</strong> (mode
                        keyboard) yang sama jenis &amp; pengaturannya dengan
                        kios. Yang dibaca hanya nomor chip; isi KTP tidak dibaca
                        dan nomor chip disimpan sebagai sidik digital. Mintalah
                        persetujuan pegawai; bila menolak atau e-KTP tidak
                        terbaca, pakai kartu lain.
                    </p>
                </div>

                <div className="grid grid-cols-[repeat(auto-fit,minmax(12rem,1fr))] items-end gap-3 rounded-xl border p-4">
                    <div className="grid gap-1.5">
                        <Label htmlFor="lembaga">Lembaga</Label>
                        <select
                            id="lembaga"
                            className={selectClass}
                            value={props.organization.value}
                            onChange={(event) =>
                                go({ lembaga: event.target.value })
                            }
                        >
                            {props.organizations.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>
                    <Label className="flex items-center gap-2 pb-2.5 font-normal">
                        <Checkbox
                            checked={props.withoutOnly}
                            onCheckedChange={(checked) =>
                                go({ tanpa: checked === true })
                            }
                        />
                        Hanya yang belum punya kartu
                    </Label>
                </div>

                <p className="text-sm text-muted-foreground">
                    {props.counts.total} pegawai · {props.counts.with} sudah
                    punya kartu · {props.counts.without} belum.
                </p>

                {props.rows.length === 0 ? (
                    <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                        {props.counts.total === 0
                            ? 'Tidak ada pegawai dengan penempatan utama di lembaga ini.'
                            : 'Semua pegawai di lembaga ini sudah punya kartu.'}
                    </p>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {props.rows.map((row) => (
                            <li key={row.employee_id} className="space-y-1 p-3">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div className="min-w-0">
                                        <Link
                                            href={`/pegawai/${row.employee_id}?tab=cuti`}
                                            className="font-medium hover:underline"
                                        >
                                            {row.name}
                                        </Link>
                                        <p className="text-xs text-muted-foreground">
                                            {row.employee_number ??
                                                'Tanpa nomor induk'}{' '}
                                            ·{' '}
                                            {row.cards.length === 0
                                                ? 'Belum punya kartu'
                                                : `${row.cards.length} kartu aktif`}
                                        </p>
                                    </div>
                                    <RegisterCardButton
                                        baseUrl={`/pegawai/${row.employee_id}/kartu-presensi`}
                                        ownerName={row.name}
                                        kinds={props.kinds}
                                        disabledReason={
                                            row.cards.length >= props.max
                                                ? `Sudah ${props.max} kartu aktif. Cabut salah satu dulu.`
                                                : undefined
                                        }
                                    />
                                </div>
                                {row.cards.length > 0 && (
                                    <ul className="divide-y pl-1">
                                        {row.cards.map((card) => (
                                            <CardRow
                                                key={card.id}
                                                baseUrl={`/pegawai/${row.employee_id}/kartu-presensi`}
                                                card={card}
                                                canRevoke
                                            />
                                        ))}
                                    </ul>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}
