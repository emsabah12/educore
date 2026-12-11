import { Form, Head, router } from '@inertiajs/react';
import { Crosshair, Lock, MapPin, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { RuleDialog } from '@/components/core/scoped-rules';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { PageTabs, usePageTab } from '@/components/page-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { selectClass } from '@/components/native-select';

type Option = { value: string; label: string };

const TABS = [
    'jenis',
    'libur-mingguan',
    'tanggal-merah',
    'persetujuan',
    'jam-kerja',
    'lokasi-absen',
] as const;

type LeaveType = {
    id: string;
    code: string;
    name: string;
    has_quota: boolean;
    annual_quota: number | null;
    max_days: number | null;
    is_active: boolean;
};

type Holiday = {
    id: string;
    name: string;
    start_date: string;
    end_date: string;
    days: number;
};

type UsageRow = {
    id: string;
    name: string;
    days: string;
    source: string;
    /** Hanya libur mingguan: nilai di kalender akademik lembaga itu (pembanding). */
    academic?: string | null;
    differs?: boolean;
};

type WorkLocation = {
    organization_id: string;
    organization: string;
    code: string;
    latitude: number | null;
    longitude: number | null;
    radius: number | null;
};

type Props = {
    types: LeaveType[];
    weeklyOff: {
        rules: {
            id: string;
            target: string;
            days: string;
            enforced: boolean;
        }[];
        usage: (UsageRow & { academic: string | null; differs: boolean })[];
        /** Jumlah lembaga yang libur mingguannya berbeda dengan kalender akademik (OD-HR-07). */
        differs: number;
    };
    workHours: {
        rules: {
            id: string;
            target: string;
            days: string;
            enforced: boolean;
        }[];
        usage: { id: string; name: string; days: string; source: string }[];
    };
    approval: {
        rules: {
            id: string;
            target: string;
            days: string;
            enforced: boolean;
        }[];
        usage: { id: string; name: string; days: string; source: string }[];
    };
    attendanceLocation: {
        rules: {
            id: string;
            target: string;
            days: string;
            enforced: boolean;
        }[];
        usage: { id: string; name: string; days: string; source: string }[];
        locations: WorkLocation[];
        modes: Option[];
        radius: { min: number; max: number; default: number };
    };
    holidays: Holiday[];
    dayOptions: Option[];
    options: { jenjang: Option[]; organizations: Option[] };
    year: number;
    limits: { maxDays: number };
};

const BASE_URL = '/pegawai/cuti';

const dateFormatter = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
});

function formatDate(value: string): string {
    return dateFormatter.format(new Date(`${value}T00:00:00Z`));
}

/**
 * Pengaturan cuti (PRD-001 §13.2, HR-3a): jenis cuti, libur mingguan kalender kerja per
 * jenjang/lembaga, dan hari libur yayasan. Hanya Admin SDM / Admin Yayasan; semua aturan dicek server.
 */
export default function LeaveSettings(props: Props) {
    const [tab, setTab] = usePageTab(TABS, 'jenis');

    return (
        <>
            <Head title="Pengaturan cuti & presensi" />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <Heading
                    title="Pengaturan cuti & presensi"
                    description="Jenis cuti & jatahnya, kalender kerja (libur mingguan dan tanggal merah, terpisah dari kalender akademik), alur persetujuan cuti, dan jam kerja untuk presensi pegawai."
                />

                <PageTabs
                    label="Bagian pengaturan cuti & presensi"
                    tabs={[
                        { value: 'jenis', label: 'Jenis cuti' },
                        { value: 'libur-mingguan', label: 'Libur mingguan' },
                        { value: 'tanggal-merah', label: 'Tanggal merah' },
                        { value: 'persetujuan', label: 'Alur persetujuan' },
                        { value: 'jam-kerja', label: 'Jam kerja' },
                        { value: 'lokasi-absen', label: 'Lokasi absen' },
                    ]}
                    value={tab}
                    onChange={setTab}
                />

                {tab === 'jenis' && (
                    <TypesSection
                        types={props.types}
                        maxDays={props.limits.maxDays}
                    />
                )}
                {tab === 'libur-mingguan' && <WeeklyOffSection {...props} />}
                {tab === 'tanggal-merah' && (
                    <HolidaysSection
                        holidays={props.holidays}
                        year={props.year}
                    />
                )}
                {tab === 'persetujuan' && <ApprovalSection {...props} />}
                {tab === 'jam-kerja' && <WorkHoursSection {...props} />}
                {tab === 'lokasi-absen' && (
                    <AttendanceLocationSection {...props} />
                )}
            </div>
        </>
    );
}

// ── Jenis cuti ───────────────────────────────────────────────────────────────

