import { Form, Link } from '@inertiajs/react';
import {
    CircleAlert,
    DoorOpen,
    House,
    LogIn,
    LogOut,
    Printer,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/*
 * Izin keluar/pulang santri (PRD-010 DM-9): ringkasan, aksi per izin, dan pop-up Catat izin. Dipakai halaman
 * Perizinan dan Kamar saya.
 */

export type PermitRow = {
    id: string;
    dormitory: string;
    room: string;
    room_id: string;
    membership_id: string;
    name: string;
    kind: 'KELUAR' | 'PULANG';
    kind_label: string;
    purpose: string;
    destination: string | null;
    planned_out_at: string;
    planned_return_at: string;
    pickup: string | null;
    status:
        | 'MENUNGGU'
        | 'DISETUJUI'
        | 'DITOLAK'
        | 'DIBATALKAN'
        | 'KELUAR'
        | 'KEMBALI';
    status_label: string;
    requested_by_name: string | null;
    decided_by_name: string | null;
    decision_note: string | null;
    out_at: string | null;
    returned_at: string | null;
    overdue: boolean;
    late: boolean;
    can_approve: boolean;
    can_cancel: boolean;
    can_depart: boolean;
    can_return: boolean;
};

export type PermitOptions = {
    purposeMax: number;
    destinationMax: number;
    noteMax: number;
    homeMaxDays: number;
};

const stamp = new Intl.DateTimeFormat('id-ID', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
});

/** Surat izin ber-QR hanya untuk izin yang sudah disetujui (DM-9b). */
export const PRINTABLE_STATUSES: PermitRow['status'][] = [
    'DISETUJUI',
    'KELUAR',
    'KEMBALI',
];

export const permitTime = (value: string | null): string =>
    value === null ? '–' : stamp.format(new Date(value));

export function PermitBadges({ row }: { row: PermitRow }) {
    return (
        <span className="flex flex-wrap items-center gap-1.5">
            <Badge variant="outline">
                {row.kind === 'PULANG' ? (
                    <House className="size-3" />
                ) : (
                    <DoorOpen className="size-3" />
                )}
                {row.kind_label}
            </Badge>
            <Badge
                variant="outline"
                className={
                    row.status === 'MENUNGGU'
                        ? 'border-amber-500/50 text-amber-800 dark:text-amber-200'
                        : row.status === 'KELUAR'
                          ? 'border-sky-500/50 text-sky-800 dark:text-sky-200'
                          : undefined
                }
            >
                {row.status_label}
            </Badge>
            {row.overdue && (
                <Badge className="bg-destructive text-white">
                    <CircleAlert className="size-3" />
                    Terlambat kembali
                </Badge>
            )}
            {row.late && (
                <Badge
                    variant="outline"
                    className="border-destructive/50 text-destructive"
                >
                    Kembali terlambat
                </Badge>
            )}
        </span>
    );
}

export function PermitDetails({ row }: { row: PermitRow }) {
    return (
        <dl className="grid gap-x-4 gap-y-0.5 text-sm text-muted-foreground sm:grid-cols-2">
            <div>
                <dt className="inline">Keperluan: </dt>
                <dd className="inline text-foreground">{row.purpose}</dd>
            </div>
            {row.destination && (
                <div>
                    <dt className="inline">Tujuan: </dt>
                    <dd className="inline text-foreground">
                        {row.destination}
                    </dd>
                </div>
            )}
            <div>
                <dt className="inline">Rencana: </dt>
                <dd className="inline text-foreground">
                    {permitTime(row.planned_out_at)} →{' '}
                    {permitTime(row.planned_return_at)}
                </dd>
            </div>
            {row.pickup && (
                <div>
                    <dt className="inline">Penjemput: </dt>
                    <dd className="inline text-foreground">{row.pickup}</dd>
                </div>
            )}
            {row.out_at && (
                <div>
                    <dt className="inline">Berangkat: </dt>
                    <dd className="inline text-foreground">
                        {permitTime(row.out_at)}
                    </dd>
                </div>
            )}
            {row.returned_at && (
                <div>
                    <dt className="inline">Kembali: </dt>
                    <dd className="inline text-foreground">
                        {permitTime(row.returned_at)}
                    </dd>
                </div>
            )}
            <div className="sm:col-span-2">
                <dt className="inline">Dicatat: </dt>
                <dd className="inline text-foreground">
                    {row.requested_by_name ?? '–'}
                    {row.decided_by_name &&
                        ` · diputuskan ${row.decided_by_name}`}
                    {row.decision_note && ` — “${row.decision_note}”`}
                </dd>
            </div>
        </dl>
    );
}

