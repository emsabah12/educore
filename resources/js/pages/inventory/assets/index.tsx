import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowRightLeft,
    ChevronLeft,
    ChevronRight,
    Download,
    FileText,
    FileUp,
    Package,
    Plus,
    Search,
    HandCoins,
    Trash2,
    Landmark,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import {
    AssetCode,
    ConditionBadges,
    StatusBadge,
} from '@/components/inventory/asset';
import type { AssetRow, Option } from '@/components/inventory/asset';
import { formatNumber, formatRupiah } from '@/components/inventory/format';
import { MoveDialog } from '@/components/inventory/move-dialog';
import { OwnershipDialog } from '@/components/inventory/ownership-dialog';
import { PrintLabelsForm } from '@/components/inventory/print-labels-form';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';

type Filters = {
    q: string;
    kategori: string | null;
    lokasi: string | null;
    kondisi: string | null;
    status: string;
    sumber: string | null;
    lembaga: string | null;
};

type Props = {
    filters: Filters;
    assets: AssetRow[];
    page: {
        current: number;
        last: number;
        total: number;
        from: number | null;
        to: number | null;
    };
    summary: { count: number; value: number };
    options: {
        categories: (Option & { active: boolean })[];
        locations: Option[];
        organizations: Option[];
        conditions: Option[];
        sources: Option[];
    };
    canReceive: boolean;
    /** IV-9a: unduh daftar aset .xlsx (pemegang izin lihat saja). */
    canExport: boolean;
    csrfToken: string;
    /** Pop-up Pindahkan (IV-3); null bila pengguna tidak mengelola barang di lembaga mana pun. */
    move: {
        rooms: (Option & { owner: string })[];
        ancestors: Record<string, string[]>;
        max: number;
        today: string;
    } | null;
    /** IV-12a: Pindah kepemilikan (n) dari centangan (utuh, satu lembaga asal). */
    ownership: { organizations: Option[]; max: number } | null;
};

const BASE_URL = '/sarpras/aset';

/**
 * Sarpras → Aset (PRD-013 §6.4, kanvas "Daftar aset"): saringan di atas, ringkasan satu baris, tabel di layar lebar
 * dan kartu di HP. Hak lihat (izin atau PIC ruangan) sudah disaring server.
 */
