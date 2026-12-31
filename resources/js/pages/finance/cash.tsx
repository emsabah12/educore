import { Form, Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeftRight,
    Landmark,
    PiggyBank,
    Plus,
    ReceiptText,
    Wallet,
} from 'lucide-react';
import { useState } from 'react';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import { ConfirmAction } from '@/components/confirm-action';
import InputError from '@/components/input-error';
import { PageTabs, usePageTab } from '@/components/page-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { selectClass } from '@/components/native-select';

type Option = { value: string; label: string };

type Account = {
    id: string;
    /** TITIPAN = Titipan tabungan siswa (PRD-005 §3.1): otomatis, bukan uang operasional. */
    kind: 'TUNAI' | 'BANK' | 'TITIPAN';
    name: string;
    bank_name: string | null;
    account_number: string | null;
    opening_balance: number;
    opening_date: string;
    is_active: boolean;
    receives_transfers: boolean;
    /** Penerima pembayaran online Midtrans di buku kas (PRD-006 §7). */
    receives_online: boolean;
    balance: number;
    has_entries: boolean;
};

type LedgerRow = {
    id: string;
    type: 'opening' | 'entry';
    date: string;
    description: string;
    category: string | null;
    account: string;
    direction: 'MASUK' | 'KELUAR';
    amount: number;
    status: 'SAH' | 'BATAL';
    void_reason: string | null;
    source: string | null;
    source_id: string | null;
    recorded_by: string | null;
    balance: number | null;
};

type Props = {
    books: Option[];
    bookKey: string;
    months: Option[];
    month: string;
    accountId: string | null;
    accounts: Account[];
    ledger: {
        opening: number;
        rows: LedgerRow[];
        total_in: number;
        total_out: number;
        transfer_in: number;
        transfer_out: number;
        closing: number;
    };
    incomeCategories: Option[];
    canManage: boolean;
    receivesPayments: boolean;
    transferTargets: Option[];
    today: string;
    limits: { name: number; bank: number; description: number; reason: number };
};

const rupiah = new Intl.NumberFormat('id-ID');
const formatRupiah = (amount: number) =>
    `${amount < 0 ? '−' : ''}Rp ${rupiah.format(Math.abs(amount))}`;

const dateFormat = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

function formatDate(value: string): string {
    const [year, month, day] = value.split('-').map(Number);

    return dateFormat.format(new Date(year, month - 1, day));
}

const TABS = ['buku', 'rekening'] as const;

/**
 * Kas umum (PRD-004 §6, KS-1): saldo per rekening & buku kas bulanan per kas (lembaga / Yayasan); bendahara
 * menambah rekening bank, mengisi saldo awal, mencatat pemasukan, dan membatalkan transaksi manual. KS-2: kuitansi
 * kasir masuk otomatis (bertanda "Otomatis", dibatalkan dari Kasir); rekening bank penerima transfer siswa.
 * Pengeluaran dicatat lewat pengajuan & persetujuan (KS-3).
 */
