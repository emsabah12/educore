import { Form, Head, Link } from '@inertiajs/react';
import { ArrowLeft, Check, Copy, Pencil, Trash2, Undo2 } from 'lucide-react';
import { useState } from 'react';
import {
    ErrorBox,
    PeriodBadge,
    SchedulePeriodForm,
    type PeriodState,
} from '@/components/academic/schedule-period-form';
import { ConfirmAction } from '@/components/confirm-action';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dateRange } from '@/lib/date-range';

type Time = {
    key: string;
    start: string;
    end: string;
    count: number;
    new_start: string | null;
    new_end: string | null;
    skipped: boolean;
};

type Entry = {
    id: string;
    day: number;
    start: string;
    end: string;
    source: string | null;
    subject: string;
    teacher: string | null;
    grouped: boolean;
};

type Props = {
    period: {
        id: string;
        name: string;
        organization: string;
        start: string;
        end: string;
        status: 'DRAF' | 'AKTIF';
        state: PeriodState;
        state_label: string;
    };
    times: Time[];
    classes: { id: string; name: string; entries: Entry[] }[];
    /** Salin menurut nomor jam (metode slot, AC-14b-2); null = jam bebas atau sudah aktif. */
    slotCopy: {
        ready: number;
        problems: {
            class: string;
            subject: string;
            day: number;
            time: string;
            reason: string;
        }[];
    } | null;
    /** Paket jam periode (metode slot, AC-14b); null = lembaga memakai jam bebas. */
    slotSets: {
        selected: string | null;
        options: { value: string; label: string }[];
    } | null;
    warnings: string[];
    lessonAttendance: boolean;
    nameMax: number;
    today: string;
};

const DAYS = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Ahad'];

const clock = (time: string) => time.replaceAll(':', '.').replace('-', '–');

/**
 * Detail periode jadwal khusus (PRD-002 §27.2, AC-14c-1b & 2): isi jadwal per kelas, salin dari jadwal reguler
 * dengan jam baru, peringatan bentrok, dan aktifkan.
 */
