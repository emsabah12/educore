import { Form, Head, Link, router } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    FileUp,
    PackageMinus,
    PackagePlus,
    Pencil,
    Plus,
    Search,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { ConfirmAction } from '@/components/confirm-action';
import { FormDialog } from '@/components/form-dialog';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import type { Option } from '@/components/inventory/asset';
import { formatNumber } from '@/components/inventory/format';
import type {
    IssuePage,
    RequestRow,
} from '@/components/inventory/stock-activity';
import {
    IssuesTab,
    LowStockBadge,
    RequestsTab,
} from '@/components/inventory/stock-activity';
import type {
    CountOwner,
    SupplyCountRow,
    WarehouseOption,
} from '@/components/inventory/supply-count';
import { SupplyCountsTab } from '@/components/inventory/supply-count';
import { selectClass } from '@/components/native-select';
import { PageTabs, usePageTab } from '@/components/page-tabs';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type StockRow = {
    id: string;
    supply: string;
    unit: string;
    category: string;
    warehouse: string;
    organization: string;
    quantity: number;
    minimum: number | null;
    low: boolean;
    updated_at: string | null;
};

type CatalogItem = {
    id: string;
    name: string;
    unit: string;
    category_id: string;
    category: string;
    active: boolean;
};

type Filters = {
    q: string;
    gudang: string | null;
    kategori: string | null;
    lembaga: string | null;
    menipis: boolean;
};

type Props = {
    filters: Filters;
    stock: StockRow[];
    page: { current: number; last: number; total: number };
    options: {
        warehouses: Option[];
        organizations: Option[];
        categories: Option[];
    };
    catalog: CatalogItem[];
    canManage: boolean;
    issues: IssuePage;
    requests: RequestRow[];
    requestStatus: string | null;
    requestStatuses: Option[];
    pendingRequests: number;
    /** IV-11: tab Hitung stok. */
    counts: SupplyCountRow[];
    countOwners: CountOwner[];
    warehouses: WarehouseOption[];
};

const BASE = '/sarpras/stok';
const TABS = ['stok', 'keluar', 'permintaan', 'hitung', 'katalog'] as const;

/**
 * Sarpras → Stok habis pakai (PRD-013 §8.1–§8.2, IV-4a): tab Stok (saldo per lembaga × gudang × barang) dan tab
 * Katalog (barang habis pakai seluruh yayasan). IV-4b: tab Keluar (catatan barang keluar) dan Permintaan (antrean
 * permintaan pegawai, khusus petugas; lencana = jumlah Diajukan).
 */