export default function Cash({
    books,
    bookKey,
    months,
    month,
    accountId,
    accounts,
    ledger,
    incomeCategories,
    canManage,
    receivesPayments,
    transferTargets,
    today,
    limits,
}: Props) {
    const [panel, setPanel] = useState<
        'income' | 'account' | 'transfer' | null
    >(null);
    const [tab, setTab] = usePageTab(TABS, 'buku');
    // Rekening operasional: tanpa Titipan tabungan (tidak bisa dipakai untuk pemasukan/mutasi manual).
    const operational = accounts.filter(
        (account) => account.kind !== 'TITIPAN',
    );
    const custody = accounts.filter((account) => account.kind === 'TITIPAN');
    const activeAccounts = operational.filter((account) => account.is_active);
    const total = operational.reduce(
        (sum, account) => sum + account.balance,
        0,
    );
    const custodyTotal = custody.reduce(
        (sum, account) => sum + account.balance,
        0,
    );
    const monthLabel =
        months.find((option) => option.value === month)?.label ?? month;
    const missingReceiver =
        receivesPayments &&
        !accounts.some((account) => account.receives_transfers);

    const visit = (overrides: Record<string, string | null>) => {
        const merged: Record<string, string | null> = {
            kas: bookKey,
            bulan: month,
            rekening: accountId,
            tab: tab === 'buku' ? null : tab,
            ...overrides,
        };
        const clean: Record<string, string> = {};

        for (const [key, value] of Object.entries(merged)) {
            if (value) {
                clean[key] = value;
            }
        }

        router.get('/keuangan/kas', clean, { preserveScroll: true });
    };

    const closePanel = () => setPanel(null);

    return (
        <>
            <Head title="Kas" />

            <div className="flex w-full flex-1 flex-col gap-4 p-4">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <Heading
                        title="Kas"
                        description="Buku kas bulanan dan saldo setiap rekening. Saldo dihitung dari saldo awal dan transaksi yang sah."
                    />
                    <div className="grid min-w-0 gap-3 sm:w-72">
                        <SelectField
                            id="cash-book"
                            label="Kas"
                            value={bookKey}
                            options={books}
                            onChange={(value) =>
                                visit({ kas: value, rekening: null })
                            }
                        />
                    </div>
                </div>

                <p className="text-sm">
                    Total saldo{' '}
                    <span className="font-semibold tabular-nums">
                        {formatRupiah(total)}
                    </span>{' '}
                    <span className="text-muted-foreground">
                        di {operational.length} rekening
                    </span>
                    {custody.length > 0 && (
                        <span className="block text-muted-foreground">
                            Titipan tabungan siswa{' '}
                            <span className="font-medium tabular-nums">
                                {formatRupiah(custodyTotal)}
                            </span>{' '}
                            (terpisah, tidak termasuk saldo di atas)
                        </span>
                    )}
                </p>

                <PageTabs
                    label="Bagian kas"
                    tabs={[
                        { value: 'buku', label: 'Buku kas' },
                        {
                            value: 'rekening',
                            label: 'Rekening',
                            badge: missingReceiver ? 1 : undefined,
                        },
                    ]}
                    value={tab}
                    onChange={setTab}
                />

                {tab === 'buku' && (
                    <section aria-label="Buku kas" className="space-y-3">
                        {canManage && (
                            <div className="grid grid-cols-[repeat(auto-fit,minmax(11rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                                <Button
                                    type="button"
                                    onClick={() => setPanel('income')}
                                >
                                    <Plus />
                                    Catat pemasukan
                                </Button>
                                <Button variant="outline" asChild>
                                    <Link
                                        href={`/keuangan/pengeluaran?${new URLSearchParams({ kas: bookKey, ajukan: bookKey })}`}
                                    >
                                        <ReceiptText />
                                        Ajukan pengeluaran
                                    </Link>
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setPanel('transfer')}
                                >
                                    <ArrowLeftRight />
                                    Mutasi / setoran
                                </Button>
                            </div>
                        )}

                        <div className="grid gap-3 sm:grid-cols-2">
                            <SelectField
                                id="cash-month"
                                label="Bulan"
                                value={month}
                                options={months}
                                onChange={(value) => visit({ bulan: value })}
                            />
                            <SelectField
                                id="cash-account"
                                label="Rekening"
                                value={accountId ?? ''}
                                options={[
                                    { value: '', label: 'Semua rekening' },
                                    ...accounts.map((account) => ({
                                        value: account.id,
                                        label: account.name,
                                    })),
                                ]}
                                onChange={(value) =>
                                    visit({ rekening: value || null })
                                }
                            />
                        </div>

                        <dl className="grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-3">
                            <Stat
                                label="Saldo awal bulan"
                                value={formatRupiah(ledger.opening)}
                            />
                            <Stat
                                label="Pemasukan"
                                value={formatRupiah(ledger.total_in)}
                            />
                            <Stat
                                label="Pengeluaran"
                                value={formatRupiah(ledger.total_out)}
                            />
                            <Stat
                                label="Saldo akhir"
                                value={formatRupiah(ledger.closing)}
                            />
                        </dl>
                        {(ledger.transfer_in > 0 ||
                            ledger.transfer_out > 0) && (
                            <p className="text-sm text-muted-foreground">
                                Mutasi (tidak dihitung sebagai
                                pemasukan/pengeluaran): masuk{' '}
                                {formatRupiah(ledger.transfer_in)}, keluar{' '}
                                {formatRupiah(ledger.transfer_out)}.
                            </p>
                        )}

                        {ledger.rows.length === 0 ? (
                            <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                                Belum ada transaksi pada {monthLabel}.
                            </p>
                        ) : (
                            <ul className="divide-y rounded-xl border">
                                {ledger.rows.map((row) => (
                                    <LedgerItem
                                        key={row.id}
                                        row={row}
                                        canManage={canManage}
                                        reasonMax={limits.reason}
                                    />
                                ))}
                            </ul>
                        )}
                    </section>
                )}

                {tab === 'rekening' && (
                    <section aria-label="Rekening" className="space-y-3">
                        {missingReceiver && (
                            <p className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
                                Pembayaran siswa via transfer saat ini dicatat
                                ke Kas tunai karena belum ada rekening bank
                                penerima transfer.
                                {canManage &&
                                    ' Tambah atau pilih rekening bank, lalu tekan "Jadikan penerima transfer siswa".'}
                            </p>
                        )}
                        {canManage && (
                            <div className="grid grid-cols-[repeat(auto-fit,minmax(12rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                                <Button
                                    type="button"
                                    onClick={() => setPanel('account')}
                                >
                                    <Landmark />
                                    Tambah rekening bank
                                </Button>
                            </div>
                        )}
                        <div className="grid grid-cols-[repeat(auto-fill,minmax(15rem,1fr))] gap-3">
                            {accounts.map((account) => (
                                <AccountCard
                                    key={account.id}
                                    account={account}
                                    canManage={canManage}
                                    canReceive={receivesPayments}
                                    today={today}
                                    limits={limits}
                                />
                            ))}
                        </div>
                    </section>
                )}

                <FormDialog
                    open={panel === 'income'}
                    onOpenChange={(open) => !open && closePanel()}
                    title="Catat pemasukan"
                    description="Untuk uang masuk di luar pembayaran siswa (mis. dana BOS, donasi). Pengeluaran dicatat lewat pengajuan yang disetujui."
                >
                    <IncomeForm
                        bookKey={bookKey}
                        accounts={activeAccounts}
                        categories={incomeCategories}
                        today={today}
                        limits={limits}
                        onDone={closePanel}
                    />
                </FormDialog>
                <FormDialog
                    open={panel === 'transfer'}
                    onOpenChange={(open) => !open && closePanel()}
                    title="Mutasi / setoran"
                    description="Pindah uang antar-rekening kas ini (mis. setor tunai ke bank), setoran lembaga ke kas Yayasan, atau dari kas Yayasan ke kas lembaga. Mutasi tidak dihitung sebagai pemasukan/pengeluaran."
                >
                    <TransferForm
                        accounts={activeAccounts}
                        targets={transferTargets}
                        today={today}
                        limits={limits}
                        onDone={closePanel}
                    />
                </FormDialog>
                <FormDialog
                    open={panel === 'account'}
                    onOpenChange={(open) => !open && closePanel()}
                    title="Tambah rekening bank"
                >
                    <AccountForm
                        bookKey={bookKey}
                        today={today}
                        limits={limits}
                        onDone={closePanel}
                    />
                </FormDialog>
            </div>
        </>
    );
}

