import { Form } from '@inertiajs/react';
import { CalendarClock, CircleAlert, LogOut, Users } from 'lucide-react';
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
 * Kunjungan wali santri (PRD-010 DM-10): ringkasan kunjungan, tombol Pulang, dan pop-up Catat kunjungan. Dipakai
 * halaman Kunjungan dan Kamar saya.
 */

export type VisitRow = {
    id: string;
    dormitory_id: string;
    dormitory: string;
    room_id: string;
    room: string;
    membership_id: string;
    name: string;
    visitor_name: string;
    relation_label: string;
    visitor_count: number;
    arrived_at: string;
    left_at: string | null;
    outside_schedule: boolean;
    note: string | null;
    recorded_by_name: string | null;
    left_by_name: string | null;
    /** Belum dicatat pulang sampai berganti hari. */
    stale: boolean;
    can_end?: boolean;
};

export type VisitOptions = {
    relations: { value: string; label: string }[];
    days: { value: string; label: string }[];
    nameMax: number;
    noteMax: number;
    countMax: number;
};

export type ScheduleRow = {
    id: string;
    weekday: number;
    day: string;
    start: string;
    end: string;
    label: string;
};

export type GuardianOption = {
    membership_id: string;
    name: string;
    relation: string;
    relation_label: string;
};

type Candidate = {
    placement_id: string;
    name: string;
    room: string;
    dormitory_id: string;
    dormitory: string;
    visiting: boolean;
    guardians: GuardianOption[];
};

const stamp = new Intl.DateTimeFormat('id-ID', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
});
const clock = new Intl.DateTimeFormat('id-ID', {
    hour: '2-digit',
    minute: '2-digit',
});

export const visitTime = (value: string | null): string =>
    value === null ? '–' : stamp.format(new Date(value));

/** "Sen, 1 Des 09.10–10.45" (jam pulang saja bila hari yang sama). */
export function visitSpan(row: { arrived_at: string; left_at: string | null }) {
    if (row.left_at === null) {
        return `${visitTime(row.arrived_at)} – belum pulang`;
    }

    const arrived = new Date(row.arrived_at);
    const left = new Date(row.left_at);

    return arrived.toDateString() === left.toDateString()
        ? `${visitTime(row.arrived_at)}–${clock.format(left)}`
        : `${visitTime(row.arrived_at)} – ${visitTime(row.left_at)}`;
}

export function VisitSummary({ row }: { row: VisitRow }) {
    return (
        <div className="space-y-1 text-sm">
            <p className="flex flex-wrap items-center gap-1.5">
                <Users className="size-4 text-muted-foreground" />
                <span className="font-medium">{row.visitor_name}</span>
                <span className="text-muted-foreground">
                    ({row.relation_label}) · {row.visitor_count} orang
                </span>
            </p>
            <p className="text-muted-foreground">{visitSpan(row)}</p>
            <span className="flex flex-wrap gap-1.5">
                {row.outside_schedule && (
                    <Badge
                        variant="outline"
                        className="border-amber-500/50 text-amber-800 dark:text-amber-200"
                    >
                        <CalendarClock className="size-3" />
                        Di luar jadwal
                    </Badge>
                )}
                {row.stale && (
                    <Badge className="bg-destructive text-white">
                        <CircleAlert className="size-3" />
                        Belum dicatat pulang
                    </Badge>
                )}
            </span>
            {row.note && (
                <p className="text-xs text-muted-foreground">
                    Catatan: {row.note}
                </p>
            )}
            {(row.recorded_by_name || row.left_by_name) && (
                <p className="text-xs text-muted-foreground">
                    {row.recorded_by_name && `Dicatat ${row.recorded_by_name}`}
                    {row.left_by_name &&
                        ` · pulang dicatat ${row.left_by_name}`}
                </p>
            )}
        </div>
    );
}

export function VisitEndButton({ row }: { row: VisitRow }) {
    return (
        <ConfirmAction
            trigger={
                <Button type="button" size="sm">
                    <LogOut />
                    Pulang
                </Button>
            }
            title={`Pengunjung ${row.name} sudah pulang?`}
            description={`${row.visitor_name} (${row.relation_label}), datang ${visitTime(row.arrived_at)}. Jam pulang dicatat sekarang.`}
            action={`/asrama/kunjungan/${row.id}/pulang`}
            confirmLabel="Catat pulang"
            errorBag={`visit-end-${row.id}`}
        />
    );
}

