import { Form, Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    CircleAlert,
    CircleCheck,
    CircleX,
    Download,
    FileUp,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { formatDateTime } from '@/components/finance/online-order';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

type Option = { value: string; label: string };

type Column = {
    key: string;
    label: string;
    required: boolean;
    hint: string;
};

type RowStatus = 'SIAP' | 'PERINGATAN' | 'SALAH';

type ResultRow = {
    line: number;
    identifier: string;
    student: string | null;
    class: string | null;
    fee_type: string | null;
    value: string | null;
    starts: string | null;
    reason: string | null;
    previous: string | null;
    status: RowStatus;
    messages: string[];
};

type Preview = {
    rows: ResultRow[];
    ready: number;
    warnings: number;
    errors: number;
    created: number;
    replaced: number;
    apply: {
        changes: number;
        difference: number;
        skipped: number;
        skipped_rows: {
            student: string;
            description: string;
            reason: string;
        }[];
    };
};

type HistoryRow = {
    id: string;
    created_at: string;
    file_name: string;
    year: string | null;
    row_count: number;
    created_count: number;
    replaced_count: number;
    applied: boolean;
    invoices_changed: number;
    invoices_skipped: number;
    imported_by: string | null;
};

type Props = {
    organizations: Option[];
    organization: { id: string; name: string; code: string };
    years: Option[];
    yearId: string | null;
    pending: { name: string; year: string } | null;
    preview: Preview | null;
    history: HistoryRow[];
    columns: Column[];
    limits: { rows: number; kilobytes: number };
};

type Filter = 'ALL' | RowStatus;

const PAGE_SIZE = 50;
const BASE = '/keuangan/potongan/impor';

const number = new Intl.NumberFormat('id-ID');
const formatRupiah = (amount: number) => `Rp ${number.format(amount)}`;
const monthFormat = new Intl.DateTimeFormat('id-ID', {
    month: 'long',
    year: 'numeric',
});

function formatMonth(value: string): string {
    const [year, month] = value.split('-').map(Number);

    return monthFormat.format(new Date(year, month - 1, 1));
}

/**
 * Impor potongan massal (PRD-003 §27, FN-12): 1) pilih lembaga & tahun ajaran, unduh template, 2) unggah,
 * 3) pratinjau Siap/Peringatan/Salah + akibat "Terapkan ke tagihan yang sudah dibuat", simpan semua atau tidak.
 */
export default function DiscountImport({
    organizations,
    organization,
    years,
    yearId,
    pending,
    preview,
    history,
    columns,
    limits,
}: Props) {
    return (
        <>
            <Head title="Impor potongan" />

            <div className="flex w-full flex-1 flex-col gap-4 p-4">
                <Link
                    href={`/keuangan/potongan?lembaga=${encodeURIComponent(organization.id)}${yearId ? `&tahun=${encodeURIComponent(yearId)}` : ''}`}
                    className="flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-4" />
                    Potongan siswa
                </Link>

                <Heading
                    title="Impor potongan"
                    description="Atur potongan/beasiswa banyak siswa sekaligus untuk satu tahun ajaran. Setiap baris menjadi satu potongan siswa × jenis biaya; potongan yang sudah ada diganti."
                />

                <Step
                    number={1}
                    title="Pilih lembaga & tahun ajaran, unduh template"
                >
                    {organizations.length > 1 && (
                        <div className="grid max-w-md gap-1.5">
                            <Label htmlFor="discount-import-organization">
                                Lembaga
                            </Label>
                            <select
                                id="discount-import-organization"
                                value={organization.id}
                                onChange={(event) =>
                                    router.get(BASE, {
                                        lembaga: event.target.value,
                                    })
                                }
                                className={selectClass}
                            >
                                {organizations.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                    </option>
                                ))}
                            </select>
                        </div>
                    )}
                    {years.length === 0 ? (
                        <Notice tone="error">
                            Kalender akademik lembaga ini belum punya tahun
                            ajaran.
                        </Notice>
                    ) : (
                        <>
                            <div className="grid max-w-md gap-1.5">
                                <Label htmlFor="discount-import-year">
                                    Tahun ajaran
                                </Label>
                                <select
                                    id="discount-import-year"
                                    value={yearId ?? ''}
                                    disabled={pending !== null}
                                    onChange={(event) =>
                                        router.get(BASE, {
                                            lembaga: organization.id,
                                            tahun: event.target.value,
                                        })
                                    }
                                    className={selectClass}
                                >
                                    {years.map((item) => (
                                        <option
                                            key={item.value}
                                            value={item.value}
                                        >
                                            {item.label}
                                        </option>
                                    ))}
                                </select>
                                {pending && (
                                    <p className="text-xs text-muted-foreground">
                                        Batalkan impor yang sedang diperiksa
                                        untuk mengganti tahun ajaran.
                                    </p>
                                )}
                            </div>
                            <p className="text-sm text-muted-foreground">
                                Template berisi kode jenis biaya aktif dan
                                bulan-bulan tahun ajaran ini. Maks.{' '}
                                {number.format(limits.rows)} baris per file.
                            </p>
                            <Button variant="outline" asChild>
                                <a
                                    href={`${BASE}/template?lembaga=${encodeURIComponent(organization.id)}&tahun=${encodeURIComponent(yearId ?? '')}`}
                                >
                                    <Download />
                                    Unduh template .xlsx
                                </a>
                            </Button>
                        </>
                    )}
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

                {years.length > 0 && (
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
                                        value={organization.id}
                                    />
                                    <input
                                        type="hidden"
                                        name="academic_year_id"
                                        value={yearId ?? ''}
                                    />
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="discount-import-file">
                                            File .xlsx atau .csv untuk{' '}
                                            {organization.name},{' '}
                                            {years.find(
                                                (item) => item.value === yearId,
                                            )?.label ?? ''}{' '}
                                            (maks. {limits.kilobytes / 1024} MB)
                                        </Label>
                                        <input
                                            id="discount-import-file"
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
                                        Belum ada potongan yang disimpan pada
                                        langkah ini.
                                    </p>
                                </>
                            )}
                        </Form>
                    </Step>
                )}

                {pending && preview && (
                    <PreviewSection
                        key={`${pending.name}-${preview.ready}-${preview.errors}-${preview.warnings}`}
                        organizationName={organization.name}
                        fileName={pending.name}
                        yearName={pending.year}
                        preview={preview}
                    />
                )}

                <HistorySection history={history} />
            </div>
        </>
    );
}

