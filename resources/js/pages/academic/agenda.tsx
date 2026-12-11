import { Form, Head, router } from '@inertiajs/react';
import {
    CalendarPlus,
    ChevronLeft,
    ChevronRight,
    Pencil,
    Trash2,
} from 'lucide-react';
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
import { cn } from '@/lib/utils';

type Option = { value: string; label: string };

type Category =
    | 'UJIAN'
    | 'PRAKTIK'
    | 'KEGIATAN'
    | 'BATAS_WAKTU'
    | 'RAPOR'
    | 'LAINNYA';

type AgendaEvent = {
    id: string;
    title: string;
    category: Category;
    category_label: string;
    start: string;
    end: string;
    description: string | null;
    all_organizations: boolean;
    calendar: string;
    organizations: { id: string; name: string }[];
    show_to_guardians: boolean;
    can_edit: boolean;
};

type Props = {
    filters: { lembaga: string | null; bulan: string };
    today: string;
    options: {
        organizations: Option[];
        manageableOrganizations: Option[];
        calendars: Option[];
        categories: Option[];
    };
    events: AgendaEvent[];
    semester: {
        label: string;
        start: string;
        end: string;
        events: AgendaEvent[];
    } | null;
    holidays: { name: string; start: string; end: string }[];
    /** Libur mingguan (1 = Senin … 7 = Ahad), hanya bila satu kalender. */
    weeklyOff: number[];
    canManage: boolean;
    managesAll: boolean;
    limits: { title: number; description: number; days: number };
};

const BASE_URL = '/akademik/agenda';

/** Warna penanda per jenis agenda (BRAND-001: warna merek untuk rapor, warna lembut lainnya). */
const CATEGORY_CLASS: Record<Category, string> = {
    UJIAN: 'bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-100',
    PRAKTIK:
        'bg-emerald-100 text-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-100',
    KEGIATAN: 'bg-sky-100 text-sky-900 dark:bg-sky-950/60 dark:text-sky-100',
    BATAS_WAKTU:
        'bg-rose-100 text-rose-900 dark:bg-rose-950/60 dark:text-rose-100',
    RAPOR: 'bg-accent text-accent-foreground',
    LAINNYA: 'bg-muted text-foreground',
};

const CATEGORY_DOT: Record<Category, string> = {
    UJIAN: 'bg-amber-500',
    PRAKTIK: 'bg-emerald-500',
    KEGIATAN: 'bg-sky-500',
    BATAS_WAKTU: 'bg-rose-500',
    RAPOR: 'bg-primary',
    LAINNYA: 'bg-muted-foreground',
};

const WEEKDAYS = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Ahad'];

const monthFormat = new Intl.DateTimeFormat('id-ID', {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
});
const dayFormat = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
});

function parse(date: string): Date {
    return new Date(`${date}T00:00:00Z`);
}

function iso(date: Date): string {
    return date.toISOString().slice(0, 10);
}

function addDays(date: Date, days: number): Date {
    return new Date(date.getTime() + days * 86_400_000);
}

/** "8–11 Desember 2026" / "30 Nov – 2 Des 2026" / "18 Desember 2026". */
function rangeText(start: string, end: string): string {
    if (start === end) {
        return dayFormat.format(parse(start));
    }

    const a = parse(start);
    const b = parse(end);

    if (
        a.getUTCMonth() === b.getUTCMonth() &&
        a.getUTCFullYear() === b.getUTCFullYear()
    ) {
        return `${a.getUTCDate()}–${dayFormat.format(b)}`;
    }

    return `${dayFormat.format(a)} – ${dayFormat.format(b)}`;
}

/** Rentang bulan Hijriah (Umm al-Qura, dihitung browser) untuk bulan ini; kosong bila tidak didukung. */
function hijriRange(first: Date, last: Date): string {
    try {
        const format = new Intl.DateTimeFormat('id-ID-u-ca-islamic-umalqura', {
            month: 'long',
            year: 'numeric',
            timeZone: 'UTC',
        });
        const a = format.format(first);
        const b = format.format(last);

        return a === b ? a : `${a.replace(/\s\d+.*$/, '')} – ${b}`;
    } catch {
        return '';
    }
}