export function PermitActions({
    row,
    noteMax,
}: {
    row: PermitRow;
    noteMax: number;
}) {
    const base = `/asrama/izin/${row.id}`;
    const printable = PRINTABLE_STATUSES.includes(row.status);

    if (
        !printable &&
        !row.can_approve &&
        !row.can_cancel &&
        !row.can_depart &&
        !row.can_return
    ) {
        return null;
    }

    return (
        <div className="flex flex-wrap gap-2">
            {row.can_approve && (
                <>
                    <ConfirmAction
                        trigger={
                            <Button type="button" size="sm">
                                Setujui
                            </Button>
                        }
                        title={`Setujui ${row.kind_label.toLowerCase()} ${row.name}?`}
                        description={`${permitTime(row.planned_out_at)} → ${permitTime(row.planned_return_at)}. Keperluan: ${row.purpose}`}
                        action={`${base}/setujui`}
                        confirmLabel="Setujui"
                        reason={{
                            name: 'note',
                            label: 'Catatan (opsional)',
                            max: noteMax,
                        }}
                        errorBag={`permit-approve-${row.id}`}
                    />
                    <ConfirmAction
                        trigger={
                            <Button type="button" size="sm" variant="outline">
                                Tolak
                            </Button>
                        }
                        title={`Tolak izin ${row.name}?`}
                        action={`${base}/tolak`}
                        confirmLabel="Tolak izin"
                        destructive
                        reason={{
                            name: 'note',
                            label: 'Alasan penolakan',
                            max: noteMax,
                            required: true,
                        }}
                        errorBag={`permit-reject-${row.id}`}
                    />
                </>
            )}
            {row.can_depart && (
                <ConfirmAction
                    trigger={
                        <Button type="button" size="sm">
                            <LogOut />
                            Berangkat
                        </Button>
                    }
                    title={`${row.name} berangkat sekarang?`}
                    description="Jam berangkat dicatat sekarang. Selama izin, absen asrama santri ini otomatis Izin."
                    action={`${base}/berangkat`}
                    confirmLabel="Catat berangkat"
                    errorBag={`permit-depart-${row.id}`}
                />
            )}
            {row.can_return && (
                <ConfirmAction
                    trigger={
                        <Button type="button" size="sm">
                            <LogIn />
                            Kembali
                        </Button>
                    }
                    title={`${row.name} sudah kembali ke asrama?`}
                    description={`Jam kembali dicatat sekarang. Rencana kembali: ${permitTime(row.planned_return_at)}.`}
                    action={`${base}/kembali`}
                    confirmLabel="Catat kembali"
                    errorBag={`permit-return-${row.id}`}
                />
            )}
            {row.can_cancel && (
                <ConfirmAction
                    trigger={
                        <Button type="button" size="sm" variant="ghost">
                            Batalkan
                        </Button>
                    }
                    title={`Batalkan izin ${row.name}?`}
                    action={`${base}/batalkan`}
                    confirmLabel="Batalkan izin"
                    destructive
                    errorBag={`permit-cancel-${row.id}`}
                />
            )}
            {printable && (
                <Button asChild size="sm" variant="outline">
                    <Link href={`${base}/surat`}>
                        <Printer />
                        Surat izin
                    </Link>
                </Button>
            )}
        </div>
    );
}

type Candidate = {
    placement_id: string;
    name: string;
    room: string;
    dormitory: string;
    open_permit: string | null;
};