function AccountCard({
    account,
    canManage,
    canReceive,
    today,
    limits,
}: {
    account: Account;
    canManage: boolean;
    canReceive: boolean;
    today: string;
    limits: Props['limits'];
}) {
    const [editing, setEditing] = useState(false);
    const custody = account.kind === 'TITIPAN';
    const Icon =
        account.kind === 'TUNAI' ? Wallet : custody ? PiggyBank : Landmark;

    return (
        <div className="space-y-2 rounded-xl border p-3">
            <div className="flex items-start justify-between gap-2">
                <div className="min-w-0">
                    <p className="flex items-center gap-1.5 font-medium">
                        <Icon className="size-4 shrink-0 text-muted-foreground" />
                        <span className="truncate">{account.name}</span>
                    </p>
                    {account.kind === 'BANK' && (
                        <p className="text-xs text-muted-foreground">
                            {[account.bank_name, account.account_number]
                                .filter(Boolean)
                                .join(' · ')}
                        </p>
                    )}
                </div>
                {canManage && !custody && (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        onClick={() => setEditing(true)}
                    >
                        Ubah
                    </Button>
                )}
            </div>
            <p
                className={`text-xl font-semibold tabular-nums ${account.balance < 0 ? 'text-destructive' : ''}`}
            >
                {formatRupiah(account.balance)}
            </p>
            {!custody && (
                <p className="text-xs text-muted-foreground">
                    Saldo awal {formatRupiah(account.opening_balance)} per{' '}
                    {formatDate(account.opening_date)}
                </p>
            )}
            {account.receives_transfers && (
                <Badge variant="secondary">Penerima transfer siswa</Badge>
            )}
            {account.receives_online && (
                <Badge variant="secondary">Penerima pembayaran online</Badge>
            )}
            {custody && (
                <p className="text-xs text-muted-foreground">
                    <Badge variant="secondary" className="mr-1">
                        Titipan
                    </Badge>
                    Uang tabungan siswa, diisi otomatis dari Kasir. Tidak
                    dihitung di saldo operasional.
                </p>
            )}
            {canManage &&
                canReceive &&
                account.kind === 'BANK' &&
                account.is_active && (
                    <ConfirmAction
                        trigger={
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="w-full"
                            >
                                {account.receives_transfers
                                    ? 'Lepas penerima transfer'
                                    : 'Jadikan penerima transfer siswa'}
                            </Button>
                        }
                        title={
                            account.receives_transfers
                                ? `Lepas ${account.name} sebagai penerima transfer?`
                                : `Jadikan ${account.name} penerima transfer siswa?`
                        }
                        description={
                            account.receives_transfers
                                ? 'Rekening ini tidak lagi ditawarkan untuk transfer pembayaran siswa.'
                                : 'Rekening ini dipakai untuk mencatat pembayaran siswa lewat transfer.'
                        }
                        action={`/keuangan/kas/rekening/${account.id}/penerima-transfer`}
                        confirmLabel={
                            account.receives_transfers
                                ? 'Lepas'
                                : 'Jadikan penerima'
                        }
                        destructive={account.receives_transfers}
                        errorBag={`receives-transfer-${account.id}`}
                        hidden={{
                            receives: account.receives_transfers ? '0' : '1',
                        }}
                    />
                )}
            {canManage &&
                canReceive &&
                account.kind === 'BANK' &&
                account.is_active && (
                    <ConfirmAction
                        trigger={
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="w-full"
                            >
                                {account.receives_online
                                    ? 'Lepas penerima pembayaran online'
                                    : 'Jadikan penerima pembayaran online'}
                            </Button>
                        }
                        title={
                            account.receives_online
                                ? `Lepas ${account.name} sebagai penerima pembayaran online?`
                                : `Jadikan ${account.name} penerima pembayaran online?`
                        }
                        description={
                            account.receives_online
                                ? 'Pembayaran online tidak lagi dibukukan ke rekening ini.'
                                : 'Pembayaran online yang lunas dibukukan ke rekening ini.'
                        }
                        action={`/keuangan/kas/rekening/${account.id}/penerima-online`}
                        confirmLabel={
                            account.receives_online
                                ? 'Lepas'
                                : 'Jadikan penerima'
                        }
                        destructive={account.receives_online}
                        errorBag={`receives-online-${account.id}`}
                        hidden={{
                            receives: account.receives_online ? '0' : '1',
                        }}
                    />
                )}

            <FormDialog
                open={editing}
                onOpenChange={setEditing}
                title={`Ubah ${account.name}`}
            >
                <Form
                    action={`/keuangan/kas/rekening/${account.id}`}
                    method="patch"
                    errorBag={`account-${account.id}`}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setEditing(false)}
                    className="space-y-3"
                >
                    {({ processing, errors }) => (
                        <>
                            {account.kind === 'BANK' && (
                                <BankFields
                                    idPrefix={`acc-${account.id}`}
                                    account={account}
                                    limits={limits}
                                    errors={errors}
                                />
                            )}
                            <OpeningFields
                                idPrefix={`acc-${account.id}`}
                                defaultAmount={String(account.opening_balance)}
                                defaultDate={account.opening_date}
                                today={today}
                                locked={account.has_entries}
                                errors={errors}
                            />
                            <InputError message={errors.form} />
                            <div className="flex flex-wrap gap-2">
                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={processing}
                                >
                                    Simpan
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() => setEditing(false)}
                                >
                                    Batal
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </FormDialog>
        </div>
    );
}