/**
 * Agenda akademik (PRD-002 §24, AC-11a): tampilan bulan + daftar agenda semester. Tambah/ubah/hapus
 * lewat pop-up bagi Admin Yayasan & Operator Akademik; semua aturan dicek server.
 */
export default function AgendaPage(props: Props) {
    const { filters, options, events, semester, canManage } = props;
    const [form, setForm] = useState<AgendaEvent | 'new' | null>(null);
    const [selected, setSelected] = useState<AgendaEvent | null>(null);

    const go = (query: { lembaga?: string | null; bulan?: string }) => {
        const lembaga =
            query.lembaga === undefined ? filters.lembaga : query.lembaga;
        router.get(
            BASE_URL,
            {
                ...(lembaga ? { lembaga } : {}),
                bulan: query.bulan ?? filters.bulan,
            },
            { preserveState: false, replace: true, preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Agenda akademik" />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                    <Heading
                        title="Agenda akademik"
                        description="Jadwal ujian, kegiatan, batas waktu, dan pembagian rapor per lembaga. Hari libur diatur di Pengaturan akademik."
                    />
                    <div className="flex flex-col gap-2 sm:flex-row sm:items-end">
                        <div className="grid gap-1.5">
                            <Label htmlFor="f-lembaga">Lembaga</Label>
                            <select
                                id="f-lembaga"
                                className={selectClass}
                                value={filters.lembaga ?? ''}
                                onChange={(event) =>
                                    go({ lembaga: event.target.value || null })
                                }
                            >
                                <option value="">
                                    Semua lembaga (
                                    {options.organizations.length})
                                </option>
                                {options.organizations.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        {canManage && (
                            <Button
                                type="button"
                                onClick={() => setForm('new')}
                            >
                                <CalendarPlus />
                                Tambah agenda
                            </Button>
                        )}
                    </div>
                </div>

                {options.organizations.length === 0 ? (
                    <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                        Belum ada lembaga yang bisa Anda lihat dari lembaga
                        kerja ini.
                    </p>
                ) : (
                    <div className="grid gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] xl:items-start">
                        <MonthView {...props} go={go} onSelect={setSelected} />

                        <div className="space-y-5">
                            {/* HP: agenda bulan ini sebagai daftar (pita di kalender disembunyikan). */}
                            <section className="space-y-3 rounded-xl border p-5 md:hidden">
                                <h2 className="text-lg font-semibold">
                                    Agenda bulan ini
                                </h2>
                                <EventList
                                    events={events}
                                    onSelect={setSelected}
                                    empty="Belum ada agenda di bulan ini."
                                />
                            </section>

                            <section className="space-y-3 rounded-xl border p-5">
                                <h2 className="text-lg font-semibold">
                                    Agenda {semester?.label ?? 'semester'}
                                </h2>
                                {semester === null ? (
                                    <p className="text-sm text-muted-foreground">
                                        Belum ada semester berjalan di kalender
                                        lembaga ini.
                                    </p>
                                ) : (
                                    <EventList
                                        events={semester.events}
                                        onSelect={setSelected}
                                        empty="Belum ada agenda di semester ini."
                                    />
                                )}
                            </section>
                        </div>
                    </div>
                )}
            </div>

            {selected && (
                <EventDialog
                    event={selected}
                    onClose={() => setSelected(null)}
                    onEdit={() => {
                        setForm(selected);
                        setSelected(null);
                    }}
                />
            )}

            {form !== null && (
                <AgendaForm
                    key={form === 'new' ? 'new' : form.id}
                    event={form === 'new' ? null : form}
                    onClose={() => setForm(null)}
                    {...props}
                />
            )}
        </>
    );
}

function MonthView({
    filters,
    today,
    events,
    holidays,
    weeklyOff,
    go,
    onSelect,
}: Props & {
    go: (query: { bulan?: string }) => void;
    onSelect: (event: AgendaEvent) => void;
}) {
    const first = parse(`${filters.bulan}-01`);
    const last = addDays(
        new Date(Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + 1, 1)),
        -1,
    );
    const lead = (first.getUTCDay() + 6) % 7; // Senin = 0
    const gridStart = addDays(first, -lead);
    const weeks = Math.ceil((lead + last.getUTCDate()) / 7);
    const days = Array.from({ length: weeks * 7 }, (_, index) =>
        addDays(gridStart, index),
    );
    const shift = (months: number) => {
        const target = new Date(
            Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + months, 1),
        );

        go({ bulan: iso(target).slice(0, 7) });
    };
    const hijri = hijriRange(first, last);

    return (
        <section className="min-w-0 overflow-hidden rounded-xl border">
            <div className="flex flex-wrap items-center justify-between gap-3 p-5">
                <div>
                    <h2 className="text-lg font-semibold capitalize">
                        {monthFormat.format(first)}
                    </h2>
                    {hijri && (
                        <p className="text-sm text-muted-foreground">{hijri}</p>
                    )}
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => go({ bulan: today.slice(0, 7) })}
                        disabled={today.slice(0, 7) === filters.bulan}
                    >
                        Hari ini
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        className="size-8"
                        aria-label="Bulan sebelumnya"
                        onClick={() => shift(-1)}
                    >
                        <ChevronLeft />
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        className="size-8"
                        aria-label="Bulan berikutnya"
                        onClick={() => shift(1)}
                    >
                        <ChevronRight />
                    </Button>
                </div>
            </div>

            <div className="grid grid-cols-7 border-y bg-muted/50 text-center text-xs font-medium text-muted-foreground">
                {WEEKDAYS.map((day) => (
                    <div key={day} className="py-2">
                        {day}
                    </div>
                ))}
            </div>

            <div className="grid grid-cols-7">
                {days.map((day, index) => {
                    const date = iso(day);
                    const inMonth = day.getUTCMonth() === first.getUTCMonth();
                    const weekday = ((day.getUTCDay() + 6) % 7) + 1;
                    const holiday = holidays.find(
                        (item) => item.start <= date && item.end >= date,
                    );
                    const off = weeklyOff.includes(weekday) || holiday;
                    const dayEvents = events.filter(
                        (event) => event.start <= date && event.end >= date,
                    );
                    const isToday = date === today;

                    return (
                        <div
                            key={date}
                            className={cn(
                                'min-h-14 border-b p-1 md:min-h-24 md:p-1.5',
                                index % 7 !== 6 && 'border-r',
                                !inMonth &&
                                    'bg-muted/30 text-muted-foreground/60',
                                inMonth && off && 'bg-muted',
                            )}
                        >
                            <div className="flex items-center justify-between gap-1">
                                <span
                                    className={cn(
                                        'flex size-6 items-center justify-center rounded-full font-mono text-xs',
                                        isToday &&
                                            'bg-primary font-semibold text-primary-foreground',
                                        !isToday &&
                                            inMonth &&
                                            off &&
                                            'text-muted-foreground',
                                    )}
                                >
                                    {day.getUTCDate()}
                                </span>
                            </div>
                            {holiday && inMonth && (
                                <p
                                    className="mt-0.5 hidden truncate text-[11px] text-muted-foreground md:block"
                                    title={holiday.name}
                                >
                                    {holiday.name}
                                </p>
                            )}
                            {/* Desktop: pita judul; HP: titik warna. */}
                            <div className="mt-1 hidden space-y-0.5 md:block">
                                {dayEvents.slice(0, 3).map((event) => (
                                    <button
                                        key={event.id}
                                        type="button"
                                        onClick={() => onSelect(event)}
                                        title={event.title}
                                        className={cn(
                                            'block w-full truncate rounded px-1.5 py-0.5 text-left text-[11px] font-medium hover:opacity-80',
                                            CATEGORY_CLASS[event.category],
                                        )}
                                    >
                                        {event.title}
                                    </button>
                                ))}
                                {dayEvents.length > 3 && (
                                    <p className="px-1 text-[11px] text-muted-foreground">
                                        +{dayEvents.length - 3} lagi
                                    </p>
                                )}
                            </div>
                            <div className="mt-1 flex flex-wrap justify-center gap-0.5 md:hidden">
                                {dayEvents.slice(0, 4).map((event) => (
                                    <span
                                        key={event.id}
                                        aria-hidden
                                        className={cn(
                                            'size-1.5 rounded-full',
                                            CATEGORY_DOT[event.category],
                                        )}
                                    />
                                ))}
                            </div>
                        </div>
                    );
                })}
            </div>

            <div className="flex flex-wrap gap-x-4 gap-y-1 p-4 text-xs text-muted-foreground">
                {(Object.keys(CATEGORY_DOT) as Category[]).map((category) => (
                    <span
                        key={category}
                        className="inline-flex items-center gap-1.5"
                    >
                        <span
                            aria-hidden
                            className={cn(
                                'size-2 rounded-full',
                                CATEGORY_DOT[category],
                            )}
                        />
                        {CATEGORY_LABEL[category]}
                    </span>
                ))}
                <span className="inline-flex items-center gap-1.5">
                    <span
                        aria-hidden
                        className="size-2.5 rounded-sm border bg-muted"
                    />
                    Libur
                </span>
            </div>
        </section>
    );
}

