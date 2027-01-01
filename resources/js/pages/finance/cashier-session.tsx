import { Form, Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    Banknote,
    Calculator,
    CircleAlert,
    Download,
    Printer,
} from 'lucide-react';
import { useState } from 'react';
import {
    differenceText,
    formatDay,
    formatNumber,
    formatRupiah,
    SessionBadge,
    signedRupiah,
} from '@/components/finance/cashier-session-parts';
import type {
    SessionDetail as Session,
    SessionMove as Move,
} from '@/components/finance/cashier-session-parts';
import { VerifySession } from '@/components/finance/verify-cashier-session';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import { ProofInput } from '@/components/finance/proof-input';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Payable = {
    id: string;
    description: string;
    amount: number;
    requested_by: string | null;
    own_decision: boolean;
    linked: boolean;
    /** Halaman asalnya, mis. rincian penarikan mitra. */
    source_url: string | null;
    proof_required: boolean;
};

type Props = {
    cashierSession: Session;
    moves: Move[];
    own: boolean;
    /** Bendahara boleh memeriksa atau mengembalikan sesi ini sekarang. */
    canVerify: boolean;
    /** Pengajuan yang bisa dibayar dari laci; null bila bukan sesi berjalan milik sendiri. */
    payable: Payable[] | null;
    denominations: number[];
    limits: { note: number; fileKb: number };
};

