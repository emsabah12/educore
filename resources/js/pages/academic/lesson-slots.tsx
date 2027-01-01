import { Form, Head, router } from '@inertiajs/react';
import { ListChecks, Pencil, Plus, Star, Trash2, X } from 'lucide-react';
import { useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Slot = { no: number; start: string; end: string };

type SlotSet = {
    id: string;
    name: string;
    is_regular: boolean;
    /** Hari (1 Senin … 7 Ahad) → jam pelajaran; hari tanpa slot tidak ada. */
    days: Record<number, Slot[]>;
};

type Match = {
    signature: string;
    filled: number;
    off_slot: number;
    off_classes: string[];
    minutes_per_jp: number;
    sections: {
        name: string;
        filled: number;
        off_slot: number;
        teachers: { name: string; before: number; after: number }[];
    }[];
};

type Props = {
    organizations: { value: string; label: string }[];
    selected: string | null;
    sets: SlotSet[];
    usesSlots: boolean;
    /** Cocokkan jadwal lama (AC-14b-2); null = metode jam bebas. */
    match: Match | null;
    limits: { name: number; slots: number };
};

const BASE_URL = '/akademik/jam-pelajaran';
const DAYS = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Ahad'];

const clock = (time: string) => time.replace(':', '.');
const minutes = (time: string) =>
    Number(time.slice(0, 2)) * 60 + Number(time.slice(3, 5));
const toTime = (value: number) =>
    `${String(Math.floor(value / 60)).padStart(2, '0')}:${String(value % 60).padStart(2, '0')}`;

/**
 * Jam pelajaran lembaga (PRD-002 §27.3, AC-14a): paket jam (mis. Reguler, Ramadan) berisi slot bernomor per
 * hari. Istirahat tidak diisi: terbaca sebagai jeda antara dua jam pelajaran.
 */
export default function LessonSlots({
    organizations,
    selected,
    sets,
    usesSlots,
    match,
    limits,
}: Props) {
    const [adding, setAdding] = useState(false);
    const [renaming, setRenaming] = useState<SlotSet | null>(null);
    const [editing, setEditing] = useState<{
        set: SlotSet;
        day: number;
    } | null>(null);

    return (
        <>
            <Head title="Jam pelajaran" />

            <div className="flex w-full flex-1 flex-col gap-4 p-4 md:p-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <Heading
                        title="Jam pelajaran"
                        description="Susunan jam ke-1, ke-2, dan seterusnya untuk tiap hari. Istirahat tidak perlu diisi, cukup beri jeda."
                    />
                    {selected && (
                        <div className="flex flex-col gap-2 sm:w-64">
                            <Label htmlFor="slot-org">Lembaga</Label>
                            <select
                                id="slot-org"
                                className={selectClass}
                                value={selected}
                                onChange={(event) =>
                                    router.get(BASE_URL, {
                                        lembaga: event.target.value,
                                    })
                                }
                            >
                                {organizations.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}
                </div>

                {selected === null ? (
                    <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                        Belum ada lembaga yang jadwalnya bisa Anda kelola dari
                        lembaga kerja ini.
                    </p>
                ) : (
                    <>
                        {!usesSlots && (
                            <p className="rounded-xl border border-amber-500/40 bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
                                Lembaga ini masih memakai metode jadwal{' '}
                                <strong>jam bebas</strong>. Jam pelajaran boleh
                                disiapkan sekarang, tetapi baru dipakai setelah
                                Admin Yayasan memilih metode Slot di Pengaturan
                                akademik.
                            </p>
                        )}

                        {match && sets.length > 0 && (
                            <MatchSection
                                key={selected}
                                match={match}
                                organizationId={selected}
                            />
                        )}

                        {sets.length === 0 && (
                            <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                                Belum ada paket jam. Buat paket pertama, mis.
                                Reguler, lalu isi jamnya per hari.
                            </p>
                        )}

                        {sets.map((set) => (
                            <section
                                key={set.id}
                                className="space-y-3 rounded-xl border p-4"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <h2 className="flex items-center gap-2 font-medium">
                                        {set.name}
                                        {set.is_regular && (
                                            <Badge variant="secondary">
                                                <Star />
                                                Reguler
                                            </Badge>
                                        )}
                                    </h2>
                                    <div className="flex gap-1">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() => setRenaming(set)}
                                        >
                                            <Pencil />
                                            Ubah
                                        </Button>
                                        <ConfirmAction
                                            trigger={
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <Trash2 />
                                                    Hapus
                                                </Button>
                                            }
                                            title={`Hapus paket ${set.name}?`}
                                            description="Jam pelajaran di paket ini dihapus. Jadwal yang sudah tersimpan tidak berubah."
                                            action={`${BASE_URL}/${set.id}`}
                                            method="delete"
                                            confirmLabel="Hapus"
                                            errorBag="deleteSet"
                                        />
                                    </div>
                                </div>

                                <div className="grid gap-3 sm:grid-cols-[repeat(auto-fit,minmax(11rem,1fr))]">
                                    {DAYS.map((label, index) => (
                                        <DayCard
                                            key={label}
                                            label={label}
                                            slots={set.days[index + 1] ?? []}
                                            onEdit={() =>
                                                setEditing({
                                                    set,
                                                    day: index + 1,
                                                })
                                            }
                                        />
                                    ))}
                                </div>
                            </section>
                        ))}

                        <Button
                            type="button"
                            variant={sets.length === 0 ? 'default' : 'outline'}
                            className="self-start"
                            onClick={() => setAdding(true)}
                        >
                            <Plus />
                            Buat paket jam
                        </Button>
                    </>
                )}
            </div>

            <FormDialog
                open={adding}
                onOpenChange={setAdding}
                title="Buat paket jam"
                description={
                    sets.length === 0
                        ? 'Paket pertama menjadi paket reguler.'
                        : 'Mis. Ramadan, untuk periode jadwal khusus.'
                }
            >
                <Form
                    action={BASE_URL}
                    method="post"
                    errorBag="addSet"
                    options={{ preserveScroll: true }}
                    onSuccess={() => setAdding(false)}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <input
                                type="hidden"
                                name="organization_id"
                                value={selected ?? ''}
                            />
                            <NameField
                                max={limits.name}
                                error={errors.name}
                                placeholder={
                                    sets.length === 0
                                        ? 'mis. Reguler'
                                        : 'mis. Ramadan'
                                }
                            />
                            {sets.length > 0 && (
                                <div className="grid gap-1.5">
                                    <Label htmlFor="set-copy">
                                        Salin jam dari
                                    </Label>
                                    <select
                                        id="set-copy"
                                        name="copy_from"
                                        className={selectClass}
                                        defaultValue={sets[0].id}
                                    >
                                        <option value="">
                                            Mulai dari kosong
                                        </option>
                                        {sets.map((set) => (
                                            <option key={set.id} value={set.id}>
                                                {set.name}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.copy_from} />
                                </div>
                            )}
                            <InputError message={errors.form} />
                            <Button type="submit" disabled={processing}>
                                {processing ? 'Menyimpan…' : 'Buat paket'}
                            </Button>
                        </>
                    )}
                </Form>
            </FormDialog>

            <FormDialog
                open={renaming !== null}
                onOpenChange={(open) => !open && setRenaming(null)}
                title="Ubah paket jam"
            >
                {renaming && (
                    <Form
                        action={`${BASE_URL}/${renaming.id}`}
                        method="patch"
                        errorBag="editSet"
                        options={{ preserveScroll: true }}
                        onSuccess={() => setRenaming(null)}
                        className="space-y-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <NameField
                                    max={limits.name}
                                    error={errors.name}
                                    defaultValue={renaming.name}
                                />
                                {!renaming.is_regular && (
                                    <label className="flex cursor-pointer items-start gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            name="is_regular"
                                            value="1"
                                            className="mt-0.5 size-4 accent-primary"
                                        />
                                        Jadikan paket reguler (menggantikan
                                        paket reguler sekarang)
                                    </label>
                                )}
                                <InputError message={errors.form} />
                                <Button type="submit" disabled={processing}>
                                    Simpan
                                </Button>
                            </>
                        )}
                    </Form>
                )}
            </FormDialog>

            <FormDialog
                open={editing !== null}
                onOpenChange={(open) => !open && setEditing(null)}
                title={
                    editing
                        ? `${editing.set.name} — ${DAYS[editing.day - 1]}`
                        : ''
                }
                description="Nomor jam mengikuti urutan waktunya. Beri jeda untuk istirahat."
                wide
            >
                {editing && (
                    <DayForm
                        key={`${editing.set.id}-${editing.day}`}
                        set={editing.set}
                        day={editing.day}
                        max={limits.slots}
                        onDone={() => setEditing(null)}
                    />
                )}
            </FormDialog>
        </>
    );
}