function PreviewSection({
    organizationName,
    fileName,
    yearName,
    preview,
}: {
    organizationName: string;
    fileName: string;
    yearName: string;
    preview: Preview;
}) {
    const [filter, setFilter] = useState<Filter>(
        preview.errors > 0
            ? 'SALAH'
            : preview.warnings > 0
              ? 'PERINGATAN'
              : 'ALL',
    );
    const [limit, setLimit] = useState(PAGE_SIZE);
    const [confirmed, setConfirmed] = useState(false);
    const [apply, setApply] = useState(false);
    const rows = preview.rows.filter(
        (row) => filter === 'ALL' || row.status === filter,
    );
    const visible = rows.slice(0, limit);
    const total = preview.ready + preview.errors;
    const canSave =
        preview.errors === 0 &&
        preview.ready > 0 &&
        (preview.warnings === 0 || confirmed);

    return (
        <Step number={3} title="Pratinjau">
            <p className="text-sm break-words text-muted-foreground">
                File: <span className="font-medium">{fileName}</span> ·{' '}
                {yearName} — {number.format(total)} baris,{' '}
                {number.format(preview.ready)} potongan siap (
                {number.format(preview.created)} baru,{' '}
                {number.format(preview.replaced)} diganti).
            </p>

            {preview.errors > 0 ? (
                <Notice tone="error">
                    Ada {preview.errors} baris yang salah. Perbaiki di file,
                    lalu unggah ulang. Simpan hanya bisa bila semua baris benar.
                </Notice>
            ) : preview.warnings > 0 ? (
                <Notice tone="warning">
                    Semua baris bisa disimpan, tetapi {preview.warnings} baris
                    berperingatan. Periksa dulu, lalu centang konfirmasi di
                    bawah.
                </Notice>
            ) : (
                <Notice tone="ok">Semua baris siap disimpan.</Notice>
            )}

            <div className="grid grid-cols-[repeat(auto-fit,minmax(8rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                {(
                    [
                        { value: 'ALL', label: 'Semua', count: total },
                        {
                            value: 'SALAH',
                            label: 'Salah',
                            count: preview.errors,
                        },
                        {
                            value: 'PERINGATAN',
                            label: 'Peringatan',
                            count: preview.warnings,
                        },
                        {
                            value: 'SIAP',
                            label: 'Siap',
                            count: preview.ready - preview.warnings,
                        },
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
                            {preview.errors === 0 && preview.warnings > 0 && (
                                <label className="flex items-start gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        name="confirm_warnings"
                                        value="1"
                                        checked={confirmed}
                                        onChange={(event) =>
                                            setConfirmed(event.target.checked)
                                        }
                                        className="mt-0.5 size-4 shrink-0 accent-primary"
                                    />
                                    <span>
                                        Saya sudah memeriksa {preview.warnings}{' '}
                                        baris berperingatan dan tetap ingin
                                        menyimpannya.
                                    </span>
                                </label>
                            )}
                            {preview.errors === 0 && preview.ready > 0 && (
                                <div className="space-y-2 rounded-lg border p-3">
                                    <label className="flex items-start gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            name="apply"
                                            value="1"
                                            checked={apply}
                                            onChange={(event) =>
                                                setApply(event.target.checked)
                                            }
                                            className="mt-0.5 size-4 shrink-0 accent-primary"
                                        />
                                        <span>
                                            Terapkan juga ke tagihan yang sudah
                                            dibuat (sejak bulan mulai berlaku).
                                        </span>
                                    </label>
                                    <p className="text-xs break-words text-muted-foreground">
                                        {preview.apply.changes === 0 &&
                                        preview.apply.skipped === 0
                                            ? 'Belum ada tagihan terbit yang terpengaruh.'
                                            : `Bila dicentang: ${number.format(preview.apply.changes)} tagihan berubah (selisih ${formatRupiah(preview.apply.difference)})${preview.apply.skipped > 0 ? `, ${number.format(preview.apply.skipped)} dilewati` : ''}. Tanpa centang, potongan berlaku untuk tagihan yang dibuat sesudahnya.`}
                                    </p>
                                    {preview.apply.skipped_rows.length > 0 && (
                                        <details className="text-xs">
                                            <summary className="cursor-pointer text-muted-foreground">
                                                Tagihan yang dilewati
                                            </summary>
                                            <ul className="mt-1 space-y-0.5">
                                                {preview.apply.skipped_rows.map(
                                                    (item, index) => (
                                                        <li
                                                            key={`${item.student}-${item.description}-${index}`}
                                                            className="break-words"
                                                        >
                                                            {item.student} ·{' '}
                                                            {item.description} —{' '}
                                                            {item.reason}
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        </details>
                                    )}
                                </div>
                            )}
                            <InputError message={errors.save} />
                            <Button
                                type="submit"
                                disabled={!canSave || processing}
                                className="h-auto w-full py-2 whitespace-normal sm:w-auto"
                            >
                                {processing
                                    ? 'Menyimpan…'
                                    : `Simpan ${number.format(preview.ready)} potongan`}
                            </Button>
                            <p className="text-xs text-muted-foreground">
                                {preview.errors === 0
                                    ? `Semua potongan disimpan sekaligus untuk ${organizationName}. Bila satu baris gagal, tidak ada yang disimpan.`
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
    const details = [
        row.fee_type,
        row.value,
        row.starts
            ? `mulai ${formatMonth(row.starts)}`
            : row.value && 'seluruh tahun',
    ]
        .filter(Boolean)
        .join(' · ');
    const icon = {
        SIAP: (
            <CircleCheck className="mt-0.5 size-4 shrink-0 text-emerald-600" />
        ),
        PERINGATAN: (
            <CircleAlert className="mt-0.5 size-4 shrink-0 text-amber-600" />
        ),
        SALAH: <CircleX className="mt-0.5 size-4 shrink-0 text-destructive" />,
    }[row.status];

    return (
        <li className="flex gap-3 px-3 py-2.5">
            {icon}
            <div className="min-w-0 flex-1 space-y-0.5">
                <p className="text-sm">
                    <span className="text-muted-foreground">
                        Baris {row.line} ·{' '}
                    </span>
                    <span className="font-medium break-words">
                        {row.student ?? (row.identifier || '(tanpa NIS)')}
                    </span>
                    {row.student && (
                        <span className="text-muted-foreground">
                            {' '}
                            ({row.identifier}
                            {row.class ? ` · ${row.class}` : ''})
                        </span>
                    )}
                </p>
                {row.reason && (
                    <p className="text-sm break-words">{row.reason}</p>
                )}
                {details && (
                    <p className="text-xs break-words text-muted-foreground">
                        {details}
                    </p>
                )}
                {row.messages.map((message) => (
                    <p
                        key={message}
                        className={`text-sm break-words ${row.status === 'SALAH' ? 'text-destructive' : 'text-amber-700 dark:text-amber-300'}`}
                    >
                        {message}
                    </p>
                ))}
            </div>
        </li>
    );
}

function HistorySection({ history }: { history: HistoryRow[] }) {
    return (
        <section className="space-y-3 rounded-xl border p-4">
            <h2 className="text-base font-medium">Riwayat impor</h2>
            {history.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Belum ada impor potongan untuk lembaga ini.
                </p>
            ) : (
                <ul className="divide-y rounded-lg border">
                    {history.map((item) => (
                        <li key={item.id} className="space-y-0.5 px-3 py-2.5">
                            <p className="text-sm">
                                <span className="font-medium break-words">
                                    {item.file_name}
                                </span>{' '}
                                <span className="text-muted-foreground">
                                    · {formatDateTime(item.created_at)}
                                </span>
                            </p>
                            <p className="text-xs break-words text-muted-foreground">
                                {item.year && `${item.year} · `}
                                {number.format(item.row_count)} potongan (
                                {number.format(item.created_count)} baru,{' '}
                                {number.format(item.replaced_count)} diganti)
                                {item.applied
                                    ? ` · ${number.format(item.invoices_changed)} tagihan disesuaikan${item.invoices_skipped > 0 ? `, ${item.invoices_skipped} dilewati` : ''}`
                                    : ' · tagihan terbit tidak diubah'}
                                {item.imported_by &&
                                    ` · oleh ${item.imported_by}`}
                            </p>
                        </li>
                    ))}
                </ul>
            )}
            <p className="text-xs text-muted-foreground">
                Ubah atau hapus potongan hasil impor satu per satu di halaman
                Potongan siswa.
            </p>
        </section>
    );
}

function Step({
    number: stepNumber,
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
                    {stepNumber}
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
            'border-amber-600/30 bg-amber-50 text-amber-950 dark:bg-amber-950/40 dark:text-amber-100',
        error: 'border-red-600/30 bg-red-50 text-red-900 dark:bg-red-950/40 dark:text-red-200',
    }[tone];

    return (
        <p className={`rounded-lg border px-3 py-2 text-sm ${className}`}>
            {children}
        </p>
    );
}
