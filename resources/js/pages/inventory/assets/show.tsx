import { Form, Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRightLeft,
    Trash2,
    TriangleAlert,
    Wrench,
    Building2,
    MapPin,
    Pencil,
    UserRound,
    HandCoins,
    Landmark,
} from 'lucide-react';
import { useState } from 'react';
import { FormDialog } from '@/components/form-dialog';
import InputError from '@/components/input-error';
import { BookValueSection } from '@/components/inventory/book-value';
import type {
    BookValue,
    DepreciationSettingsProps,
} from '@/components/inventory/book-value';
import { LateBadge } from '@/components/inventory/loan';
import { conditionText } from '@/components/inventory/maintenance';
import type { MaintenanceRow } from '@/components/inventory/maintenance';
import { MoveDialog } from '@/components/inventory/move-dialog';
import { OwnershipDialog } from '@/components/inventory/ownership-dialog';
import { PrintLabelsForm } from '@/components/inventory/print-labels-form';
import {
    AssetCode,
    ConditionBadges,
    StatusBadge,
} from '@/components/inventory/asset';
import type { AssetRow, Option } from '@/components/inventory/asset';
import {
    formatDate,
    formatNumber,
    formatRupiah,
} from '@/components/inventory/format';
import { selectClass } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type HistoryItem = {
    id: string;
    type: string;
    label: string;
    happened_on: string;
    details: Record<string, unknown>;
    actor: string | null;
};

type Props = {
    asset: AssetRow & {
        category_id: string;
        specification: string | null;
        size: string | null;
        material: string | null;
        fund_source_id: string | null;
        fund_source: string | null;
        acquisition_source: string;
        acquired_on: string;
        document_number: string | null;
        tracking_label: string;
        receipt: {
            id: string;
            document_number: string | null;
            received_on: string;
            supplier: string | null;
        } | null;
    };
    history: HistoryItem[];
    /** Pinjaman berjalan (IV-5). */
    loans: {
        id: string;
        borrower: string;
        quantity: number;
        due_on: string;
        late: boolean;
    }[];
    canLend: boolean;
    /** PIC ruangan barang ini boleh mengajukan pinjam (IV-5b). */
    canRequestLoan: boolean;
    canManage: boolean;
    /** IV-6a: boleh melapor kerusakan (siapa pun yang boleh melihat aset, barang masih bisa rusak). */
    canReportDamage: boolean;
    /** IV-6b: perawatan yang masih berjalan & boleh mulai perawatan baru. */
    maintenances: MaintenanceRow[];
    canStartMaintenance: boolean;
    /** IV-7a: pengajuan penghapusan terbuka & boleh mengajukan. */
    writeoffs: {
        id: string;
        number: string;
        status_label: string;
        quantity: number;
    }[];
    canSubmitWriteoff: boolean;
    /** IV-14a: nilai buku & pengaturan penyusutan (null bagi PIC tanpa izin lihat). */
    bookValue: BookValue | null;
    depreciationSettings: DepreciationSettingsProps | null;
    canSetDepreciation: boolean;
    /** IV-12a: pengajuan pindah kepemilikan terbuka & boleh mengajukan. */
    ownershipTransfers: {
        id: string;
        number: string;
        to: string;
        quantity: number;
    }[];
    canTransferOwnership: boolean;
    transferFree: { good: number; minor: number; major: number };
    transferOrganizations: Option[];
    /** Laporan kerusakan yang masih menunggu dicek petugas. */
    damageReports: {
        id: string;
        reporter: string;
        severity_label: string;
        quantity: number;
        created_at: string;
    }[];
    csrfToken: string;
    moveRooms: Option[];
    today: string;
    options: {
        categories: (Option & { active: boolean })[];
        conditions: Option[];
        sources: Option[];
        fundSources: Option[];
    };
};

const FIELD_LABELS: Record<string, string> = {
    nama: 'nama',
    merek_tipe: 'merek/tipe',
    nomor_seri: 'nomor seri',
    spesifikasi: 'spesifikasi',
    kategori: 'kategori',
    sumber: 'sumber',
    nilai: 'nilai',
};

/** Isian riwayat sebagai teks (hanya teks/angka; selain itu pengganti). */
function detailText(value: unknown, fallback: string): string {
    return typeof value === 'string' || typeof value === 'number'
        ? String(value)
        : fallback;
}