function BankFields({
    idPrefix,
    account,
    limits,
    errors,
}: {
    idPrefix: string;
    account?: Account;
    limits: Props['limits'];
    errors: Record<string, string | undefined>;
}) {
    return (
        <>
            <div className="grid gap-1.5">
                <Label htmlFor={`${idPrefix}-name`}>Nama rekening</Label>
                <Input
                    id={`${idPrefix}-name`}
                    name="name"
                    defaultValue={account?.name}
                    placeholder="mis. BSI operasional"
                    maxLength={limits.name}
                    required
                />
                <InputError message={errors.name} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor={`${idPrefix}-bank`}>Bank</Label>
                <Input
                    id={`${idPrefix}-bank`}
                    name="bank_name"
                    defaultValue={account?.bank_name ?? ''}
                    placeholder="mis. Bank Syariah Indonesia"
                    maxLength={limits.bank}
                    required
                />
                <InputError message={errors.bank_name} />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor={`${idPrefix}-number`}>
                    Nomor rekening (opsional)
                </Label>
                <Input
                    id={`${idPrefix}-number`}
                    name="account_number"
                    defaultValue={account?.account_number ?? ''}
                    inputMode="numeric"
                    maxLength={40}
                />
                <InputError message={errors.account_number} />
            </div>
        </>
    );
}

