import { Form, router } from '@inertiajs/react';
import {
    Ban,
    CircleAlert,
    CircleCheck,
    CircleHelp,
    CircleMinus,
    CircleX,
    Copy,
    FileUp,
    Trash2,
    Undo2,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { formatDateTime } from '@/components/finance/online-order';
import { StudentSearch } from '@/components/finance/student-search';
import type { StudentHit } from '@/components/finance/student-search';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

/*
 * Impor mutasi Bank BJB / buku besar Sitrendi (PRD-003 §22.2, FN-8b-1): unggah, pratinjau per baris uang masuk,
 * pilih siswa untuk baris yang belum dikenali (bisa diingat sebagai pemetaan), lalu simpan semua sekaligus.
 */

export type MutationStatus =
    | 'SIAP'
    | 'PERINGATAN'
    | 'SALAH'
    | 'PERLU_DIPILIH'
    | 'BUKAN'
    | 'LEWATI'
    | 'SUDAH'
    | 'LAIN';

export type MutationRow = {
    key: string;
    line: number;
    date: string | null;
    amount: number;
    reference: string;
    description: string;
    payer: string | null;
    student_name: string | null;
    virtual_account: string | null;
    account: string | null;
    status: MutationStatus;
    match: 'PEMETAAN' | 'NAMA' | 'SARAN' | 'PILIHAN' | null;
    student: string | null;
    class: string | null;
    enrollment_id: string | null;
    allocations: string[];
    messages: string[];
    remember_options: Record<string, string>;
    remember: string | null;
    decided: boolean;
};

export type MutationPreview = {
    source: 'BJB' | 'SITRENDI';
    source_label: string;
    account: string | null;
    period: string | null;
    fee_type: string | null;
    rows: MutationRow[];
    counts: Record<MutationStatus, number>;
    total: number;
    skipped_count: number;
    skipped_amount: number;
};

export type AliasRow = {
    id: string;
    source: string;
    key_type: string;
    key_label: string;
    key_value: string;
    enrollment_id: string;
    student: string;
    class: string | null;
    created_at: string;
};

type Option = { value: string; label: string };

const BASE = '/keuangan/pembayaran/impor';
const PAGE_SIZE = 50;

const number = new Intl.NumberFormat('id-ID');
const formatRupiah = (amount: number) => `Rp ${number.format(amount)}`;
const dateFormat = new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium' });

function formatDate(value: string): string {
    const [year, month, day] = value.split('-').map(Number);

    return dateFormat.format(new Date(year, month - 1, day));
}

const STATUS_LABEL: Record<MutationStatus, string> = {
    SIAP: 'Siap',
    PERINGATAN: 'Peringatan',
    SALAH: 'Salah',
    PERLU_DIPILIH: 'Perlu dipilih',
    BUKAN: 'Bukan pembayaran siswa',
    LEWATI: 'Dilewati',
    SUDAH: 'Sudah diimpor',
    LAIN: 'Lembaga lain',
};

const MATCH_LABEL = {
    PEMETAAN: 'dari pemetaan',
    NAMA: 'nama santri cocok',
    SARAN: 'saran dari nama orang tua/wali',
    PILIHAN: 'dipilih',
} as const;

const FILTER_ORDER: MutationStatus[] = [
    'PERLU_DIPILIH',
    'SALAH',
    'PERINGATAN',
    'SIAP',
    'SUDAH',
    'BUKAN',
    'LEWATI',
    'LAIN',
];

export function MutationUploadForm({
    organization,
    feeTypes,
    defaultFeeType,
    hasPending,
    limits,
}: {
    organization: { id: string; name: string };
    feeTypes: Option[];
    defaultFeeType: string;
    hasPending: boolean;
    limits: { mutation_rows: number; kilobytes: number };
}) {
    const initialFeeType = feeTypes.some(
        (item) => item.value === defaultFeeType,
    )
        ? defaultFeeType
        : (feeTypes[0]?.value ?? '');

    return (
        <Form
            action={`${BASE}/mutasi`}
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
                    <p className="text-sm text-muted-foreground">
                        Unggah file Excel mutasi rekening Bank BJB atau laporan
                        buku besar Sitrendi apa adanya; jenisnya dikenali
                        otomatis. Hanya uang masuk yang dibaca (maks.{' '}
                        {number.format(limits.mutation_rows)} baris).
                    </p>
                    <div className="grid max-w-md gap-1.5">
                        <Label htmlFor="mutation-fee-type">
                            Bayar ke jenis biaya
                        </Label>
                        <select
                            id="mutation-fee-type"
                            name="fee_type"
                            defaultValue={initialFeeType}
                            className={selectClass}
                            required
                        >
                            {feeTypes.map((item) => (
                                <option key={item.value} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                        </select>
                        <p className="text-xs text-muted-foreground">
                            Uang dialokasikan ke tagihan jenis ini yang belum
                            lunas, mulai yang paling lama.
                        </p>
                        <InputError message={errors.fee_type} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="mutation-file">
                            File mutasi .xlsx untuk {organization.name} (maks.{' '}
                            {limits.kilobytes / 1024} MB)
                        </Label>
                        <input
                            id="mutation-file"
                            name="file"
                            type="file"
                            accept=".xlsx"
                            required
                            className="block w-full text-sm file:mr-3 file:rounded-md file:border file:border-input file:bg-transparent file:px-3 file:py-1.5 file:text-sm"
                        />
                        <InputError message={errors.file} />
                    </div>
                    <Button type="submit" disabled={processing}>
                        <FileUp />
                        {processing
                            ? 'Memeriksa…'
                            : hasPending
                              ? 'Ganti file & periksa'
                              : 'Unggah & periksa'}
                    </Button>
                    <p className="text-xs text-muted-foreground">
                        Belum ada pembayaran yang dicatat pada langkah ini.
                    </p>
                </>
            )}
        </Form>
    );
}

export function MutationPreviewSection({
    organization,
    fileName,
    preview,
}: {
    organization: { id: string; name: string };
    fileName: string;
    preview: MutationPreview;
}) {
    const counts = preview.counts;
    const saveCount = counts.SIAP + counts.PERINGATAN;
    const [filter, setFilter] = useState<MutationStatus | 'ALL'>(
        counts.PERLU_DIPILIH > 0
            ? 'PERLU_DIPILIH'
            : counts.SALAH > 0
              ? 'SALAH'
              : counts.PERINGATAN > 0
                ? 'PERINGATAN'
                : 'ALL',
    );
    const [limit, setLimit] = useState(PAGE_SIZE);
    const [confirmed, setConfirmed] = useState(false);
    const [bulkBusy, setBulkBusy] = useState(false);
    const rows = preview.rows.filter(
        (row) => filter === 'ALL' || row.status === filter,
    );
    const visible = rows.slice(0, limit);
    const blocked = counts.PERLU_DIPILIH > 0 || counts.SALAH > 0;
    const canSave =
        !blocked && saveCount > 0 && (counts.PERINGATAN === 0 || confirmed);

    const bulk = (action: 'LEWATI' | 'BUKAN') =>
        router.post(
            `${BASE}/pilih-massal`,
            { action },
            {
                preserveScroll: true,
                onStart: () => setBulkBusy(true),
                onFinish: () => setBulkBusy(false),
            },
        );

    return (
        <section className="space-y-3 rounded-xl border p-4">
            <h2 className="flex items-center gap-2 text-base font-medium">
                <span className="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary text-xs text-primary-foreground">
                    3
                </span>
                Pratinjau {preview.source_label}
            </h2>

            <div className="space-y-0.5 text-sm break-words text-muted-foreground">
                <p>
                    File: <span className="font-medium">{fileName}</span>
                    {preview.account && <> · Rekening {preview.account}</>}
                    {preview.period && <> · {preview.period}</>}
                </p>
                <p>
                    {number.format(preview.rows.length)} baris uang masuk ·
                    dibayarkan ke {preview.fee_type ?? '(jenis biaya hilang)'}
                    {preview.skipped_count > 0 &&
                        ` · ${number.format(preview.skipped_count)} baris uang keluar/penarikan diabaikan (${formatRupiah(preview.skipped_amount)})`}
                </p>
                <p>
                    Siap disimpan: {number.format(saveCount)} pembayaran (
                    {formatRupiah(preview.total)}).
                </p>
            </div>

            {counts.PERLU_DIPILIH > 0 ? (
                <Notice tone="warning">
                    {counts.PERLU_DIPILIH} baris belum dikenali siswanya. Pilih
                    siswanya, atau tandai Bukan pembayaran siswa / Lewati.
                </Notice>
            ) : counts.SALAH > 0 ? (
                <Notice tone="error">
                    Ada {counts.SALAH} baris salah (mis. melebihi sisa tagihan).
                    Pilih siswa lain atau ubah menjadi Lewati.
                </Notice>
            ) : saveCount === 0 ? (
                <Notice tone="warning">
                    Tidak ada pembayaran siswa yang bisa disimpan dari file ini.
                </Notice>
            ) : counts.PERINGATAN > 0 ? (
                <Notice tone="warning">
                    {counts.PERINGATAN} baris berperingatan. Periksa dulu, lalu
                    centang konfirmasi di bawah.
                </Notice>
            ) : (
                <Notice tone="ok">Semua pembayaran siswa siap disimpan.</Notice>
            )}

            <div className="flex flex-wrap gap-2">
                <FilterButton
                    active={filter === 'ALL'}
                    onClick={() => {
                        setFilter('ALL');
                        setLimit(PAGE_SIZE);
                    }}
                >
                    Semua ({preview.rows.length})
                </FilterButton>
                {FILTER_ORDER.filter((status) => counts[status] > 0).map(
                    (status) => (
                        <FilterButton
                            key={status}
                            active={filter === status}
                            onClick={() => {
                                setFilter(status);
                                setLimit(PAGE_SIZE);
                            }}
                        >
                            {STATUS_LABEL[status]} ({counts[status]})
                        </FilterButton>
                    ),
                )}
            </div>

            {counts.PERLU_DIPILIH > 1 && (
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        disabled={bulkBusy}
                        onClick={() => bulk('LEWATI')}
                    >
                        Lewati semua yang perlu dipilih
                    </Button>
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        disabled={bulkBusy}
                        onClick={() => bulk('BUKAN')}
                    >
                        Tandai semua bukan pembayaran siswa
                    </Button>
                </div>
            )}

            {visible.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Tidak ada baris dengan status ini.
                </p>
            ) : (
                <ul className="divide-y rounded-lg border">
                    {visible.map((row) => (
                        <MutationItem
                            key={row.key}
                            row={row}
                            organizationId={organization.id}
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
                    action={`${BASE}/simpan`}
                    method="post"
                    options={{ preserveScroll: true }}
                    className="space-y-3"
                >
                    {({ processing, errors }) => (
                        <>
                            {!blocked && counts.PERINGATAN > 0 && (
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
                                        Saya sudah memeriksa {counts.PERINGATAN}{' '}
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
                                    : `Simpan ${number.format(saveCount)} pembayaran`}
                            </Button>
                            <p className="text-xs text-muted-foreground">
                                {blocked
                                    ? 'Simpan tersedia setelah semua baris dipilih dan tidak ada yang salah.'
                                    : `Semua pembayaran dicatat sekaligus untuk ${organization.name} sebagai Transfer, masing-masing dengan kuitansi bernomor dan nomor referensi dari file. Pemetaan yang dicentang "ingat" ikut disimpan. Bila satu baris gagal, tidak ada yang disimpan.`}
                            </p>
                        </>
                    )}
                </Form>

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
        </section>
    );
}

function MutationItem({
    row,
    organizationId,
}: {
    row: MutationRow;
    organizationId: string;
}) {
    const [choosing, setChoosing] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const canChoose = row.status !== 'SUDAH';

    const decide = (data: Record<string, string | null>) =>
        router.post(
            `${BASE}/pilih`,
            { key: row.key, ...data },
            {
                preserveScroll: true,
                onStart: () => {
                    setBusy(true);
                    setError(null);
                },
                onError: (errors) =>
                    setError(
                        Object.values(errors)[0] ?? 'Pilihan gagal disimpan.',
                    ),
                onSuccess: () => setChoosing(false),
                onFinish: () => setBusy(false),
            },
        );

    const who = [
        row.student_name && `Santri: ${row.student_name}`,
        row.payer && `Pengirim: ${row.payer}`,
        row.virtual_account && `VA ${row.virtual_account}`,
        row.account && `Rek. ${row.account}`,
    ]
        .filter(Boolean)
        .join(' · ');
    const tone =
        row.status === 'SALAH'
            ? 'text-destructive'
            : row.status === 'PERINGATAN' || row.status === 'PERLU_DIPILIH'
              ? 'text-amber-700 dark:text-amber-300'
              : 'text-muted-foreground';

    return (
        <li className="flex gap-3 px-3 py-2.5">
            <StatusIcon status={row.status} />
            <div className="min-w-0 flex-1 space-y-1">
                <p className="text-sm">
                    <span className="text-muted-foreground">
                        {row.date ? formatDate(row.date) : 'Tanggal ?'} ·{' '}
                    </span>
                    <span className="font-medium">
                        {formatRupiah(row.amount)}
                    </span>
                    <span className="text-muted-foreground">
                        {' '}
                        · {STATUS_LABEL[row.status]}
                    </span>
                </p>
                {row.student && (
                    <p className="text-sm break-words">
                        → <span className="font-medium">{row.student}</span>
                        {row.class && (
                            <span className="text-muted-foreground">
                                {' '}
                                ({row.class})
                            </span>
                        )}
                        {row.match && (
                            <span className="text-xs text-muted-foreground">
                                {' '}
                                · {MATCH_LABEL[row.match]}
                            </span>
                        )}
                        {row.remember && (
                            <span className="text-xs text-muted-foreground">
                                {' '}
                                · akan diingat
                            </span>
                        )}
                    </p>
                )}
                {who && (
                    <p className="text-xs break-words text-muted-foreground">
                        {who}
                    </p>
                )}
                <p className="text-xs break-all text-muted-foreground">
                    Ref. {row.reference} · {row.description}
                </p>
                {row.allocations.length > 0 && (
                    <p className="text-xs break-words text-muted-foreground">
                        Melunasi: {row.allocations.join(', ')}
                    </p>
                )}
                {row.messages.map((message) => (
                    <p key={message} className={`text-sm break-words ${tone}`}>
                        {message}
                    </p>
                ))}

                {canChoose && !choosing && (
                    <div className="flex flex-wrap gap-2 pt-1">
                        <Button
                            type="button"
                            size="sm"
                            variant={
                                row.status === 'PERLU_DIPILIH'
                                    ? 'default'
                                    : 'outline'
                            }
                            disabled={busy}
                            onClick={() => setChoosing(true)}
                        >
                            {row.student ? 'Ganti siswa' : 'Pilih siswa'}
                        </Button>
                        {row.status !== 'BUKAN' && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={busy}
                                onClick={() => decide({ action: 'BUKAN' })}
                            >
                                <Ban />
                                Bukan pembayaran siswa
                            </Button>
                        )}
                        {row.status !== 'LEWATI' && (
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={busy}
                                onClick={() => decide({ action: 'LEWATI' })}
                            >
                                Lewati
                            </Button>
                        )}
                        {row.decided && (
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                disabled={busy}
                                onClick={() => decide({ action: 'OTOMATIS' })}
                            >
                                <Undo2 />
                                Kembalikan otomatis
                            </Button>
                        )}
                    </div>
                )}

                {choosing && (
                    <ChooseStudent
                        row={row}
                        organizationId={organizationId}
                        busy={busy}
                        onCancel={() => setChoosing(false)}
                        onChoose={(student, remember) =>
                            decide({
                                action: 'SISWA',
                                enrollment_id: student.enrollment_id,
                                remember,
                            })
                        }
                    />
                )}
                {error && <InputError message={error} />}
            </div>
        </li>
    );
}

function ChooseStudent({
    row,
    organizationId,
    busy,
    onCancel,
    onChoose,
}: {
    row: MutationRow;
    organizationId: string;
    busy: boolean;
    onCancel: () => void;
    onChoose: (student: StudentHit, remember: string | null) => void;
}) {
    const options = Object.entries(row.remember_options);
    // Bawaan: ingat kunci yang paling pasti (urutan dari server: nomor dulu, lalu nama).
    const [remember, setRemember] = useState<string>(options[0]?.[0] ?? '');
    const [student, setStudent] = useState<StudentHit | null>(null);

    return (
        <div className="space-y-3 rounded-lg border bg-muted/30 p-3">
            <StudentSearch
                id={`mutation-student-${row.line}`}
                url="/keuangan/kasir/cari"
                organizationId={organizationId}
                onSelect={setStudent}
            />
            {student && (
                <p className="text-sm">
                    Dipilih: <span className="font-medium">{student.name}</span>
                    {student.class && ` (${student.class})`}
                    {student.active === false && (
                        <span className="text-amber-700 dark:text-amber-300">
                            {' '}
                            · sudah keluar
                        </span>
                    )}
                </p>
            )}
            {options.length > 0 && (
                <div className="grid gap-1.5">
                    <Label htmlFor={`mutation-remember-${row.line}`}>
                        Ingat untuk impor berikutnya
                    </Label>
                    <select
                        id={`mutation-remember-${row.line}`}
                        value={remember}
                        onChange={(event) => setRemember(event.target.value)}
                        className={selectClass}
                    >
                        <option value="">Jangan diingat</option>
                        {options.map(([type, label]) => (
                            <option key={type} value={type}>
                                {label}
                            </option>
                        ))}
                    </select>
                    <p className="text-xs text-muted-foreground">
                        Pemetaan disimpan saat impor disimpan. Hindari mengingat
                        nama pengirim yang membayar untuk lebih dari satu anak.
                    </p>
                </div>
            )}
            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    size="sm"
                    disabled={student === null || busy}
                    onClick={() =>
                        student && onChoose(student, remember || null)
                    }
                >
                    Pakai siswa ini
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={onCancel}
                >
                    Batal
                </Button>
            </div>
        </div>
    );
}

export function AliasSection({
    organizationId,
    aliases,
}: {
    organizationId: string;
    aliases: AliasRow[];
}) {
    const [busy, setBusy] = useState<string | null>(null);

    const remove = (alias: AliasRow) => {
        if (
            !window.confirm(
                `Hapus pemetaan ${alias.key_label} "${alias.key_value}" → ${alias.student}?`,
            )
        ) {
            return;
        }

        router.delete(
            `${BASE}/pemetaan/${encodeURIComponent(alias.id)}?organization_id=${encodeURIComponent(organizationId)}`,
            {
                preserveScroll: true,
                onStart: () => setBusy(alias.id),
                onFinish: () => setBusy(null),
            },
        );
    };

    return (
        <section className="space-y-3 rounded-xl border p-4">
            <h2 className="text-base font-medium">Pemetaan impor mutasi</h2>
            <p className="text-sm text-muted-foreground">
                Kunci dari file mutasi yang sudah diingat untuk siswa tertentu.
                Baris dengan kunci ini otomatis cocok pada impor berikutnya.
            </p>
            {aliases.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Belum ada pemetaan untuk lembaga ini.
                </p>
            ) : (
                <ul className="divide-y rounded-lg border">
                    {aliases.map((alias) => (
                        <li
                            key={alias.id}
                            className="flex items-start gap-3 px-3 py-2.5"
                        >
                            <Copy className="mt-0.5 size-4 shrink-0 text-muted-foreground" />
                            <div className="min-w-0 flex-1 space-y-0.5">
                                <p className="text-sm break-words">
                                    <span className="font-medium">
                                        {alias.key_value}
                                    </span>{' '}
                                    → {alias.student}
                                    {alias.class && ` (${alias.class})`}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {alias.key_label} · sejak{' '}
                                    {formatDateTime(alias.created_at)}
                                </p>
                            </div>
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                aria-label={`Hapus pemetaan ${alias.key_value}`}
                                disabled={busy === alias.id}
                                onClick={() => remove(alias)}
                            >
                                <Trash2 />
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

function StatusIcon({ status }: { status: MutationStatus }) {
    const className = 'mt-0.5 size-4 shrink-0';

    switch (status) {
        case 'SIAP':
            return <CircleCheck className={`${className} text-emerald-600`} />;
        case 'PERINGATAN':
            return <CircleAlert className={`${className} text-amber-600`} />;
        case 'SALAH':
            return <CircleX className={`${className} text-destructive`} />;
        case 'PERLU_DIPILIH':
            return <CircleHelp className={`${className} text-amber-600`} />;
        default:
            return (
                <CircleMinus className={`${className} text-muted-foreground`} />
            );
    }
}

function FilterButton({
    active,
    onClick,
    children,
}: {
    active: boolean;
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <Button
            type="button"
            size="sm"
            variant={active ? 'default' : 'outline'}
            aria-pressed={active}
            onClick={onClick}
        >
            {children}
        </Button>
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
