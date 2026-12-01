import { Form, Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    KeyRound,
    MonitorSmartphone,
    Plus,
    Ban,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Option = { value: string; label: string };

type Kiosk = {
    id: string;
    name: string;
    status: 'AKTIF' | 'DICABUT';
    state: 'TERHUBUNG' | 'MENUNGGU_AKTIVASI' | 'KODE_KEDALUWARSA' | 'DICABUT';
    activated_at: string | null;
    last_seen_at: string | null;
    code_expires_at: string | null;
};

type Activation = { name: string; code: string; expires_at: string };

type Props = {
    organizations: Option[];
    organization: Option;
    kiosks: Kiosk[];
    kioskUrl: string;
    nameMax: number;
    codeHours: number;
};

const BASE_URL = '/pegawai/presensi/kios';
const dateTime = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium',
    timeStyle: 'short',
});

function formatDateTime(value: string | null): string {
    return value === null ? '–' : dateTime.format(new Date(value));
}

const stateBadge: Record<Kiosk['state'], { label: string; className: string }> =
    {
        TERHUBUNG: {
            label: 'Terhubung',
            className:
                'border-emerald-500/50 text-emerald-800 dark:text-emerald-200',
        },
        MENUNGGU_AKTIVASI: {
            label: 'Menunggu aktivasi',
            className: 'border-amber-500/50 text-amber-800 dark:text-amber-200',
        },
        KODE_KEDALUWARSA: {
            label: 'Kode kedaluwarsa',
            className: 'border-dashed text-muted-foreground',
        },
        DICABUT: {
            label: 'Dicabut',
            className: 'border-dashed text-muted-foreground',
        },
    };

/**
 * Perangkat kios presensi tap kartu per lembaga (PRD-001 §22.2, HR-11b).
 */