/** Satu sesi kasir (PRD-017 §4–§6): isi berjalan, bayar pengajuan, hitung uang, tutup, dan pemeriksaan bendahara. */
export default function CashierSession({
    cashierSession: session,
    moves,
    own,
    canVerify,
    payable,
    denominations,
    limits,
}: Props) {
    const [counting, setCounting] = useState(false);
    const [paying, setPaying] = useState<Payable | null>(null);
    const cash = moves.filter((move) => move.cash);
    const other = moves.filter((move) => !move.cash);
    const base = `/keuangan/sesi-kasir/${session.id}`;
    const running =
        session.status === 'TERBUKA' || session.status === 'DIHITUNG';

    return (
        <>
            <Head title="Sesi kasir" />

            <div className="flex w-full flex-1 flex-col gap-5 p-4 md:p-6">
                <Link
                    href="/keuangan/sesi-kasir"
                    className="inline-flex items-center gap-1 self-start text-sm text-muted-foreground hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke sesi kasir
                </Link>

                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="space-y-2">
                        <Heading
                            title={`Sesi ${formatDay(session.date)}`}
                            description={`${session.cashier} · ${session.organization} · dibuka ${session.opened_time}${session.closed_time === null ? '' : `, ditutup ${session.closed_time}`}`}
                        />
                        <SessionBadge session={session} />
                    </div>
                    {own && session.status === 'TERBUKA' && (
                        <div className="flex flex-wrap gap-2">
                            {!session.stale && (
                                <Button asChild variant="outline">
                                    <Link
                                        href={`/keuangan/kasir?lembaga=${session.organization_id}`}
                                    >
                                        <Banknote />
                                        Ke Kasir
                                    </Link>
                                </Button>
                            )}
                            <Button
                                type="button"
                                onClick={() => setCounting(true)}
                            >
                                <Calculator />
                                Hitung & tutup
                            </Button>
                        </div>
                    )}
                    {!running && (
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <Link href={`${base}/laporan`}>
                                    <Printer />
                                    Cetak laporan
                                </Link>
                            </Button>
                            <Button asChild variant="outline">
                                <a href={`${base}/laporan.xlsx`}>
                                    <Download />
                                    Unduh Excel
                                </a>
                            </Button>
                        </div>
                    )}
                </div>

                {session.status === 'DIKEMBALIKAN' && (
                    <section
                        aria-labelledby="returned-title"
                        className="space-y-2 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
                    >
                        <h2 id="returned-title" className="font-medium">
                            {own
                                ? 'Bendahara meminta uangnya dihitung ulang'
                                : 'Menunggu dihitung ulang kasir'}
                        </h2>
                        <p className="break-words">
                            {`${session.returned_by ?? 'Bendahara'}: ${session.returned_note ?? ''}`}
                        </p>
                        {own && (
                            <Button
                                type="button"
                                onClick={() => setCounting(true)}
                            >
                                <Calculator />
                                Hitung ulang
                            </Button>
                        )}
                    </section>
                )}

                {own && session.stale && session.status === 'TERBUKA' && (
                    <p
                        role="alert"
                        className="flex gap-2 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
                    >
                        <CircleAlert className="mt-0.5 size-4 shrink-0" />
                        Sesi ini dari hari sebelumnya. Hitung dan tutup dulu
                        sebelum membuka sesi hari ini.
                    </p>
                )}

                <Summary session={session} />

                {canVerify && (
                    <VerifySession
                        session={session}
                        base={base}
                        noteMax={limits.note}
                    />
                )}

                {session.status === 'DIHITUNG' && own && (
                    <section
                        aria-labelledby="reason-title"
                        className="space-y-3 rounded-xl border p-4"
                    >
                        <h2 id="reason-title" className="font-medium">
                            Jelaskan selisihnya
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Ada transaksi yang lupa dicatat atau uangnya salah
                            hitung? Lanjutkan sesi, perbaiki, lalu hitung lagi.
                            Hitungan pertama Anda tetap tersimpan.
                        </p>
                        <Form
                            action={`${base}/tutup`}
                            method="post"
                            errorBag="closeSession"
                            options={{ preserveScroll: true }}
                            className="space-y-3"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-1.5">
                                        <Label htmlFor="session-note">
                                            Alasan selisih
                                        </Label>
                                        <Input
                                            id="session-note"
                                            name="note"
                                            maxLength={limits.note}
                                            placeholder="mis. Salah memberi kembalian"
                                            required
                                        />
                                        <InputError
                                            message={errors.note ?? errors.form}
                                        />
                                    </div>
                                    <Button type="submit" disabled={processing}>
                                        Tutup sesi
                                    </Button>
                                </>
                            )}
                        </Form>
                        <Form
                            action={`${base}/lanjutkan`}
                            method="post"
                            errorBag="resumeSession"
                            options={{ preserveScroll: true }}
                        >
                            {({ processing, errors }) => (
                                <>
                                    <Button
                                        type="submit"
                                        variant="outline"
                                        disabled={processing}
                                    >
                                        Lanjutkan sesi
                                    </Button>
                                    <InputError message={errors.form} />
                                </>
                            )}
                        </Form>
                    </section>
                )}

                {payable !== null && payable.length > 0 && (
                    <section
                        aria-labelledby="payable-title"
                        className="space-y-3"
                    >
                        <h2 id="payable-title" className="font-medium">
                            Sudah disetujui, siap dibayar
                        </h2>
                        <ul className="divide-y rounded-xl border">
                            {payable.map((expense) => (
                                <li
                                    key={expense.id}
                                    className="flex flex-col gap-2 p-4 sm:flex-row sm:items-center sm:justify-between"
                                >
                                    <div className="min-w-0">
                                        <p className="font-medium break-words">
                                            {expense.description}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {expense.own_decision
                                                ? 'Anda yang menyetujui, jadi harus dibayarkan orang lain.'
                                                : expense.requested_by === null
                                                  ? 'Pengajuan pengeluaran'
                                                  : `Diajukan ${expense.requested_by}`}
                                        </p>
                                    </div>
                                    <div className="flex items-center justify-between gap-3">
                                        <span className="font-semibold whitespace-nowrap tabular-nums">
                                            {formatRupiah(expense.amount)}
                                        </span>
                                        {expense.source_url && (
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="outline"
                                            >
                                                <Link href={expense.source_url}>
                                                    Rincian
                                                </Link>
                                            </Button>
                                        )}
                                        {!expense.own_decision && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                onClick={() =>
                                                    setPaying(expense)
                                                }
                                            >
                                                Bayar tunai
                                            </Button>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                <MoveList
                    id="cash"
                    title="Transaksi tunai"
                    moves={cash}
                    empty="Belum ada transaksi tunai di sesi ini."
                />
                {other.length > 0 && (
                    <MoveList
                        id="other"
                        title="Bukan tunai"
                        note="Tidak dihitung ke isi laci."
                        moves={other}
                        empty=""
                    />
                )}

                {session.counts.length > 0 && (
                    <section
                        aria-labelledby="counts-title"
                        className="space-y-3"
                    >
                        <h2 id="counts-title" className="font-medium">
                            Hitungan uang fisik
                        </h2>
                        <ul className="divide-y rounded-xl border text-sm sm:max-w-md">
                            {session.counts.map((count) => (
                                <li
                                    key={count.value}
                                    className="flex justify-between gap-3 px-4 py-2 tabular-nums"
                                >
                                    <span>
                                        {`${formatRupiah(count.value)} × ${formatNumber(count.pieces)}`}
                                    </span>
                                    <span>
                                        {formatRupiah(
                                            count.value * count.pieces,
                                        )}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>

            <FormDialog
                open={counting}
                onOpenChange={setCounting}
                title={running ? 'Hitung uang di laci' : 'Hitung ulang uangnya'}
                description={
                    running
                        ? 'Isi jumlah lembar atau keping. Angka menurut sistem tampil sesudah hitungan ini disimpan.'
                        : 'Isi jumlah lembar atau keping uang sesi ini, bersama bendahara bila perlu.'
                }
            >
                <CountForm
                    action={`${base}/${running ? 'hitung' : 'hitung-ulang'}`}
                    denominations={denominations}
                    expected={running ? null : session.current_expected}
                    noteMax={limits.note}
                    onDone={() => setCounting(false)}
                />
            </FormDialog>

            <FormDialog
                open={paying !== null}
                onOpenChange={(open) => !open && setPaying(null)}
                title="Bayar tunai dari laci"
                description={paying?.description}
            >
                {paying !== null && (
                    <Form
                        action={`${base}/bayar/${paying.id}`}
                        method="post"
                        errorBag="payExpense"
                        options={{ preserveScroll: true }}
                        onSuccess={() => setPaying(null)}
                        className="space-y-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="pay-expense-amount">
                                        Jumlah keluar (Rp)
                                    </Label>
                                    <Input
                                        id="pay-expense-amount"
                                        name="amount"
                                        inputMode="numeric"
                                        defaultValue={formatNumber(
                                            paying.amount,
                                        )}
                                        readOnly={paying.linked}
                                        maxLength={20}
                                        required
                                    />
                                    <InputError message={errors.amount} />
                                </div>
                                <ProofInput
                                    id="pay-expense-proof"
                                    label={
                                        paying.proof_required
                                            ? 'Bukti bayar (wajib)'
                                            : 'Bukti atau nota (disarankan)'
                                    }
                                    hint={
                                        paying.proof_required
                                            ? 'Foto tanda terima yang sudah ditandatangani mitra. Cetak dulu dari halaman Rincian. Bukti ini bisa dilihat mitra.'
                                            : `Foto atau PDF, maks. ${limits.fileKb / 1024} MB.`
                                    }
                                    fileKb={limits.fileKb}
                                    required={paying.proof_required}
                                    error={errors.proof}
                                />
                                <InputError
                                    message={
                                        errors.form ??
                                        errors.entry_date ??
                                        errors.account_id
                                    }
                                />
                                <Button type="submit" disabled={processing}>
                                    {processing
                                        ? 'Menyimpan…'
                                        : 'Catat uang keluar'}
                                </Button>
                            </>
                        )}
                    </Form>
                )}
            </FormDialog>
        </>
    );
}

function Summary({ session }: { session: Session }) {
    if (session.expected_amount === null) {
        return (
            <div className="rounded-xl border bg-card p-4">
                <p className="text-sm text-muted-foreground">Saldo awal</p>
                <p className="mt-1 text-2xl font-semibold tabular-nums">
                    {formatRupiah(session.opening_amount)}
                </p>
                <p className="mt-2 text-sm text-muted-foreground">
                    Isi laci menurut sistem sengaja belum ditampilkan sampai
                    uangnya dihitung.
                </p>
            </div>
        );
    }

    const verified = session.final_difference !== null;
    const difference = session.final_difference ?? session.difference ?? 0;
    const correction =
        (session.current_expected ?? session.expected_amount) -
        session.expected_amount;
    const lines: [string, string][] = [
        ['Saldo awal', formatRupiah(session.opening_amount)],
        ['+ Penerimaan tunai', formatRupiah(session.cash_in ?? 0)],
        ['− Pengeluaran tunai', formatRupiah(session.cash_out ?? 0)],
        ['= Seharusnya di laci', formatRupiah(session.expected_amount)],
        [
            'Uang fisik (hitungan kasir)',
            formatRupiah(session.counted_amount ?? 0),
        ],
        ...(verified || correction !== 0
            ? [
                  [
                      'Selisih saat ditutup',
                      differenceText(session.difference ?? 0),
                  ] as [string, string],
              ]
            : []),
        ...(correction === 0
            ? []
            : [
                  ['Koreksi sesudah ditutup', signedRupiah(correction)] as [
                      string,
                      string,
                  ],
              ]),
        ...(session.verified_amount === null
            ? []
            : [
                  [
                      'Diterima bendahara',
                      formatRupiah(session.verified_amount),
                  ] as [string, string],
              ]),
    ];

    return (
        <section aria-label="Ringkasan sesi" className="space-y-2">
            <dl className="divide-y rounded-xl border bg-card sm:max-w-md">
                {lines.map(([label, value]) => (
                    <div
                        key={label}
                        className="flex justify-between gap-3 px-4 py-2 text-sm"
                    >
                        <dt className="text-muted-foreground">{label}</dt>
                        <dd className="font-medium tabular-nums">{value}</dd>
                    </div>
                ))}
                {(verified || correction === 0) && (
                    <div className="flex justify-between gap-3 px-4 py-3">
                        <dt className="font-medium">
                            {verified ? 'Selisih akhir' : 'Selisih'}
                        </dt>
                        <dd
                            className={`font-semibold tabular-nums ${difference === 0 ? 'text-primary' : 'text-destructive'}`}
                        >
                            {differenceText(difference)}
                        </dd>
                    </div>
                )}
            </dl>
            {session.difference_note !== null && (
                <p className="text-sm break-words">
                    {`Alasan: ${session.difference_note}`}
                </p>
            )}
            {verified && (
                <p className="text-sm break-words">
                    {`Diperiksa ${session.verified_by ?? 'bendahara'}${session.verified_on === null ? '' : `, ${formatDay(session.verified_on)}`}.${session.verified_note === null ? '' : ` Catatan: ${session.verified_note}`}`}
                </p>
            )}
            {session.return_count > 0 && session.status !== 'DIKEMBALIKAN' && (
                <p className="text-sm break-words text-muted-foreground">
                    {`Pernah dikembalikan ${session.return_count} kali. Catatan terakhir: ${session.returned_note ?? ''}`}
                </p>
            )}
            {session.count_attempts > 1 &&
                session.first_counted_amount !== null && (
                    <p className="text-sm text-muted-foreground">
                        {`Dihitung ${session.count_attempts} kali. Hitungan pertama ${formatRupiah(session.first_counted_amount)}.`}
                    </p>
                )}
        </section>
    );
}

function MoveList({
    id,
    title,
    note,
    moves,
    empty,
}: {
    id: string;
    title: string;
    note?: string;
    moves: Move[];
    empty: string;
}) {
    return (
        <section aria-labelledby={`${id}-title`} className="space-y-3">
            <div>
                <h2 id={`${id}-title`} className="font-medium">
                    {title}
                </h2>
                {note && (
                    <p className="text-sm text-muted-foreground">{note}</p>
                )}
            </div>
            {moves.length === 0 ? (
                <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                    {empty}
                </p>
            ) : (
                <ul className="divide-y rounded-xl border">
                    {moves.map((move) => {
                        const voided = move.status === 'BATAL';

                        return (
                            <li
                                key={move.id}
                                className="flex items-start justify-between gap-3 p-4"
                            >
                                <div className="min-w-0 space-y-0.5">
                                    <p className="font-medium break-words">
                                        {move.name}
                                    </p>
                                    <p className="text-xs break-words text-muted-foreground">
                                        {`${move.time} · ${move.label} · ${move.method}`}
                                        {move.number !== null && (
                                            <>
                                                {' · '}
                                                {move.url === null ? (
                                                    move.number
                                                ) : (
                                                    <Link
                                                        href={move.url}
                                                        className="underline underline-offset-4"
                                                    >
                                                        {move.number}
                                                    </Link>
                                                )}
                                            </>
                                        )}
                                    </p>
                                    {voided && (
                                        <Badge
                                            variant={
                                                move.corrected
                                                    ? 'destructive'
                                                    : 'outline'
                                            }
                                        >
                                            {move.corrected
                                                ? 'Dibatalkan sesudah sesi ditutup'
                                                : 'Batal'}
                                        </Badge>
                                    )}
                                </div>
                                <span
                                    className={`font-semibold whitespace-nowrap tabular-nums ${voided ? 'text-muted-foreground line-through' : ''}`}
                                >
                                    {signedRupiah(move.amount)}
                                </span>
                            </li>
                        );
                    })}
                </ul>
            )}
        </section>
    );
}

function CountForm({
    action,
    denominations,
    expected,
    noteMax,
    onDone,
}: {
    action: string;
    denominations: number[];
    /** Angka sistem, hanya untuk hitung ulang; null = belum boleh ditampilkan. */
    expected: number | null;
    noteMax: number;
    onDone: () => void;
}) {
    const [pieces, setPieces] = useState<Record<number, string>>({});
    const total = denominations.reduce(
        (sum, value) => sum + value * (Number(pieces[value]) || 0),
        0,
    );

    return (
        <Form
            action={action}
            method="post"
            errorBag="countSession"
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="space-y-4"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid grid-cols-2 gap-3">
                        {denominations.map((value) => (
                            <div key={value} className="grid gap-1.5">
                                <Label htmlFor={`count-${value}`}>
                                    {formatRupiah(value)}
                                </Label>
                                <Input
                                    id={`count-${value}`}
                                    name={`counts[${value}]`}
                                    inputMode="numeric"
                                    placeholder="0"
                                    maxLength={6}
                                    value={pieces[value] ?? ''}
                                    onChange={(event) =>
                                        setPieces((current) => ({
                                            ...current,
                                            [value]: event.target.value.replace(
                                                /\D/g,
                                                '',
                                            ),
                                        }))
                                    }
                                />
                                <InputError
                                    message={errors[`counts.${value}`]}
                                />
                            </div>
                        ))}
                    </div>
                    <div className="flex items-center justify-between gap-3 rounded-lg bg-muted p-3">
                        <span className="text-sm">Jumlah uang fisik</span>
                        <span className="text-lg font-semibold tabular-nums">
                            {formatRupiah(total)}
                        </span>
                    </div>
                    {expected !== null && total !== expected && (
                        <div className="grid gap-1.5">
                            <Label htmlFor="recount-note">
                                {`Alasan selisih: ${differenceText(total - expected)}`}
                            </Label>
                            <Input
                                id="recount-note"
                                name="note"
                                maxLength={noteMax}
                                placeholder="mis. Salah memberi kembalian"
                                required
                            />
                            <InputError message={errors.note} />
                        </div>
                    )}
                    <InputError message={errors.form ?? errors.counts} />
                    <Button type="submit" disabled={processing}>
                        {processing ? 'Menyimpan…' : 'Simpan hitungan'}
                    </Button>
                </>
            )}
        </Form>
    );
}
