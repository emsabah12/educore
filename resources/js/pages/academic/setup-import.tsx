import { Form, Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    CheckCircle2,
    CircleSlash,
    Download,
    FileUp,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { selectClass } from '@/components/native-select';

type Status = 'SIAP' | 'LEWATI' | 'SALAH';

type PreviewRow = {
    line: number;
    status: Status;
    cells: Record<string, string | null>;
    errors: { label: string; message: string }[];
    note: string | null;
};

type Preview = {
    total: number;
    ready: number;
    skipped: number;
    error: number;
    canSave: boolean;
    rows: PreviewRow[];
};

type Column = {
    key: string;
    label: string;
    required: boolean;
    text: boolean;
    hint: string;
};

type Option = { value: string; label: string };

type Pending = {
    name: string;
    organization: Option;
    year: string | null;
    back: string;
};

type Props = {
    kind: {
        key: string;
        title: string;
        noun: string;
        sheet: string;
        needsYear: boolean;
    };
    pending: Pending | null;
    preview: Preview | null;
    organizations: Option[];
    columns: Column[];
    /** Lembaga yang kolomnya berbeda, mis. jadwal metode slot (AC-14d). */
    columnVariants: Record<string, Column[]>;
    limits: { rows: number; kilobytes: number };
};

type Filter = 'ALL' | Status;

const PAGE_SIZE = 100;

const STATUS_LABEL: Record<Status, string> = {
    SIAP: 'Siap',
    LEWATI: 'Dilewati',
    SALAH: 'Salah',
};

/** Halaman asal tiap jenis impor (tautan kembali sebelum ada file). */
const BACK: Record<string, { href: string; label: string }> = {
    kelas: { href: '/kelas', label: 'Daftar kelas' },
    mapel: { href: '/akademik/mapel', label: 'Mata pelajaran' },
    'mapel-kelas': { href: '/kelas', label: 'Daftar kelas' },
    jadwal: { href: '/kelas', label: 'Daftar kelas' },
};

/**
 * Impor data awal akademik dari Excel/CSV (PRD-002 §26, AC-13): pilih lembaga → template → unggah →
 * pratinjau → simpan. Semua pemeriksaan di server (aturan sama dengan tambah satu per satu).
 */
export default function SetupImport({
    kind,
    pending,
    preview,
    organizations,
    columns,
    columnVariants,
    limits,
}: Props) {
    const base = `/akademik/impor/${kind.key}`;
    const back = BACK[kind.key] ?? { href: '/', label: 'Kembali' };
    const [organizationId, setOrganizationId] = useState(
        pending?.organization.value ??
            (organizations.length === 1 ? organizations[0].value : ''),
    );

    const columnsOf = (id: string) => columnVariants[id] ?? columns;

    return (
        <>
            <Head title={kind.title} />

            <div className="flex w-full flex-1 flex-col gap-4 p-4">
                <div>
                    <Link
                        href={pending?.back ?? back.href}
                        className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft className="size-4" />
                        {back.label}
                    </Link>
                </div>

                <Heading
                    title={kind.title}
                    description={`Tambah banyak ${kind.noun} sekaligus dari file Excel atau CSV ke satu lembaga${kind.needsYear ? ', di tahun ajaran berjalan' : ''}. Maksimal ${limits.rows} baris per file.`}
                />

                {organizations.length === 0 ? (
                    <Notice tone="warning">
                        Tidak ada lembaga aktif yang bisa Anda kelola dari
                        lembaga kerja ini.
                    </Notice>
                ) : (
                    <Step number={1} title="Pilih lembaga & unduh template">
                        <div className="grid gap-1.5 sm:max-w-sm">
                            <Label htmlFor="import-organization">
                                Lembaga tujuan
                            </Label>
                            <select
                                id="import-organization"
                                className={selectClass}
                                value={organizationId}
                                onChange={(event) =>
                                    setOrganizationId(event.target.value)
                                }
                            >
                                <option value="" disabled>
                                    Pilih lembaga
                                </option>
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
                        <p className="text-sm text-muted-foreground">
                            Template berisi lembar <strong>{kind.sheet}</strong>{' '}
                            untuk diisi dan <strong>Petunjuk</strong> (arti
                            kolom dan daftar rujukan lembaga ini). Data yang
                            sudah ada dilewati, tidak diubah.
                        </p>
                        <div className="grid grid-cols-[repeat(auto-fit,minmax(12rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                            {organizationId === '' ? (
                                <Button variant="outline" disabled>
                                    <Download />
                                    Unduh template .xlsx
                                </Button>
                            ) : (
                                <Button variant="outline" asChild>
                                    <a
                                        href={`${base}/template?lembaga=${organizationId}`}
                                    >
                                        <Download />
                                        Unduh template .xlsx
                                    </a>
                                </Button>
                            )}
                        </div>
                        <details className="rounded-lg border p-3 text-sm">
                            <summary className="cursor-pointer font-medium">
                                Daftar kolom
                            </summary>
                            <ul className="mt-2 space-y-1">
                                {columnsOf(organizationId).map((column) => (
                                    <li key={column.key}>
                                        <span className="font-mono">
                                            {column.key}
                                        </span>
                                        {column.required && (
                                            <span className="text-red-600 dark:text-red-400">
                                                {' '}
                                                *
                                            </span>
                                        )}{' '}
                                        — {column.label}. {column.hint}
                                    </li>
                                ))}
                            </ul>
                        </details>
                    </Step>
                )}

                <Step number={2} title="Unggah file">
                    <Form
                        action={base}
                        method="post"
                        options={{ preserveScroll: true }}
                        resetOnSuccess
                        className="space-y-3"
                    >
                        {({ processing, errors }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="organization_id"
                                    value={organizationId}
                                />
                                <InputError message={errors.organization_id} />
                                <div className="grid gap-1.5">
                                    <Label htmlFor="import-file">
                                        File .xlsx atau .csv (maks.{' '}
                                        {limits.kilobytes / 1024} MB)
                                    </Label>
                                    <input
                                        id="import-file"
                                        name="file"
                                        type="file"
                                        accept=".xlsx,.csv"
                                        required
                                        className="block w-full text-sm file:mr-3 file:rounded-md file:border file:border-input file:bg-transparent file:px-3 file:py-1.5 file:text-sm"
                                    />
                                    <InputError message={errors.file} />
                                </div>
                                <div className="grid grid-cols-[repeat(auto-fit,minmax(12rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                                    <Button
                                        type="submit"
                                        disabled={
                                            processing || organizationId === ''
                                        }
                                    >
                                        <FileUp />
                                        {processing
                                            ? 'Memeriksa…'
                                            : pending
                                              ? 'Ganti file & periksa'
                                              : 'Unggah & periksa'}
                                    </Button>
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    Belum ada data yang disimpan pada langkah
                                    ini.
                                </p>
                            </>
                        )}
                    </Form>
                </Step>

                {pending && preview && (
                    <PreviewSection
                        key={`${pending.name}-${preview.total}-${preview.error}-${preview.skipped}`}
                        base={base}
                        noun={kind.noun}
                        pending={pending}
                        preview={preview}
                        columns={columnsOf(pending.organization.value)}
                    />
                )}
            </div>
        </>
    );
}

