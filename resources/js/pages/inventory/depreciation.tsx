import { Form, Head, Link } from '@inertiajs/react';
import { AlertTriangle, Calculator, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { monthText } from '@/components/inventory/book-value';
import { formatNumber, formatRupiah } from '@/components/inventory/format';
import { PageTabs, usePageTab } from '@/components/page-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

type Schedule = {
    active: boolean;
    start: string | null;
    locked_through: string | null;
    next: string | null;
    through: string;
    due: number;
    last: string | null;
};

type Preview = {
    month: string;
    label: string;
    groups: {
        organization: string;
        category: string;
        assets: number;
        amount: number;
    }[];
    disposals: {
        code: string;
        name: string;
        organization: string;
        quantity: number;
        cost: number;
        accumulated: number;
        loss: number;
    }[];
    total: number;
    journals: {
        organization: string;
        lines: { account: string; debit: number; credit: number }[];
        total: number;
    }[];
    warnings: string[];
};

type Run = {
    id: string;
    month: string;
    label: string;
    status: 'DIPROSES' | 'DIBATALKAN';
    asset_count: number;
    depreciation_total: number | null;
    disposal_count: number;
    disposal_cost: number | null;
    processed_by: string | null;
    processed_at: string;
    voided_by: string | null;
    voided_at: string | null;
    void_reason: string | null;
    can_void: boolean;
    journals: { journal_id: string; organization: string; amount: number }[];
};

type AccountRow = {
    organization: string;
    account: string;
    assets: number;
    cost: number;
    accumulated: number;
    book: number;
};

type ReconciliationRow = AccountRow & {
    ledger_cost: number;
    cost_difference: number;
    ledger_accumulated: number;
    accumulated_difference: number;
};

type Props = {
    canProcess: boolean;
    schedule: Schedule;
    preview: Preview | null;
    runs: Run[];
    opening: AccountRow[] | null;
    reconciliation: {
        rows: ReconciliationRow[];
        moved: { code: string; name: string; from: string; to: string }[];
    } | null;
};

const TABS = ['proses', 'saldo-awal', 'cek'] as const;

const textareaClass =
    'min-h-20 w-full rounded-md border border-input bg-transparent px-3.5 py-2.5 text-base outline-none transition-colors placeholder:text-muted-foreground hover:border-foreground/60 focus-visible:border-primary focus-visible:ring-1 focus-visible:ring-primary md:text-sm';

/**
 * Sarpras → Penyusutan (PRD-013 IV-14b §18.4–18.7): pratinjau & proses bulanan, riwayat proses, ringkasan saldo
 * awal aset tetap, dan cek kecocokan dengan buku besar.
 */
export default function DepreciationPage(props: Props) {
    const { canProcess } = props;
    const [tab, setTab] = usePageTab(TABS, 'proses');

    return (
        <>
            <Head title="Penyusutan aset" />

            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-4 p-4">
                <Heading
                    title="Penyusutan aset"
                    description="Penyusutan diproses sebulan sekali untuk seluruh yayasan, lalu dijurnal ke Pembukuan per lembaga."
                />

                {canProcess && (
                    <PageTabs
                        label="Bagian penyusutan"
                        tabs={[
                            { value: 'proses', label: 'Proses bulanan' },
                            { value: 'saldo-awal', label: 'Saldo awal' },
                            { value: 'cek', label: 'Cek kecocokan' },
                        ]}
                        value={tab}
                        onChange={setTab}
                    />
                )}

                {(tab === 'proses' || !canProcess) && <ProcessTab {...props} />}
                {canProcess && tab === 'saldo-awal' && (
                    <OpeningTab {...props} />
                )}
                {canProcess && tab === 'cek' && (
                    <ReconciliationTab {...props} />
                )}
            </div>
        </>
    );
}

function ProcessTab({ canProcess, schedule, preview, runs }: Props) {
    return (
        <div className="space-y-6">
            <ScheduleNote schedule={schedule} canProcess={canProcess} />
            {preview && (
                <PreviewSection preview={preview} canProcess={canProcess} />
            )}
            <RunsSection runs={runs} canProcess={canProcess} />
        </div>
    );
}

function ScheduleNote({
    schedule,
    canProcess,
}: {
    schedule: Schedule;
    canProcess: boolean;
}) {
    if (!schedule.active) {
        return (
            <p className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">
                Pembukuan belum aktif, jadi penyusutan belum bisa diproses.
                {canProcess && (
                    <>
                        {' '}
                        Atur tanggal mulai di{' '}
                        <Link
                            href="/keuangan/pembukuan/pengaturan?tab=periode"
                            className="underline"
                        >
                            Pengaturan pembukuan
                        </Link>
                        .
                    </>
                )}
            </p>
        );
    }

    return (
        <p className="text-sm text-muted-foreground">
            Pembukuan mulai {schedule.start ? monthText(schedule.start) : '—'}
            {schedule.last
                ? ` · terakhir diproses ${monthText(schedule.last)}`
                : ' · belum ada proses'}
            {schedule.due > 0 && schedule.next
                ? ` · ${schedule.due} bulan menunggu, mulai ${monthText(schedule.next)}`
                : ' · semua bulan yang sudah lewat sudah diproses'}
            {schedule.locked_through &&
                ` · periode terkunci s.d. ${schedule.locked_through.split('-').reverse().join('/')}`}
        </p>
    );
}

function PreviewSection({
    preview,
    canProcess,
}: {
    preview: Preview;
    canProcess: boolean;
}) {
    const [open, setOpen] = useState(false);

    return (
        <section className="space-y-4 rounded-xl border p-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <Heading
                    variant="small"
                    title={`Pratinjau ${preview.label}`}
                    description={`Total penyusutan ${formatRupiah(preview.total)}${preview.disposals.length > 0 ? ` · ${preview.disposals.length} barang dihapuskan` : ''}`}
                />
                {canProcess && (
                    <Button type="button" onClick={() => setOpen(true)}>
                        <Calculator />
                        Proses {preview.label}
                    </Button>
                )}
            </div>

            {preview.warnings.length > 0 && (
                <ul className="space-y-1 text-sm text-amber-800 dark:text-amber-200">
                    {preview.warnings.map((warning) => (
                        <li key={warning} className="flex gap-2">
                            <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                            {warning}
                        </li>
                    ))}
                </ul>
            )}

            {preview.groups.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Tidak ada aset bernilai yang disusutkan bulan ini.
                </p>
            ) : (
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="text-left text-muted-foreground">
                            <tr>
                                <th className="py-2 pr-3 font-medium">
                                    Lembaga · kategori
                                </th>
                                <th className="px-3 py-2 text-right font-medium">
                                    Aset
                                </th>
                                <th className="py-2 pl-3 text-right font-medium">
                                    Penyusutan
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {preview.groups.map((group) => (
                                <tr
                                    key={`${group.organization}-${group.category}`}
                                >
                                    <td className="py-2 pr-3">
                                        <div className="break-words">
                                            {group.category}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {group.organization}
                                        </div>
                                    </td>
                                    <td className="px-3 py-2 text-right tabular-nums">
                                        {formatNumber(group.assets)}
                                    </td>
                                    <td className="py-2 pl-3 text-right whitespace-nowrap tabular-nums">
                                        {formatRupiah(group.amount)}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            {preview.disposals.length > 0 && (
                <div className="space-y-2">
                    <h3 className="text-sm font-semibold">
                        Penghapusan bulan ini
                    </h3>
                    <ul className="divide-y text-sm">
                        {preview.disposals.map((item) => (
                            <li
                                key={`${item.code}-${item.quantity}-${item.cost}`}
                                className="flex flex-wrap justify-between gap-2 py-2"
                            >
                                <span className="min-w-0 break-words">
                                    {item.name}{' '}
                                    <span className="text-muted-foreground">
                                        · {item.code} · {item.quantity} barang ·{' '}
                                        {item.organization}
                                    </span>
                                </span>
                                <span className="text-right tabular-nums">
                                    Perolehan {formatRupiah(item.cost)} ·
                                    akumulasi {formatRupiah(item.accumulated)} ·
                                    rugi {formatRupiah(item.loss)}
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            {canProcess && preview.journals.length > 0 && (
                <details className="text-sm">
                    <summary className="cursor-pointer text-primary">
                        Jurnal yang akan dibuat ({preview.journals.length}{' '}
                        lembaga)
                    </summary>
                    <div className="mt-3 space-y-4">
                        {preview.journals.map((journal) => (
                            <JournalTable
                                key={journal.organization}
                                journal={journal}
                            />
                        ))}
                    </div>
                </details>
            )}

            {canProcess && (
                <FormDialog
                    open={open}
                    onOpenChange={setOpen}
                    title={`Proses penyusutan ${preview.label}?`}
                    description="Penyusutan bulan ini dibekukan dan jurnal dibuat bertanggal akhir bulan. Bisa dibatalkan selama bulan ini proses terakhir dan periodenya belum dikunci."
                >
                    <Form
                        action="/sarpras/penyusutan"
                        method="post"
                        options={{ preserveScroll: true }}
                        onSuccess={() => setOpen(false)}
                        className="space-y-3"
                    >
                        {({ processing, errors }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="month"
                                    value={preview.month}
                                />
                                <InputError message={errors.form} />
                                <div className="flex justify-end gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setOpen(false)}
                                    >
                                        Batal
                                    </Button>
                                    <Button type="submit" disabled={processing}>
                                        Proses
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                </FormDialog>
            )}
        </section>
    );
}

function JournalTable({ journal }: { journal: Preview['journals'][number] }) {
    return (
        <div className="overflow-x-auto rounded-lg border">
            <p className="border-b px-3 py-2 font-medium">
                {journal.organization}
            </p>
            <table className="w-full text-sm">
                <tbody className="divide-y">
                    {journal.lines.map((line, index) => (
                        <tr key={`${line.account}-${index}`}>
                            <td
                                className={`px-3 py-1.5 break-words ${line.credit > 0 ? 'pl-8' : ''}`}
                            >
                                {line.account}
                            </td>
                            <td className="px-3 py-1.5 text-right whitespace-nowrap tabular-nums">
                                {line.debit > 0 ? formatRupiah(line.debit) : ''}
                            </td>
                            <td className="px-3 py-1.5 text-right whitespace-nowrap tabular-nums">
                                {line.credit > 0
                                    ? formatRupiah(line.credit)
                                    : ''}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

function RunsSection({
    runs,
    canProcess,
}: {
    runs: Run[];
    canProcess: boolean;
}) {
    const [voiding, setVoiding] = useState<Run | null>(null);

    return (
        <section className="space-y-3">
            <Heading variant="small" title="Riwayat proses" />
            {runs.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Belum ada proses penyusutan.
                </p>
            ) : (
                <ul className="divide-y rounded-xl border">
                    {runs.map((run) => (
                        <li key={run.id} className="space-y-2 p-4">
                            <div className="flex flex-wrap items-start justify-between gap-2">
                                <div className="min-w-0">
                                    <p className="font-medium">
                                        {run.label}{' '}
                                        <Badge
                                            variant={
                                                run.status === 'DIPROSES'
                                                    ? 'secondary'
                                                    : 'outline'
                                            }
                                        >
                                            {run.status === 'DIPROSES'
                                                ? 'Diproses'
                                                : 'Dibatalkan'}
                                        </Badge>
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        {formatNumber(run.asset_count)} aset
                                        disusutkan
                                        {run.depreciation_total !== null &&
                                            ` · ${formatRupiah(run.depreciation_total)}`}
                                        {run.disposal_count > 0 &&
                                            ` · ${run.disposal_count} penghapusan`}
                                        {' · oleh '}
                                        {run.processed_by ?? '—'}
                                    </p>
                                    {run.status === 'DIBATALKAN' && (
                                        <p className="text-sm text-muted-foreground">
                                            Dibatalkan oleh{' '}
                                            {run.voided_by ?? '—'}:{' '}
                                            {run.void_reason}
                                        </p>
                                    )}
                                </div>
                                {canProcess && run.can_void && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() => setVoiding(run)}
                                    >
                                        <Undo2 />
                                        Batalkan
                                    </Button>
                                )}
                            </div>
                            {run.journals.length > 0 && (
                                <p className="flex flex-wrap gap-x-3 gap-y-1 text-sm">
                                    {run.journals.map((journal) => (
                                        <Link
                                            key={journal.journal_id}
                                            href={`/keuangan/pembukuan/jurnal/${journal.journal_id}`}
                                            className="text-primary hover:underline"
                                        >
                                            Jurnal {journal.organization} (
                                            {formatRupiah(journal.amount)})
                                        </Link>
                                    ))}
                                </p>
                            )}
                        </li>
                    ))}
                </ul>
            )}

            {voiding && (
                <FormDialog
                    open
                    onOpenChange={(open) => !open && setVoiding(null)}
                    title={`Batalkan proses ${voiding.label}?`}
                    description="Jurnalnya berstatus BATAL dan nilai buku kembali seperti sebelum bulan ini diproses. Ditolak bila periodenya sudah dikunci."
                >
                    <Form
                        action={`/sarpras/penyusutan/${voiding.id}/batalkan`}
                        method="post"
                        errorBag="void"
                        options={{ preserveScroll: true }}
                        onSuccess={() => setVoiding(null)}
                        className="space-y-3"
                    >
                        {({ processing, errors }) => (
                            <>
                                <label className="grid gap-1.5 text-sm font-medium">
                                    Alasan (5–300 karakter)
                                    <textarea
                                        name="reason"
                                        required
                                        minLength={5}
                                        maxLength={300}
                                        className={textareaClass}
                                    />
                                </label>
                                <InputError message={errors.reason} />
                                <InputError message={errors.form} />
                                <div className="flex justify-end gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setVoiding(null)}
                                    >
                                        Tutup
                                    </Button>
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        disabled={processing}
                                    >
                                        Batalkan proses
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                </FormDialog>
            )}
        </section>
    );
}

function OpeningTab({ opening, schedule }: Props) {
    const rows = opening ?? [];

    return (
        <section className="space-y-3">
            <Heading
                variant="small"
                title={`Saldo aset tetap pada awal pembukuan${schedule.start ? ` (${monthText(schedule.start)})` : ''}`}
                description="Bantuan menyusun jurnal saldo awal: salin angka ini ke Pengaturan pembukuan → Saldo awal. Tidak diisi otomatis."
            />
            {!schedule.active ? (
                <p className="text-sm text-muted-foreground">
                    Pembukuan belum aktif.
                </p>
            ) : (
                <AccountTable rows={rows} />
            )}
        </section>
    );
}

function AccountTable({ rows }: { rows: AccountRow[] }) {
    if (rows.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                Tidak ada aset bernilai sebelum tanggal mulai pembukuan.
            </p>
        );
    }

    return (
        <ul className="divide-y rounded-xl border">
            {rows.map((row) => (
                <li
                    key={`${row.organization}-${row.account}`}
                    className="grid gap-2 p-4 sm:grid-cols-[1fr_auto]"
                >
                    <div className="min-w-0">
                        <p className="font-medium break-words">
                            {row.organization}
                        </p>
                        <p className="text-sm break-words text-muted-foreground">
                            {row.account} · {formatNumber(row.assets)} kode aset
                        </p>
                    </div>
                    <dl className="grid grid-cols-3 gap-3 text-sm sm:text-right">
                        <Amount label="Perolehan" value={row.cost} />
                        <Amount label="Akumulasi" value={row.accumulated} />
                        <Amount label="Nilai buku" value={row.book} strong />
                    </dl>
                </li>
            ))}
        </ul>
    );
}

function Amount({
    label,
    value,
    strong = false,
    tone,
}: {
    label: string;
    value: number;
    strong?: boolean;
    tone?: 'warning';
}) {
    return (
        <div>
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd
                className={`tabular-nums ${strong ? 'font-semibold' : ''} ${tone === 'warning' ? 'text-amber-700 dark:text-amber-300' : ''}`}
            >
                {formatRupiah(value)}
            </dd>
        </div>
    );
}

function ReconciliationTab({ reconciliation }: Props) {
    const rows = reconciliation?.rows ?? [];
    const moved = reconciliation?.moved ?? [];

    return (
        <section className="space-y-4">
            <Heading
                variant="small"
                title="Cek kecocokan dengan buku besar"
                description="Nilai perolehan aset yang masih dimiliki dan akumulasi penyusutan yang sudah diproses, dibanding saldo akunnya di Pembukuan. Selisih tidak dikoreksi otomatis (mis. hibah yang belum dibukukan)."
            />
            {rows.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Belum ada aset bernilai.
                </p>
            ) : (
                <ul className="divide-y rounded-xl border">
                    {rows.map((row) => (
                        <li
                            key={`${row.organization}-${row.account}`}
                            className="space-y-2 p-4"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="min-w-0 font-medium break-words">
                                    {row.organization} · {row.account}
                                </p>
                                {row.cost_difference === 0 &&
                                row.accumulated_difference === 0 ? (
                                    <Badge variant="secondary">Cocok</Badge>
                                ) : (
                                    <Badge variant="outline">Ada selisih</Badge>
                                )}
                            </div>
                            <dl className="grid grid-cols-3 gap-3 text-sm">
                                <Amount
                                    label="Perolehan aset"
                                    value={row.cost}
                                />
                                <Amount
                                    label="Saldo buku besar"
                                    value={row.ledger_cost}
                                />
                                <Amount
                                    label="Selisih"
                                    value={row.cost_difference}
                                    tone={
                                        row.cost_difference !== 0
                                            ? 'warning'
                                            : undefined
                                    }
                                />
                                <Amount
                                    label="Akumulasi diproses"
                                    value={row.accumulated}
                                />
                                <Amount
                                    label="Akumulasi buku besar"
                                    value={row.ledger_accumulated}
                                />
                                <Amount
                                    label="Selisih"
                                    value={row.accumulated_difference}
                                    tone={
                                        row.accumulated_difference !== 0
                                            ? 'warning'
                                            : undefined
                                    }
                                />
                            </dl>
                        </li>
                    ))}
                </ul>
            )}

            {moved.length > 0 && (
                <div className="space-y-2">
                    <h3 className="text-sm font-semibold">
                        Aset pindah lembaga sesudah disusutkan
                    </h3>
                    <p className="text-sm text-muted-foreground">
                        Akumulasinya masih tercatat di lembaga lama; pindahkan
                        dengan jurnal manual bila perlu.
                    </p>
                    <ul className="divide-y text-sm">
                        {moved.map((item) => (
                            <li key={item.code} className="py-2 break-words">
                                {item.name}{' '}
                                <span className="text-muted-foreground">
                                    · {item.code} · {item.from} → {item.to}
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </section>
    );
}