export default function KiosksPage(props: Props) {
    const [adding, setAdding] = useState(false);
    const [activation, setActivation] = useState<Activation | null>(null);

    // Kode aktivasi dikirim server sekali lewat flash; tidak disimpan mentah di mana pun.
    useEffect(
        () =>
            router.on('flash', (event) => {
                const data = (event as CustomEvent).detail?.flash
                    ?.kioskActivation as Activation | undefined;

                if (data?.code) {
                    setActivation(data);
                }
            }),
        [],
    );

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
                        description="PC atau tablet dengan pembaca kartu tempat pegawai menempelkan e-KTP / kartu presensi."
                    />
                    <Button onClick={() => setAdding(true)}>
                        <Plus />
                        Tambah perangkat
                    </Button>
                </div>

                <div className="rounded-xl border p-4 text-sm">
                    <p className="font-medium">Cara memasang</p>
                    <ol className="mt-1 list-decimal space-y-0.5 pl-5 text-muted-foreground">
                        <li>
                            Tambah perangkat di sini, catat kode aktivasinya
                            (berlaku {props.codeHours} jam).
                        </li>
                        <li>
                            Di PC/tablet kios, buka{' '}
                            <span className="font-mono break-all text-foreground">
                                {props.kioskUrl}
                            </span>{' '}
                            lalu masukkan kodenya.
                        </li>
                        <li>
                            Pasang pembaca kartu USB 13,56 MHz, tekan{' '}
                            <strong>Layar penuh</strong>, dan biarkan halaman
                            terbuka.
                        </li>
                    </ol>
                </div>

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

                {props.kiosks.length === 0 ? (
                    <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                        Belum ada perangkat kios di lembaga ini.
                    </p>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {props.kiosks.map((kiosk) => (
                            <li
                                key={kiosk.id}
                                className="flex flex-wrap items-center justify-between gap-3 p-3"
                            >
                                <div className="flex min-w-0 items-start gap-2">
                                    <MonitorSmartphone className="mt-0.5 size-5 shrink-0 text-muted-foreground" />
                                    <div className="min-w-0">
                                        <p className="flex flex-wrap items-center gap-2 font-medium">
                                            {kiosk.name}
                                            <Badge
                                                variant="outline"
                                                className={
                                                    stateBadge[kiosk.state]
                                                        .className
                                                }
                                            >
                                                {stateBadge[kiosk.state].label}
                                            </Badge>
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {kiosk.state === 'MENUNGGU_AKTIVASI'
                                                ? `Kode berlaku s.d. ${formatDateTime(kiosk.code_expires_at)}`
                                                : `Aktif sejak ${formatDateTime(kiosk.activated_at)} · terakhir terlihat ${formatDateTime(kiosk.last_seen_at)}`}
                                        </p>
                                    </div>
                                </div>
                                {kiosk.status === 'AKTIF' && (
                                    <div className="flex flex-wrap gap-2">
                                        <ConfirmAction
                                            trigger={
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                >
                                                    <KeyRound />
                                                    Kode baru
                                                </Button>
                                            }
                                            title={`Buat kode aktivasi baru untuk ${kiosk.name}?`}
                                            description="Perangkat yang sedang terhubung akan terputus sampai kode baru dimasukkan di perangkat itu (mis. saat mengganti PC kios)."
                                            action={`${BASE_URL}/${kiosk.id}/kode-baru`}
                                            confirmLabel="Buat kode baru"
                                            errorBag={`kiosk-code-${kiosk.id}`}
                                        />
                                        <ConfirmAction
                                            trigger={
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                >
                                                    <Ban />
                                                    Cabut
                                                </Button>
                                            }
                                            title={`Cabut perangkat ${kiosk.name}?`}
                                            description="Kios ini langsung tidak bisa menerima tap kartu. Presensi yang sudah tercatat tidak berubah."
                                            action={`${BASE_URL}/${kiosk.id}/cabut`}
                                            confirmLabel="Cabut perangkat"
                                            destructive
                                            errorBag={`kiosk-revoke-${kiosk.id}`}
                                        />
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            <FormDialog
                open={adding}
                onOpenChange={setAdding}
                title="Tambah perangkat kios"
                description={`Untuk ${props.organization.label}. Pegawai lembaga ini (dan lembaga di bawahnya) bisa absen di kios ini.`}
            >
                <Form
                    action={BASE_URL}
                    method="post"
                    errorBag="kiosk-new"
                    onSuccess={() => setAdding(false)}
                    resetOnSuccess
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <input
                                type="hidden"
                                name="organization_id"
                                value={props.organization.value}
                            />
                            <div className="grid gap-2">
                                <Label htmlFor="kiosk-name">
                                    Nama perangkat
                                </Label>
                                <Input
                                    id="kiosk-name"
                                    name="name"
                                    maxLength={props.nameMax}
                                    placeholder="mis. Ruang guru SMP"
                                    autoFocus
                                />
                                <InputError message={errors.name} />
                            </div>
                            <Button type="submit" disabled={processing}>
                                {processing
                                    ? 'Menyimpan…'
                                    : 'Simpan & buat kode'}
                            </Button>
                        </>
                    )}
                </Form>
            </FormDialog>

            <Dialog
                open={activation !== null}
                onOpenChange={(open) => !open && setActivation(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            Kode aktivasi — {activation?.name}
                        </DialogTitle>
                        <DialogDescription>
                            Masukkan kode ini di PC/tablet kios (
                            <span className="font-mono">{props.kioskUrl}</span>
                            ). Kode hanya tampil sekali, berlaku s.d.{' '}
                            {formatDateTime(activation?.expires_at ?? null)},
                            dan hanya bisa dipakai satu kali.
                        </DialogDescription>
                    </DialogHeader>
                    <p className="rounded-xl border bg-muted py-6 text-center font-mono text-4xl font-bold tracking-[0.3em]">
                        {activation?.code}
                    </p>
                    <DialogFooter>
                        <Button onClick={() => setActivation(null)}>
                            Sudah saya catat
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