/**
 * Cocokkan jadwal lama (AC-14b-2): jadwal yang jamnya tepat satu blok slot diisi jumlah JP-nya. Karena bisa
 * mengubah honor, JP per guru sebelum/sesudah ditampilkan dulu.
 */
function MatchSection({
    match,
    organizationId,
}: {
    match: Match;
    organizationId: string;
}) {
    const [open, setOpen] = useState(false);

    if (match.filled === 0 && match.off_slot === 0) {
        return null;
    }

    return (
        <section className="flex flex-col gap-3 rounded-xl border p-4 sm:flex-row sm:items-center sm:justify-between">
            <div className="space-y-1 text-sm">
                <h2 className="text-base font-medium">Jadwal yang sudah ada</h2>
                {match.filled > 0 && (
                    <p>
                        {match.filled} jadwal cocok dengan jam pelajaran, tetapi
                        jumlah JP-nya belum diisi atau berbeda.
                    </p>
                )}
                {match.off_slot > 0 && (
                    <p className="text-muted-foreground">
                        {match.off_slot} jadwal di luar slot:{' '}
                        {match.off_classes.join(', ')}. Ubah jamnya di detail
                        kelas.
                    </p>
                )}
            </div>
            {match.filled > 0 && (
                <Button
                    type="button"
                    className="shrink-0"
                    onClick={() => setOpen(true)}
                >
                    <ListChecks />
                    Cocokkan jadwal
                </Button>
            )}
            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title="Cocokkan jadwal lama"
                description="Hari dan jam tidak berubah. Yang diisi hanya jumlah JP: 1 jam pelajaran = 1 JP."
                wide
            >
                <Form
                    action={`${BASE_URL}/cocokkan`}
                    method="post"
                    errorBag="matchSlots"
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <input
                                type="hidden"
                                name="organization_id"
                                value={organizationId}
                            />
                            <input
                                type="hidden"
                                name="signature"
                                value={match.signature}
                            />
                            <p className="text-sm text-muted-foreground">
                                Honor mengajar memakai JP ini. Sebelumnya JP
                                dihitung dari durasi, {match.minutes_per_jp}{' '}
                                menit per JP. Presensi mengajar yang sudah
                                tercatat tidak berubah.
                            </p>
                            {match.sections
                                .filter((section) => section.filled > 0)
                                .map((section) => (
                                    <div
                                        key={section.name}
                                        className="space-y-2"
                                    >
                                        <h3 className="text-sm font-medium">
                                            {section.name}: {section.filled}{' '}
                                            jadwal diisi
                                        </h3>
                                        {section.teachers.length > 0 && (
                                            <TeacherTable
                                                rows={section.teachers}
                                            />
                                        )}
                                    </div>
                                ))}
                            <InputError message={errors.form} />
                            <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setOpen(false)}
                                >
                                    Batal
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    {processing
                                        ? 'Menyimpan…'
                                        : `Isi JP ${match.filled} jadwal`}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </FormDialog>
        </section>
    );
}