/** Jadwal kunjungan sebuah asrama + peringatan bila sekarang di luar jadwal. */
function ScheduleNotice({
    rows,
    open,
}: {
    rows: ScheduleRow[];
    open: boolean | null | undefined;
}) {
    if (rows.length === 0) {
        return null;
    }

    return (
        <div
            className={`rounded-lg border p-3 text-sm ${open === false ? 'border-amber-500/50 bg-amber-50 text-amber-900 dark:bg-amber-950 dark:text-amber-100' : ''}`}
        >
            <p className="font-medium">
                {open === false
                    ? 'Sekarang di luar jadwal kunjungan'
                    : 'Jadwal kunjungan'}
            </p>
            <p className="text-xs">
                {rows.map((row) => row.label).join(' · ')}
            </p>
            {open === false && (
                <p className="mt-1 text-xs">
                    Kunjungan tetap bisa dicatat dan diberi tanda “Di luar
                    jadwal”.
                </p>
            )}
        </div>
    );
}

export function VisitRecordDialog({
    open,
    onOpenChange,
    options,
    schedules,
    scheduleOpen,
    preset,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    options: VisitOptions;
    /** dormitory_id → jadwal kunjungan */
    schedules: Record<string, ScheduleRow[]>;
    /** dormitory_id → dalam jadwal (true), di luar (false), tanpa jadwal (null) */
    scheduleOpen: Record<string, boolean | null>;
    /** Santri sudah dipilih (Kamar saya). */
    preset?: Omit<Candidate, 'visiting' | 'dormitory'>;
}) {
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<Candidate[]>([]);
    const [picked, setPicked] = useState<Candidate | null>(null);
    // Membership orang tua/wali yang dipilih, atau "lain" untuk tamu yang diketik.
    const [visitor, setVisitor] = useState<string>('');

    useEffect(() => {
        if (preset || query.trim().length < 2) {
            setResults([]);

            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            fetch(
                `/asrama/kunjungan/calon?q=${encodeURIComponent(query.trim())}`,
                {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                },
            )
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
    const guardians = selected?.guardians ?? [];
    // Bawaan: orang tua/wali pertama (kontak utama); tanpa orang tua/wali tercatat langsung ke isian tamu lain.
    const choice =
        guardians.length === 0
            ? 'lain'
            : visitor === '' ||
                (visitor !== 'lain' &&
                    !guardians.some((g) => g.membership_id === visitor))
              ? guardians[0].membership_id
              : visitor;
    const pick = (candidate: Candidate) => {
        setPicked(candidate);
        setVisitor('');
    };

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title="Catat kunjungan"
            description="Jam datang dicatat sekarang. Tekan Pulang saat pengunjung keluar."
        >
            <Form
                action="/asrama/kunjungan"
                method="post"
                errorBag="visit-new"
                resetOnSuccess
                onSuccess={() => {
                    setPicked(null);
                    setQuery('');
                    setVisitor('');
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
                                <Label htmlFor="visit-search">
                                    Santri yang dikunjungi
                                </Label>
                                <Input
                                    id="visit-search"
                                    value={query}
                                    onChange={(event) =>
                                        setQuery(event.target.value)
                                    }
                                    placeholder="Ketik minimal 2 huruf nama"
                                    autoComplete="off"
                                    autoFocus
                                />
                                {query.trim().length >= 2 &&
                                    results.length === 0 && (
                                        <p className="text-xs text-muted-foreground">
                                            Belum ada santri yang cocok.
                                        </p>
                                    )}
                                {results.length > 0 && (
                                    <ul className="max-h-56 divide-y overflow-y-auto rounded-lg border">
                                        {results.map((candidate) => (
                                            <li key={candidate.placement_id}>
                                                <button
                                                    type="button"
                                                    disabled={
                                                        candidate.visiting
                                                    }
                                                    onClick={() =>
                                                        pick(candidate)
                                                    }
                                                    className="w-full px-3 py-2 text-left text-sm hover:bg-muted disabled:opacity-60"
                                                >
                                                    <span className="font-medium">
                                                        {candidate.name}
                                                    </span>
                                                    <span className="block text-xs text-muted-foreground">
                                                        {candidate.dormitory} ·
                                                        kamar {candidate.room}
                                                        {candidate.visiting &&
                                                            ' · sedang dikunjungi'}
                                                    </span>
                                                </button>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                                <InputError message={errors.placement_id} />
                            </div>
                        )}

                        {selected && (
                            <ScheduleNotice
                                rows={schedules[selected.dormitory_id] ?? []}
                                open={scheduleOpen[selected.dormitory_id]}
                            />
                        )}

                        {selected && (
                            <fieldset className="grid gap-2">
                                <legend className="mb-1 text-sm font-medium">
                                    Pengunjung
                                </legend>
                                {guardians.map((guardian) => (
                                    <label
                                        key={guardian.membership_id}
                                        className="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border px-3 py-2 text-sm has-[:checked]:border-primary"
                                    >
                                        <input
                                            type="radio"
                                            name="visitor_choice"
                                            className="size-4 accent-primary"
                                            checked={
                                                choice ===
                                                guardian.membership_id
                                            }
                                            onChange={() =>
                                                setVisitor(
                                                    guardian.membership_id,
                                                )
                                            }
                                        />
                                        <span>
                                            <span className="font-medium">
                                                {guardian.name}
                                            </span>{' '}
                                            <span className="text-muted-foreground">
                                                ({guardian.relation_label})
                                            </span>
                                        </span>
                                    </label>
                                ))}
                                {guardians.length > 0 && (
                                    <label className="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border px-3 py-2 text-sm has-[:checked]:border-primary">
                                        <input
                                            type="radio"
                                            name="visitor_choice"
                                            className="size-4 accent-primary"
                                            checked={choice === 'lain'}
                                            onChange={() => setVisitor('lain')}
                                        />
                                        Tamu lain (paman, kakak, dll.)
                                    </label>
                                )}
                                {guardians.length === 0 && (
                                    <p className="text-xs text-muted-foreground">
                                        Belum ada orang tua/wali tercatat untuk
                                        santri ini. Tulis nama pengunjung.
                                    </p>
                                )}
                                <input
                                    type="hidden"
                                    name="guardian_membership_id"
                                    value={choice === 'lain' ? '' : choice}
                                />
                                <InputError
                                    message={errors.guardian_membership_id}
                                />
                            </fieldset>
                        )}

                        {selected && choice === 'lain' && (
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="visit-name">
                                        Nama pengunjung
                                    </Label>
                                    <Input
                                        id="visit-name"
                                        name="visitor_name"
                                        maxLength={options.nameMax}
                                        required
                                    />
                                    <InputError message={errors.visitor_name} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="visit-relation">
                                        Hubungan
                                    </Label>
                                    <select
                                        id="visit-relation"
                                        name="visitor_relation"
                                        className={selectClass}
                                        defaultValue="KELUARGA"
                                    >
                                        {options.relations.map((relation) => (
                                            <option
                                                key={relation.value}
                                                value={relation.value}
                                            >
                                                {relation.label}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError
                                        message={errors.visitor_relation}
                                    />
                                </div>
                            </div>
                        )}

                        {selected && (
                            <div className="grid gap-3 sm:grid-cols-[8rem_1fr]">
                                <div className="grid gap-2">
                                    <Label htmlFor="visit-count">
                                        Jumlah orang
                                    </Label>
                                    <Input
                                        id="visit-count"
                                        name="visitor_count"
                                        type="number"
                                        inputMode="numeric"
                                        min={1}
                                        max={options.countMax}
                                        defaultValue={1}
                                        required
                                    />
                                    <InputError
                                        message={errors.visitor_count}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="visit-note">
                                        Catatan (opsional)
                                    </Label>
                                    <Input
                                        id="visit-note"
                                        name="note"
                                        maxLength={options.noteMax}
                                        placeholder="mis. Membawa titipan makanan"
                                    />
                                    <InputError message={errors.note} />
                                </div>
                            </div>
                        )}

                        <InputError message={errors.form} />
                        <Button
                            type="submit"
                            disabled={processing || !selected}
                        >
                            {processing ? 'Menyimpan…' : 'Catat kunjungan'}
                        </Button>
                    </>
                )}
            </Form>
        </FormDialog>
    );
}
