import { Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

export type SettlementStatus =
    | 'DIAJUKAN'
    | 'MENUNGGU'
    | 'DISETUJUI'
    | 'DIBAYAR'
    | 'DIBATALKAN';

export type SettlementRow = {
    id: string;
    number: string;
    partner_id: string;
    partner: string;
    organization_id: string;
    organization: string;
    cutoff_on: string;
    total: number;
    item_count: number;
    status: SettlementStatus;
    status_label: string;
    paid_on: string | null;
    created_on: string;
    /** MITRA = diajukan mitra lalu diperiksa kasir; PESANTREN = dibuat bendahara. */
    origin: 'MITRA' | 'PESANTREN';
    requested_total: number | null;
    requested_count: number | null;
    checked_on: string | null;
    /** Tidak dikirim ke halaman mitra. */
    checked_by?: string | null;
    /** Jawaban mitra sesudah dibayar; null = belum menjawab (MT-6). */
    receipt: 'DITERIMA' | 'BELUM' | null;
    receipt_on: string | null;
    receipt_note: string | null;
};

/** Pembayaran yang sudah tercatat; null bila belum dibayar. */
export type SettlementPayment = {
    method: 'TUNAI' | 'TRANSFER';
    has_proof: boolean;
    /** Tidak dikirim ke halaman mitra. */
    paid_by?: string | null;
} | null;

export type SettlementItem = {
    id: string;
    kind_label: string;
    description: string;
    gross: number;
    fee: number;
    net: number;
    /** Tidak lolos pemeriksaan kasir; haknya sudah kembali ke saldo. */
    reject_reason?: string | null;
};

export type SettlementPage = {
    rows: SettlementRow[];
    total: number;
    page: number;
    last_page: number;
};

const number = new Intl.NumberFormat('id-ID');

export const formatRupiah = (value: number) => `Rp ${number.format(value)}`;

export const formatDate = (value: string) =>
    new Date(`${value}T00:00:00`).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });

const variants = {
    DIAJUKAN: 'default',
    MENUNGGU: 'default',
    DISETUJUI: 'secondary',
    DIBAYAR: 'outline',
    DIBATALKAN: 'destructive',
} as const;

export function SettlementBadge({
    status,
    label,
}: {
    status: SettlementStatus;
    label: string;
}) {
    return <Badge variant={variants[status]}>{label}</Badge>;
}

const receiptLabels = {
    DITERIMA: 'Diterima mitra',
    BELUM: 'Dilaporkan belum diterima',
} as const;

/** Jawaban mitra di samping status Dibayar; tidak tampil sebelum dibayar. */
export function ReceiptBadge({ row }: { row: SettlementRow }) {
    if (row.status !== 'DIBAYAR') {
        return null;
    }

    return (
        <Badge
            variant={
                row.receipt === 'BELUM'
                    ? 'destructive'
                    : row.receipt === null
                      ? 'secondary'
                      : 'outline'
            }
        >
            {row.receipt === null
                ? 'Belum dikonfirmasi'
                : receiptLabels[row.receipt]}
        </Badge>
    );
}

/** Tombol Sebelumnya/Berikutnya; tidak tampil bila hanya satu halaman. */
export function PageNav({
    page,
    lastPage,
    onPage,
    label = 'Halaman',
}: {
    page: number;
    lastPage: number;
    onPage: (page: number) => void;
    label?: string;
}) {
    if (lastPage <= 1) {
        return null;
    }

    return (
        <nav
            aria-label={label}
            className="flex items-center justify-between gap-2"
        >
            <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={page <= 1}
                onClick={() => onPage(page - 1)}
            >
                Sebelumnya
            </Button>
            <span className="text-sm text-muted-foreground">
                Halaman {page} dari {lastPage}
            </span>
            <Button
                type="button"
                variant="outline"
                size="sm"
                disabled={page >= lastPage}
                onClick={() => onPage(page + 1)}
            >
                Berikutnya
            </Button>
        </nav>
    );
}

/** Daftar penarikan; `baseUrl` membedakan halaman petugas dan halaman mitra. */
export function SettlementList({
    settlements,
    baseUrl,
    showPartner,
    empty,
    onPage,
}: {
    settlements: SettlementPage;
    baseUrl: string;
    showPartner: boolean;
    empty: string;
    onPage: (page: number) => void;
}) {
    if (settlements.rows.length === 0) {
        return (
            <p className="rounded-xl border border-dashed p-6 text-sm text-muted-foreground">
                {empty}
            </p>
        );
    }

    return (
        <>
            <ul className="divide-y rounded-xl border">
                {settlements.rows.map((row) => (
                    <li
                        key={row.id}
                        className="flex flex-col gap-2 p-4 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div className="min-w-0 space-y-0.5">
                            <Link
                                href={`${baseUrl}/${row.id}`}
                                className="font-medium text-primary hover:underline"
                            >
                                {row.number}
                            </Link>
                            <p className="text-sm break-words text-muted-foreground">
                                {[
                                    showPartner ? row.partner : null,
                                    row.organization,
                                    `s.d. ${formatDate(row.cutoff_on)}`,
                                    `${row.item_count} hak`,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-2 sm:justify-end">
                            <SettlementBadge
                                status={row.status}
                                label={
                                    row.paid_on
                                        ? `Dibayar ${formatDate(row.paid_on)}`
                                        : row.status_label
                                }
                            />
                            <ReceiptBadge row={row} />
                            <span className="font-semibold tabular-nums">
                                {formatRupiah(row.total)}
                            </span>
                        </div>
                    </li>
                ))}
            </ul>
            <PageNav
                page={settlements.page}
                lastPage={settlements.last_page}
                onPage={onPage}
            />
        </>
    );
}

/** Rincian hak: tarif − fee = hak mitra. */
export function SettlementItems({
    items,
    total,
}: {
    items: SettlementItem[];
    total: number;
}) {
    return (
        <div className="overflow-x-auto rounded-xl border">
            <table className="w-full text-sm">
                <thead>
                    <tr className="border-b text-left text-xs text-muted-foreground">
                        <th className="p-3 font-medium">Uraian</th>
                        <th className="hidden p-3 text-right font-medium sm:table-cell">
                            Tarif
                        </th>
                        <th className="hidden p-3 text-right font-medium sm:table-cell">
                            Fee pesantren
                        </th>
                        <th className="p-3 text-right font-medium">
                            Hak mitra
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {items.map((item) => (
                        <tr key={item.id}>
                            <td className="p-3 break-words">
                                {item.description}
                                <span className="block text-xs text-muted-foreground">
                                    {item.kind_label}
                                    <span className="sm:hidden">
                                        {` · ${formatRupiah(item.gross)} − ${formatRupiah(item.fee)}`}
                                    </span>
                                </span>
                            </td>
                            <td className="hidden p-3 text-right whitespace-nowrap tabular-nums sm:table-cell">
                                {formatRupiah(item.gross)}
                            </td>
                            <td className="hidden p-3 text-right whitespace-nowrap tabular-nums sm:table-cell">
                                {formatRupiah(item.fee)}
                            </td>
                            <td className="p-3 text-right font-medium whitespace-nowrap tabular-nums">
                                {formatRupiah(item.net)}
                            </td>
                        </tr>
                    ))}
                </tbody>
                <tfoot>
                    <tr className="border-t font-semibold">
                        <td className="p-3">Total ({items.length} hak)</td>
                        <td className="hidden sm:table-cell" colSpan={2} />
                        <td className="p-3 text-right whitespace-nowrap tabular-nums">
                            {formatRupiah(total)}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
    );
}