function PreviewSection({
    base,
    noun,
    pending,
    preview,
    columns,
}: {
    base: string;
    noun: string;
    pending: Pending;
    preview: Preview;
    columns: Column[];
}) {
    const [filter, setFilter] = useState<Filter>(
        preview.error > 0 ? 'SALAH' : 'ALL',
    );
    const [limit, setLimit] = useState(PAGE_SIZE);

    const rows =
        filter === 'ALL'
            ? preview.rows
            : preview.rows.filter((row) => row.status === filter);
    const visible = rows.slice(0, limit);

    const filters: { value: Filter; label: string; count: number }[] = [
        { value: 'ALL', label: 'Semua', count: preview.total },
        { value: 'SALAH', label: 'Salah', count: preview.error },
        { value: 'SIAP', label: 'Siap', count: preview.ready },
        { value: 'LEWATI', label: 'Dilewati', count: preview.skipped },
    ];

    return (
        <Step number={3} title="Pratinjau">
            <p className="text-sm break-words text-muted-foreground">
                File: <span className="font-medium">{pending.name}</span> —{' '}
                {preview.total} baris untuk{' '}
                <span className="font-medium">
                    {pending.organization.label}
                </span>
                {pending.year && ` (tahun ajaran ${pending.year})`}.
            </p>

            {preview.error > 0 ? (
                <Notice tone="error">
                    Ada {preview.error} baris yang salah. Perbaiki di file, lalu
                    unggah ulang. Simpan hanya bisa bila semua baris benar.
                </Notice>
            ) : preview.ready === 0 ? (
                <Notice tone="warning">
                    Tidak ada {noun} baru: semua baris sudah ada.
                </Notice>
            ) : (
                <Notice tone="ok">
                    {preview.ready} {noun} siap disimpan
                    {preview.skipped > 0 &&
                        `; ${preview.skipped} baris dilewati karena sudah ada`}
                    .
                </Notice>
            )}

            <div className="grid grid-cols-[repeat(auto-fit,minmax(8rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                {filters.map((item) => (
                    <Button
                        key={item.value}
                        type="button"
                        size="sm"
                        variant={filter === item.value ? 'default' : 'outline'}
                        onClick={() => {
                            setFilter(item.value);
                            setLimit(PAGE_SIZE);
                        }}
                        aria-pressed={filter === item.value}
                    >
                        {item.label} ({item.count})
                    </Button>
                ))}
            </div>

            {visible.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Tidak ada baris dengan status ini.
                </p>
            ) : (
                <ul className="divide-y rounded-lg border">
                    {visible.map((row) => (
                        <PreviewItem
                            key={row.line}
                            row={row}
                            columns={columns}
                        />
                    ))}
                </ul>
            )}

            {rows.length > visible.length && (
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => setLimit((current) => current + PAGE_SIZE)}
                >
                    Tampilkan{' '}
                    {Math.min(PAGE_SIZE, rows.length - visible.length)} baris
                    berikutnya
                </Button>
            )}

            <div className="space-y-3 border-t pt-4">
                <Form
                    action={`${base}/simpan`}
                    method="post"
                    options={{ preserveScroll: true }}
                    className="space-y-3"
                >
                    {({ processing, errors }) => (
                        <>
                            <InputError
                                message={errors.save ?? errors.organization_id}
                            />
                            <div className="grid grid-cols-[repeat(auto-fit,minmax(12rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                                <Button
                                    type="submit"
                                    disabled={!preview.canSave || processing}
                                >
                                    {processing
                                        ? 'Menyimpan…'
                                        : `Simpan ${preview.ready} ${noun} ke ${pending.organization.label}`}
                                </Button>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                {preview.canSave
                                    ? 'Semua baris baru disimpan sekaligus. Bila satu baris gagal, tidak ada yang disimpan.'
                                    : 'Simpan tersedia setelah semua baris benar dan ada baris baru.'}
                            </p>
                        </>
                    )}
                </Form>

                {/* Form terpisah: form HTML tidak boleh bersarang. */}
                <Form
                    action={`${base}/batal`}
                    method="post"
                    options={{ preserveScroll: true }}
                    className="grid grid-cols-[repeat(auto-fit,minmax(12rem,1fr))] gap-2 sm:flex sm:flex-wrap"
                >
                    {({ processing }) => (
                        <Button
                            type="submit"
                            variant="outline"
                            disabled={processing}
                        >
                            Batalkan impor
                        </Button>
                    )}
                </Form>
            </div>
        </Step>
    );
}

