import { Fragment } from 'react';
import {
    CONDITION_TONE,
    codeParts,
    conditionParts,
} from '@/components/inventory/format';
import type { ConditionQty } from '@/components/inventory/format';

/** Satu baris aset dari server (AssetDirectory::rows, PRD-013 §6.4). */
export type AssetRow = {
    id: string;
    code: string;
    name: string;
    brand_model: string | null;
    serial_number: string | null;
    category: string;
    tracking: 'UNIT' | 'KOLEKTIF';
    quantity: number;
    qty: ConditionQty;
    /** Kolektif: jumlah sedang dipinjam; `available` = jumlah Baik yang bisa dipinjam sekarang (IV-5). */
    loaned: number;
    available: number;
    /** IV-6b: jumlah yang sedang dirawat (kolektif: "n diperbaiki"). */
    in_repair: number;
    /** IV-7a: jumlah yang sedang diajukan dihapus (kolektif). */
    in_writeoff: number;
    /** IV-12a: jumlah yang sedang diajukan pindah kepemilikan (kolektif). */
    in_transfer: number;
    /** IV-14a: akumulasi penyusutan & nilai buku (daftar aset; null = tanpa nilai). */
    accumulated?: number | null;
    book_value?: number | null;
    status:
        | 'AKTIF'
        | 'DIPINJAM'
        | 'DALAM_PERBAIKAN'
        | 'DIAJUKAN_DIHAPUS'
        | 'DIAJUKAN_PINDAH'
        | 'DIHAPUSKAN'
        | 'HILANG'
        | 'DIBATALKAN';
    status_label: string;
    source_label: string;
    location: string;
    organization_id: string;
    organization: string;
    pic: string | null;
    unit_value: number | null;
};

export type Option = { value: string; label: string };

/**
 * Kondisi aset: per unit satu lencana; kolektif rincian per kondisi ("22 Baik · 2 Rusak ringan").
 */
export function ConditionBadges({ qty }: { qty: ConditionQty }) {
    const parts = conditionParts(qty);
    const total = qty.good + qty.minor + qty.major;

    return (
        <span className="flex flex-wrap gap-1">
            {parts.map((part) => (
                <span
                    key={part.tone}
                    className={`inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap ${CONDITION_TONE[part.tone]}`}
                >
                    {total > 1 ? `${part.count} ` : ''}
                    {part.label}
                </span>
            ))}
        </span>
    );
}

/** Lencana status siklus (Aktif / Dibatalkan, PRD-013 OD-IV-06). */
export function StatusBadge({
    status,
    label,
}: {
    status: AssetRow['status'];
    label: string;
}) {
    return (
        <span
            className={
                'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap ' +
                (status === 'AKTIF'
                    ? 'bg-muted text-foreground'
                    : status === 'DIPINJAM'
                      ? 'bg-sky-100 text-sky-900 dark:bg-sky-950/60 dark:text-sky-200'
                      : status === 'DALAM_PERBAIKAN' ||
                          status === 'DIAJUKAN_DIHAPUS' ||
                          status === 'DIAJUKAN_PINDAH'
                        ? 'bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-200'
                        : status === 'DIHAPUSKAN' || status === 'HILANG'
                          ? 'bg-muted text-muted-foreground line-through'
                          : 'bg-foreground text-background')
            }
        >
            {label}
        </span>
    );
}

/** Kode aset yang hanya turun baris sesudah tanda "-" (mis. U1-MTS-<wbr>KOM-<wbr>2026-<wbr>0001). */
export function AssetCode({ code }: { code: string }) {
    return (
        <>
            {codeParts(code).map((part, index) => (
                <Fragment key={index}>
                    {index > 0 && <wbr />}
                    {part}
                </Fragment>
            ))}
        </>
    );
}
