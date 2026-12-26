import { Form, Head } from '@inertiajs/react';
import { Calculator, Pencil, Plus, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { selectClass } from '@/components/native-select';
import { PageTabs, usePageTab } from '@/components/page-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Kind = 'ASET' | 'HABIS_PAKAI';

type Category = {
    id: string;
    code: string;
    name: string;
    kind: Kind;
    is_active: boolean;
    /** IV-14: pengaturan penyusutan (hanya aset tetap). Akun kosong = bawaan. */
    depreciation: {
        method: string;
        life_years: number;
        asset_account_id: string | null;
        accumulated_account_id: string | null;
        expense_account_id: string | null;
    } | null;
};

type AccountOption = {
    id: string;
    code: string;
    name: string;
    contra: boolean;
};

type DepreciationOptions = {
    methods: { value: string; label: string }[];
    assetAccounts: AccountOption[];
    expenseAccounts: AccountOption[];
    defaults: { asset: string; accumulated: string; expense: string };
    ledgerReady: boolean;
};

type Props = {
    kinds: { value: Kind; label: string }[];
    categories: Category[];
    depreciation: DepreciationOptions;
};

const BASE_URL = '/sarpras/kategori';
const KINDS = ['ASET', 'HABIS_PAKAI'] as const;

/**
 * Pengaturan → Kategori barang (PRD-013 §5.1). Berlaku untuk seluruh yayasan; kode tetap karena dipakai di kode
 * barang. Tidak ada hapus, hanya nonaktifkan. Hak akses sudah dicek server.
 */
export default function InventoryCategories({
    kinds,
    categories,
    depreciation,
}: Props) {
    const [tab, setTab] = usePageTab(KINDS, 'ASET', 'jenis');
    const [creating, setCreating] = useState(false);
    const shown = categories.filter((category) => category.kind === tab);
    const kindLabel = (value: Kind) =>
        kinds.find((kind) => kind.value === value)?.label ?? value;

    return (
        <>
            <Head title="Kategori barang" />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <Heading
                        title="Kategori barang"
                        description="Pengelompokan barang sarpras untuk seluruh yayasan. Kode kategori ikut membentuk kode barang."
                    />
                    <div className="flex flex-wrap gap-2">
                        <ConfirmAction
                            trigger={
                                <Button type="button" variant="outline">
                                    <Sparkles />
                                    Isi contoh
                                </Button>
                            }
                            title="Isi kategori contoh?"
                            description="Menambahkan kategori umum (Elektronik, Komputer, Furnitur, ATK, Kebersihan, dan lainnya) yang kode dan namanya belum ada. Kategori yang sudah ada tidak diubah."
                            action={`${BASE_URL}/isi-contoh`}
                            confirmLabel="Isi contoh"
                            destructive={false}
                            errorBag="defaults"
                        />
                        <Button type="button" onClick={() => setCreating(true)}>
                            <Plus />
                            Tambah kategori
                        </Button>
                    </div>
                </div>

                <PageTabs
                    label="Jenis kategori"
                    value={tab}
                    onChange={setTab}
                    tabs={kinds.map((kind) => ({
                        value: kind.value,
                        label: kind.label,
                        badge: categories.filter(
                            (category) => category.kind === kind.value,
                        ).length,
                    }))}
                />

                <section
                    aria-label={`Kategori ${kindLabel(tab).toLowerCase()}`}
                    className="rounded-xl border"
                >
                    {shown.length === 0 ? (
                        <p className="p-4 text-sm text-muted-foreground">
                            Belum ada kategori {kindLabel(tab).toLowerCase()}.
                            Tambahkan lewat tombol Tambah kategori, atau pakai
                            Isi contoh.
                        </p>
                    ) : (
                        <ul className="divide-y">
                            {shown.map((category) => (
                                <CategoryRow
                                    depreciation={depreciation}
                                    key={category.id}
                                    category={category}
                                    kinds={kinds}
                                />
                            ))}
                        </ul>
                    )}
                </section>
            </div>

            <FormDialog
                open={creating}
                onOpenChange={setCreating}
                title="Tambah kategori"
            >
                <Form
                    action={BASE_URL}
                    method="post"
                    errorBag="create"
                    resetOnSuccess
                    options={{ preserveScroll: true }}
                    onSuccess={() => setCreating(false)}
                    className="space-y-3"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-1.5">
                                <Label htmlFor="category-code">Kode</Label>
                                <Input
                                    id="category-code"
                                    name="code"
                                    placeholder="mis. ELK"
                                    maxLength={10}
                                    className="uppercase"
                                    required
                                />
                                <p className="text-xs text-muted-foreground">
                                    2–10 huruf atau angka. Tidak bisa diubah
                                    setelah disimpan.
                                </p>
                                <InputError message={errors.code} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="category-name">Nama</Label>
                                <Input
                                    id="category-name"
                                    name="name"
                                    placeholder="mis. Elektronik"
                                    maxLength={60}
                                    required
                                />
                                <InputError message={errors.name} />
                            </div>
                            <KindSelect
                                id="category-kind"
                                kinds={kinds}
                                defaultValue={tab}
                                error={errors.kind}
                            />
                            <Button type="submit" disabled={processing}>
                                <Plus />
                                Tambah
                            </Button>
                        </>
                    )}
                </Form>
            </FormDialog>
        </>
    );
}

