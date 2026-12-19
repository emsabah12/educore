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
    description: string | null;
    amount: number | null;
    billed_on: string | null;
    due_date: string | null;
    status: RowStatus;
    messages: string[];
};

type Preview = {
    rows: ResultRow[];
    ready: number;
    warnings: number;
    errors: number;
    total: number;
};

type HistoryRow = {
    id: string;
    created_at: string;
    file_name: string;
    invoice_count: number;
    total_amount: number;
    imported_by: string | null;
    voided: number;
    paid: number;
};

type Props = {
    organizations: Option[];
    organization: { id: string; name: string; code: string };
    pending: { name: string } | null;
    preview: Preview | null;
    history: HistoryRow[];
    columns: Column[];
    limits: { rows: number; kilobytes: number };
};

type Filter = 'ALL' | RowStatus;

const PAGE_SIZE = 50;
const BASE = '/keuangan/tunggakan-awal/impor';

const number = new Intl.NumberFormat('id-ID');
const formatRupiah = (amount: number) => `Rp ${number.format(amount)}`;
const dateFormat = new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium' });

function formatDate(value: string): string {
    const [year, month, day] = value.split('-').map(Number);

    return dateFormat.format(new Date(year, month - 1, day));
}

/**
 * Impor tunggakan awal massal (PRD-003 §23, FN-9b): 1) pilih lembaga & unduh template, 2) unggah, 3) pratinjau
 * Siap/Peringatan/Salah, simpan semua atau tidak. Satu baris = satu tagihan bertanda "Tunggakan awal".
 */
export default function OpeningImport({
    organizations,
    organization,
    pending,
    preview,
    history,
    columns,
    limits,
}: Props) {
    return (
        <>
            <Head title="Impor tunggakan awal" />

            <div className="flex w-full flex-1 flex-col gap-4 p-4">
                <Link
                    href={`/keuangan/tagihan?lembaga=${encodeURIComponent(organization.id)}`}
                    className="flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft className="size-4" />
                    Tagihan
                </Link>

                <Heading
                    title="Impor tunggakan awal"
                    description="Masukkan tunggakan dari masa sebelum memakai EduCore (buku atau Excel lama) untuk banyak siswa sekaligus. Setiap baris menjadi satu tagihan bertanda Tunggakan awal yang bisa dibayar di Kasir."
                />

                <Step number={1} title="Pilih lembaga & unduh template">
                    {organizations.length > 1 && (
                        <div className="grid max-w-md gap-1.5">
                            <Label htmlFor="opening-import-organization">
                                Lembaga
                            </Label>
                            <select
                                id="opening-import-organization"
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
                    <p className="text-sm text-muted-foreground">
                        Template berisi daftar kode jenis biaya. Maks.{' '}
                        {number.format(limits.rows)} baris per file. Tanggal
                        tagihan sebelum tanggal mulai pembukuan masuk ke saldo
                        awal piutang siswa.
                    </p>
                    <Button variant="outline" asChild>
                        <a
                            href={`${BASE}/template?lembaga=${encodeURIComponent(organization.id)}`}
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
                                    value={organization.id}
                                />
                                <div className="grid gap-1.5">
                                    <Label htmlFor="opening-import-file">
                                        File .xlsx atau .csv untuk{' '}
                                        {organization.name} (maks.{' '}
                                        {limits.kilobytes / 1024} MB)
                                    </Label>
                                    <input
                                        id="opening-import-file"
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
                                    Belum ada tagihan yang dicatat pada langkah
                                    ini.
                                </p>
                            </>
                        )}
                    </Form>
                </Step>

                {pending && preview && (
                    <PreviewSection
                        key={`${pending.name}-${preview.ready}-${preview.errors}-${preview.warnings}`}
                        organizationName={organization.name}
                        fileName={pending.name}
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
    preview,
}: {
    organizationName: string;
    fileName: string;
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
                File: <span className="font-medium">{fileName}</span> —{' '}
                {number.format(total)} baris, {number.format(preview.ready)}{' '}
                tunggakan awal siap ({formatRupiah(preview.total)}).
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
                            <InputError message={errors.save} />
                            <Button
                                type="submit"
                                disabled={!canSave || processing}
                                className="h-auto w-full py-2 whitespace-normal sm:w-auto"
                            >
                                {processing
                                    ? 'Menyimpan…'
                                    : `Simpan ${number.format(preview.ready)} tunggakan awal`}
                            </Button>
                            <p className="text-xs text-muted-foreground">
                                {preview.errors === 0
                                    ? `Semua tunggakan awal dicatat sekaligus untuk ${organizationName}. Bila satu baris gagal, tidak ada yang disimpan.`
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
        row.amount !== null && formatRupiah(row.amount),
        row.billed_on && `tanggal ${formatDate(row.billed_on)}`,
        row.due_date &&
            row.due_date !== row.billed_on &&
            `jatuh tempo ${formatDate(row.due_date)}`,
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
                {row.description && (
                    <p className="text-sm break-words">{row.description}</p>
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
                    Belum ada impor tunggakan awal untuk lembaga ini.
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
                                {number.format(item.invoice_count)} tunggakan
                                awal · {formatRupiah(item.total_amount)}
                                {item.paid > 0 && ` · ${item.paid} sudah lunas`}
                                {item.imported_by &&
                                    ` · oleh ${item.imported_by}`}
                            </p>
                            {item.voided > 0 && (
                                <p className="text-xs text-destructive">
                                    {item.voided} tagihan sudah dibatalkan
                                    sesudahnya.
                                </p>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            <p className="text-xs text-muted-foreground">
                Koreksi tunggakan awal hasil impor dilakukan satu per satu di
                halaman Tagihan (Batalkan tagihan).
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