function PreviewItem({ row, columns }: { row: PreviewRow; columns: Column[] }) {
    const Icon =
        row.status === 'SALAH'
            ? XCircle
            : row.status === 'LEWATI'
              ? CircleSlash
              : CheckCircle2;
    const [first, ...rest] = columns;
    const details = rest
        .map((column) =>
            row.cells[column.key]
                ? `${column.label}: ${row.cells[column.key]}`
                : null,
        )
        .filter(Boolean)
        .join(' · ');

    return (
        <li className="space-y-2 p-3">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0 space-y-0.5">
                    <p className="font-medium break-words">
                        {row.cells[first.key] ?? (
                            <span className="italic">
                                ({first.label.toLowerCase()} kosong)
                            </span>
                        )}
                    </p>
                    <p className="text-sm break-words text-muted-foreground">
                        {details || '–'}
                    </p>
                </div>
                <div className="flex shrink-0 flex-wrap items-center gap-1.5">
                    <span className="text-xs text-muted-foreground">
                        Baris {row.line}
                    </span>
                    <Badge
                        variant={
                            row.status === 'SALAH'
                                ? 'destructive'
                                : row.status === 'LEWATI'
                                  ? 'secondary'
                                  : 'outline'
                        }
                    >
                        <Icon />
                        {STATUS_LABEL[row.status]}
                    </Badge>
                </div>
            </div>

            {row.errors.length > 0 && (
                <ul className="space-y-0.5 text-sm text-red-600 dark:text-red-400">
                    {row.errors.map((error, index) => (
                        <li key={index}>
                            <span className="font-medium">{error.label}:</span>{' '}
                            {error.message}
                        </li>
                    ))}
                </ul>
            )}

            {row.note && (
                <p className="text-sm text-muted-foreground">{row.note}</p>
            )}
        </li>
    );
}

function Step({
    number,
    title,
    children,
}: {
    number: number;
    title: string;
    children: React.ReactNode;
}) {
    return (
        <section className="space-y-3 rounded-xl border p-4">
            <h2 className="flex items-center gap-2 text-base font-medium">
                <span className="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs text-primary-foreground">
                    {number}
                </span>
                {title}
            </h2>
            {children}
        </section>
    );
}

function Notice({
    tone,
    children,
}: {
    tone: 'ok' | 'warning' | 'error';
    children: React.ReactNode;
}) {
    const className = {
        ok: 'border-emerald-600/30 bg-emerald-50 text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200',
        warning:
            'border-amber-600/30 bg-amber-50 text-amber-900 dark:bg-amber-950/40 dark:text-amber-200',
        error: 'border-red-600/30 bg-red-50 text-red-900 dark:bg-red-950/40 dark:text-red-200',
    }[tone];

    return (
        <p className={`rounded-lg border px-3 py-2 text-sm ${className}`}>
            {children}
        </p>
    );
}