export default function InventoryAssets({
    filters,
    assets,
    page,
    summary,
    options,
    canReceive,
    canExport,
    csrfToken,
    move,
    ownership,
}: Props) {
    const [moving, setMoving] = useState(false);
    const [transferring, setTransferring] = useState(false);
    // Pilihan cetak label (IV-2b): hanya aset aktif di halaman ini; server memeriksa ulang izin kelola per aset.
    const { url } = usePage();
    const [selected, setSelected] = useState<Set<string>>(() => new Set());
    const printable = assets.filter((asset) => asset.status === 'AKTIF');
    const chosen = printable.filter((asset) => selected.has(asset.id));
    // Pinjamkan (IV-5): hanya terpilih yang masih punya jumlah Baik tersedia; server memeriksa ulang.
    const lendable = chosen.filter((asset) => asset.available > 0);
    // Hapuskan (IV-7a): satu pengajuan = satu lembaga; server memeriksa ulang izin & jumlah bebas.
    const disposable = chosen.filter(
        (asset) => asset.organization_id === chosen[0]?.organization_id,
    );
    const allChosen =
        printable.length > 0 && chosen.length === printable.length;
    const toggle = (id: string, on: boolean) =>
        setSelected((current) => {
            const next = new Set(current);

            if (on) {
                next.add(id);
            } else {
                next.delete(id);
            }

            return next;
        });
    const pickBox = (asset: AssetRow) =>
        canReceive && asset.status === 'AKTIF' ? (
            <Checkbox
                aria-label={`Pilih ${asset.code}`}
                checked={selected.has(asset.id)}
                onCheckedChange={(value) => toggle(asset.id, value === true)}
            />
        ) : null;
    const visit = (next: Partial<Filters> & { page?: number }) => {
        const query = Object.fromEntries(
            Object.entries({ ...filters, ...next }).filter(
                ([key, value]) =>
                    value !== null &&
                    value !== '' &&
                    !(key === 'status' && value === 'AKTIF'),
            ),
        );
        router.get(BASE_URL, query, {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const value = data.get('q');
        visit({ q: typeof value === 'string' ? value : '', page: 1 });
    };

    const select = (
        name: keyof Filters,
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
            <Head title="Aset" />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <Heading
                        title="Aset"
                        description="Aset tetap yang boleh Anda lihat, per unit atau kolektif."
                    />
                    <div className="flex flex-wrap gap-2">
                        {canExport && (
                            // Unduhan mengikuti saringan yang sedang dipakai (PRD-013 §13.4); bukan navigasi Inertia.
                            <Button asChild variant="outline">
                                <a
                                    href={`${BASE_URL}/unduh${url.includes('?') ? `?${url.split('?')[1]}` : ''}`}
                                >
                                    <Download />
                                    Unduh .xlsx
                                </a>
                            </Button>
                        )}
                        <Button asChild variant="outline">
                            <Link href="/sarpras/penerimaan">
                                <FileText />
                                Penerimaan
                            </Link>
                        </Button>
                        {canReceive && (
                            <Button asChild variant="outline">
                                <Link href="/sarpras/aset/impor">
                                    <FileUp />
                                    Impor aset lama
                                </Link>
                            </Button>
                        )}
                        {canReceive && (
                            <Button asChild>
                                <Link href="/sarpras/penerimaan/baru">
                                    <Plus />
                                    Terima barang
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-4 rounded-xl border p-4">
                    <div className="grid size-10 place-items-center rounded-md bg-accent text-accent-foreground">
                        <Package className="size-5" aria-hidden="true" />
                    </div>
                    <div>
                        <p className="text-sm text-muted-foreground">
                            {filters.status === 'AKTIF'
                                ? 'Aset aktif (sesuai saringan)'
                                : 'Aset (sesuai saringan)'}
                        </p>
                        <p className="text-xl font-semibold">
                            {formatNumber(summary.count)}{' '}
                            <span className="text-sm font-normal text-muted-foreground">
                                · nilai perolehan {formatRupiah(summary.value)}
                            </span>
                        </p>
                    </div>
                </div>

                <section className="rounded-xl border">
                    <div className="grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-3">
                        <form
                            onSubmit={submit}
                            className="relative sm:col-span-2 lg:col-span-3"
                            role="search"
                        >
                            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                name="q"
                                type="search"
                                defaultValue={filters.q}
                                placeholder="Cari kode, nama, merek, nomor seri…"
                                aria-label="Cari aset"
                                className="pl-9"
                                maxLength={100}
                            />
                        </form>
                        {select(
                            'kategori',
                            'Kategori',
                            options.categories,
                            'Semua kategori',
                        )}
                        {select(
                            'lokasi',
                            'Lokasi',
                            options.locations,
                            'Semua lokasi',
                        )}
                        {select(
                            'kondisi',
                            'Kondisi',
                            options.conditions,
                            'Semua kondisi',
                        )}
                        {select(
                            'sumber',
                            'Sumber perolehan',
                            options.sources,
                            'Semua sumber',
                        )}
                        {options.organizations.length > 1 &&
                            select(
                                'lembaga',
                                'Lembaga pemilik',
                                options.organizations,
                                'Semua lembaga',
                            )}
                        <select
                            aria-label="Status"
                            className={selectClass}
                            value={filters.status}
                            onChange={(event) =>
                                visit({ status: event.target.value, page: 1 })
                            }
                        >
                            <option value="AKTIF">Aktif</option>
                            <option value="DIPINJAM">Dipinjam</option>
                            <option value="DALAM_PERBAIKAN">
                                Dalam perbaikan
                            </option>
                            <option value="DIAJUKAN_DIHAPUS">
                                Diajukan dihapus
                            </option>
                            <option value="DIAJUKAN_PINDAH">
                                Diajukan pindah
                            </option>
                            <option value="DIHAPUSKAN">Dihapuskan</option>
                            <option value="HILANG">Hilang</option>
                            <option value="DIBATALKAN">Dibatalkan</option>
                            <option value="semua">Semua status</option>
                        </select>
                    </div>

                    {assets.length === 0 ? (
                        <p className="border-t p-6 text-center text-sm text-muted-foreground">
                            {page.total === 0 && filters.q === ''
                                ? 'Belum ada aset. Catat barang lewat Terima barang.'
                                : 'Tidak ada aset yang cocok dengan saringan.'}
                        </p>
                    ) : (
                        <>
                            {canReceive && printable.length > 0 && (
                                <div className="flex flex-wrap items-center justify-between gap-3 border-t px-4 py-3">
                                    <label className="flex items-center gap-2 text-sm">
                                        <Checkbox
                                            checked={allChosen}
                                            onCheckedChange={(value) =>
                                                setSelected(
                                                    value === true
                                                        ? new Set(
                                                              printable.map(
                                                                  (asset) =>
                                                                      asset.id,
                                                              ),
                                                          )
                                                        : new Set(),
                                                )
                                            }
                                        />
                                        Pilih semua di halaman ini (
                                        {chosen.length}/{printable.length})
                                    </label>
                                    <div className="flex flex-wrap gap-2">
                                        {move && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                disabled={
                                                    chosen.length === 0 ||
                                                    chosen.length > move.max
                                                }
                                                onClick={() => setMoving(true)}
                                            >
                                                <ArrowRightLeft />
                                                {`Pindahkan (${chosen.length})`}
                                            </Button>
                                        )}
                                        {move && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                disabled={lendable.length === 0}
                                                onClick={() =>
                                                    router.get(
                                                        '/sarpras/peminjaman/baru',
                                                        {
                                                            aset: lendable.map(
                                                                (asset) =>
                                                                    asset.id,
                                                            ),
                                                        },
                                                    )
                                                }
                                            >
                                                <HandCoins />
                                                {`Pinjamkan (${lendable.length})`}
                                            </Button>
                                        )}
                                        {move && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                disabled={
                                                    disposable.length === 0 ||
                                                    disposable.length !==
                                                        chosen.length
                                                }
                                                title={
                                                    disposable.length !==
                                                    chosen.length
                                                        ? 'Pilih barang dari satu lembaga saja'
                                                        : undefined
                                                }
                                                onClick={() =>
                                                    router.get(
                                                        '/sarpras/penghapusan/ajukan',
                                                        {
                                                            aset: disposable.map(
                                                                (asset) =>
                                                                    asset.id,
                                                            ),
                                                        },
                                                    )
                                                }
                                            >
                                                <Trash2 />
                                                {`Hapuskan (${chosen.length})`}
                                            </Button>
                                        )}
                                        {ownership && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                disabled={
                                                    disposable.length === 0 ||
                                                    disposable.length !==
                                                        chosen.length ||
                                                    chosen.length >
                                                        ownership.max
                                                }
                                                title={
                                                    disposable.length !==
                                                    chosen.length
                                                        ? 'Pilih barang dari satu lembaga saja'
                                                        : undefined
                                                }
                                                onClick={() =>
                                                    setTransferring(true)
                                                }
                                            >
                                                <Landmark />
                                                {`Pindah kepemilikan (${chosen.length})`}
                                            </Button>
                                        )}
                                        <PrintLabelsForm
                                            assetIds={chosen.map(
                                                (asset) => asset.id,
                                            )}
                                            csrfToken={csrfToken}
                                            back={url}
                                            label={`Cetak label (${chosen.length})`}
                                            size="sm"
                                        />
                                    </div>
                                </div>
                            )}
                            {ownership && transferring && (
                                <OwnershipDialog
                                    open={transferring}
                                    onOpenChange={setTransferring}
                                    title={`Pindah kepemilikan ${chosen.length} barang`}
                                    description={`Milik ${chosen[0]?.organization ?? '-'}. Semua barang terpilih pindah utuh; barang kolektif yang mau dipindah sebagian: buka detailnya.`}
                                    organizations={ownership.organizations.filter(
                                        (organization) =>
                                            organization.value !==
                                            chosen[0]?.organization_id,
                                    )}
                                    assetIds={chosen.map((asset) => asset.id)}
                                />
                            )}
                            {move && moving && (
                                <MoveDialog
                                    open={moving}
                                    onOpenChange={setMoving}
                                    action="/sarpras/mutasi"
                                    title={`Pindahkan ${chosen.length} barang`}
                                    description="Semua barang terpilih pindah utuh ke satu ruangan. Kode tidak berubah; label lama tetap berlaku. Barang kolektif yang mau dipindah sebagian: buka detailnya."
                                    rooms={move.rooms.filter((room) =>
                                        chosen.every((asset) =>
                                            (
                                                move.ancestors[
                                                    asset.organization_id
                                                ] ?? []
                                            ).includes(room.owner),
                                        ),
                                    )}
                                    today={move.today}
                                    assetIds={chosen.map((asset) => asset.id)}
                                />
                            )}
                            <div className="hidden overflow-x-auto border-t md:block">
                                <table className="w-full text-sm">
                                    <thead className="bg-muted/50 text-left text-xs tracking-wide text-muted-foreground uppercase">
                                        <tr>
                                            {canReceive && (
                                                <th
                                                    scope="col"
                                                    className="w-10 px-4 py-3"
                                                >
                                                    <span className="sr-only">
                                                        Pilih
                                                    </span>
                                                </th>
                                            )}
                                            <th
                                                scope="col"
                                                className="px-4 py-3 font-semibold"
                                            >
                                                Kode
                                            </th>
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
                                                Lokasi
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 font-semibold"
                                            >
                                                PIC
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 font-semibold"
                                            >
                                                Kondisi
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 font-semibold"
                                            >
                                                Status
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-right font-semibold"
                                            >
                                                Nilai buku
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {assets.map((asset) => (
                                            <tr
                                                key={asset.id}
                                                className="align-top"
                                            >
                                                {canReceive && (
                                                    <td className="px-4 py-3">
                                                        {pickBox(asset)}
                                                    </td>
                                                )}
                                                <td className="px-4 py-3">
                                                    <Link
                                                        href={`${BASE_URL}/${asset.id}`}
                                                        className="font-mono text-[13px] font-medium text-primary hover:underline"
                                                    >
                                                        <AssetCode
                                                            code={asset.code}
                                                        />
                                                    </Link>
                                                    <div className="text-xs text-muted-foreground">
                                                        {asset.source_label}
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <Link
                                                        href={`${BASE_URL}/${asset.id}`}
                                                        className="font-medium hover:underline"
                                                    >
                                                        {asset.name}
                                                    </Link>
                                                    <div className="text-xs text-muted-foreground">
                                                        {asset.category}
                                                        {asset.tracking ===
                                                        'KOLEKTIF'
                                                            ? ` · Kolektif ${formatNumber(asset.quantity)}`
                                                            : asset.serial_number
                                                              ? ` · SN ${asset.serial_number}`
                                                              : ''}
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3">
                                                    {asset.location}
                                                    <div className="text-xs text-muted-foreground">
                                                        {asset.organization}
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3">
                                                    {asset.pic ?? (
                                                        <span className="text-muted-foreground">
                                                            —
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <ConditionBadges
                                                        qty={asset.qty}
                                                    />
                                                    <LoanedNote
                                                        loaned={asset.loaned}
                                                        inRepair={
                                                            asset.in_repair
                                                        }
                                                        inWriteoff={
                                                            asset.in_writeoff
                                                        }
                                                        inTransfer={
                                                            asset.in_transfer
                                                        }
                                                        tracking={
                                                            asset.tracking
                                                        }
                                                    />
                                                </td>
                                                <td className="px-4 py-3">
                                                    <StatusBadge
                                                        status={asset.status}
                                                        label={
                                                            asset.status_label
                                                        }
                                                    />
                                                </td>
                                                <td className="px-4 py-3 text-right whitespace-nowrap tabular-nums">
                                                    {asset.book_value ===
                                                        null ||
                                                    asset.book_value ===
                                                        undefined ? (
                                                        <span className="text-muted-foreground">
                                                            —
                                                        </span>
                                                    ) : (
                                                        formatRupiah(
                                                            asset.book_value,
                                                        )
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            <ul className="divide-y border-t md:hidden">
                                {assets.map((asset) => (
                                    <li
                                        key={asset.id}
                                        className="flex items-start gap-3 pl-4"
                                    >
                                        {canReceive && (
                                            <div className="w-4 pt-4.5">
                                                {pickBox(asset)}
                                            </div>
                                        )}
                                        <Link
                                            href={`${BASE_URL}/${asset.id}`}
                                            className="block min-w-0 flex-1 space-y-1.5 py-4 pr-4 hover:bg-muted/40"
                                        >
                                            <div className="flex flex-wrap items-start justify-between gap-2">
                                                <span className="font-mono text-[13px] font-medium break-words text-primary">
                                                    <AssetCode
                                                        code={asset.code}
                                                    />
                                                </span>
                                                <ConditionBadges
                                                    qty={asset.qty}
                                                />
                                            </div>
                                            <LoanedNote
                                                loaned={asset.loaned}
                                                inRepair={asset.in_repair}
                                                inWriteoff={asset.in_writeoff}
                                                inTransfer={asset.in_transfer}
                                                tracking={asset.tracking}
                                            />
                                            <p className="font-semibold">
                                                {asset.name}
                                            </p>
                                            <p className="text-sm text-muted-foreground">
                                                {asset.location}
                                            </p>
                                            <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                                                <span>
                                                    {asset.pic
                                                        ? `PIC: ${asset.pic}`
                                                        : 'Belum ada PIC'}
                                                    {asset.book_value !==
                                                        null &&
                                                        asset.book_value !==
                                                            undefined &&
                                                        ` · nilai buku ${formatRupiah(asset.book_value)}`}
                                                </span>
                                                <StatusBadge
                                                    status={asset.status}
                                                    label={asset.status_label}
                                                />
                                            </div>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}

                    {page.total > 0 && (
                        <nav
                            aria-label="Halaman daftar aset"
                            className="flex flex-wrap items-center justify-between gap-3 border-t p-4 text-sm"
                        >
                            <p className="text-muted-foreground">
                                {page.from}–{page.to} dari{' '}
                                {formatNumber(page.total)} aset
                            </p>
                            {page.last > 1 && (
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
                            )}
                        </nav>
                    )}
                </section>
            </div>
        </>
    );
}

/** Kolektif yang sebagian dipinjam (IV-5) / dirawat (IV-6b): "10 dipinjam · 2 diperbaiki". */
function LoanedNote({
    loaned,
    inRepair = 0,
    inWriteoff = 0,
    inTransfer = 0,
    tracking,
}: {
    loaned: number;
    inRepair?: number;
    inWriteoff?: number;
    inTransfer?: number;
    tracking?: string;
}) {
    const parts = [
        loaned > 0 ? `${formatNumber(loaned)} dipinjam` : null,
        inRepair > 0 && tracking === 'KOLEKTIF'
            ? `${formatNumber(inRepair)} diperbaiki`
            : null,
        inWriteoff > 0 && tracking === 'KOLEKTIF'
            ? `${formatNumber(inWriteoff)} diajukan dihapus`
            : null,
        inTransfer > 0 && tracking === 'KOLEKTIF'
            ? `${formatNumber(inTransfer)} diajukan pindah`
            : null,
    ].filter(Boolean);

    return parts.length > 0 ? (
        <p className="mt-1 text-xs text-sky-800 dark:text-sky-300">
            {parts.join(' · ')}
        </p>
    ) : null;
}
