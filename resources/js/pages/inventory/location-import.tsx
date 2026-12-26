import { Form, Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    CircleCheck,
    CircleX,
    Download,
    FileUp,
    TriangleAlert,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import type { Option } from '@/components/inventory/asset';
import { formatNumber } from '@/components/inventory/format';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

type Column = {
    key: string;
    label: string;
    required: boolean;
    hint: string;
};

type Status = 'ready' | 'warning' | 'error';

type ResultRow = {
    line: number;
    path: string;
    room: string;
    type: string;
    pic: string;
    status: Status;
    changes: string[];
    notes: string[];
};

type Summary = {
    buildings: number;
    floors: number;
    rooms: number;
    pics_assigned: number;
    pics_replaced: number;
    unchanged: number;
};

type Preview = {
    rows: ResultRow[];
    ready: number;
    warnings: number;
    errors: number;
    summary: Summary;
};

type Props = {
    owners: Option[];
    owner: { id: string; name: string; code: string };
    pending: { name: string } | null;
    preview: Preview | null;
    columns: Column[];
    limits: { rows: number; kilobytes: number };
};

type Filter = 'ALL' | Status;

const PAGE_SIZE = 50;
const BASE = '/sarpras/lokasi/impor';

/**
 * Impor lokasi & PIC ruangan (PRD-013 §19, OD-IV-65 s.d. OD-IV-68): 1) pilih lembaga & unduh template, 2) unggah,
 * 3) pratinjau Siap/Peringatan/Salah dengan ringkasan perubahan, simpan semua atau tidak.
 */
export default function LocationImport({
    owners,
    owner,
    pending,
    preview,
    columns,
    limits,
}: Props) {
    return (
        <>
            <Head title="Impor lokasi & PIC ruangan" />

            <div className="flex w-full flex-1 flex-col gap-4 p-4">
                <Link
                    href={`/sarpras/lokasi?lembaga=${encodeURIComponent(owner.id)}`}
                    className="flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-4" />
                    Lokasi & PIC ruangan
                </Link>

                <Heading
                    title="Impor lokasi & PIC ruangan"
                    description="Satu baris = satu ruangan. Gedung dan lantai yang belum ada dibuat otomatis; lokasi yang sudah ada dipakai apa adanya."
                />

                <Step number={1} title="Pilih lembaga & unduh template">
                    {owners.length > 1 && (
                        <div className="grid max-w-md gap-1.5">
                            <Label htmlFor="import-owner">
                                Lembaga pemilik
                            </Label>
                            <select
                                id="import-owner"
                                value={owner.id}
                                onChange={(event) =>
                                    router.get(BASE, {
                                        lembaga: event.target.value,
                                    })
                                }
                                className={selectClass}
                            >
                                {owners.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}
                    <p className="text-sm text-muted-foreground">
                        Template berisi daftar jenis ruang dan lokasi yang sudah
                        ada di pohon {owner.name}. Maks.{' '}
                        {formatNumber(limits.rows)} baris per file. Kamar asrama
                        dibuat lewat Dari asrama, bukan impor.
                    </p>
                    <Button variant="outline" asChild>
                        <a
                            href={`${BASE}/template?lembaga=${encodeURIComponent(owner.id)}`}
                        >
                            <Download />
                            Unduh template .xlsx
                        </a>
                    </Button>
                    <details className="text-sm">
                        <summary className="cursor-pointer text-muted-foreground">
                            Arti kolom
                        </summary>
                        <ul className="mt-2 space-y-1">
                            {columns.map((column) => (
                                <li key={column.key}>
                                    <span className="font-mono text-xs">
                                        {column.key}
                                    </span>
                                    {column.required && (
                                        <span className="text-destructive">
                                            {' '}
                                            *
                                        </span>
                                    )}{' '}
                                    — {column.hint}
                                </li>
                            ))}
                        </ul>
                    </details>
                </Step>

                <Step number={2} title="Unggah file">
                    <Form
                        action={BASE}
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
                                    value={owner.id}
                                />
                                <div className="grid gap-1.5">
                                    <Label htmlFor="import-file">
                                        File .xlsx atau .csv untuk {owner.name}{' '}
                                        (maks. {limits.kilobytes / 1024} MB)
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
                                <Button type="submit" disabled={processing}>
                                    <FileUp />
                                    {processing
                                        ? 'Memeriksa…'
                                        : pending
                                          ? 'Ganti file & periksa'
                                          : 'Unggah & periksa'}
                                </Button>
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
                        key={`${pending.name}-${preview.ready}-${preview.warnings}-${preview.errors}`}
                        ownerName={owner.name}
                        pending={pending}
                        preview={preview}
                    />
                )}
            </div>
        </>
    );
}

function PreviewSection({
    ownerName,
    pending,
    preview,
}: {
    ownerName: string;
    pending: { name: string };
    preview: Preview;
}) {
    const [filter, setFilter] = useState<Filter>(
        preview.errors > 0 ? 'error' : preview.warnings > 0 ? 'warning' : 'ALL',
    );
    const [limit, setLimit] = useState(PAGE_SIZE);
    const rows = preview.rows.filter(
        (row) => filter === 'ALL' || row.status === filter,
    );
    const visible = rows.slice(0, limit);
    const total = preview.ready + preview.warnings + preview.errors;
    const canSave = preview.errors === 0 && total > 0;
    const { summary } = preview;
    const pics = summary.pics_assigned + summary.pics_replaced;

    return (
        <Step number={3} title="Pratinjau">
            <p className="text-sm break-words text-muted-foreground">
                File: <span className="font-medium">{pending.name}</span> —{' '}
                {formatNumber(total)} baris.
            </p>

            <dl className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6">
                {(
                    [
                        ['Gedung baru', summary.buildings],
                        ['Lantai baru', summary.floors],
                        ['Ruangan baru', summary.rooms],
                        ['PIC ditugaskan', summary.pics_assigned],
                        ['PIC diganti', summary.pics_replaced],
                        ['Tanpa perubahan', summary.unchanged],
                    ] as const
                ).map(([label, count]) => (
                    <div key={label} className="rounded-lg border px-3 py-2">
                        <dt className="text-xs text-muted-foreground">
                            {label}
                        </dt>
                        <dd className="text-lg font-semibold">
                            {formatNumber(count)}
                        </dd>
                    </div>
                ))}
            </dl>

            {preview.errors > 0 ? (
                <Notice tone="error">
                    Ada {preview.errors} baris yang salah. Perbaiki di file,
                    lalu unggah ulang. Simpan hanya bisa bila semua baris benar.
                </Notice>
            ) : preview.warnings > 0 ? (
                <Notice tone="warning">
                    {preview.warnings} baris berperingatan (mis. nama lokasi di
                    file berbeda, atau PIC lama akan diganti). Periksa dulu;
                    baris ini tetap bisa disimpan.
                </Notice>
            ) : (
                <Notice tone="ok">Semua baris siap disimpan.</Notice>
            )}

            <div className="grid grid-cols-[repeat(auto-fit,minmax(8rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                {(
                    [
                        { value: 'ALL', label: 'Semua', count: total },
                        {
                            value: 'error',
                            label: 'Salah',
                            count: preview.errors,
                        },
                        {
                            value: 'warning',
                            label: 'Peringatan',
                            count: preview.warnings,
                        },
                        { value: 'ready', label: 'Siap', count: preview.ready },
                    ] as const
                ).map((item) => (
                    <Button
                        key={item.value}
                        type="button"
                        size="sm"
                        variant={filter === item.value ? 'default' : 'outline'}
                        aria-pressed={filter === item.value}
                        onClick={() => {
                            setFilter(item.value);
                            setLimit(PAGE_SIZE);
                        }}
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
                        <PreviewItem key={row.line} row={row} />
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
                    action={`${BASE}/simpan`}
                    method="post"
                    options={{ preserveScroll: true }}
                    className="space-y-3"
                >
                    {({ processing, errors }) => (
                        <>
                            <InputError message={errors.save} />
                            <Button
                                type="submit"
                                disabled={!canSave || processing}
                                className="h-auto w-full py-2 whitespace-normal sm:w-auto"
                            >
                                {processing
                                    ? 'Menyimpan…'
                                    : `Simpan ${formatNumber(summary.buildings + summary.floors + summary.rooms)} lokasi baru & ${formatNumber(pics)} PIC`}
                            </Button>
                            <p className="text-xs text-muted-foreground">
                                {canSave
                                    ? `Semua baris disimpan sekaligus untuk ${ownerName}. Bila satu baris gagal, tidak ada yang disimpan.`
                                    : 'Simpan tersedia setelah semua baris benar.'}
                            </p>
                        </>
                    )}
                </Form>

                {/* Form terpisah: form HTML tidak boleh bersarang. */}
                <Form
                    action={`${BASE}/batal`}
                    method="post"
                    options={{ preserveScroll: true }}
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

function PreviewItem({ row }: { row: ResultRow }) {
    const details = [row.room, row.type, row.pic && `PIC ${row.pic}`]
        .filter(Boolean)
        .join(' · ');

    return (
        <li className="flex gap-3 px-3 py-2.5">
            {row.status === 'ready' ? (
                <CircleCheck className="mt-0.5 size-4 shrink-0 text-emerald-600" />
            ) : row.status === 'warning' ? (
                <TriangleAlert className="mt-0.5 size-4 shrink-0 text-amber-600" />
            ) : (
                <CircleX className="mt-0.5 size-4 shrink-0 text-destructive" />
            )}
            <div className="min-w-0 flex-1 space-y-0.5">
                <p className="text-sm">
                    {row.line > 0 && (
                        <span className="text-muted-foreground">
                            Baris {row.line} ·{' '}
                        </span>
                    )}
                    <span className="font-mono font-medium break-words">
                        {row.path || '(tanpa kode)'}
                    </span>
                </p>
                {details && (
                    <p className="text-xs break-words text-muted-foreground">
                        {details}
                    </p>
                )}
                {row.changes.length > 0 && (
                    <p className="text-xs break-words">
                        {row.changes.join(' · ')}
                    </p>
                )}
                {row.notes.map((note) => (
                    <p
                        key={note}
                        className={`text-sm break-words ${row.status === 'error' ? 'text-destructive' : 'text-amber-700 dark:text-amber-300'}`}
                    >
                        {note}
                    </p>
                ))}
            </div>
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
    children: ReactNode;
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
    children: ReactNode;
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