const CATEGORY_LABEL: Record<Category, string> = {
    UJIAN: 'Ujian',
    PRAKTIK: 'Praktik',
    KEGIATAN: 'Kegiatan',
    BATAS_WAKTU: 'Batas waktu',
    RAPOR: 'Rapor',
    LAINNYA: 'Lainnya',
};

function scopeText(event: AgendaEvent): string {
    return event.all_organizations
        ? `Semua lembaga pemakai ${event.calendar}`
        : event.organizations
              .map((organization) => organization.name)
              .join(', ');
}

function EventList({
    events,
    onSelect,
    empty,
}: {
    events: AgendaEvent[];
    onSelect: (event: AgendaEvent) => void;
    empty: string;
}) {
    if (events.length === 0) {
        return <p className="text-sm text-muted-foreground">{empty}</p>;
    }

    return (
        <ul className="space-y-2">
            {events.map((event) => (
                <li key={event.id}>
                    <button
                        type="button"
                        onClick={() => onSelect(event)}
                        className="w-full space-y-1 rounded-lg border p-3 text-left hover:bg-muted/30"
                    >
                        <div className="flex items-start justify-between gap-2">
                            <p className="text-sm font-semibold">
                                {event.title}
                            </p>
                            <span
                                className={cn(
                                    'shrink-0 rounded-md px-1.5 py-0.5 text-[11px] font-medium',
                                    CATEGORY_CLASS[event.category],
                                )}
                            >
                                {event.category_label}
                            </span>
                        </div>
                        <p className="font-mono text-xs text-muted-foreground">
                            {rangeText(event.start, event.end)}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {scopeText(event)}
                        </p>
                    </button>
                </li>
            ))}
        </ul>
    );
}