/** "YYYY-MM-DDTHH:MM" lokal untuk isian datetime-local. */
function localInput(date: Date): string {
    const pad = (value: number) => String(value).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

export function PermitRequestDialog({
    open,
    onOpenChange,
    options,
    preset,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    options: PermitOptions;
    /** Santri sudah dipilih (Kamar saya). */
    preset?: { placement_id: string; name: string; room: string };
}) {
    const [kind, setKind] = useState<'KELUAR' | 'PULANG'>('KELUAR');
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<Candidate[]>([]);
    const [picked, setPicked] = useState<Candidate | null>(null);
    const now = new Date();
    const later = new Date(now.getTime() + 2 * 60 * 60 * 1000);

    useEffect(() => {
        if (preset || query.trim().length < 2) {
            setResults([]);

            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            fetch(`/asrama/izin/calon?q=${encodeURIComponent(query.trim())}`, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            })
                .then((response) => (response.ok ? response.json() : []))
                .then((data: Candidate[]) => setResults(data))
                .catch(() => undefined);
        }, 250);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [query, preset]);

    const selected = preset ?? picked;

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title="Catat izin santri"
            description="Izin menunggu persetujuan Kepala Asrama. Santri belum dianggap keluar sampai dicatat Berangkat."
        >
            <Form
                action="/asrama/izin"
                method="post"
                errorBag="permit-new"
                resetOnSuccess
                onSuccess={() => {
                    setPicked(null);
                    setQuery('');
                    onOpenChange(false);
                }}
                className="space-y-4"
            >
                {({ processing, errors }) => (
                    <>
                        <input
                            type="hidden"
                            name="placement_id"
                            value={selected?.placement_id ?? ''}
                        />
                        {selected ? (
                            <div className="flex items-center justify-between gap-2 rounded-lg border p-3 text-sm">
                                <span>
                                    <span className="font-medium">
                                        {selected.name}
                                    </span>{' '}
                                    · kamar {selected.room}
                                </span>
                                {!preset && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        onClick={() => setPicked(null)}
                                    >
                                        Ganti
                                    </Button>
                                )}
                            </div>
                        ) : (
                            <div className="grid gap-2">
                                <Label htmlFor="permit-search">Santri</Label>
                                <Input
                                    id="permit-search"
                                    value={query}
                                    onChange={(event) =>
                                        setQuery(event.target.value)
                                    }
                                    placeholder="Ketik minimal 2 huruf nama"
                                    autoComplete="off"
                                    autoFocus
                                />
                                {results.length > 0 && (
                                    <ul className="max-h-56 divide-y overflow-y-auto rounded-lg border">
                                        {results.map((candidate) => (
                                            <li key={candidate.placement_id}>
                                                <button
                                                    type="button"
                                                    disabled={
                                                        candidate.open_permit !==
                                                        null
                                                    }
                                                    onClick={() =>
                                                        setPicked(candidate)
                                                    }
                                                    className="w-full px-3 py-2 text-left text-sm hover:bg-muted disabled:opacity-60"
                                                >
                                                    <span className="font-medium">
                                                        {candidate.name}
                                                    </span>
                                                    <span className="block text-xs text-muted-foreground">
                                                        {candidate.dormitory} ·
                                                        kamar {candidate.room}
                                                        {candidate.open_permit &&
                                                            ` · masih ada izin (${candidate.open_permit})`}
                                                    </span>
                                                </button>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                <InputError message={errors.placement_id} />
                            </div>
                        )}

                        <div className="grid gap-2">
                            <Label htmlFor="permit-kind">Jenis izin</Label>
                            <select
                                id="permit-kind"
                                name="kind"
                                className={selectClass}
                                value={kind}
                                onChange={(event) =>
                                    setKind(
                                        event.target.value as
                                            | 'KELUAR'
                                            | 'PULANG',
                                    )
                                }
                            >
                                <option value="KELUAR">
                                    Izin keluar (kembali hari ini)
                                </option>
                                <option value="PULANG">
                                    Izin pulang (menginap, maks.{' '}
                                    {options.homeMaxDays} hari)
                                </option>
                            </select>
                            <InputError message={errors.kind} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="permit-purpose">Keperluan</Label>
                            <Input
                                id="permit-purpose"
                                name="purpose"
                                maxLength={options.purposeMax}
                                placeholder="mis. Berobat ke klinik"
                                required
                            />
                            <InputError message={errors.purpose} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="permit-destination">
                                Tujuan (opsional)
                            </Label>
                            <Input
                                id="permit-destination"
                                name="destination"
                                maxLength={options.destinationMax}
                            />
                            <InputError message={errors.destination} />
                        </div>

                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="permit-out">
                                    Rencana keluar
                                </Label>
                                <Input
                                    id="permit-out"
                                    name="planned_out"
                                    type="datetime-local"
                                    defaultValue={localInput(now)}
                                    required
                                />
                                <InputError message={errors.planned_out} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="permit-return">
                                    Rencana kembali
                                </Label>
                                <Input
                                    id="permit-return"
                                    name="planned_return"
                                    type="datetime-local"
                                    defaultValue={localInput(later)}
                                    required
                                />
                                <InputError message={errors.planned_return} />
                            </div>
                        </div>

                        {kind === 'PULANG' && (
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="permit-pickup">
                                        Penjemput (opsional)
                                    </Label>
                                    <Input
                                        id="permit-pickup"
                                        name="pickup_name"
                                        maxLength={100}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="permit-pickup-relation">
                                        Hubungan
                                    </Label>
                                    <Input
                                        id="permit-pickup-relation"
                                        name="pickup_relation"
                                        maxLength={30}
                                        placeholder="mis. Ayah"
                                    />
                                </div>
                            </div>
                        )}

                        <InputError message={errors.form} />
                        <Button
                            type="submit"
                            disabled={processing || !selected}
                        >
                            {processing ? 'Menyimpan…' : 'Catat izin'}
                        </Button>
                    </>
                )}
            </Form>
        </FormDialog>
    );
}