function CategoryRow({
    category,
    kinds,
    depreciation,
}: {
    category: Category;
    kinds: Props['kinds'];
    depreciation: DepreciationOptions;
}) {
    const [editing, setEditing] = useState(false);
    const [settingDepreciation, setSettingDepreciation] = useState(false);
    const methodLabel =
        depreciation.methods.find(
            (method) => method.value === category.depreciation?.method,
        )?.label ?? '';
    const url = `${BASE_URL}/${category.id}`;

    return (
        <li className="flex flex-wrap items-start justify-between gap-3 p-4">
            <div className="min-w-0 space-y-1">
                <p
                    className={
                        'font-medium break-words ' +
                        (category.is_active ? '' : 'text-muted-foreground')
                    }
                >
                    {category.name}
                </p>
                <div className="flex flex-wrap items-center gap-1.5">
                    <span className="font-mono text-xs text-muted-foreground">
                        {category.code}
                    </span>
                    {!category.is_active && (
                        <Badge variant="outline">Nonaktif</Badge>
                    )}
                    {category.depreciation && (
                        <span className="text-xs text-muted-foreground">
                            ·{' '}
                            {category.depreciation.method === 'TIDAK_DISUSUTKAN'
                                ? methodLabel
                                : `${methodLabel} ${category.depreciation.life_years} th`}
                        </span>
                    )}
                </div>
            </div>

            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => setEditing(true)}
                >
                    <Pencil />
                    Ubah
                </Button>
                {category.depreciation && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => setSettingDepreciation(true)}
                    >
                        <Calculator />
                        Penyusutan
                    </Button>
                )}
                {category.is_active ? (
                    <ConfirmAction
                        trigger={
                            <Button type="button" variant="outline" size="sm">
                                Nonaktifkan
                            </Button>
                        }
                        title={`Nonaktifkan ${category.name}?`}
                        description="Kategori ini tidak bisa dipilih untuk barang baru. Barang lama yang memakainya tetap tersimpan."
                        action={`${url}/nonaktifkan`}
                        confirmLabel="Ya, nonaktifkan"
                        errorBag={`status-${category.id}`}
                    />
                ) : (
                    <ConfirmAction
                        trigger={
                            <Button type="button" variant="outline" size="sm">
                                Aktifkan kembali
                            </Button>
                        }
                        title={`Aktifkan kembali ${category.name}?`}
                        description="Kategori ini bisa dipilih lagi untuk barang baru."
                        action={`${url}/aktifkan`}
                        confirmLabel="Aktifkan"
                        destructive={false}
                        errorBag={`status-${category.id}`}
                    />
                )}
            </div>

            {category.depreciation && (
                <DepreciationDialog
                    key={String(settingDepreciation)}
                    open={settingDepreciation}
                    onOpenChange={setSettingDepreciation}
                    category={category}
                    settings={category.depreciation}
                    options={depreciation}
                />
            )}

            <FormDialog
                open={editing}
                onOpenChange={setEditing}
                title={`Ubah kategori ${category.code}`}
                description="Kode tidak bisa diubah."
            >
                <Form
                    action={url}
                    method="patch"
                    errorBag={`edit-${category.id}`}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setEditing(false)}
                    className="space-y-3"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-1.5">
                                <Label htmlFor={`name-${category.id}`}>
                                    Nama
                                </Label>
                                <Input
                                    id={`name-${category.id}`}
                                    name="name"
                                    defaultValue={category.name}
                                    maxLength={60}
                                    required
                                    autoFocus
                                />
                                <InputError message={errors.name} />
                            </div>
                            <KindSelect
                                id={`kind-${category.id}`}
                                kinds={kinds}
                                defaultValue={category.kind}
                                error={errors.kind}
                            />
                            <div className="flex flex-wrap gap-2">
                                <Button type="submit" disabled={processing}>
                                    Simpan
                                </Button>
                                <Button
                                    type="button"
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
        </li>
    );
}