function TeacherTable({ rows }: { rows: Match['sections'][0]['teachers'] }) {
    return (
        <div className="max-h-72 overflow-y-auto rounded-md border">
            <table className="w-full text-sm">
                <thead className="bg-muted/40 text-left text-xs">
                    <tr>
                        <th className="px-3 py-2 font-medium">Guru</th>
                        <th className="px-3 py-2 text-right font-medium">
                            JP/minggu sekarang
                        </th>
                        <th className="px-3 py-2 text-right font-medium">
                            Sesudah
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {rows.map((row, index) => (
                        <tr key={`${row.name}-${index}`}>
                            <td className="px-3 py-2">{row.name}</td>
                            <td className="px-3 py-2 text-right tabular-nums">
                                {row.before}
                            </td>
                            <td
                                className={
                                    row.before === row.after
                                        ? 'px-3 py-2 text-right tabular-nums'
                                        : 'px-3 py-2 text-right font-semibold tabular-nums'
                                }
                            >
                                {row.after}
                                {row.before !== row.after &&
                                    ` (${row.after > row.before ? '+' : '−'}${Math.abs(row.after - row.before)})`}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

function NameField({
    max,
    error,
    ...input
}: {
    max: number;
    error?: string;
    defaultValue?: string;
    placeholder?: string;
}) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor="set-name">Nama paket</Label>
            <Input
                id="set-name"
                name="name"
                required
                maxLength={max}
                {...input}
            />
            <InputError message={error} />
        </div>
    );
}

function DayCard({
    label,
    slots,
    onEdit,
}: {
    label: string;
    slots: Slot[];
    onEdit: () => void;
}) {
    return (
        <div className="rounded-lg border">
            <div className="flex items-center justify-between border-b bg-muted/40 py-1 pr-1 pl-3">
                <h3 className="text-sm font-medium">{label}</h3>
                <Button
                    type="button"
                    size="icon"
                    variant="ghost"
                    aria-label={`Atur jam ${label}`}
                    onClick={onEdit}
                >
                    <Pencil />
                </Button>
            </div>
            {slots.length === 0 ? (
                <p className="px-3 py-2 text-sm text-muted-foreground">
                    Belum diisi
                </p>
            ) : (
                <ol className="px-3 py-2 text-sm">
                    {slots.map((slot, index) => {
                        const gap =
                            index === 0
                                ? 0
                                : minutes(slot.start) -
                                  minutes(slots[index - 1].end);

                        return (
                            <li key={slot.no}>
                                {gap > 0 && (
                                    <p className="py-1 text-xs text-muted-foreground">
                                        Jeda {gap} menit
                                    </p>
                                )}
                                <p className="flex gap-3 tabular-nums">
                                    <span className="w-5 text-right font-medium">
                                        {slot.no}
                                    </span>
                                    {clock(slot.start)}–{clock(slot.end)}
                                </p>
                            </li>
                        );
                    })}
                </ol>
            )}
        </div>
    );
}

type Row = { key: number; start: string; end: string };

/** Semua jam satu hari; bisa disimpan juga ke hari lain yang dicentang. */
function DayForm({
    set,
    day,
    max,
    onDone,
}: {
    set: SlotSet;
    day: number;
    max: number;
    onDone: () => void;
}) {
    const [rows, setRows] = useState<Row[]>(() =>
        (set.days[day] ?? []).map((slot) => ({
            key: slot.no,
            start: slot.start,
            end: slot.end,
        })),
    );

    const change = (key: number, field: 'start' | 'end', value: string) =>
        setRows((current) =>
            current.map((row) =>
                row.key === key ? { ...row, [field]: value } : row,
            ),
        );

    // Baris baru melanjutkan jam terakhir dengan lama yang sama, supaya tinggal digeser bila ada istirahat.
    const add = () =>
        setRows((current) => {
            const last = current.at(-1);
            const key = Math.max(0, ...current.map((row) => row.key)) + 1;

            if (!last?.start || !last.end) {
                return [...current, { key, start: '', end: '' }];
            }

            const end =
                minutes(last.end) + minutes(last.end) - minutes(last.start);

            return [
                ...current,
                {
                    key,
                    start: last.end,
                    end:
                        end < 24 * 60 && end > minutes(last.end)
                            ? toTime(end)
                            : '',
                },
            ];
        });

    return (
        <Form
            action={`${BASE_URL}/${set.id}/slot`}
            method="put"
            errorBag="slots"
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="space-y-4"
        >
            {({ processing, errors }) => (
                <>
                    <input type="hidden" name="days[]" value={day} />
                    {rows.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Belum ada jam pelajaran. Hari yang disimpan kosong
                            berarti tidak ada pelajaran.
                        </p>
                    ) : (
                        <ol className="space-y-2">
                            {rows.map((row, index) => (
                                <li
                                    key={row.key}
                                    className="flex items-center gap-2"
                                >
                                    <span className="w-6 shrink-0 text-right text-sm font-medium tabular-nums">
                                        {index + 1}
                                    </span>
                                    <Input
                                        type="time"
                                        name={`slots[${index}][start]`}
                                        aria-label={`Jam ke-${index + 1} mulai`}
                                        value={row.start}
                                        onChange={(event) =>
                                            change(
                                                row.key,
                                                'start',
                                                event.target.value,
                                            )
                                        }
                                        required
                                    />
                                    <span aria-hidden>–</span>
                                    <Input
                                        type="time"
                                        name={`slots[${index}][end]`}
                                        aria-label={`Jam ke-${index + 1} selesai`}
                                        value={row.end}
                                        onChange={(event) =>
                                            change(
                                                row.key,
                                                'end',
                                                event.target.value,
                                            )
                                        }
                                        required
                                    />
                                    <Button
                                        type="button"
                                        size="icon"
                                        variant="ghost"
                                        aria-label={`Hapus jam ke-${index + 1}`}
                                        onClick={() =>
                                            setRows((current) =>
                                                current.filter(
                                                    (item) =>
                                                        item.key !== row.key,
                                                ),
                                            )
                                        }
                                    >
                                        <X />
                                    </Button>
                                </li>
                            ))}
                        </ol>
                    )}
                    {rows.length < max && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={add}
                        >
                            <Plus />
                            Tambah jam
                        </Button>
                    )}

                    <fieldset className="space-y-2">
                        <legend className="text-sm font-medium">
                            Simpan juga untuk hari lain
                        </legend>
                        <div className="flex flex-wrap gap-2">
                            {DAYS.map((label, index) =>
                                index + 1 === day ? null : (
                                    <label
                                        key={label}
                                        className="flex min-h-9 cursor-pointer items-center gap-2 rounded-md border px-3 text-sm has-[:checked]:border-primary has-[:checked]:bg-accent"
                                    >
                                        <input
                                            type="checkbox"
                                            name="days[]"
                                            value={index + 1}
                                            className="size-4 accent-primary"
                                        />
                                        {label}
                                    </label>
                                ),
                            )}
                        </div>
                        <p className="text-xs text-muted-foreground">
                            Jam di hari yang dicentang diganti seluruhnya.
                        </p>
                    </fieldset>

                    <InputError
                        message={errors.slots ?? errors.days ?? errors.form}
                    />
                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onDone}
                        >
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Menyimpan…' : 'Simpan jam'}
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