/** Keterangan singkat satu kejadian riwayat (PRD-013 §6.3). */
function describe(item: HistoryItem): string | null {
    const details = item.details;

    if (item.type === 'DIPINDAH') {
        const route = `Dari ${detailText(details.dari, '-')} ke ${detailText(details.ke, '-')}`;

        return typeof details.alasan === 'string'
            ? `${route} · ${details.alasan}`
            : route;
    }

    if (item.type === 'DICEK_KAMAR') {
        const missing =
            typeof details.tidak_ditemukan === 'number' &&
            details.tidak_ditemukan > 0
                ? ` · ${formatNumber(details.tidak_ditemukan)} tidak ditemukan`
                : '';

        return `${detailText(details.sebelum, '-')} → ${detailText(details.sesudah, '-')}${missing}`;
    }

    if (item.type === 'OPNAME') {
        return `${detailText(details.nomor, '')} · ${detailText(details.hasil, '')}`;
    }

    if (item.type === 'DIAJUKAN_DIHAPUS') {
        return `${detailText(details.nomor, '')} · ${detailText(details.jumlah, '')} buah · ${detailText(details.alasan, '')}`;
    }

    if (item.type === 'DIHAPUSKAN' || item.type === 'HILANG') {
        const sisa =
            typeof details.sisa === 'number' && details.sisa > 0
                ? ` · sisa ${formatNumber(details.sisa)}`
                : '';
        const cara =
            typeof details.cara === 'string' ? ` · ${details.cara}` : '';

        return `${detailText(details.nomor, '')} · ${detailText(details.jumlah, '')} buah${cara}${sisa}`;
    }

    if (item.type === 'DIAJUKAN_PINDAH') {
        return `${detailText(details.nomor, '')} · ${detailText(details.jumlah, '')} buah ke ${detailText(details.ke, '-')}`;
    }

    if (item.type === 'PINDAH_KEPEMILIKAN') {
        const sisa =
            typeof details.sisa === 'number' && details.sisa > 0
                ? ` · ${detailText(details.jumlah, '')} buah pindah, sisa ${formatNumber(details.sisa)}`
                : '';

        return `${detailText(details.dari, '-')} → ${detailText(details.ke, '-')} · ${detailText(details.kode_lama, '')} → ${detailText(details.kode_baru, '')}${sisa}`;
    }

    if (item.type === 'DITERIMA_DARI') {
        return `${detailText(details.jumlah, '')} buah dari ${detailText(details.dari, '-')} (${detailText(details.kode_asal, '')}) ke ${detailText(details.ruangan, '-')}`;
    }

    if (item.type === 'PINDAH_BATAL') {
        return `${detailText(details.nomor, '')} · ${detailText(details.keterangan, '')}`;
    }

    if (item.type === 'PENGHAPUSAN_BATAL') {
        return `${detailText(details.nomor, '')} · ${detailText(details.keterangan, '')}`;
    }

    if (item.type === 'PERAWATAN_MULAI') {
        return `${detailText(details.jenis, '')} · ${detailText(details.jumlah, '')} buah · ${detailText(details.ditangani, '')}`;
    }

    if (item.type === 'PERAWATAN_SELESAI') {
        const hasil = (details.hasil ?? {}) as Record<string, number>;
        const biaya =
            typeof details.biaya === 'number'
                ? ` · biaya ${formatRupiah(details.biaya)}`
                : '';

        return `${detailText(details.jenis, '')}: hasil ${conditionText({ good: hasil.baik ?? 0, minor: hasil.rusak_ringan ?? 0, major: hasil.rusak_berat ?? 0 })}${biaya} · ${detailText(details.ditangani, '')}`;
    }

    if (item.type === 'PERAWATAN_BATAL') {
        return `${detailText(details.jenis, '')} dibatalkan: ${detailText(details.alasan, '')}`;
    }

    if (item.type === 'KERUSAKAN') {
        const pelapor =
            typeof details.pelapor === 'string'
                ? `, dilaporkan ${details.pelapor}`
                : '';

        return `${detailText(details.jumlah, '')} buah ${detailText(details.tingkat, '').toLowerCase()}${pelapor}`;
    }

    if (item.type === 'DIPINJAM') {
        return `${detailText(details.jumlah, '')} buah oleh ${detailText(details.peminjam, '-')}, batas kembali ${formatDate(detailText(details.batas_kembali, ''))}`;
    }

    if (item.type === 'DIKEMBALIKAN') {
        const parts = [
            ['baik', 'Baik'],
            ['rusak_ringan', 'Rusak ringan'],
            ['rusak_berat', 'Rusak berat'],
        ]
            .filter(([key]) => Number(details[key] ?? 0) > 0)
            .map(([key, label]) => `${detailText(details[key], '0')} ${label}`);
        const summary = `${detailText(details.jumlah, '')} buah kembali: ${parts.join(', ')}`;

        return typeof details.catatan === 'string'
            ? `${summary} · ${details.catatan}`
            : summary;
    }

    if (item.type === 'DIPECAH') {
        return `${detailText(details.jumlah, '')} buah dipindah ke ${detailText(details.ke, '-')} sebagai ${detailText(details.kode_baru, '')}`;
    }

    if (item.type === 'DIPECAH_DARI') {
        return `${detailText(details.jumlah, '')} buah dari ${detailText(details.kode_asal, '')} (${detailText(details.dari, '-')}) ke ${detailText(details.ke, '-')}`;
    }

    if (item.type === 'DIIMPOR') {
        const parts = [
            typeof details.ruangan === 'string'
                ? `Impor aset lama, di ${details.ruangan}`
                : 'Impor aset lama',
            typeof details.catatan === 'string' ? details.catatan : null,
        ].filter(Boolean);

        return parts.join(' · ');
    }

    if (item.type === 'DITERIMA') {
        const parts = [
            typeof details.ruangan === 'string'
                ? `di ${details.ruangan}`
                : null,
            typeof details.nota === 'string' ? `nota ${details.nota}` : null,
        ].filter(Boolean);

        return parts.length > 0 ? parts.join(' · ') : null;
    }

    if (item.type === 'DIUBAH' && Array.isArray(details.isian)) {
        return `Isian: ${details.isian.map((field) => FIELD_LABELS[String(field)] ?? String(field)).join(', ')}`;
    }

    if (
        item.type === 'KOREKSI_KONDISI' &&
        details.sesudah &&
        typeof details.sesudah === 'object'
    ) {
        const after = details.sesudah as Record<string, number>;

        return `Menjadi ${after.baik ?? 0} baik, ${after.rusak_ringan ?? 0} rusak ringan, ${after.rusak_berat ?? 0} rusak berat`;
    }

    return null;
}