function TypesSection({
    types,
    maxDays,
}: {
    types: LeaveType[];
    maxDays: number;
}) {
    const [adding, setAdding] = useState(false);
    const [editing, setEditing] = useState<string | null>(null);

    return (
        <section aria-label="Jenis cuti" className="space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <Heading
                    variant="small"
                    title="Jenis cuti & izin"
                    description="Berjatah = punya jatah hari per tahun kalender; sisa jatah hangus di akhir tahun."
                />
                <Button
                    type="button"
                    onClick={() => setAdding(true)}
                    className="w-full sm:w-auto"
                >
                    <Plus />
                    Tambah jenis cuti
                </Button>
            </div>

            <FormDialog
                open={adding}
                onOpenChange={setAdding}
                title="Tambah jenis cuti"
            >
                <TypeForm maxDays={maxDays} onDone={() => setAdding(false)} />
            </FormDialog>

            <ul className="divide-y rounded-xl border">
                {types.length === 0 && (
                    <li className="p-4 text-sm text-muted-foreground">
                        Belum ada jenis cuti.
                    </li>
                )}
                {types.map((type) => (
                    <li key={type.id} className="space-y-3 p-4">
                        <div className="flex flex-wrap items-start justify-between gap-2">
                            <div className="min-w-0 space-y-1 text-sm">
                                <p className="flex flex-wrap items-center gap-2 font-medium">
                                    {type.name}
                                    <Badge variant="outline">{type.code}</Badge>
                                    {!type.is_active && (
                                        <Badge variant="secondary">
                                            Nonaktif
                                        </Badge>
                                    )}
                                </p>
                                <p className="text-muted-foreground">
                                    {type.has_quota
                                        ? `Jatah ${type.annual_quota} hari per tahun`
                                        : 'Tanpa jatah'}
                                    {type.max_days
                                        ? ` · maks. ${type.max_days} hari per pengajuan`
                                        : ''}
                                </p>
                            </div>
                            <div className="grid w-full grid-cols-[repeat(auto-fit,minmax(8rem,1fr))] gap-2 sm:flex sm:w-auto sm:flex-wrap">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() => setEditing(type.id)}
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
                                            {type.is_active
                                                ? 'Nonaktifkan'
                                                : 'Aktifkan'}
                                        </Button>
                                    }
                                    title={
                                        type.is_active
                                            ? `Nonaktifkan ${type.name}?`
                                            : `Aktifkan ${type.name}?`
                                    }
                                    description={
                                        type.is_active
                                            ? 'Jenis ini tidak bisa dipilih lagi di pengajuan baru. Riwayat cuti tetap tersimpan.'
                                            : 'Jenis ini bisa dipilih lagi di pengajuan baru.'
                                    }
                                    action={`${BASE_URL}/jenis/${type.id}/${type.is_active ? 'nonaktifkan' : 'aktifkan'}`}
                                    confirmLabel={
                                        type.is_active
                                            ? 'Nonaktifkan'
                                            : 'Aktifkan'
                                    }
                                    destructive={type.is_active}
                                    errorBag={`leave-type-status-${type.id}`}
                                />
                            </div>
                        </div>
                        <FormDialog
                            open={editing === type.id}
                            onOpenChange={(open) =>
                                setEditing(open ? type.id : null)
                            }
                            title={`Ubah ${type.name}`}
                        >
                            <TypeForm
                                type={type}
                                maxDays={maxDays}
                                onDone={() => setEditing(null)}
                            />
                        </FormDialog>
                    </li>
                ))}
            </ul>
        </section>
    );
}

