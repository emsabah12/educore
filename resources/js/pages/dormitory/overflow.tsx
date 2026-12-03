import { Form, Head, router } from '@inertiajs/react';
import { Plus, TriangleAlert } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { Empty } from '@/components/dormitory/facility-forms';
import { textareaClass } from '@/components/dormitory/mutation-forms';
import { overflowDate } from '@/components/dormitory/residents';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { PageTabs } from '@/components/page-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Tab = 'menunggu' | 'berjalan' | 'riwayat';

type OverflowRow = {
    id: string;
    kind: 'TEMPATKAN' | 'PINDAH';
    kind_label: string;
    name: string;
    room: string;
    dormitory: string;
    from_room: string | null;
    category_label: string;
    reason: string;
    until_date: string;
    state: 'MENUNGGU' | 'BERJALAN' | 'SELESAI' | 'DITOLAK' | 'DIBATALKAN';
    state_label: string;
    overdue: boolean;
    requested_by_name: string | null;
    decided_by_name: string | null;
    decision_note: string | null;
    created_at: string;
    can_decide: boolean;
    can_cancel: boolean;
};

type RoomOption = {
    id: string;
    label: string;
    effective: number;
    taken: number;
    overflow: number;
};

type Candidate = {
    membership_id: string;
    placement_id: string | null;
    name: string;
    detail: string;
    blocked: string | null;
};

type Props = {
    tab: Tab;
    requests: {
        data: OverflowRow[];
        total: number;
        page: number;
        last_page: number;
    };
    counts: { menunggu: number; lewat: number };
    canRequest: boolean;
    rooms: RoomOption[];
    options: {
        categories: { value: string; label: string }[];
        maxDays: number;
        maxPerRoom: number;
        today: string;
    };
};

const stamp = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
});

const addDays = (date: string, days: number): string => {
    const [year, month, day] = date.split('-').map(Number);

    return new Date(Date.UTC(year, month - 1, day + days))
        .toISOString()
        .slice(0, 10);
};

/**
 * Kelebihan muatan darurat dengan izin khusus (PRD-010 DM-13): diajukan pengurus, disetujui Kepala Asrama (bukan
 * pengaju) lalu langsung dilaksanakan; santri tanpa bed/loker s.d. tanggal batas.
 */