function OpeningFields({
    idPrefix,
    defaultAmount,
    defaultDate,
    today,
    locked,
    errors,
}: {
    idPrefix: string;
    defaultAmount: string;
    defaultDate: string;
    today: string;
    locked: boolean;
    errors: Record<string, string | undefined>;
}) {
    return (
        <>
            <div className="grid grid-cols-2 gap-2">
                <div className="grid gap-1.5">
                    <Label htmlFor={`${idPrefix}-opening`}>Saldo awal</Label>
                    <Input
                        id={`${idPrefix}-opening`}
                        name="opening_balance"
                        defaultValue={defaultAmount}
                        inputMode="numeric"
                        readOnly={locked}
                        required
                    />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor={`${idPrefix}-opening-date`}>
                        Per tanggal
                    </Label>
                    <Input
                        id={`${idPrefix}-opening-date`}
                        name="opening_date"
                        type="date"
                        max={today}
                        defaultValue={defaultDate}
                        readOnly={locked}
                        required
                    />
                </div>
            </div>
            {locked && (
                <p className="text-xs text-muted-foreground">
                    Saldo awal tidak bisa diubah karena rekening sudah punya
                    transaksi.
                </p>
            )}
            <InputError
                message={errors.opening_balance ?? errors.opening_date}
            />
        </>
    );
}