function TypeForm({
    type,
    maxDays,
    onDone,
}: {
    type?: LeaveType;
    maxDays: number;
    onDone: () => void;
}) {
    const [hasQuota, setHasQuota] = useState(type?.has_quota ?? false);
    const prefix = type ? `lt-${type.id}` : 'lt-new';

    return (
        <Form
            action={type ? `${BASE_URL}/jenis/${type.id}` : `${BASE_URL}/jenis`}
            method={type ? 'patch' : 'post'}
            errorBag={type ? `leave-type-${type.id}` : 'leave-type-new'}
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="space-y-3"
        >
            {({ processing, errors }) => (
                <>
                    <InputError message={errors.form} />
                    <div className="grid gap-3 sm:grid-cols-2">
                        {!type && (
                            <div className="grid content-start gap-1.5">
                                <Label htmlFor={`${prefix}-code`}>Kode</Label>
                                <Input
                                    id={`${prefix}-code`}
                                    name="code"
                                    maxLength={30}
                                    placeholder="mis. CUTI-HAJI"
                                    required
                                />
                                <InputError message={errors.code} />
                            </div>
                        )}
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor={`${prefix}-name`}>Nama</Label>
                            <Input
                                id={`${prefix}-name`}
                                name="name"
                                defaultValue={type?.name ?? ''}
                                maxLength={100}
                                required
                            />
                            <InputError message={errors.name} />
                        </div>
                        {!type && (
                            <label className="flex cursor-pointer items-center gap-2 self-end text-sm sm:col-span-2">
                                <input
                                    type="checkbox"
                                    name="has_quota"
                                    value="1"
                                    checked={hasQuota}
                                    onChange={(event) =>
                                        setHasQuota(event.target.checked)
                                    }
                                    className="size-4 accent-foreground"
                                />
                                Berjatah (punya jatah hari per tahun). Tidak
                                bisa diubah sesudah disimpan.
                            </label>
                        )}
                        {hasQuota && (
                            <div className="grid content-start gap-1.5">
                                <Label htmlFor={`${prefix}-quota`}>
                                    Jatah per tahun (hari)
                                </Label>
                                <Input
                                    id={`${prefix}-quota`}
                                    name="annual_quota"
                                    type="number"
                                    min={1}
                                    max={maxDays}
                                    defaultValue={type?.annual_quota ?? 12}
                                    required
                                />
                                <InputError message={errors.annual_quota} />
                            </div>
                        )}
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor={`${prefix}-max`}>
                                Batas hari per pengajuan (opsional)
                            </Label>
                            <Input
                                id={`${prefix}-max`}
                                name="max_days"
                                type="number"
                                min={1}
                                max={maxDays}
                                defaultValue={type?.max_days ?? ''}
                            />
                            <InputError message={errors.max_days} />
                        </div>
                    </div>
                    <div className="grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Menyimpan…' : 'Simpan'}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onDone}
                        >
                            Batal
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}

// ── Libur mingguan ───────────────────────────────────────────────────────────

type RulesProp = {
    rules: Props['weeklyOff']['rules'];
    usage: UsageRow[];
};

/**
 * Pilihan sasaran aturan berjenjang: satu jenjang, atau satu lembaga/unit.
 */
function TargetFields({
    idPrefix,
    options,
    errors,
}: {
    idPrefix: string;
    options: Props['options'];
    errors: Record<string, string | undefined>;
}) {
    const [target, setTarget] = useState<'jenjang' | 'lembaga'>('jenjang');

    return (
        <>
            <div
                role="radiogroup"
                aria-label="Berlaku untuk"
                className="grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-2"
            >
                {(
                    [
                        ['jenjang', 'Satu jenjang'],
                        ['lembaga', 'Lembaga / unit'],
                    ] as const
                ).map(([value, label]) => (
                    <label
                        key={value}
                        className={
                            'flex min-h-10 cursor-pointer items-center gap-2 rounded-md border px-3 text-sm ' +
                            (target === value
                                ? 'border-primary bg-accent'
                                : 'hover:bg-muted')
                        }
                    >
                        <input
                            type="radio"
                            name="target"
                            value={value}
                            checked={target === value}
                            onChange={() => setTarget(value)}
                            className="size-4 accent-foreground"
                        />
                        {label}
                    </label>
                ))}
            </div>
            {target === 'jenjang' ? (
                <div className="grid gap-1.5">
                    <Label htmlFor={`${idPrefix}-jenjang`}>Jenjang</Label>
                    <select
                        id={`${idPrefix}-jenjang`}
                        name="jenjang"
                        className={selectClass}
                        defaultValue=""
                        required
                    >
                        <option value="" disabled>
                            Pilih jenjang
                        </option>
                        {options.jenjang.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </select>
                    <InputError message={errors.jenjang} />
                </div>
            ) : (
                <div className="grid gap-1.5">
                    <Label htmlFor={`${idPrefix}-organization`}>
                        Lembaga / unit
                    </Label>
                    <select
                        id={`${idPrefix}-organization`}
                        name="organization_id"
                        className={selectClass}
                        defaultValue=""
                        required
                    >
                        <option value="" disabled>
                            Pilih lembaga atau unit
                        </option>
                        {options.organizations.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </select>
                    <InputError message={errors.organization_id} />
                </div>
            )}
        </>
    );
}

/**
 * Daftar aturan yang tersimpan + nilai yang berlaku di tiap lembaga.
 */
function RulesPanel({
    data,
    emptyText,
    usageTitle,
}: {
    data: RulesProp;
    emptyText: string;
    usageTitle: string;
}) {
    return (
        <div className="space-y-4">
            <div className="rounded-xl border">
                {data.rules.length === 0 ? (
                    <p className="p-4 text-sm text-muted-foreground">
                        {emptyText}
                    </p>
                ) : (
                    <ul className="divide-y">
                        {data.rules.map((rule) => (
                            <li
                                key={rule.id}
                                className="flex flex-wrap items-center justify-between gap-2 p-4 text-sm"
                            >
                                <span className="font-medium break-words">
                                    {rule.target}
                                </span>
                                <span className="flex flex-wrap items-center gap-1.5 text-muted-foreground">
                                    {rule.days}
                                    {rule.enforced && (
                                        <Badge variant="outline">
                                            <Lock />
                                            Dikunci
                                        </Badge>
                                    )}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
            {data.usage.length > 0 && (
                <details
                    className="rounded-xl border"
                    open={data.usage.some((row) => row.differs)}
                >
                    <summary className="cursor-pointer p-4 text-sm font-medium">
                        {usageTitle} ({data.usage.length})
                    </summary>
                    <ul className="divide-y border-t">
                        {data.usage.map((row) => (
                            <li
                                key={row.id}
                                className="flex flex-wrap items-center justify-between gap-2 px-4 py-2 text-sm"
                            >
                                <span className="break-words">{row.name}</span>
                                <span className="flex items-center gap-1.5">
                                    {row.days}
                                    <Badge variant="outline">
                                        {row.source}
                                    </Badge>
                                </span>
                                {row.academic !== undefined && (
                                    <span
                                        className={
                                            'w-full text-xs ' +
                                            (row.differs
                                                ? 'text-amber-700 dark:text-amber-300'
                                                : 'text-muted-foreground')
                                        }
                                    >
                                        {row.academic === null
                                            ? 'Tidak memakai kalender akademik'
                                            : `${row.differs ? '⚠ Berbeda dengan' : 'Sama dengan'} kalender akademik: ${row.academic}`}
                                    </span>
                                )}
                            </li>
                        ))}
                    </ul>
                </details>
            )}
        </div>
    );
}

function EnforcedCheckbox({ text }: { text: string }) {
    return (
        <label className="flex cursor-pointer items-start gap-2 text-sm">
            <input
                type="checkbox"
                name="enforced"
                value="1"
                className="mt-0.5 size-4 accent-foreground"
            />
            {text}
        </label>
    );
}

function WeeklyOffSection({ weeklyOff, dayOptions, options }: Props) {
    return (
        <section aria-label="Libur mingguan" className="space-y-3">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <Heading
                    variant="small"
                    title="Libur mingguan"
                    description="Hari kerja pegawai: dipakai menghitung hari cuti dan jam wajib absen staf, per jenjang atau lembaga/unit. Bawaan: Ahad. Terpisah dari libur mingguan kalender akademik (hari sekolah, presensi siswa & mengajar)."
                />
                <RuleDialog label="Atur libur mingguan">
                    {(close) => (
                        <Form
                            action={`${BASE_URL}/libur-mingguan`}
                            method="post"
                            errorBag="weeklyOff"
                            options={{ preserveScroll: true }}
                            onSuccess={close}
                            className="space-y-3"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <TargetFields
                                        idPrefix="wo"
                                        options={options}
                                        errors={errors}
                                    />
                                    <fieldset className="space-y-1.5">
                                        <legend className="text-sm font-medium">
                                            Hari libur
                                        </legend>
                                        <div className="grid grid-cols-[repeat(auto-fit,minmax(7rem,1fr))] gap-2">
                                            {dayOptions.map((option) => (
                                                <label
                                                    key={option.value}
                                                    className="flex cursor-pointer items-center gap-2 rounded-md border p-2 text-sm hover:bg-muted"
                                                >
                                                    <input
                                                        type="checkbox"
                                                        name="weekly_off_days[]"
                                                        value={option.value}
                                                        defaultChecked={
                                                            option.value === '7'
                                                        }
                                                        className="size-4 accent-foreground"
                                                    />
                                                    {option.label}
                                                </label>
                                            ))}
                                        </div>
                                        <InputError
                                            message={
                                                errors.weekly_off_days ??
                                                errors['weekly_off_days.0'] ??
                                                errors.form
                                            }
                                        />
                                    </fieldset>
                                    <EnforcedCheckbox text="Kunci: lembaga di bawahnya tidak bisa memakai libur mingguan lain." />
                                    <Button type="submit" disabled={processing}>
                                        Simpan libur mingguan
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                </RuleDialog>
            </div>
            <div className="space-y-3">
                {weeklyOff.differs > 0 && (
                    <p
                        role="status"
                        className="rounded-xl border border-amber-500/50 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-100"
                    >
                        ⚠ {weeklyOff.differs} lembaga punya libur mingguan yang
                        berbeda dengan kalender akademiknya. Tidak apa-apa bila
                        memang disengaja (mis. staf tetap masuk saat siswa
                        libur); bila tidak, samakan di sini. Libur mingguan
                        kalender akademik hanya dipakai untuk hari sekolah.
                    </p>
                )}
                <RulesPanel
                    data={weeklyOff}
                    emptyText="Belum ada pengaturan. Semua lembaga libur hari Ahad."
                    usageTitle="Libur mingguan yang berlaku di tiap lembaga"
                />
            </div>
        </section>
    );
}

// ── Alur persetujuan (HR-3c) ─────────────────────────────────────────────────

function ApprovalSection({ approval, options }: Props) {
    return (
        <section aria-label="Alur persetujuan" className="space-y-3">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <Heading
                    variant="small"
                    title="Alur persetujuan"
                    description="2 tahap: Kepala Lembaga lalu Admin SDM (bawaan). 1 tahap: cukup Kepala Lembaga. Berlaku untuk pengajuan baru; pengajuan yang sudah masuk tetap memakai alur saat diajukan."
                />
                <RuleDialog label="Atur alur persetujuan">
                    {(close) => (
                        <Form
                            action={`${BASE_URL}/alur-persetujuan`}
                            method="post"
                            errorBag="approval"
                            options={{ preserveScroll: true }}
                            onSuccess={close}
                            className="space-y-3"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <TargetFields
                                        idPrefix="ap"
                                        options={options}
                                        errors={errors}
                                    />
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="ap-steps">Alur</Label>
                                        <select
                                            id="ap-steps"
                                            name="steps"
                                            className={selectClass}
                                            defaultValue="2"
                                            required
                                        >
                                            <option value="2">
                                                2 tahap: Kepala Lembaga → Admin
                                                SDM
                                            </option>
                                            <option value="1">
                                                1 tahap: Kepala Lembaga saja
                                            </option>
                                        </select>
                                        <InputError
                                            message={
                                                errors.steps ?? errors.form
                                            }
                                        />
                                    </div>
                                    <EnforcedCheckbox text="Kunci: lembaga di bawahnya tidak bisa memakai alur lain." />
                                    <Button type="submit" disabled={processing}>
                                        Simpan alur persetujuan
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                </RuleDialog>
            </div>
            <RulesPanel
                data={approval}
                emptyText="Belum ada pengaturan. Semua lembaga memakai alur 2 tahap."
                usageTitle="Alur yang berlaku di tiap lembaga"
            />
        </section>
    );
}

// ── Hari libur ───────────────────────────────────────────────────────────────

function HolidaysSection({
    holidays,
    year,
}: {
    holidays: Holiday[];
    year: number;
}) {
    const [adding, setAdding] = useState(false);
    const [editing, setEditing] = useState<string | null>(null);

    return (
        <section aria-label="Hari libur" className="space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <Heading
                    variant="small"
                    title="Hari libur (tanggal merah)"
                    description="Berlaku untuk seluruh yayasan; tidak dihitung sebagai hari cuti."
                />
                <div className="grid w-full grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-2 sm:flex sm:w-auto sm:flex-wrap">
                    <select
                        aria-label="Tahun"
                        className={selectClass + ' sm:w-28'}
                        value={year}
                        onChange={(event) =>
                            router.get(
                                `${BASE_URL}/pengaturan`,
                                {
                                    tahun: event.target.value,
                                    tab: 'tanggal-merah',
                                },
                                { preserveScroll: true },
                            )
                        }
                    >
                        {[year - 1, year, year + 1].map((option) => (
                            <option key={option} value={option}>
                                {option}
                            </option>
                        ))}
                    </select>
                    <Button type="button" onClick={() => setAdding(true)}>
                        <Plus />
                        Tambah hari libur
                    </Button>
                </div>
            </div>

            <FormDialog
                open={adding}
                onOpenChange={setAdding}
                title="Tambah hari libur"
            >
                <HolidayForm year={year} onDone={() => setAdding(false)} />
            </FormDialog>

            <ul className="divide-y rounded-xl border">
                {holidays.length === 0 && (
                    <li className="p-4 text-sm text-muted-foreground">
                        Belum ada hari libur di tahun {year}.
                    </li>
                )}
                {holidays.map((holiday) => (
                    <li key={holiday.id} className="space-y-3 p-4">
                        <div className="flex flex-wrap items-start justify-between gap-2">
                            <div className="min-w-0 text-sm">
                                <p className="font-medium break-words">
                                    {holiday.name}
                                </p>
                                <p className="text-muted-foreground">
                                    {holiday.start_date === holiday.end_date
                                        ? formatDate(holiday.start_date)
                                        : `${formatDate(holiday.start_date)} – ${formatDate(holiday.end_date)}`}{' '}
                                    · {holiday.days} hari
                                </p>
                            </div>
                            <div className="grid w-full grid-cols-[repeat(auto-fit,minmax(7rem,1fr))] gap-2 sm:flex sm:w-auto sm:flex-wrap">
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() => setEditing(holiday.id)}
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
                                    title={`Hapus hari libur ${holiday.name}?`}
                                    description="Tanggal ini kembali dihitung sebagai hari kerja untuk pengajuan cuti baru."
                                    action={`${BASE_URL}/hari-libur/${holiday.id}`}
                                    method="delete"
                                    confirmLabel="Hapus hari libur"
                                    errorBag={`hr-holiday-remove-${holiday.id}`}
                                />
                            </div>
                        </div>
                        <FormDialog
                            open={editing === holiday.id}
                            onOpenChange={(open) =>
                                setEditing(open ? holiday.id : null)
                            }
                            title={`Ubah ${holiday.name}`}
                        >
                            <HolidayForm
                                year={year}
                                holiday={holiday}
                                onDone={() => setEditing(null)}
                            />
                        </FormDialog>
                    </li>
                ))}
            </ul>
        </section>
    );
}

function HolidayForm({
    year,
    holiday,
    onDone,
}: {
    year: number;
    holiday?: Holiday;
    onDone: () => void;
}) {
    const [start, setStart] = useState(holiday?.start_date ?? '');
    const [end, setEnd] = useState(holiday?.end_date ?? '');
    const prefix = holiday ? `hh-${holiday.id}` : 'hh-new';

    return (
        <Form
            action={
                holiday
                    ? `${BASE_URL}/hari-libur/${holiday.id}`
                    : `${BASE_URL}/hari-libur`
            }
            method={holiday ? 'patch' : 'post'}
            errorBag={holiday ? `hr-holiday-${holiday.id}` : 'hr-holiday-new'}
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="space-y-3"
        >
            {({ processing, errors }) => (
                <>
                    <InputError message={errors.form} />
                    <div className="grid gap-3 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]">
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor={`${prefix}-name`}>Nama</Label>
                            <Input
                                id={`${prefix}-name`}
                                name="name"
                                defaultValue={holiday?.name ?? ''}
                                maxLength={100}
                                placeholder="mis. Idulfitri"
                                required
                            />
                            <InputError message={errors.name} />
                        </div>
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor={`${prefix}-start`}>
                                Tanggal mulai
                            </Label>
                            <Input
                                id={`${prefix}-start`}
                                type="date"
                                name="start_date"
                                value={start}
                                min={`${year - 1}-01-01`}
                                onChange={(event) => {
                                    setStart(event.target.value);

                                    // Libur satu hari: tanggal selesai ikut terisi.
                                    if (
                                        end === '' ||
                                        end < event.target.value
                                    ) {
                                        setEnd(event.target.value);
                                    }
                                }}
                                required
                            />
                            <InputError message={errors.start_date} />
                        </div>
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor={`${prefix}-end`}>
                                Tanggal selesai
                            </Label>
                            <Input
                                id={`${prefix}-end`}
                                type="date"
                                name="end_date"
                                value={end}
                                min={start || undefined}
                                onChange={(event) => setEnd(event.target.value)}
                                required
                            />
                            <InputError message={errors.end_date} />
                        </div>
                    </div>
                    <div className="grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                        <Button type="submit" disabled={processing}>
                            {processing ? 'Menyimpan…' : 'Simpan'}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={onDone}
                        >
                            Batal
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}

// ── Jam kerja (HR-4a) ────────────────────────────────────────────────────────

function WorkHoursSection({ workHours, options }: Props) {
    return (
        <section aria-label="Jam kerja" className="space-y-3">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <Heading
                    variant="small"
                    title="Jam kerja (presensi)"
                    description="Jam masuk & pulang staf pada hari kerja, dan toleransi terlambat. Guru memakai jam pelajaran pertama–terakhir dari jadwal mengajar, dengan toleransi yang sama. Bawaan 07.00–14.00, toleransi 15 menit."
                />
                <RuleDialog label="Atur jam kerja">
                    {(close) => (
                        <Form
                            action={`${BASE_URL}/jam-kerja`}
                            method="post"
                            errorBag="workHours"
                            options={{ preserveScroll: true }}
                            onSuccess={close}
                            className="space-y-3"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <TargetFields
                                        idPrefix="wh"
                                        options={options}
                                        errors={errors}
                                    />
                                    <div className="grid grid-cols-[repeat(auto-fit,minmax(8rem,1fr))] gap-3">
                                        <div className="grid content-start gap-1.5">
                                            <Label htmlFor="wh-start">
                                                Jam masuk
                                            </Label>
                                            <Input
                                                id="wh-start"
                                                type="time"
                                                name="start"
                                                defaultValue="07:00"
                                                required
                                            />
                                            <InputError
                                                message={errors.start}
                                            />
                                        </div>
                                        <div className="grid content-start gap-1.5">
                                            <Label htmlFor="wh-end">
                                                Jam pulang
                                            </Label>
                                            <Input
                                                id="wh-end"
                                                type="time"
                                                name="end"
                                                defaultValue="14:00"
                                                required
                                            />
                                            <InputError message={errors.end} />
                                        </div>
                                        <div className="grid content-start gap-1.5">
                                            <Label htmlFor="wh-tolerance">
                                                Toleransi (menit)
                                            </Label>
                                            <Input
                                                id="wh-tolerance"
                                                type="number"
                                                name="tolerance"
                                                min={0}
                                                max={120}
                                                defaultValue={15}
                                                required
                                            />
                                            <InputError
                                                message={errors.tolerance}
                                            />
                                        </div>
                                    </div>
                                    <InputError message={errors.form} />
                                    <EnforcedCheckbox text="Kunci: lembaga di bawahnya tidak bisa memakai jam kerja lain." />
                                    <Button type="submit" disabled={processing}>
                                        Simpan jam kerja
                                    </Button>
                                </>
                            )}
                        </Form>
                    )}
                </RuleDialog>
            </div>
            <RulesPanel
                data={workHours}
                emptyText="Belum ada pengaturan. Semua lembaga memakai 07.00–14.00, toleransi 15 menit."
                usageTitle="Jam kerja yang berlaku di tiap lembaga"
            />
        </section>
    );
}

// ── Lokasi absen HP (HR-4d) ──────────────────────────────────────────────────

/**
 * Aturan lokasi absen per jenjang/lembaga + titik & radius tiap lembaga (PRD-001 §14.6).
 * Koordinat HP pegawai tidak pernah disimpan; hanya hasil & jarak (OD-HR-22).
 */
function AttendanceLocationSection({ attendanceLocation, options }: Props) {
    const [editing, setEditing] = useState<string | null>(null);
    const configured = attendanceLocation.locations.filter(
        (row) => row.latitude !== null,
    ).length;

    return (
        <div className="space-y-8">
            <section aria-label="Aturan lokasi absen" className="space-y-3">
                <div className="flex flex-wrap items-start justify-between gap-2">
                    <Heading
                        variant="small"
                        title="Aturan lokasi absen mandiri"
                        description="Tidak memakai lokasi (bawaan); Catat lokasi — absen tetap tersimpan, hasilnya ditandai di lembar presensi; Wajib di dalam radius — absen di luar radius ditolak, petugas presensi tetap bisa mencatatkan."
                    />
                    <RuleDialog label="Atur lokasi absen">
                        {(close) => (
                            <Form
                                action={`${BASE_URL}/lokasi-absen`}
                                method="post"
                                errorBag="attendanceLocation"
                                options={{ preserveScroll: true }}
                                onSuccess={close}
                                className="space-y-3"
                            >
                                {({ processing, errors }) => (
                                    <>
                                        <TargetFields
                                            idPrefix="al"
                                            options={options}
                                            errors={errors}
                                        />
                                        <div className="grid gap-1.5">
                                            <Label htmlFor="al-mode">
                                                Aturan
                                            </Label>
                                            <select
                                                id="al-mode"
                                                name="mode"
                                                className={selectClass}
                                                defaultValue="CATAT"
                                                required
                                            >
                                                {attendanceLocation.modes.map(
                                                    (option) => (
                                                        <option
                                                            key={option.value}
                                                            value={option.value}
                                                        >
                                                            {option.label}
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                            <InputError message={errors.mode} />
                                        </div>
                                        <InputError message={errors.form} />
                                        <EnforcedCheckbox text="Kunci: lembaga di bawahnya tidak bisa memakai aturan lain." />
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            Simpan aturan
                                        </Button>
                                    </>
                                )}
                            </Form>
                        )}
                    </RuleDialog>
                </div>
                <RulesPanel
                    data={attendanceLocation}
                    emptyText="Belum ada pengaturan. Semua lembaga tidak memakai lokasi saat absen mandiri."
                    usageTitle="Aturan lokasi yang berlaku di tiap lembaga"
                />
            </section>

            <section aria-label="Titik lokasi lembaga" className="space-y-3">
                <Heading
                    variant="small"
                    title={`Titik lokasi lembaga (${configured}/${attendanceLocation.locations.length} diatur)`}
                    description={`Titik pusat & radius ${attendanceLocation.radius.min}–${attendanceLocation.radius.max} m. Pegawai yang ditempatkan di beberapa lembaga dinilai terhadap titik lembaga mana pun yang paling memenuhi.`}
                />
                <p className="rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
                    Keterbatasan: lokasi HP bisa dipalsukan aplikasi "fake GPS",
                    dan akurasi di dalam gedung bisa meleset puluhan meter.
                    Browser hanya memberi lokasi bila situs dibuka lewat HTTPS.
                    Pakai fitur ini sebagai alat bantu, bukan bukti mutlak.
                </p>
                <ul className="divide-y rounded-xl border">
                    {attendanceLocation.locations.length === 0 && (
                        <li className="p-4 text-sm text-muted-foreground">
                            Belum ada lembaga aktif.
                        </li>
                    )}
                    {attendanceLocation.locations.map((row) => (
                        <li key={row.organization_id} className="space-y-3 p-4">
                            <div className="flex flex-wrap items-start justify-between gap-2">
                                <div className="min-w-0 text-sm">
                                    <p className="font-medium break-words">
                                        {row.organization}
                                    </p>
                                    <p className="text-muted-foreground">
                                        {row.latitude === null ||
                                        row.longitude === null ? (
                                            'Titik belum diatur'
                                        ) : (
                                            <>
                                                <a
                                                    className="underline underline-offset-2"
                                                    href={`https://www.openstreetmap.org/?mlat=${row.latitude}&mlon=${row.longitude}#map=18/${row.latitude}/${row.longitude}`}
                                                    target="_blank"
                                                    rel="noreferrer noopener"
                                                >
                                                    {row.latitude},{' '}
                                                    {row.longitude}
                                                </a>{' '}
                                                · radius {row.radius} m
                                            </>
                                        )}
                                    </p>
                                </div>
                                <div className="grid w-full grid-cols-[repeat(auto-fit,minmax(7rem,1fr))] gap-2 sm:flex sm:w-auto sm:flex-wrap">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            setEditing(row.organization_id)
                                        }
                                    >
                                        <MapPin />
                                        Atur titik
                                    </Button>
                                    {row.latitude !== null && (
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
                                            title={`Hapus titik lokasi ${row.organization}?`}
                                            description='Bila aturan lembaga ini "Wajib di dalam radius", pegawainya tidak bisa absen mandiri sampai titik diatur lagi.'
                                            action={`${BASE_URL}/titik-lokasi/${row.organization_id}`}
                                            method="delete"
                                            confirmLabel="Hapus titik"
                                            errorBag={`hr-work-location-remove-${row.organization_id}`}
                                        />
                                    )}
                                </div>
                            </div>
                            <FormDialog
                                open={editing === row.organization_id}
                                onOpenChange={(open) =>
                                    setEditing(
                                        open ? row.organization_id : null,
                                    )
                                }
                                title={`Titik lokasi ${row.organization}`}
                            >
                                <WorkLocationForm
                                    row={row}
                                    radius={attendanceLocation.radius}
                                    onDone={() => setEditing(null)}
                                />
                            </FormDialog>
                        </li>
                    ))}
                </ul>
            </section>
        </div>
    );
}

function WorkLocationForm({
    row,
    radius,
    onDone,
}: {
    row: WorkLocation;
    radius: Props['attendanceLocation']['radius'];
    onDone: () => void;
}) {
    const [latitude, setLatitude] = useState(
        row.latitude === null ? '' : String(row.latitude),
    );
    const [longitude, setLongitude] = useState(
        row.longitude === null ? '' : String(row.longitude),
    );
    const [locating, setLocating] = useState(false);
    const [locateMessage, setLocateMessage] = useState<string | null>(null);

    // Mengisi titik dari lokasi HP admin yang sedang berdiri di lembaga (hanya mengisi form, tidak dikirim otomatis).
    const useCurrentLocation = () => {
        if (!('geolocation' in navigator)) {
            setLocateMessage(
                'Browser ini tidak mendukung lokasi. Isi koordinat manual.',
            );

            return;
        }

        setLocating(true);
        setLocateMessage(null);
        navigator.geolocation.getCurrentPosition(
            (position) => {
                setLatitude(position.coords.latitude.toFixed(6));
                setLongitude(position.coords.longitude.toFixed(6));
                setLocateMessage(
                    `Lokasi terbaca (akurasi ±${Math.round(position.coords.accuracy)} m). Periksa lalu simpan.`,
                );
                setLocating(false);
            },
            () => {
                setLocateMessage(
                    'Lokasi tidak terbaca. Izinkan akses lokasi (situs harus HTTPS) atau isi koordinat manual.',
                );
                setLocating(false);
            },
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
        );
    };

    return (
        <Form
            action={`${BASE_URL}/titik-lokasi/${row.organization_id}`}
            method="put"
            errorBag={`hr-work-location-${row.organization_id}`}
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="space-y-3"
        >
            {({ processing, errors }) => (
                <>
                    <p className="text-sm text-muted-foreground">
                        Salin koordinat dari Google Maps / OpenStreetMap (klik
                        kanan titik → koordinat), atau berdiri di lembaga lalu
                        pakai lokasi HP Anda.
                    </p>
                    <Button
                        type="button"
                        variant="outline"
                        className="w-full sm:w-auto"
                        disabled={locating}
                        onClick={useCurrentLocation}
                    >
                        <Crosshair />
                        {locating
                            ? 'Membaca lokasi…'
                            : 'Pakai lokasi saya sekarang'}
                    </Button>
                    {locateMessage !== null && (
                        <p
                            className="text-sm text-muted-foreground"
                            role="status"
                        >
                            {locateMessage}
                        </p>
                    )}
                    <div className="grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-3">
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor={`wl-lat-${row.organization_id}`}>
                                Garis lintang
                            </Label>
                            <Input
                                id={`wl-lat-${row.organization_id}`}
                                name="latitude"
                                inputMode="decimal"
                                placeholder="-6.914744"
                                value={latitude}
                                onChange={(event) =>
                                    setLatitude(event.target.value)
                                }
                                required
                            />
                            <InputError message={errors.latitude} />
                        </div>
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor={`wl-lng-${row.organization_id}`}>
                                Garis bujur
                            </Label>
                            <Input
                                id={`wl-lng-${row.organization_id}`}
                                name="longitude"
                                inputMode="decimal"
                                placeholder="107.609810"
                                value={longitude}
                                onChange={(event) =>
                                    setLongitude(event.target.value)
                                }
                                required
                            />
                            <InputError message={errors.longitude} />
                        </div>
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor={`wl-radius-${row.organization_id}`}>
                                Radius (meter)
                            </Label>
                            <Input
                                id={`wl-radius-${row.organization_id}`}
                                name="radius"
                                type="number"
                                min={radius.min}
                                max={radius.max}
                                defaultValue={row.radius ?? radius.default}
                                required
                            />
                            <InputError message={errors.radius} />
                        </div>
                    </div>
                    <InputError message={errors.organization_id} />
                    <Button type="submit" disabled={processing}>
                        Simpan titik
                    </Button>
                </>
            )}
        </Form>
    );
}