export default function Overflow(props: Props) {
    const [adding, setAdding] = useState(false);
    const go = (params: { tab?: Tab; halaman?: number }) =>
        router.get(
            '/asrama/kelebihan-muatan',
            { tab: params.tab ?? props.tab, halaman: params.halaman },
            { preserveScroll: true },
        );

    return (
        <>
            <Head title="Kelebihan muatan darurat" />

            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-4 p-4">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <Heading
                        title="Kelebihan muatan darurat"
                        description={`Pengecualian kapasitas dengan izin khusus: maks. ${props.options.maxPerRoom} santri per kamar, paling lama ${props.options.maxDays} hari, tanpa bed/loker. Jenis kelamin tidak pernah dikecualikan.`}
                    />
                    {props.canRequest && (
                        <Button onClick={() => setAdding(true)}>
                            <Plus />
                            Ajukan
                        </Button>
                    )}
                </div>

                {props.counts.lewat > 0 && (
                    <p className="flex items-start gap-2 rounded-lg border border-destructive/40 bg-red-50 p-3 text-sm text-red-900 dark:bg-red-950 dark:text-red-100">
                        <TriangleAlert className="mt-0.5 size-4 shrink-0" />
                        {props.counts.lewat} santri kelebihan muatan sudah lewat
                        tanggal batas. Pindahkan atau beri bed/loker.
                    </p>
                )}

                <PageTabs
                    label="Bagian kelebihan muatan"
                    tabs={[
                        {
                            value: 'menunggu',
                            label: 'Menunggu persetujuan',
                            badge: props.counts.menunggu,
                        },
                        { value: 'berjalan', label: 'Berjalan' },
                        { value: 'riwayat', label: 'Riwayat' },
                    ]}
                    value={props.tab}
                    onChange={(tab) => go({ tab, halaman: 1 })}
                />

                {props.requests.data.length === 0 ? (
                    <Empty>
                        {props.tab === 'menunggu'
                            ? 'Tidak ada pengajuan yang menunggu.'
                            : props.tab === 'berjalan'
                              ? 'Tidak ada santri kelebihan muatan darurat.'
                              : 'Belum ada riwayat.'}
                    </Empty>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {props.requests.data.map((row) => (
                            <li key={row.id} className="space-y-2 p-3 text-sm">
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <div>
                                        <p className="font-medium">
                                            {row.name}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {row.kind_label}
                                            {row.from_room &&
                                                ` dari ${row.from_room}`}{' '}
                                            ke {row.dormitory} · kamar{' '}
                                            {row.room}
                                        </p>
                                    </div>
                                    <span className="flex flex-wrap gap-1.5">
                                        <Badge variant="outline">
                                            {row.category_label}
                                        </Badge>
                                        <Badge
                                            className={
                                                row.overdue
                                                    ? 'bg-destructive text-white'
                                                    : undefined
                                            }
                                            variant={
                                                row.overdue
                                                    ? 'default'
                                                    : 'secondary'
                                            }
                                        >
                                            {row.overdue
                                                ? 'Lewat batas'
                                                : row.state_label}
                                        </Badge>
                                    </span>
                                </div>
                                <p>{row.reason}</p>
                                <p className="text-xs text-muted-foreground">
                                    Batas {overflowDate(row.until_date)} ·
                                    diajukan{' '}
                                    {row.requested_by_name ?? 'petugas'},{' '}
                                    {stamp.format(new Date(row.created_at))}
                                    {row.decided_by_name &&
                                        ` · diputuskan ${row.decided_by_name}`}
                                    {row.decision_note &&
                                        `: ${row.decision_note}`}
                                </p>
                                {(row.can_decide || row.can_cancel) && (
                                    <div className="flex flex-wrap gap-2">
                                        {row.can_decide && (
                                            <>
                                                <ConfirmAction
                                                    trigger={
                                                        <Button size="sm">
                                                            Setujui
                                                        </Button>
                                                    }
                                                    title={`Setujui kelebihan muatan untuk ${row.name}?`}
                                                    description={`${row.name} langsung ${row.kind === 'PINDAH' ? 'dipindah' : 'ditempatkan'} ke kamar ${row.room} melebihi kapasitas, tanpa bed/loker, sampai ${overflowDate(row.until_date)}.`}
                                                    action={`/asrama/kelebihan-muatan/${row.id}/setujui`}
                                                    confirmLabel="Setujui & laksanakan"
                                                    destructive={false}
                                                    reason={{
                                                        name: 'note',
                                                        label: 'Catatan (opsional)',
                                                        max: 300,
                                                    }}
                                                    errorBag={`overflow-approve-${row.id}`}
                                                />
                                                <ConfirmAction
                                                    trigger={
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                        >
                                                            Tolak
                                                        </Button>
                                                    }
                                                    title={`Tolak pengajuan untuk ${row.name}?`}
                                                    action={`/asrama/kelebihan-muatan/${row.id}/tolak`}
                                                    confirmLabel="Tolak"
                                                    reason={{
                                                        name: 'note',
                                                        label: 'Alasan penolakan',
                                                        max: 300,
                                                        required: true,
                                                    }}
                                                    errorBag={`overflow-reject-${row.id}`}
                                                />
                                            </>
                                        )}
                                        {row.can_cancel && (
                                            <ConfirmAction
                                                trigger={
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                    >
                                                        Batalkan
                                                    </Button>
                                                }
                                                title="Batalkan pengajuan ini?"
                                                action={`/asrama/kelebihan-muatan/${row.id}/batalkan`}
                                                confirmLabel="Batalkan pengajuan"
                                                errorBag={`overflow-cancel-${row.id}`}
                                            />
                                        )}
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                )}

                {props.requests.last_page > 1 && (
                    <div className="flex items-center justify-between text-sm">
                        <span className="text-muted-foreground">
                            Halaman {props.requests.page} dari{' '}
                            {props.requests.last_page}
                        </span>
                        <div className="flex gap-2">
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={props.requests.page <= 1}
                                onClick={() =>
                                    go({ halaman: props.requests.page - 1 })
                                }
                            >
                                Sebelumnya
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                disabled={
                                    props.requests.page >=
                                    props.requests.last_page
                                }
                                onClick={() =>
                                    go({ halaman: props.requests.page + 1 })
                                }
                            >
                                Berikutnya
                            </Button>
                        </div>
                    </div>
                )}
            </div>

            {props.canRequest && (
                <RequestDialog
                    open={adding}
                    onOpenChange={setAdding}
                    rooms={props.rooms}
                    options={props.options}
                />
            )}
        </>
    );
}

function RequestDialog({
    open,
    onOpenChange,
    rooms,
    options,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    rooms: RoomOption[];
    options: Props['options'];
}) {
    const [kind, setKind] = useState<'TEMPATKAN' | 'PINDAH'>('TEMPATKAN');
    const [roomId, setRoomId] = useState('');
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<Candidate[]>([]);
    const [picked, setPicked] = useState<Candidate | null>(null);
    const room = rooms.find((option) => option.id === roomId);
    const minLength = kind === 'PINDAH' ? 2 : 3;

    useEffect(() => {
        if (roomId === '' || query.trim().length < minLength) {
            setResults([]);

            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            const params = new URLSearchParams({
                kamar: roomId,
                jenis: kind,
                q: query.trim(),
            });
            fetch(`/asrama/kelebihan-muatan/calon?${params.toString()}`, {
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
    }, [roomId, kind, query, minLength]);

    const reset = () => {
        setPicked(null);
        setQuery('');
        setResults([]);
    };

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title="Ajukan kelebihan muatan darurat"
            description="Dilaksanakan setelah disetujui Kepala Asrama. Santri tidak mendapat bed/loker sampai ada slot kosong."
        >
            <Form
                action="/asrama/kelebihan-muatan"
                method="post"
                errorBag="overflow-new"
                resetOnSuccess
                onSuccess={() => {
                    reset();
                    setRoomId('');
                    onOpenChange(false);
                }}
                className="space-y-4"
            >
                {({ processing, errors }) => (
                    <>
                        <input type="hidden" name="kind" value={kind} />
                        <input
                            type="hidden"
                            name="membership_id"
                            value={picked?.membership_id ?? ''}
                        />
                        <input
                            type="hidden"
                            name="placement_id"
                            value={picked?.placement_id ?? ''}
                        />

                        <fieldset className="grid grid-cols-2 gap-2">
                            <legend className="mb-1 text-sm font-medium">
                                Jenis
                            </legend>
                            {(
                                [
                                    ['TEMPATKAN', 'Tempatkan santri'],
                                    ['PINDAH', 'Pindahkan santri'],
                                ] as const
                            ).map(([value, label]) => (
                                <label
                                    key={value}
                                    className="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border px-3 text-sm has-[:checked]:border-primary"
                                >
                                    <input
                                        type="radio"
                                        name="kind_choice"
                                        className="size-4 accent-primary"
                                        checked={kind === value}
                                        onChange={() => {
                                            setKind(value);
                                            reset();
                                        }}
                                    />
                                    {label}
                                </label>
                            ))}
                        </fieldset>

                        <div className="grid gap-2">
                            <Label htmlFor="overflow-room">Kamar tujuan</Label>
                            <select
                                id="overflow-room"
                                name="room_id"
                                className={selectClass}
                                value={roomId}
                                onChange={(event) => {
                                    setRoomId(event.target.value);
                                    reset();
                                }}
                            >
                                <option value="">Pilih kamar</option>
                                {rooms.map((option) => (
                                    <option
                                        key={option.id}
                                        value={option.id}
                                        disabled={
                                            option.overflow >=
                                            options.maxPerRoom
                                        }
                                    >
                                        {option.label} — {option.taken}/
                                        {option.effective}
                                        {option.overflow > 0 &&
                                            ` · kelebihan ${option.overflow}/${options.maxPerRoom}`}
                                    </option>
                                ))}
                            </select>
                            {room && room.taken < room.effective && (
                                <p className="text-xs text-amber-700 dark:text-amber-400">
                                    Kamar ini masih punya slot. Pakai Tempatkan
                                    atau Mutasi biasa bila memungkinkan.
                                </p>
                            )}
                            <InputError message={errors.room_id} />
                        </div>

                        {roomId !== '' &&
                            (picked ? (
                                <div className="flex items-center justify-between gap-2 rounded-lg border p-3 text-sm">
                                    <span>
                                        <span className="font-medium">
                                            {picked.name}
                                        </span>
                                        <span className="block text-xs text-muted-foreground">
                                            {picked.detail}
                                        </span>
                                    </span>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        onClick={() => setPicked(null)}
                                    >
                                        Ganti
                                    </Button>
                                </div>
                            ) : (
                                <div className="grid gap-2">
                                    <Label htmlFor="overflow-search">
                                        Santri
                                    </Label>
                                    <Input
                                        id="overflow-search"
                                        value={query}
                                        onChange={(event) =>
                                            setQuery(event.target.value)
                                        }
                                        placeholder={`Ketik minimal ${minLength} huruf nama`}
                                        autoComplete="off"
                                    />
                                    {results.length > 0 && (
                                        <ul className="max-h-56 divide-y overflow-y-auto rounded-lg border">
                                            {results.map((candidate) => (
                                                <li
                                                    key={
                                                        candidate.placement_id ??
                                                        candidate.membership_id
                                                    }
                                                >
                                                    <button
                                                        type="button"
                                                        disabled={
                                                            candidate.blocked !==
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
                                                            {candidate.blocked ??
                                                                candidate.detail}
                                                        </span>
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    {query.trim().length >= minLength &&
                                        results.length === 0 && (
                                            <p className="text-xs text-muted-foreground">
                                                Belum ada santri yang cocok.
                                            </p>
                                        )}
                                    <InputError
                                        message={errors.membership_id}
                                    />
                                </div>
                            ))}

                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="overflow-category">
                                    Kategori
                                </Label>
                                <select
                                    id="overflow-category"
                                    name="category"
                                    className={selectClass}
                                    defaultValue=""
                                    required
                                >
                                    <option value="" disabled>
                                        Pilih kategori
                                    </option>
                                    {options.categories.map((category) => (
                                        <option
                                            key={category.value}
                                            value={category.value}
                                        >
                                            {category.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.category} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="overflow-until">
                                    Tanggal batas
                                </Label>
                                <Input
                                    id="overflow-until"
                                    name="until"
                                    type="date"
                                    min={options.today}
                                    max={addDays(
                                        options.today,
                                        options.maxDays,
                                    )}
                                    defaultValue={addDays(options.today, 7)}
                                    required
                                />
                                <InputError message={errors.until} />
                            </div>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="overflow-reason">Alasan</Label>
                            <textarea
                                id="overflow-reason"
                                name="reason"
                                rows={3}
                                minLength={10}
                                maxLength={500}
                                className={textareaClass}
                                placeholder="Kenapa harus melebihi kapasitas, dan rencana penyelesaiannya"
                                required
                            />
                            <InputError message={errors.reason} />
                        </div>

                        <InputError message={errors.form} />
                        <Button type="submit" disabled={processing || !picked}>
                            {processing ? 'Mengirim…' : 'Kirim pengajuan'}
                        </Button>
                    </>
                )}
            </Form>
        </FormDialog>
    );
}