export default function InventoryStock({
    filters,
    stock,
    page,
    options,
    catalog,
    canManage,
    issues,
    requests,
    requestStatus,
    requestStatuses,
    pendingRequests,
    counts,
    countOwners,
    warehouses,
}: Props) {
    const [requestedTab, setTab] = usePageTab(TABS, 'stok', 'tab');
    // Tab Permintaan hanya untuk petugas; alamat lama ?tab=permintaan jatuh ke Stok.
    const tab =
        requestedTab === 'permintaan' && !canManage ? 'stok' : requestedTab;
    const [creating, setCreating] = useState(false);

    const visit = (next: Partial<Filters> & { page?: number }) =>
        router.get(
            BASE,
            Object.fromEntries(
                Object.entries({ ...filters, ...next, tab })
                    .filter(
                        ([key, value]) =>
                            value !== null &&
                            value !== '' &&
                            value !== false &&
                            !(key === 'tab' && value === 'stok'),
                    )
                    // Saringan "menipis" dikirim sebagai ?menipis=1.
                    .map(([key, value]) => [key, value === true ? '1' : value]),
            ),
            { preserveState: true, preserveScroll: true },
        );

    const submitSearch = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const value = new FormData(event.currentTarget).get('q');
        visit({ q: typeof value === 'string' ? value : '', page: 1 });
    };

    const select = (
        name: 'gudang' | 'kategori' | 'lembaga',
        label: string,
        items: Option[],
        allLabel: string,
    ) => (
        <select
            aria-label={label}
            className={selectClass}
            value={filters[name] ?? ''}
            onChange={(event) =>
                visit({ [name]: event.target.value || null, page: 1 })
            }
        >
            <option value="">{allLabel}</option>
            {items.map((item) => (
                <option key={item.value} value={item.value}>
                    {item.label}
                </option>
            ))}
        </select>
    );

    return (
        <>
            <Head title="Stok habis pakai" />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <Heading
                        title="Stok habis pakai"
                        description="ATK, bahan praktik, kebersihan, dan barang lain yang habis dipakai. Stok dicatat per gudang."
                    />
                    {canManage && tab === 'keluar' && (
                        <Button asChild>
                            <Link href="/sarpras/keluar/baru">
                                <PackageMinus />
                                Catat barang keluar
                            </Link>
                        </Button>
                    )}
                    {canManage && (tab === 'stok' || tab === 'katalog') && (
                        <div className="flex flex-wrap gap-2">
                            {/* IV-16 (§20): stok awal dari Excel. */}
                            <Button asChild variant="outline">
                                <Link
                                    href={`/sarpras/stok/impor${filters.lembaga ? `?lembaga=${filters.lembaga}` : ''}`}
                                >
                                    <FileUp />
                                    Impor stok awal
                                </Link>
                            </Button>
                            <Button asChild>
                                <Link href="/sarpras/penerimaan/baru-habis-pakai">
                                    <PackagePlus />
                                    Terima barang
                                </Link>
                            </Button>
                        </div>
                    )}
                </div>

                <PageTabs
                    label="Bagian stok"
                    value={tab}
                    onChange={setTab}
                    tabs={[
                        { value: 'stok', label: 'Stok' },
                        { value: 'keluar', label: 'Keluar' },
                        ...(canManage
                            ? [
                                  {
                                      value: 'permintaan' as const,
                                      label: 'Permintaan',
                                      badge: pendingRequests,
                                  },
                              ]
                            : []),
                        {
                            value: 'hitung',
                            label: 'Hitung stok',
                            badge: counts.filter(
                                (count) => count.status === 'BERJALAN',
                            ).length,
                        },
                        {
                            value: 'katalog',
                            label: 'Katalog',
                            badge: catalog.filter((item) => item.active).length,
                        },
                    ]}
                />

                {tab === 'hitung' ? (
                    <SupplyCountsTab
                        counts={counts}
                        owners={countOwners}
                        warehouses={warehouses}
                    />
                ) : tab === 'stok' ? (
                    <section className="rounded-xl border">
                        <div className="grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-3">
                            <form
                                onSubmit={submitSearch}
                                role="search"
                                className="relative sm:col-span-2 lg:col-span-3"
                            >
                                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    name="q"
                                    type="search"
                                    defaultValue={filters.q}
                                    placeholder="Cari nama barang…"
                                    aria-label="Cari barang"
                                    className="pl-9"
                                    maxLength={100}
                                />
                            </form>
                            {select(
                                'gudang',
                                'Gudang',
                                options.warehouses,
                                'Semua gudang',
                            )}
                            {select(
                                'kategori',
                                'Kategori',
                                options.categories,
                                'Semua kategori',
                            )}
                            {options.organizations.length > 1 &&
                                select(
                                    'lembaga',
                                    'Lembaga pemilik',
                                    options.organizations,
                                    'Semua lembaga',
                                )}
                            <label className="flex min-h-10 items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    className="size-4 accent-primary"
                                    checked={filters.menipis}
                                    onChange={(event) =>
                                        visit({
                                            menipis: event.target.checked,
                                            page: 1,
                                        })
                                    }
                                />
                                Hanya yang menipis
                            </label>
                        </div>

                        {stock.length === 0 ? (
                            <p className="border-t p-6 text-center text-sm text-muted-foreground">
                                {page.total === 0 &&
                                filters.q === '' &&
                                !filters.gudang &&
                                !filters.kategori &&
                                !filters.lembaga &&
                                !filters.menipis
                                    ? 'Belum ada stok. Catat barang masuk lewat Terima barang.'
                                    : 'Tidak ada stok yang cocok dengan saringan.'}
                            </p>
                        ) : (
                            <>
                                <div className="hidden overflow-x-auto border-t md:block">
                                    <table className="w-full text-sm">
                                        <thead className="bg-muted/50 text-left text-xs tracking-wide text-muted-foreground uppercase">
                                            <tr>
                                                <th
                                                    scope="col"
                                                    className="px-4 py-3 font-semibold"
                                                >
                                                    Barang
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-4 py-3 font-semibold"
                                                >
                                                    Gudang
                                                </th>
                                                <th
                                                    scope="col"
                                                    className="px-4 py-3 text-right font-semibold"
                                                >
                                                    Saldo
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {stock.map((row) => (
                                                <tr
                                                    key={row.id}
                                                    className="align-top"
                                                >
                                                    <td className="px-4 py-3">
                                                        <Link
                                                            href={`${BASE}/${row.id}`}
                                                            className="font-medium text-primary hover:underline"
                                                        >
                                                            {row.supply}
                                                        </Link>
                                                        <div className="text-xs text-muted-foreground">
                                                            {row.category}
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        {row.warehouse}
                                                        <div className="text-xs text-muted-foreground">
                                                            {row.organization}
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-3 text-right font-semibold whitespace-nowrap">
                                                        {formatNumber(
                                                            row.quantity,
                                                        )}{' '}
                                                        <span className="font-normal text-muted-foreground">
                                                            {row.unit}
                                                        </span>
                                                        <MinimumNote
                                                            row={row}
                                                        />
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                                <ul className="divide-y border-t md:hidden">
                                    {stock.map((row) => (
                                        <li key={row.id}>
                                            <Link
                                                href={`${BASE}/${row.id}`}
                                                className="flex items-start justify-between gap-3 p-4 hover:bg-muted/40"
                                            >
                                                <div className="min-w-0 space-y-1">
                                                    <p className="font-semibold break-words">
                                                        {row.supply}
                                                    </p>
                                                    <p className="text-sm break-words text-muted-foreground">
                                                        {row.warehouse} ·{' '}
                                                        {row.organization}
                                                    </p>
                                                </div>
                                                <p className="shrink-0 text-right font-semibold">
                                                    {formatNumber(row.quantity)}
                                                    <span className="block text-xs font-normal text-muted-foreground">
                                                        {row.unit}
                                                    </span>
                                                    <MinimumNote row={row} />
                                                </p>
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            </>
                        )}

                        {page.last > 1 && (
                            <nav
                                aria-label="Halaman stok"
                                className="flex flex-wrap items-center justify-between gap-3 border-t p-4 text-sm"
                            >
                                <span className="text-muted-foreground">
                                    Halaman {page.current} dari {page.last}
                                </span>
                                <div className="flex gap-2">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        disabled={page.current <= 1}
                                        onClick={() =>
                                            visit({ page: page.current - 1 })
                                        }
                                    >
                                        <ChevronLeft />
                                        Sebelumnya
                                    </Button>
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        disabled={page.current >= page.last}
                                        onClick={() =>
                                            visit({ page: page.current + 1 })
                                        }
                                    >
                                        Berikutnya
                                        <ChevronRight />
                                    </Button>
                                </div>
                            </nav>
                        )}
                    </section>
                ) : tab === 'keluar' ? (
                    <IssuesTab issues={issues} />
                ) : tab === 'permintaan' ? (
                    <RequestsTab
                        requests={requests}
                        status={requestStatus}
                        statuses={requestStatuses}
                    />
                ) : (
                    <section className="rounded-xl border">
                        <div className="flex flex-wrap items-center justify-between gap-3 p-4">
                            <p className="text-sm text-muted-foreground">
                                Katalog berlaku untuk seluruh yayasan. Satu
                                barang satu satuan (tanpa konversi box ↔ pcs).
                            </p>
                            {canManage && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setCreating(true)}
                                >
                                    <Plus />
                                    Tambah barang
                                </Button>
                            )}
                        </div>
                        {catalog.length === 0 ? (
                            <p className="border-t p-6 text-center text-sm text-muted-foreground">
                                Katalog masih kosong.
                                {options.categories.length === 0 &&
                                    ' Tambahkan dulu kategori berjenis Habis pakai di Pengaturan → Kategori barang.'}
                            </p>
                        ) : (
                            <ul className="divide-y border-t">
                                {catalog.map((item) => (
                                    <CatalogRow
                                        key={item.id}
                                        item={item}
                                        categories={options.categories}
                                        canManage={canManage}
                                    />
                                ))}
                            </ul>
                        )}
                    </section>
                )}
            </div>

            {canManage && (
                <SupplyDialog
                    open={creating}
                    onOpenChange={setCreating}
                    title="Tambah barang ke katalog"
                    action="/sarpras/katalog"
                    method="post"
                    errorBag="supply"
                    categories={options.categories}
                />
            )}
        </>
    );
}

function CatalogRow({
    item,
    categories,
    canManage,
}: {
    item: CatalogItem;
    categories: Option[];
    canManage: boolean;
}) {
    const [editing, setEditing] = useState(false);
    const url = `/sarpras/katalog/${item.id}`;

    return (
        <li className="flex flex-wrap items-center justify-between gap-3 p-4">
            <div className="min-w-0">
                <p className="font-medium break-words">
                    {item.name}{' '}
                    {!item.active && (
                        <span className="rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground">
                            Nonaktif
                        </span>
                    )}
                </p>
                <p className="text-sm text-muted-foreground">
                    {item.category} · satuan {item.unit}
                </p>
            </div>
            {canManage && (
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
                    <ConfirmAction
                        trigger={
                            <Button type="button" variant="outline" size="sm">
                                {item.active
                                    ? 'Nonaktifkan'
                                    : 'Aktifkan kembali'}
                            </Button>
                        }
                        title={
                            item.active
                                ? `Nonaktifkan ${item.name}?`
                                : `Aktifkan kembali ${item.name}?`
                        }
                        description={
                            item.active
                                ? 'Barang ini tidak bisa dipilih untuk transaksi baru. Stok & riwayatnya tetap tersimpan.'
                                : 'Barang ini bisa dipilih lagi untuk transaksi baru.'
                        }
                        action={`${url}/status`}
                        hidden={{ active: item.active ? '0' : '1' }}
                        confirmLabel={
                            item.active ? 'Ya, nonaktifkan' : 'Aktifkan'
                        }
                        destructive={item.active}
                        errorBag={`supply-status-${item.id}`}
                    />
                    <SupplyDialog
                        open={editing}
                        onOpenChange={setEditing}
                        title={`Ubah ${item.name}`}
                        action={url}
                        method="patch"
                        errorBag={`supply-${item.id}`}
                        categories={categories}
                        item={item}
                    />
                </div>
            )}
        </li>
    );
}

function SupplyDialog({
    open,
    onOpenChange,
    title,
    action,
    method,
    errorBag,
    categories,
    item,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    action: string;
    method: 'post' | 'patch';
    errorBag: string;
    categories: Option[];
    item?: CatalogItem;
}) {
    const options =
        item &&
        !categories.some((category) => category.value === item.category_id)
            ? [...categories, { value: item.category_id, label: item.category }]
            : categories;

    return (
        <FormDialog open={open} onOpenChange={onOpenChange} title={title}>
            <Form
                action={action}
                method={method}
                errorBag={errorBag}
                options={{ preserveScroll: true }}
                onSuccess={() => onOpenChange(false)}
                resetOnSuccess={method === 'post'}
                className="space-y-3"
            >
                {({ processing, errors }) => (
                    <>
                        <Field label="Nama barang" error={errors.name}>
                            <Input
                                name="name"
                                defaultValue={item?.name ?? ''}
                                maxLength={100}
                                required
                                placeholder="mis. Kertas HVS A4 70 gsm"
                            />
                        </Field>
                        <Field label="Kategori" error={errors.category_id}>
                            <select
                                name="category_id"
                                defaultValue={item?.category_id ?? ''}
                                required
                                className={selectClass}
                            >
                                <option value="" disabled>
                                    {options.length === 0
                                        ? 'Belum ada kategori habis pakai'
                                        : 'Pilih kategori'}
                                </option>
                                {options.map((category) => (
                                    <option
                                        key={category.value}
                                        value={category.value}
                                    >
                                        {category.label}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field label="Satuan" error={errors.unit}>
                            <Input
                                name="unit"
                                defaultValue={item?.unit ?? ''}
                                maxLength={20}
                                required
                                placeholder="mis. rim, pcs, box, liter"
                            />
                        </Field>
                        <InputError message={errors.form} />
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

function Field({
    label,
    error,
    children,
}: {
    label: string;
    error?: string;
    children: React.ReactNode;
}) {
    return (
        <div className="grid content-start gap-1.5">
            <label className="grid gap-1.5 text-sm font-medium">
                {label}
                {children}
            </label>
            <InputError message={error} />
        </div>
    );
}

/** Tanda Menipis & minimum di baris stok (PRD-013 §8.6, IV-4c). */
function MinimumNote({ row }: { row: StockRow }) {
    if (row.minimum === null) {
        return null;
    }

    return (
        <span className="mt-1 flex flex-wrap items-center justify-end gap-1 text-xs font-normal text-muted-foreground">
            {row.low && <LowStockBadge />}
            min. {formatNumber(row.minimum)}
        </span>
    );
}