/**
 * Detail aset (PRD-013 §6.4, kanvas "Detail aset"): identitas, lokasi & PIC, data barang, riwayat. Ubah & koreksi
 * kondisi lewat pop-up (UX-3). Pindahkan (IV-3, §7.4) lewat pop-up. IV-5: pinjaman berjalan + tombol Pinjamkan;
 * barang yang sedang dipinjam tidak bisa dipindah/dikoreksi kondisinya (§9.2 butir 6). IV-6a: Lapor kerusakan +
 * laporan yang masih menunggu dicek.
 */
export default function InventoryAssetShow({
    asset,
    history,
    loans,
    canLend,
    canRequestLoan,
    canManage,
    canReportDamage,
    damageReports,
    maintenances,
    canStartMaintenance,
    writeoffs,
    canSubmitWriteoff,
    ownershipTransfers,
    canTransferOwnership,
    bookValue,
    depreciationSettings,
    canSetDepreciation,
    transferFree,
    transferOrganizations,
    csrfToken,
    moveRooms,
    today,
    options,
}: Props) {
    const [dialog, setDialog] = useState<
        null | 'edit' | 'condition' | 'move' | 'ownership'
    >(null);
    const value =
        asset.unit_value === null ? null : asset.unit_value * asset.quantity;
    const fields: [string, string][] = [
        ['Kategori', asset.category],
        ['Merek / tipe', asset.brand_model ?? '—'],
        ...(asset.tracking === 'UNIT'
            ? ([['Nomor seri', asset.serial_number ?? '—']] as [
                  string,
                  string,
              ][])
            : ([
                  ['Jumlah', `${formatNumber(asset.quantity)} buah (kolektif)`],
              ] as [string, string][])),
        ...(asset.size || asset.material
            ? ([
                  [
                      'Ukuran / bahan',
                      [asset.size, asset.material].filter(Boolean).join(' · '),
                  ],
              ] as [string, string][])
            : []),
        ['Sumber perolehan', asset.source_label],
        ['Sumber dana', asset.fund_source ?? '—'],
        ['Tanggal masuk', formatDate(asset.acquired_on)],
        ['Nilai satuan', formatRupiah(asset.unit_value)],
        ...(asset.tracking === 'KOLEKTIF'
            ? ([['Nilai total', formatRupiah(value)]] as [string, string][])
            : []),
        ['Nomor nota / dokumen', asset.document_number ?? '—'],
    ];

    return (
        <>
            <Head title={`${asset.name} · ${asset.code}`} />

            <div className="flex flex-1 flex-col gap-4 p-4">
                <Link
                    href="/sarpras/aset"
                    className="inline-flex w-fit items-center gap-1.5 text-sm text-primary hover:underline"
                >
                    <ArrowLeft className="size-4" />
                    Kembali ke daftar aset
                </Link>

                <section className="space-y-4 rounded-xl border p-5">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="rounded-md bg-accent px-2.5 py-1 font-mono text-sm font-medium text-accent-foreground">
                            <AssetCode code={asset.code} />
                        </span>
                        <span className="rounded-full bg-muted px-2.5 py-0.5 text-xs font-medium">
                            {asset.tracking_label}
                        </span>
                        <ConditionBadges qty={asset.qty} />
                        <StatusBadge
                            status={asset.status}
                            label={asset.status_label}
                        />
                    </div>
                    <div>
                        <h1 className="text-2xl font-semibold break-words">
                            {asset.name}
                        </h1>
                        {asset.specification && (
                            <p className="mt-1 text-sm whitespace-pre-line text-muted-foreground">
                                {asset.specification}
                            </p>
                        )}
                    </div>

                    <div className="grid gap-3 sm:grid-cols-3">
                        <InfoBox
                            icon={MapPin}
                            label="Lokasi"
                            value={asset.location}
                        />
                        <InfoBox
                            icon={UserRound}
                            label="PIC ruangan"
                            value={asset.pic ?? 'Belum ada PIC'}
                        />
                        <InfoBox
                            icon={Building2}
                            label="Lembaga pemilik"
                            value={asset.organization}
                        />
                    </div>

                    {loans.length > 0 && (
                        <div className="space-y-2 rounded-lg border border-sky-200 bg-sky-50 p-3 text-sm dark:border-sky-900 dark:bg-sky-950/40">
                            <p className="font-medium">Sedang dipinjam</p>
                            <ul className="space-y-1">
                                {loans.map((loan) => (
                                    <li
                                        key={loan.id}
                                        className="flex flex-wrap items-center gap-x-2 gap-y-1"
                                    >
                                        <Link
                                            href={`/sarpras/peminjaman/${loan.id}`}
                                            className="font-medium text-primary hover:underline"
                                        >
                                            {loan.borrower}
                                        </Link>
                                        <span className="text-muted-foreground">
                                            {formatNumber(loan.quantity)} buah ·
                                            kembali {formatDate(loan.due_on)}
                                        </span>
                                        {loan.late && <LateBadge />}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}

                    {writeoffs.length > 0 && (
                        <div className="space-y-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm dark:border-amber-900 dark:bg-amber-950/40">
                            <p className="font-medium">Diajukan dihapus</p>
                            <ul className="space-y-1">
                                {writeoffs.map((item) => (
                                    <li key={item.id}>
                                        <Link
                                            href={`/sarpras/penghapusan/${item.id}`}
                                            className="font-mono font-medium text-primary hover:underline"
                                        >
                                            {item.number}
                                        </Link>{' '}
                                        <span className="text-muted-foreground">
                                            {asset.tracking === 'KOLEKTIF' &&
                                                `${formatNumber(item.quantity)} buah · `}
                                            {item.status_label}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}

                    {depreciationSettings && (
                        <BookValueSection
                            assetId={asset.id}
                            bookValue={bookValue}
                            settings={depreciationSettings}
                            canSet={canSetDepreciation}
                        />
                    )}

                    {ownershipTransfers.length > 0 && (
                        <div className="space-y-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm dark:border-amber-900 dark:bg-amber-950/40">
                            <p className="font-medium">
                                Diajukan pindah kepemilikan
                            </p>
                            <ul className="space-y-1">
                                {ownershipTransfers.map((item) => (
                                    <li key={item.id}>
                                        <Link
                                            href={`/sarpras/mutasi/kepemilikan/${item.id}`}
                                            className="font-mono font-medium text-primary hover:underline"
                                        >
                                            {item.number}
                                        </Link>{' '}
                                        <span className="text-muted-foreground">
                                            {asset.tracking === 'KOLEKTIF' &&
                                                `${formatNumber(item.quantity)} buah · `}
                                            ke {item.to}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}

                    {maintenances.length > 0 && (
                        <div className="space-y-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm dark:border-amber-900 dark:bg-amber-950/40">
                            <p className="font-medium">Sedang diperbaiki</p>
                            <ul className="space-y-1">
                                {maintenances.map((item) => (
                                    <li key={item.id}>
                                        <Link
                                            href={`/sarpras/perawatan/${item.id}`}
                                            className="font-medium text-primary hover:underline"
                                        >
                                            {item.kind_label}
                                            {asset.tracking === 'KOLEKTIF' &&
                                                ` · ${formatNumber(item.quantity)} buah`}
                                        </Link>{' '}
                                        <span className="text-muted-foreground">
                                            {item.handled_by}, sejak{' '}
                                            {formatDate(item.started_on)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}

                    {damageReports.length > 0 && (
                        <div className="space-y-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm dark:border-amber-900 dark:bg-amber-950/40">
                            <p className="font-medium">
                                Laporan kerusakan menunggu dicek
                            </p>
                            <ul className="space-y-1">
                                {damageReports.map((report) => (
                                    <li
                                        key={report.id}
                                        className="flex flex-wrap items-center gap-x-2 gap-y-1"
                                    >
                                        <Link
                                            href={`/sarpras/kerusakan/${report.id}`}
                                            className="font-medium text-primary hover:underline"
                                        >
                                            {report.severity_label}
                                            {asset.tracking === 'KOLEKTIF' &&
                                                ` · ${formatNumber(report.quantity)} buah`}
                                        </Link>
                                        <span className="text-muted-foreground">
                                            oleh {report.reporter},{' '}
                                            {formatDate(report.created_at)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}

                    {!canManage && (canRequestLoan || canReportDamage) && (
                        <div className="flex flex-wrap gap-2 border-t pt-4">
                            {canRequestLoan && (
                                <Button type="button" asChild>
                                    <Link
                                        href={`/sarpras/peminjaman/ajukan?aset[]=${asset.id}`}
                                    >
                                        <HandCoins />
                                        Ajukan pinjam
                                    </Link>
                                </Button>
                            )}
                            {canReportDamage && (
                                <Button
                                    type="button"
                                    variant={
                                        canRequestLoan ? 'outline' : 'default'
                                    }
                                    asChild
                                >
                                    <Link
                                        href={`/lapor-kerusakan/baru?aset=${asset.id}&dari=aset`}
                                    >
                                        <TriangleAlert />
                                        Lapor kerusakan
                                    </Link>
                                </Button>
                            )}
                        </div>
                    )}

                    {canManage && (
                        <div className="flex flex-wrap gap-2 border-t pt-4">
                            {canLend && (
                                <Button type="button" asChild>
                                    <Link
                                        href={`/sarpras/peminjaman/baru?aset[]=${asset.id}`}
                                    >
                                        <HandCoins />
                                        Pinjamkan
                                    </Link>
                                </Button>
                            )}
                            {asset.loaned > 0 && (
                                <p className="basis-full text-xs text-muted-foreground">
                                    {formatNumber(asset.loaned)} buah sedang
                                    dipinjam: barang tidak bisa dipindah atau
                                    dikoreksi kondisinya sampai kembali.
                                </p>
                            )}
                            <Button
                                type="button"
                                variant="outline"
                                disabled={asset.loaned > 0}
                                onClick={() => setDialog('move')}
                            >
                                <ArrowRightLeft />
                                Pindahkan
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setDialog('edit')}
                            >
                                <Pencil />
                                Ubah data
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={asset.loaned > 0}
                                onClick={() => setDialog('condition')}
                            >
                                Koreksi kondisi
                            </Button>
                            {canSubmitWriteoff && (
                                <Button type="button" variant="outline" asChild>
                                    <Link
                                        href={`/sarpras/penghapusan/ajukan?aset[]=${asset.id}`}
                                    >
                                        <Trash2 />
                                        Ajukan penghapusan
                                    </Link>
                                </Button>
                            )}
                            {canTransferOwnership && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setDialog('ownership')}
                                >
                                    <Landmark />
                                    Pindah kepemilikan
                                </Button>
                            )}
                            {canStartMaintenance && (
                                <Button type="button" variant="outline" asChild>
                                    <Link
                                        href={`/sarpras/perawatan/baru?aset=${asset.id}`}
                                    >
                                        <Wrench />
                                        Catat perawatan
                                    </Link>
                                </Button>
                            )}
                            {canReportDamage && (
                                <Button type="button" variant="outline" asChild>
                                    <Link
                                        href={`/lapor-kerusakan/baru?aset=${asset.id}&dari=aset`}
                                    >
                                        <TriangleAlert />
                                        Lapor kerusakan
                                    </Link>
                                </Button>
                            )}
                            <PrintLabelsForm
                                assetIds={[asset.id]}
                                csrfToken={csrfToken}
                                back={`/sarpras/aset/${asset.id}`}
                                label="Cetak label"
                            />
                        </div>
                    )}
                </section>

                <div className="flex flex-wrap items-start gap-4">
                    <section className="min-w-0 flex-[999_1_28rem] rounded-xl border p-5">
                        <h2 className="mb-3 text-base font-semibold">
                            Data barang
                        </h2>
                        <dl className="grid gap-3 sm:grid-cols-2">
                            {fields.map(([label, text]) => (
                                <div
                                    key={label}
                                    className="rounded-lg border p-3"
                                >
                                    <dt className="text-xs text-muted-foreground">
                                        {label}
                                    </dt>
                                    <dd className="text-sm font-medium break-words">
                                        {text}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                        {asset.receipt && (
                            <p className="mt-3 text-sm">
                                <Link
                                    href={`/sarpras/penerimaan/${asset.receipt.id}`}
                                    className="font-medium text-primary hover:underline"
                                >
                                    Lihat penerimaan{' '}
                                    {asset.receipt.document_number ?? ''} (
                                    {formatDate(asset.receipt.received_on)}) →
                                </Link>
                            </p>
                        )}
                    </section>

                    <section className="min-w-0 flex-[1_1_20rem] rounded-xl border p-5">
                        <h2 className="mb-3 text-base font-semibold">
                            Riwayat
                        </h2>
                        {history.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                Belum ada riwayat.
                            </p>
                        ) : (
                            <ol className="space-y-4">
                                {history.map((item) => {
                                    const detail = describe(item);

                                    return (
                                        <li
                                            key={item.id}
                                            className="relative border-l-2 pl-4"
                                        >
                                            <span className="absolute top-1 -left-[7px] size-3 rounded-full border-2 border-primary bg-background" />
                                            <p className="text-xs text-muted-foreground">
                                                {formatDate(item.happened_on)} ·{' '}
                                                {item.label}
                                            </p>
                                            {detail && (
                                                <p className="text-sm font-medium">
                                                    {detail}
                                                </p>
                                            )}
                                            {item.actor && (
                                                <p className="text-xs text-muted-foreground">
                                                    Oleh {item.actor}
                                                </p>
                                            )}
                                        </li>
                                    );
                                })}
                            </ol>
                        )}
                    </section>
                </div>
            </div>

            {canManage && (
                <>
                    <FormDialog
                        open={dialog === 'edit'}
                        onOpenChange={(open) => setDialog(open ? 'edit' : null)}
                        title="Ubah data aset"
                        description="Kode, cara catat, lokasi, dan lembaga pemilik tidak berubah di sini."
                    >
                        <Form
                            action={`/sarpras/aset/${asset.id}`}
                            method="patch"
                            errorBag="edit"
                            options={{ preserveScroll: true }}
                            onSuccess={() => setDialog(null)}
                            className="space-y-3"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <Field
                                        label="Nama barang"
                                        error={errors.name}
                                    >
                                        <Input
                                            name="name"
                                            defaultValue={asset.name}
                                            maxLength={150}
                                            required
                                        />
                                    </Field>
                                    <Field
                                        label="Kategori"
                                        error={errors.category_id}
                                    >
                                        <select
                                            name="category_id"
                                            defaultValue={asset.category_id}
                                            className={selectClass}
                                        >
                                            {options.categories
                                                .filter(
                                                    (category) =>
                                                        category.active ||
                                                        category.value ===
                                                            asset.category_id,
                                                )
                                                .map((category) => (
                                                    <option
                                                        key={category.value}
                                                        value={category.value}
                                                    >
                                                        {category.label}
                                                    </option>
                                                ))}
                                        </select>
                                    </Field>
                                    <Field
                                        label="Merek / tipe"
                                        error={errors.brand_model}
                                    >
                                        <Input
                                            name="brand_model"
                                            defaultValue={
                                                asset.brand_model ?? ''
                                            }
                                            maxLength={100}
                                        />
                                    </Field>
                                    {asset.tracking === 'UNIT' && (
                                        <Field
                                            label="Nomor seri"
                                            error={errors.serial_number}
                                        >
                                            <Input
                                                name="serial_number"
                                                defaultValue={
                                                    asset.serial_number ?? ''
                                                }
                                                maxLength={100}
                                            />
                                        </Field>
                                    )}
                                    <Field
                                        label="Spesifikasi"
                                        error={errors.specification}
                                    >
                                        <textarea
                                            name="specification"
                                            defaultValue={
                                                asset.specification ?? ''
                                            }
                                            maxLength={1000}
                                            rows={3}
                                            className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm"
                                        />
                                    </Field>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <Field
                                            label="Ukuran"
                                            error={errors.size}
                                        >
                                            <Input
                                                name="size"
                                                defaultValue={asset.size ?? ''}
                                                maxLength={50}
                                            />
                                        </Field>
                                        <Field
                                            label="Bahan"
                                            error={errors.material}
                                        >
                                            <Input
                                                name="material"
                                                defaultValue={
                                                    asset.material ?? ''
                                                }
                                                maxLength={50}
                                            />
                                        </Field>
                                    </div>
                                    <Field
                                        label="Sumber dana"
                                        error={errors.fund_source_id}
                                    >
                                        <select
                                            name="fund_source_id"
                                            defaultValue={
                                                asset.fund_source_id ?? ''
                                            }
                                            className={selectClass}
                                        >
                                            <option value="">
                                                — Tidak diisi —
                                            </option>
                                            {options.fundSources.map(
                                                (source) => (
                                                    <option
                                                        key={source.value}
                                                        value={source.value}
                                                    >
                                                        {source.label}
                                                    </option>
                                                ),
                                            )}
                                        </select>
                                    </Field>
                                    <Field
                                        label="Sumber perolehan"
                                        error={errors.acquisition_source}
                                    >
                                        <select
                                            name="acquisition_source"
                                            defaultValue={
                                                asset.acquisition_source
                                            }
                                            className={selectClass}
                                        >
                                            {options.sources.map((source) => (
                                                <option
                                                    key={source.value}
                                                    value={source.value}
                                                >
                                                    {source.label}
                                                </option>
                                            ))}
                                        </select>
                                    </Field>
                                    <Field
                                        label="Nilai satuan (Rp)"
                                        error={errors.unit_value}
                                    >
                                        <Input
                                            name="unit_value"
                                            inputMode="numeric"
                                            defaultValue={
                                                asset.unit_value ?? ''
                                            }
                                            placeholder="Kosongkan bila tidak diketahui"
                                        />
                                    </Field>
                                    <InputError message={errors.form} />
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            Simpan
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => setDialog(null)}
                                        >
                                            Batal
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </FormDialog>

                    {canTransferOwnership && (
                        <OwnershipDialog
                            key={`ownership-${dialog === 'ownership'}`}
                            open={dialog === 'ownership'}
                            onOpenChange={(open) =>
                                setDialog(open ? 'ownership' : null)
                            }
                            title={`Pindah kepemilikan ${asset.code}`}
                            description={`Milik ${asset.organization}. Diajukan ke lembaga tujuan; saat diterima, barang mendapat kode baru lembaga itu.`}
                            organizations={transferOrganizations}
                            assetIds={[asset.id]}
                            collective={
                                asset.tracking === 'KOLEKTIF'
                                    ? {
                                          free: transferFree,
                                          total: asset.quantity,
                                      }
                                    : undefined
                            }
                        />
                    )}

                    <MoveDialog
                        key={`move-${dialog === 'move'}`}
                        open={dialog === 'move'}
                        onOpenChange={(open) => setDialog(open ? 'move' : null)}
                        action={`/sarpras/aset/${asset.id}/pindahkan`}
                        title={`Pindahkan ${asset.code}`}
                        description={`Sekarang di ${asset.location}. Kode tidak berubah; label lama tetap berlaku.`}
                        rooms={moveRooms}
                        today={today}
                        collective={
                            asset.tracking === 'KOLEKTIF'
                                ? asset.qty
                                : undefined
                        }
                    />

                    <FormDialog
                        open={dialog === 'condition'}
                        onOpenChange={(open) =>
                            setDialog(open ? 'condition' : null)
                        }
                        title="Koreksi kondisi"
                        description="Untuk membetulkan salah catat. Kerusakan baru dicatat lewat laporan kerusakan (menyusul)."
                    >
                        <Form
                            action={`/sarpras/aset/${asset.id}/koreksi-kondisi`}
                            method="post"
                            errorBag="condition"
                            options={{ preserveScroll: true }}
                            onSuccess={() => setDialog(null)}
                            className="space-y-3"
                        >
                            {({ processing, errors }) => (
                                <>
                                    {asset.tracking === 'UNIT' ? (
                                        <Field
                                            label="Kondisi"
                                            error={errors.condition}
                                        >
                                            <select
                                                name="condition"
                                                defaultValue={
                                                    asset.qty.good
                                                        ? 'BAIK'
                                                        : asset.qty.minor
                                                          ? 'RUSAK_RINGAN'
                                                          : 'RUSAK_BERAT'
                                                }
                                                className={selectClass}
                                            >
                                                {options.conditions.map(
                                                    (condition) => (
                                                        <option
                                                            key={
                                                                condition.value
                                                            }
                                                            value={
                                                                condition.value
                                                            }
                                                        >
                                                            {condition.label}
                                                        </option>
                                                    ),
                                                )}
                                            </select>
                                        </Field>
                                    ) : (
                                        <>
                                            <p className="text-sm text-muted-foreground">
                                                Total{' '}
                                                {formatNumber(asset.quantity)}{' '}
                                                buah; sisanya dihitung Baik.
                                            </p>
                                            <div className="grid grid-cols-2 gap-3">
                                                <Field
                                                    label="Rusak ringan"
                                                    error={errors.qty_minor}
                                                >
                                                    <Input
                                                        name="qty_minor"
                                                        inputMode="numeric"
                                                        defaultValue={
                                                            asset.qty.minor
                                                        }
                                                    />
                                                </Field>
                                                <Field
                                                    label="Rusak berat"
                                                    error={errors.qty_major}
                                                >
                                                    <Input
                                                        name="qty_major"
                                                        inputMode="numeric"
                                                        defaultValue={
                                                            asset.qty.major
                                                        }
                                                    />
                                                </Field>
                                            </div>
                                            <InputError
                                                message={errors.condition}
                                            />
                                        </>
                                    )}
                                    <Field
                                        label="Alasan koreksi"
                                        error={errors.reason}
                                    >
                                        <Input
                                            name="reason"
                                            maxLength={300}
                                            required
                                            placeholder="mis. Salah hitung saat terima"
                                        />
                                    </Field>
                                    <InputError message={errors.form} />
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            Simpan koreksi
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() => setDialog(null)}
                                        >
                                            Batal
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </FormDialog>
                </>
            )}
        </>
    );
}

function InfoBox({
    icon: Icon,
    label,
    value,
}: {
    icon: typeof MapPin;
    label: string;
    value: string;
}) {
    return (
        <div className="flex gap-3 rounded-lg border p-3">
            <div className="grid size-10 shrink-0 place-items-center rounded-md bg-accent text-accent-foreground">
                <Icon className="size-5" aria-hidden="true" />
            </div>
            <div className="min-w-0">
                <p className="text-xs text-muted-foreground">{label}</p>
                <p className="text-sm font-medium break-words">{value}</p>
            </div>
        </div>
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
        <div className="grid gap-1.5">
            <label className="grid gap-1.5 text-sm font-medium">
                {label}
                {children}
            </label>
            <InputError message={error} />
        </div>
    );
}