function EventDialog({
    event,
    onClose,
    onEdit,
}: {
    event: AgendaEvent;
    onClose: () => void;
    onEdit: () => void;
}) {
    return (
        <FormDialog
            open
            onOpenChange={(open) => !open && onClose()}
            title={event.title}
            description={rangeText(event.start, event.end)}
        >
            <div className="space-y-3 text-sm">
                <div className="flex flex-wrap gap-1.5">
                    <span
                        className={cn(
                            'rounded-md px-1.5 py-0.5 text-xs font-medium',
                            CATEGORY_CLASS[event.category],
                        )}
                    >
                        {event.category_label}
                    </span>
                    {event.show_to_guardians && (
                        <Badge variant="outline">
                            Tampil di portal orang tua
                        </Badge>
                    )}
                </div>
                <dl className="grid gap-2">
                    <div>
                        <dt className="text-xs text-muted-foreground">
                            Berlaku untuk
                        </dt>
                        <dd>{scopeText(event)}</dd>
                    </div>
                    {event.description && (
                        <div>
                            <dt className="text-xs text-muted-foreground">
                                Keterangan
                            </dt>
                            <dd className="break-words whitespace-pre-line">
                                {event.description}
                            </dd>
                        </div>
                    )}
                </dl>

                {event.can_edit && (
                    <div className="flex flex-wrap gap-2 border-t pt-3">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onEdit}
                        >
                            <Pencil />
                            Ubah
                        </Button>
                        <ConfirmAction
                            trigger={
                                <Button type="button" variant="outline">
                                    <Trash2 />
                                    Hapus
                                </Button>
                            }
                            title={`Hapus agenda ${event.title}?`}
                            description="Agenda hilang dari kalender semua lembaga yang memakainya. Tindakan ini tidak bisa dibatalkan."
                            action={`${BASE_URL}/${event.id}`}
                            method="delete"
                            confirmLabel="Hapus agenda"
                            errorBag="deleteAgenda"
                            onSuccess={onClose}
                        />
                    </div>
                )}
            </div>
        </FormDialog>
    );
}