export default function SchedulePeriodShow(props: Props) {
    const { period, times, classes, warnings } = props;
    const url = `/akademik/jadwal-khusus/${period.id}`;
    const draft = period.status === 'DRAF';
    const [editing, setEditing] = useState(false);
    const [copying, setCopying] = useState(false);
    const total = classes.reduce((sum, item) => sum + item.entries.length, 0);
    const empty = classes.filter((item) => item.entries.length === 0);

    return (
        <>
            <Head title={`${period.name} — Jadwal khusus`} />

            <div className="flex w-full flex-1 flex-col gap-4 p-4 md:p-6">
                <Button
                    variant="ghost"
                    size="sm"
                    asChild
                    className="self-start"
                >
                    <Link href="/akademik/jadwal-khusus">
                        <ArrowLeft />
                        Jadwal khusus
                    </Link>
                </Button>

                <div className="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <Heading
                            title={period.name}
                            description={`${period.organization} · ${dateRange(period.start, period.end)}`}
                        />
                        <div className="-mt-3">
                            <PeriodBadge
                                state={period.state}
                                label={period.state_label}
                            />
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {period.state !== 'selesai' && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setEditing(true)}
                            >
                                <Pencil />
                                Ubah
                            </Button>
                        )}
                        {draft && (
                            <>
                                <ConfirmAction
                                    trigger={
                                        <Button type="button" variant="outline">
                                            <Trash2 />
                                            Hapus
                                        </Button>
                                    }
                                    title={`Hapus periode ${period.name}?`}
                                    description="Draf dan seluruh isinya dihapus. Jadwal reguler tidak terpengaruh."
                                    action={url}
                                    method="delete"
                                    confirmLabel="Hapus"
                                    errorBag="delete"
                                />
                                <Button
                                    type="button"
                                    variant={
                                        total === 0 ? 'default' : 'outline'
                                    }
                                    onClick={() => setCopying(true)}
                                    disabled={times.length === 0}
                                >
                                    <Copy />
                                    {total === 0
                                        ? 'Salin jadwal reguler'
                                        : 'Salin ulang'}
                                </Button>
                                {total > 0 && (
                                    <ActivateButton id={period.id} {...props} />
                                )}
                            </>
                        )}
                        {period.state === 'akan' && (
                            <ConfirmAction
                                trigger={
                                    <Button type="button" variant="outline">
                                        <Undo2 />
                                        Kembalikan ke draf
                                    </Button>
                                }
                                title="Kembalikan ke draf?"
                                description="Periode ini tidak akan berlaku sampai diaktifkan lagi. Isinya tetap tersimpan."
                                action={`${url}/draf`}
                                confirmLabel="Kembalikan"
                                destructive={false}
                                errorBag="draft"
                            />
                        )}
                    </div>
                </div>

                {props.slotSets && period.state !== 'selesai' && (
                    <SlotSetForm
                        key={props.slotSets.selected ?? ''}
                        url={`${url}/paket-jam`}
                        sets={props.slotSets}
                    />
                )}

                {warnings.length > 0 && (
                    <section className="space-y-2 rounded-xl border border-amber-500/40 bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
                        <h2 className="font-medium">
                            {warnings.length} jadwal guru bentrok
                        </h2>
                        <ul className="list-inside list-disc space-y-1">
                            {warnings.slice(0, 20).map((warning) => (
                                <li key={warning}>{warning}</li>
                            ))}
                        </ul>
                        {warnings.length > 20 && (
                            <p>Dan {warnings.length - 20} lainnya.</p>
                        )}
                        <p>
                            Ubah lewat Atur jadwal di kelasnya, atau Salin ulang
                            dengan jam lain. Bila bentrok dengan lembaga lain
                            yang juga akan memakai jadwal khusus, aktifkan
                            keduanya bersamaan dari daftar Jadwal khusus.
                        </p>
                    </section>
                )}

                {total === 0 && (
                    <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                        {classes.length === 0
                            ? 'Lembaga ini belum punya kelas aktif di tahun ajaran ini.'
                            : times.length === 0
                              ? 'Periode ini belum berisi jadwal. Isi per kelas di bawah ini.'
                              : 'Periode ini belum berisi jadwal. Salin jadwal reguler lalu isi jam barunya, atau isi sendiri per kelas di bawah ini.'}
                    </p>
                )}

                {total > 0 && empty.length > 0 && (
                    <p className="text-sm text-muted-foreground">
                        Tanpa pelajaran selama periode ini:{' '}
                        {empty.map((item) => item.name).join(', ')}.
                    </p>
                )}

                <div className="grid items-start gap-4 lg:grid-cols-2 2xl:grid-cols-3">
                    {classes.map((item) => (
                        <ClassCard
                            key={item.id}
                            name={item.name}
                            entries={item.entries}
                            attendance={props.lessonAttendance}
                            editUrl={
                                period.state === 'selesai'
                                    ? null
                                    : `${url}/kelas/${item.id}`
                            }
                        />
                    ))}
                </div>
            </div>

            <FormDialog
                open={editing}
                onOpenChange={setEditing}
                title="Ubah periode"
                description={
                    draft
                        ? undefined
                        : 'Periode sudah aktif: hanya nama dan tanggal selesai yang bisa diubah.'
                }
            >
                <SchedulePeriodForm
                    action={url}
                    method="patch"
                    initial={period}
                    lockStart={!draft}
                    nameMax={props.nameMax}
                    today={props.today}
                    onDone={() => setEditing(false)}
                />
            </FormDialog>

            <FormDialog
                open={copying}
                onOpenChange={setCopying}
                title={
                    props.slotCopy
                        ? 'Salin jadwal reguler menurut nomor jam'
                        : 'Salin jadwal reguler dengan jam baru'
                }
                description={
                    props.slotCopy
                        ? 'Jam ke-1 reguler menjadi jam ke-1 di paket jam periode ini, pada hari yang sama. Jumlah JP tidak berubah.'
                        : 'Satu baris berlaku untuk semua kelas dan hari yang memakai jam itu. Centang Lewati bila pelajarannya ditiadakan.'
                }
                wide
            >
                {props.slotCopy ? (
                    <SlotCopyForm
                        url={`${url}/salin-slot`}
                        plan={props.slotCopy}
                        replacing={total > 0}
                        onDone={() => setCopying(false)}
                    />
                ) : (
                    <CopyForm
                        url={`${url}/salin`}
                        times={times}
                        replacing={total > 0}
                        onDone={() => setCopying(false)}
                    />
                )}
            </FormDialog>
        </>
    );
}

