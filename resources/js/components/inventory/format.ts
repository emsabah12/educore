/**
 * Bantuan tampilan modul Sarpras (PRD-013): rupiah, tanggal, dan ringkasan kondisi aset.
 */

const numberFormat = new Intl.NumberFormat('id-ID');
const MONTHS = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'Mei',
    'Jun',
    'Jul',
    'Agu',
    'Sep',
    'Okt',
    'Nov',
    'Des',
];

/** 7850000 → "Rp7.850.000" (BRAND-001: tanpa spasi sesudah Rp). */
export function formatRupiah(value: number | null | undefined): string {
    return value === null || value === undefined
        ? '—'
        : `Rp${numberFormat.format(value)}`;
}

export function formatNumber(value: number): string {
    return numberFormat.format(value);
}

/** "2026-12-12" → "12 Des 2026". */
export function formatDate(value: string | null | undefined): string {
    if (!value) {
        return '—';
    }

    const [year, month, day] = value.slice(0, 10).split('-').map(Number);

    return `${day} ${MONTHS[(month ?? 1) - 1]} ${year}`;
}

export type ConditionQty = { good: number; minor: number; major: number };

export type ConditionPart = {
    label: string;
    count: number;
    tone: 'good' | 'minor' | 'major';
};

/** Rincian kondisi yang jumlahnya > 0, mis. [22 Baik, 2 Rusak ringan]. */
export function conditionParts(qty: ConditionQty): ConditionPart[] {
    const parts: ConditionPart[] = [
        { label: 'Baik', count: qty.good, tone: 'good' },
        { label: 'Rusak ringan', count: qty.minor, tone: 'minor' },
        { label: 'Rusak berat', count: qty.major, tone: 'major' },
    ];

    return parts.filter((part) => part.count > 0);
}

/** Kelas warna lembut untuk lencana kondisi. */
export const CONDITION_TONE: Record<ConditionPart['tone'], string> = {
    good: 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200',
    minor: 'bg-amber-50 text-amber-900 dark:bg-amber-950 dark:text-amber-200',
    major: 'bg-red-50 text-red-800 dark:bg-red-950 dark:text-red-200',
};

/** Bagian kode aset untuk ditampilkan dengan pemenggalan hanya sesudah tanda "-" (dipakai dengan <wbr />). */
export function codeParts(code: string): string[] {
    return code
        .split('-')
        .map((part, index, all) =>
            index < all.length - 1 ? `${part}-` : part,
        );
}