function AgendaForm({
    event,
    onClose,
    filters,
    today,
    options,
    managesAll,
    limits,
}: Props & { event: AgendaEvent | null; onClose: () => void }) {
    const manageable = options.manageableOrganizations;
    const [scope, setScope] = useState<'all' | 'some'>(
        event?.all_organizations ? 'all' : 'some',
    );
    const [chosen, setChosen] = useState<string[]>(() => {
        if (event) {
            return event.organizations.map((organization) => organization.id);
        }

        if (
            filters.lembaga &&
            manageable.some((option) => option.value === filters.lembaga)
        ) {
            return [filters.lembaga];
        }

        return manageable.length === 1 ? [manageable[0].value] : [];
    });

    return (
        <FormDialog
            open
            onOpenChange={(open) => !open && onClose()}
            title={event ? `Ubah agenda ${event.title}` : 'Tambah agenda'}
            description={`Rentang paling lama ${limits.days} hari, di dalam satu tahun ajaran.`}
        >
            <Form
                action={event ? `${BASE_URL}/${event.id}` : BASE_URL}
                method={event ? 'patch' : 'post'}
                errorBag={event ? 'editAgenda' : 'createAgenda'}
                options={{ preserveScroll: true }}
                onSuccess={onClose}
                className="grid gap-3 sm:grid-cols-2"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-1.5 sm:col-span-2">
                            <Label htmlFor="ag-title">Judul</Label>
                            <Input
                                id="ag-title"
                                name="title"
                                required
                                maxLength={limits.title}
                                defaultValue={event?.title ?? ''}
                                placeholder="Mis. Penilaian Akhir Semester (PAS)"
                            />
                            <InputError message={errors.title} />
                        </div>
                        <div className="grid gap-1.5 sm:col-span-2">
                            <Label htmlFor="ag-category">Jenis</Label>
                            <select
                                id="ag-category"
                                name="category"
                                className={selectClass}
                                defaultValue={event?.category ?? 'KEGIATAN'}
                            >
                                {options.categories.map((option) => (
                                    <option
                                        key={option.value}
                                        value={option.value}
                                    >
                                        {option.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.category} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="ag-start">Tanggal mulai</Label>
                            <Input
                                id="ag-start"
                                name="start_date"
                                type="date"
                                required
                                defaultValue={event?.start ?? today}
                            />
                            <InputError message={errors.start_date} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="ag-end">Tanggal selesai</Label>
                            <Input
                                id="ag-end"
                                name="end_date"
                                type="date"
                                required
                                defaultValue={event?.end ?? today}
                            />
                            <InputError message={errors.end_date} />
                        </div>

                        <fieldset className="grid gap-2 sm:col-span-2">
                            <legend className="mb-1.5 text-sm font-medium">
                                Berlaku untuk
                            </legend>
                            <input type="hidden" name="scope" value={scope} />
                            {managesAll && (
                                <div className="grid gap-2 sm:grid-cols-2">
                                    {(
                                        [
                                            [
                                                'all',
                                                'Semua lembaga pemakai kalender',
                                            ],
                                            ['some', 'Lembaga tertentu'],
                                        ] as const
                                    ).map(([value, label]) => (
                                        <label
                                            key={value}
                                            className={cn(
                                                'flex min-h-10 cursor-pointer items-center gap-2 rounded-md border px-3 text-sm',
                                                scope === value
                                                    ? 'border-primary bg-accent'
                                                    : 'hover:bg-muted',
                                            )}
                                        >
                                            <input
                                                type="radio"
                                                checked={scope === value}
                                                onChange={() => setScope(value)}
                                                className="size-4"
                                            />
                                            {label}
                                        </label>
                                    ))}
                                </div>
                            )}
                            {scope === 'all' ? (
                                <div className="grid gap-1.5">
                                    <Label htmlFor="ag-calendar">
                                        Kalender akademik
                                    </Label>
                                    <select
                                        id="ag-calendar"
                                        name="calendar_id"
                                        className={selectClass}
                                        defaultValue={
                                            options.calendars.find(
                                                (option) =>
                                                    option.label ===
                                                    event?.calendar,
                                            )?.value ??
                                            options.calendars[0]?.value
                                        }
                                    >
                                        {options.calendars.map((option) => (
                                            <option
                                                key={option.value}
                                                value={option.value}
                                            >
                                                {option.label}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.calendar_id} />
                                </div>
                            ) : (
                                <div className="grid max-h-48 gap-1 overflow-y-auto rounded-md border p-2 sm:grid-cols-2">
                                    {manageable.map((option) => (
                                        <label
                                            key={option.value}
                                            className="flex min-h-9 cursor-pointer items-center gap-2 rounded px-1 text-sm hover:bg-muted"
                                        >
                                            <input
                                                type="checkbox"
                                                name="organization_ids[]"
                                                value={option.value}
                                                checked={chosen.includes(
                                                    option.value,
                                                )}
                                                onChange={(change) =>
                                                    setChosen((current) =>
                                                        change.target.checked
                                                            ? [
                                                                  ...current,
                                                                  option.value,
                                                              ]
                                                            : current.filter(
                                                                  (id) =>
                                                                      id !==
                                                                      option.value,
                                                              ),
                                                    )
                                                }
                                                className="size-4"
                                            />
                                            {option.label}
                                        </label>
                                    ))}
                                </div>
                            )}
                            <InputError message={errors.organization_ids} />
                        </fieldset>

                        <div className="grid gap-1.5 sm:col-span-2">
                            <Label htmlFor="ag-description">
                                Keterangan (opsional)
                            </Label>
                            <textarea
                                id="ag-description"
                                name="description"
                                rows={3}
                                maxLength={limits.description}
                                defaultValue={event?.description ?? ''}
                                className="min-h-20 rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            />
                            <InputError message={errors.description} />
                        </div>

                        <label className="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border px-3 py-2 text-sm hover:bg-muted/40 sm:col-span-2">
                            <input
                                type="checkbox"
                                name="show_to_guardians"
                                value="1"
                                defaultChecked={
                                    event?.show_to_guardians ?? false
                                }
                                className="size-4"
                            />
                            Tampilkan di portal orang tua (Anak saya)
                        </label>

                        <InputError
                            message={errors.form}
                            className="sm:col-span-2"
                        />

                        <div className="grid grid-cols-2 gap-2 sm:col-span-2 sm:flex sm:flex-wrap">
                            <Button type="submit" disabled={processing}>
                                {processing ? 'Menyimpan…' : 'Simpan agenda'}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={onClose}
                            >
                                Batal
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </FormDialog>
    );
}