function KindSelect({
    id,
    kinds,
    defaultValue,
    error,
}: {
    id: string;
    kinds: Props['kinds'];
    defaultValue: Kind;
    error?: string;
}) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={id}>Jenis</Label>
            <select
                id={id}
                name="kind"
                defaultValue={defaultValue}
                className={selectClass}
            >
                {kinds.map((kind) => (
                    <option key={kind.value} value={kind.value}>
                        {kind.label}
                    </option>
                ))}
            </select>
            <p className="text-xs text-muted-foreground">
                Aset tetap dicatat per unit atau kolektif; habis pakai dicatat
                sebagai stok.
            </p>
            <InputError message={error} />
        </div>
    );
}

/**
 * Pengaturan penyusutan kategori aset tetap (PRD-013 IV-14a §18.2, OD-IV-61, OD-IV-62). Akun kosong = akun bawaan
 * Pembukuan; mengubahnya berlaku ke depan (bulan yang sudah diproses tidak berubah).
 */
function DepreciationDialog({
    open,
    onOpenChange,
    category,
    settings,
    options,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    category: Category;
    settings: NonNullable<Category['depreciation']>;
    options: DepreciationOptions;
}) {
    const [method, setMethod] = useState(settings.method);
    const assetAccounts = options.assetAccounts.filter((item) => !item.contra);
    const accumulatedAccounts = options.assetAccounts.filter(
        (item) => item.contra,
    );

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={`Penyusutan ${category.name}`}
            description="Berlaku untuk aset kategori ini yang tidak punya pengaturan sendiri. Perubahan berlaku ke depan."
        >
            <Form
                action={`${BASE_URL}/${category.id}/penyusutan`}
                method="post"
                errorBag={`depreciation-${category.id}`}
                options={{ preserveScroll: true }}
                onSuccess={() => onOpenChange(false)}
                className="space-y-3"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-1.5">
                            <Label htmlFor={`method-${category.id}`}>
                                Metode
                            </Label>
                            <select
                                id={`method-${category.id}`}
                                name="method"
                                className={selectClass}
                                value={method}
                                onChange={(event) =>
                                    setMethod(event.target.value)
                                }
                            >
                                {options.methods.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.method} />
                        </div>
                        {method !== 'TIDAK_DISUSUTKAN' && (
                            <div className="grid gap-1.5">
                                <Label htmlFor={`life-${category.id}`}>
                                    Masa manfaat (tahun)
                                </Label>
                                <Input
                                    id={`life-${category.id}`}
                                    name="life_years"
                                    type="number"
                                    min={1}
                                    max={50}
                                    inputMode="numeric"
                                    defaultValue={settings.life_years}
                                    required
                                />
                                <InputError message={errors.life_years} />
                            </div>
                        )}
                        {options.ledgerReady ? (
                            <>
                                <AccountSelect
                                    name="asset_account_id"
                                    label="Akun aset tetap"
                                    accounts={assetAccounts}
                                    fallback={options.defaults.asset}
                                    value={settings.asset_account_id}
                                    error={errors.asset_account_id}
                                />
                                <AccountSelect
                                    name="accumulated_account_id"
                                    label="Akun akumulasi penyusutan"
                                    accounts={accumulatedAccounts}
                                    fallback={options.defaults.accumulated}
                                    value={settings.accumulated_account_id}
                                    error={errors.accumulated_account_id}
                                />
                                <AccountSelect
                                    name="expense_account_id"
                                    label="Akun beban penyusutan"
                                    accounts={options.expenseAccounts}
                                    fallback={options.defaults.expense}
                                    value={settings.expense_account_id}
                                    error={errors.expense_account_id}
                                />
                            </>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                Akun Pembukuan bisa dipilih setelah Pembukuan
                                diaktifkan. Sementara itu dipakai akun bawaan (
                                {options.defaults.asset},{' '}
                                {options.defaults.accumulated},{' '}
                                {options.defaults.expense}).
                            </p>
                        )}
                        <div className="flex flex-wrap gap-2">
                            <Button type="submit" disabled={processing}>
                                Simpan
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => onOpenChange(false)}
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

function AccountSelect({
    name,
    label,
    accounts,
    fallback,
    value,
    error,
}: {
    name: string;
    label: string;
    accounts: AccountOption[];
    fallback: string;
    value: string | null;
    error?: string;
}) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={`${name}-select`}>{label}</Label>
            <select
                id={`${name}-select`}
                name={name}
                className={selectClass}
                defaultValue={value ?? ''}
            >
                <option value="">Bawaan ({fallback})</option>
                {accounts.map((account) => (
                    <option key={account.id} value={account.id}>
                        {account.code} {account.name}
                    </option>
                ))}
            </select>
            <InputError message={error} />
        </div>
    );
}