/** Paket jam pelajaran yang dipakai form jadwal periode ini, mis. paket Ramadan. */
function SlotSetForm({
    url,
    sets,
}: {
    url: string;
    sets: NonNullable<Props['slotSets']>;
}) {
    return (
        <Form
            action={url}
            method="put"
            errorBag="slotSet"
            options={{ preserveScroll: true }}
            className="space-y-2 rounded-xl border p-4"
        >
            {({ processing, errors }) => (
                <>
                    <Label htmlFor="period-slot-set">
                        Paket jam pelajaran periode ini
                    </Label>
                    <div className="flex flex-col gap-2 sm:flex-row">
                        <select
                            id="period-slot-set"
                            name="slot_set_id"
                            className={`${selectClass} sm:max-w-xs`}
                            defaultValue={sets.selected ?? ''}
                        >
                            <option value="">Sama dengan paket reguler</option>
                            {sets.options.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                        <Button
                            type="submit"
                            variant="outline"
                            disabled={processing}
                        >
                            {processing ? 'Menyimpan…' : 'Simpan paket'}
                        </Button>
                    </div>
                    <InputError message={errors.slot_set_id ?? errors.form} />
                    <p className="text-sm text-muted-foreground">
                        Pilih sebelum mengisi atau menyalin jadwal. Jadwal yang
                        sudah ada tidak berubah. Paket baru dibuat di menu{' '}
                        <Link
                            href="/akademik/jam-pelajaran"
                            className="font-medium text-foreground underline underline-offset-4"
                        >
                            Jam pelajaran
                        </Link>
                        .
                    </p>
                </>
            )}
        </Form>
    );
}

function ActivateButton({ id, period, classes }: Props & { id: string }) {
    const [open, setOpen] = useState(false);
    const empty = classes.filter((item) => item.entries.length === 0);

    return (
        <>
            <Button type="button" onClick={() => setOpen(true)}>
                <Check />
                Aktifkan
            </Button>
            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title={`Aktifkan ${period.name}?`}
                description={`Mulai ${dateRange(period.start, period.end)}, presensi, jadwal guru, dan portal orang tua memakai jadwal khusus ini. Sesudahnya jadwal reguler berlaku lagi otomatis.`}
            >
                <Form
                    action="/akademik/jadwal-khusus/aktifkan"
                    method="post"
                    errorBag="activate"
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <input
                                type="hidden"
                                name="period_ids[]"
                                value={id}
                            />
                            {empty.length > 0 && (
                                <p className="rounded-md border border-amber-500/40 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
                                    {empty.length} kelas tanpa pelajaran selama
                                    periode ini:{' '}
                                    {empty.map((item) => item.name).join(', ')}.
                                </p>
                            )}
                            <ErrorBox
                                message={errors.period_ids ?? errors.form}
                            />
                            <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setOpen(false)}
                                >
                                    Batal
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    {processing ? 'Memeriksa…' : 'Aktifkan'}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </FormDialog>
        </>
    );
}

function ClassCard({
    name,
    entries,
    attendance,
    editUrl,
}: {
    name: string;
    entries: Entry[];
    attendance: boolean;
    /** null = periode sudah selesai, hanya dibaca. */
    editUrl: string | null;
}) {
    const days = [...new Set(entries.map((entry) => entry.day))];

    return (
        <section className="space-y-3 rounded-xl border p-4">
            <div className="flex items-center justify-between gap-2">
                <h2 className="font-medium">{name}</h2>
                {editUrl && (
                    <Button asChild size="sm" variant="outline">
                        <Link href={editUrl} aria-label={`Atur jadwal ${name}`}>
                            <Pencil />
                            Atur jadwal
                        </Link>
                    </Button>
                )}
            </div>
            {entries.length === 0 && (
                <p className="text-sm text-muted-foreground">
                    Belum ada jadwal.
                </p>
            )}
            {days.map((day) => (
                <div key={day} className="space-y-1">
                    <h3 className="text-xs font-medium text-muted-foreground">
                        {DAYS[day - 1]}
                    </h3>
                    <ul className="divide-y text-sm">
                        {entries
                            .filter((entry) => entry.day === day)
                            .map((entry) => (
                                <li
                                    key={entry.id}
                                    className="flex items-start gap-3 py-1.5"
                                >
                                    <span className="w-24 shrink-0 font-mono text-xs leading-5">
                                        {clock(`${entry.start}-${entry.end}`)}
                                    </span>
                                    <span className="min-w-0 flex-1">
                                        {entry.subject}
                                        {entry.grouped && ' (gabungan)'}
                                        <span className="block text-xs text-muted-foreground">
                                            {entry.teacher ??
                                                'Belum ada pengampu'}
                                            {entry.source &&
                                                ` · reguler ${clock(entry.source)}`}
                                        </span>
                                    </span>
                                    {attendance && (
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <Link
                                                href={`/kelas/jadwal/${entry.id}/presensi`}
                                            >
                                                Presensi
                                            </Link>
                                        </Button>
                                    )}
                                </li>
                            ))}
                    </ul>
                </div>
            ))}
        </section>
    );
}