function AccountForm({
    bookKey,
    today,
    limits,
    onDone,
}: {
    bookKey: string;
    today: string;
    limits: Props['limits'];
    onDone: () => void;
}) {
    return (
        <Form
            action="/keuangan/kas/rekening"
            method="post"
            errorBag="createAccount"
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="space-y-3"
        >
            {({ processing, errors }) => (
                <>
                    <input type="hidden" name="kas" value={bookKey} />
                    <BankFields
                        idPrefix="new-acc"
                        limits={limits}
                        errors={errors}
                    />
                    <OpeningFields
                        idPrefix="new-acc"
                        defaultAmount="0"
                        defaultDate={today}
                        today={today}
                        locked={false}
                        errors={errors}
                    />
                    <InputError message={errors.form} />
                    <div className="grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                        <Button type="submit" disabled={processing}>
                            Simpan rekening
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

function IncomeForm({
    bookKey,
    accounts,
    categories,
    today,
    limits,
    onDone,
}: {
    bookKey: string;
    accounts: Account[];
    categories: Option[];
    today: string;
    limits: Props['limits'];
    onDone: () => void;
}) {
    return (
        <Form
            action="/keuangan/kas/pemasukan"
            method="post"
            errorBag="income"
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="space-y-3"
        >
            {({ processing, errors }) => (
                <>
                    <input type="hidden" name="kas" value={bookKey} />
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="inc-account">
                                Masuk ke rekening
                            </Label>
                            <select
                                id="inc-account"
                                name="account_id"
                                className={selectClass}
                                required
                            >
                                {accounts.map((account) => (
                                    <option key={account.id} value={account.id}>
                                        {account.name}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.account_id} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="inc-date">Tanggal</Label>
                            <Input
                                id="inc-date"
                                name="entry_date"
                                type="date"
                                max={today}
                                defaultValue={today}
                                required
                            />
                            <InputError message={errors.entry_date} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="inc-category">Kategori</Label>
                            <select
                                id="inc-category"
                                name="category_id"
                                className={selectClass}
                                required
                            >
                                {categories.map((category) => (
                                    <option
                                        key={category.value}
                                        value={category.value}
                                    >
                                        {category.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.category_id} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="inc-amount">Jumlah (Rp)</Label>
                            <Input
                                id="inc-amount"
                                name="amount"
                                inputMode="numeric"
                                placeholder="mis. 2.500.000"
                                required
                            />
                            <InputError message={errors.amount} />
                        </div>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="inc-description">Uraian</Label>
                        <Input
                            id="inc-description"
                            name="description"
                            placeholder="mis. Dana BOS tahap 2"
                            maxLength={limits.description}
                            required
                        />
                        <InputError message={errors.description} />
                    </div>
                    <InputError message={errors.form} />
                    <div className="grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                        <Button type="submit" disabled={processing}>
                            Simpan pemasukan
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

function TransferForm({
    accounts,
    targets,
    today,
    limits,
    onDone,
}: {
    accounts: Account[];
    targets: Option[];
    today: string;
    limits: Props['limits'];
    onDone: () => void;
}) {
    const [from, setFrom] = useState(accounts[0]?.id ?? '');
    const destinations = targets.filter((target) => target.value !== from);

    return (
        <Form
            action="/keuangan/kas/mutasi"
            method="post"
            errorBag="transfer"
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="space-y-3"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="trf-from">Dari rekening</Label>
                            <select
                                id="trf-from"
                                name="account_id"
                                className={selectClass}
                                value={from}
                                onChange={(event) =>
                                    setFrom(event.target.value)
                                }
                                required
                            >
                                {accounts.map((account) => (
                                    <option key={account.id} value={account.id}>
                                        {account.name} — saldo{' '}
                                        {formatRupiah(account.balance)}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.account_id} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="trf-to">Ke rekening</Label>
                            <select
                                id="trf-to"
                                name="to_account_id"
                                className={selectClass}
                                required
                            >
                                {destinations.map((target) => (
                                    <option
                                        key={target.value}
                                        value={target.value}
                                    >
                                        {target.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.to_account_id} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="trf-date">Tanggal</Label>
                            <Input
                                id="trf-date"
                                name="entry_date"
                                type="date"
                                max={today}
                                defaultValue={today}
                                required
                            />
                            <InputError message={errors.entry_date} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="trf-amount">Jumlah (Rp)</Label>
                            <Input
                                id="trf-amount"
                                name="amount"
                                inputMode="numeric"
                                placeholder="mis. 5.000.000"
                                required
                            />
                            <InputError message={errors.amount} />
                        </div>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="trf-description">Uraian</Label>
                        <Input
                            id="trf-description"
                            name="description"
                            placeholder="mis. Setoran SPP Oktober"
                            maxLength={limits.description}
                            required
                        />
                        <InputError message={errors.description} />
                    </div>
                    <InputError message={errors.form} />
                    <div className="grid grid-cols-[repeat(auto-fit,minmax(9rem,1fr))] gap-2 sm:flex sm:flex-wrap">
                        <Button type="submit" disabled={processing}>
                            Simpan mutasi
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

function LedgerItem({
    row,
    canManage,
    reasonMax,
}: {
    row: LedgerRow;
    canManage: boolean;
    reasonMax: number;
}) {
    const voided = row.status === 'BATAL';
    const incoming = row.direction === 'MASUK';
    // Mutasi dibatalkan dari sisi pengirim (baris KELUAR); transaksi lain dari asalnya.
    const voidsTransfer =
        row.source === 'MUTASI' && !incoming && row.source_id !== null;
    const canVoid =
        canManage &&
        row.type === 'entry' &&
        !voided &&
        (row.source === 'MANUAL' || voidsTransfer);

    return (
        <li className="space-y-2 p-3 text-sm">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0 space-y-0.5">
                    <p className={voided ? 'line-through' : 'font-medium'}>
                        {row.description}
                        {row.source === 'PEMBAYARAN' && (
                            <Badge variant="secondary" className="ml-2">
                                Otomatis
                            </Badge>
                        )}
                        {row.source === 'MUTASI' && (
                            <Badge variant="secondary" className="ml-2">
                                Mutasi
                            </Badge>
                        )}
                        {voided && (
                            <Badge variant="outline" className="ml-2">
                                Batal
                            </Badge>
                        )}
                    </p>
                    <p className="text-muted-foreground">
                        {[
                            formatDate(row.date),
                            row.category,
                            row.account,
                            row.recorded_by && `oleh ${row.recorded_by}`,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                    {row.void_reason && (
                        <p className="text-destructive">
                            Dibatalkan: {row.void_reason}
                        </p>
                    )}
                </div>
                <div className="text-right">
                    <p
                        className={`font-semibold tabular-nums ${voided ? 'text-muted-foreground line-through' : incoming ? 'text-emerald-700 dark:text-emerald-400' : 'text-destructive'}`}
                    >
                        {incoming ? '+' : '−'}
                        {formatRupiah(row.amount)}
                    </p>
                    {row.balance !== null && (
                        <p className="text-xs text-muted-foreground tabular-nums">
                            Saldo {formatRupiah(row.balance)}
                        </p>
                    )}
                    {row.source === 'PEMBAYARAN' && row.source_id && (
                        <Link
                            href={`/keuangan/kuitansi/${row.source_id}`}
                            className="text-xs underline underline-offset-4"
                        >
                            Kuitansi
                        </Link>
                    )}
                    {row.source === 'SELISIH' && row.source_id && (
                        <Link
                            href={`/keuangan/sesi-kasir/${row.source_id}`}
                            className="text-xs underline underline-offset-4"
                        >
                            Sesi kasir
                        </Link>
                    )}
                    {canVoid && (
                        <ConfirmAction
                            trigger={
                                <Button type="button" variant="ghost" size="sm">
                                    Batalkan
                                </Button>
                            }
                            title={
                                voidsTransfer
                                    ? 'Batalkan mutasi ini?'
                                    : 'Batalkan transaksi ini?'
                            }
                            description={`${formatRupiah(row.amount)}. Transaksi tetap tercatat dengan status dibatalkan.`}
                            action={
                                voidsTransfer
                                    ? `/keuangan/kas/mutasi/${row.source_id}/batalkan`
                                    : `/keuangan/kas/transaksi/${row.id}/batalkan`
                            }
                            confirmLabel="Batalkan transaksi"
                            reason={{
                                label: 'Alasan pembatalan',
                                max: reasonMax,
                            }}
                            errorBag={`void-${row.id}`}
                        />
                    )}
                </div>
            </div>
        </li>
    );
}

function SelectField({
    id,
    label,
    value,
    options,
    onChange,
}: {
    id: string;
    label: string;
    value: string;
    options: Option[];
    onChange: (value: string) => void;
}) {
    return (
        <div className="grid min-w-0 gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            <select
                id={id}
                className={selectClass}
                value={value}
                onChange={(event) => onChange(event.target.value)}
            >
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </div>
    );
}

function Stat({ label, value }: { label: string; value: string }) {
    return (
        <div className="rounded-xl border p-3">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="text-lg font-semibold tabular-nums">{value}</dd>
        </div>
    );
}