function SlotCopyForm({
    url,
    plan,
    replacing,
    onDone,
}: {
    url: string;
    plan: NonNullable<Props['slotCopy']>;
    replacing: boolean;
    onDone: () => void;
}) {
    return (
        <Form
            action={url}
            method="post"
            errorBag="copySlots"
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="space-y-4"
        >
            {({ processing, errors }) => (
                <>
                    {replacing && (
                        <p className="rounded-md border border-amber-500/40 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
                            Isi periode yang sekarang akan diganti seluruhnya,
                            termasuk jadwal yang Anda ubah per kelas.
                        </p>
                    )}
                    <p className="text-sm">{plan.ready} jadwal siap disalin.</p>
                    {plan.problems.length > 0 && (
                        <div className="space-y-2">
                            <h3 className="text-sm font-medium">
                                {plan.problems.length} jadwal tidak bisa disalin
                            </h3>
                            <ul className="max-h-60 divide-y overflow-y-auto rounded-md border text-sm">
                                {plan.problems.map((item) => (
                                    <li
                                        key={`${item.class}-${item.day}-${item.time}`}
                                        className="px-3 py-2"
                                    >
                                        {item.class}, {DAYS[item.day - 1]}{' '}
                                        {clock(item.time)} {item.subject}
                                        <span className="block text-xs text-muted-foreground">
                                            {item.reason}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                            <label className="flex cursor-pointer items-start gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    name="skip_problems"
                                    value="1"
                                    className="mt-0.5 size-4 accent-primary"
                                />
                                Lewati jadwal ini. Saya isi sendiri lewat Atur
                                jadwal bila masih diperlukan.
                            </label>
                        </div>
                    )}
                    <ErrorBox message={errors.skip_problems ?? errors.form} />
                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onDone}
                        >
                            Batal
                        </Button>
                        <Button
                            type="submit"
                            disabled={processing || plan.ready === 0}
                        >
                            {processing ? 'Menyalin…' : 'Salin jadwal'}
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}

function CopyForm({
    url,
    times,
    replacing,
    onDone,
}: {
    url: string;
    times: Time[];
    replacing: boolean;
    onDone: () => void;
}) {
    const [skipped, setSkipped] = useState<Record<string, boolean>>(() =>
        Object.fromEntries(times.map((time) => [time.key, time.skipped])),
    );

    return (
        <Form
            action={url}
            method="post"
            errorBag="copy"
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="space-y-4"
        >
            {({ processing, errors }) => (
                <>
                    {replacing && (
                        <p className="rounded-md border border-amber-500/40 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
                            Isi periode yang sekarang akan diganti seluruhnya,
                            termasuk jadwal yang Anda ubah per kelas.
                        </p>
                    )}
                    <ul className="divide-y rounded-md border">
                        {times.map((time, index) => {
                            const skip = skipped[time.key] ?? false;
                            const label = clock(`${time.start}-${time.end}`);

                            return (
                                <li
                                    key={time.key}
                                    className="grid gap-2 p-3 sm:grid-cols-[10rem_minmax(0,1fr)_auto] sm:items-center"
                                >
                                    <input
                                        type="hidden"
                                        name={`times[${index}][key]`}
                                        value={time.key}
                                    />
                                    <div>
                                        <span className="font-mono text-sm">
                                            {label}
                                        </span>
                                        <span className="block text-xs text-muted-foreground">
                                            {time.count} jadwal
                                        </span>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <Input
                                            type="time"
                                            name={`times[${index}][start]`}
                                            aria-label={`Jam mulai baru untuk ${label}`}
                                            defaultValue={time.new_start ?? ''}
                                            disabled={skip}
                                            required={!skip}
                                        />
                                        <span aria-hidden>–</span>
                                        <Input
                                            type="time"
                                            name={`times[${index}][end]`}
                                            aria-label={`Jam selesai baru untuk ${label}`}
                                            defaultValue={time.new_end ?? ''}
                                            disabled={skip}
                                            required={!skip}
                                        />
                                    </div>
                                    <label className="flex min-h-8 cursor-pointer items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            name={`times[${index}][skip]`}
                                            value="1"
                                            className="size-4 accent-primary"
                                            checked={skip}
                                            onChange={(event) =>
                                                setSkipped((current) => ({
                                                    ...current,
                                                    [time.key]:
                                                        event.target.checked,
                                                }))
                                            }
                                        />
                                        Lewati
                                    </label>
                                </li>
                            );
                        })}
                    </ul>
                    <ErrorBox message={errors.times ?? errors.form} />
                    <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onDone}
                        >
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Menyalin…' : 'Salin jadwal'}
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
